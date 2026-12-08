<?php

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\UserService;
use App\Modules\Sipzakat\Models\Income;
use App\Modules\Sipzakat\Models\Muzakki;
use App\Modules\Sipzakat\Services\LegacyImport;
use App\Modules\Sipzakat\Services\SignatureTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function sipzakatActor(string $role): User
{
    $user = app(UserService::class)->create(['name' => 'SIP Zakat test '.$role, 'password' => 'local-test-password']);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => 'module-sipzakat', 'role' => $role]);

    return $user;
}

function sipzakatInput(array $data): array
{
    return ['requestId' => (string) Str::uuid(), ...$data];
}

function sipzakatFixture(): array
{
    return ['format' => 'siperp-sipzakat-v1', 'sourceSha256' => str_repeat('a', 64), 'tables' => [
        'fund_types' => [['id' => '2', 'name' => 'Zakat']],
        'programs' => [['id' => '11', 'program_name' => 'Program uji']],
        'zakat_types' => [['id' => '1', 'type' => 'Perorangan']],
        'muzakkis' => [['id' => '10', 'muzakki_name' => 'Muzakki uji', 'zakat_type_id' => '1', 'no_wa' => '081234567890', 'nik' => '0011223344556677', 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00']],
        'incomes' => [['id' => '20', 'income_code' => 'KODE-LAMA', 'muzakki_id' => '10', 'fund_type_id' => '2', 'program_id' => '11', 'nominal' => '4000000', 'date' => '2025-01-01', 'payment_status' => 'Paid', 'notes' => 'Catatan uji', 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00']],
    ]];
}

beforeEach(function () {
    Storage::fake('local');
    DB::table('modules')->where('slug', 'sipzakat')->update(['is_active' => true]);
    $this->admin = sipzakatActor('admin');
    $this->operator = sipzakatActor('operator');
    $this->viewer = sipzakatActor('viewer');
    app(LegacyImport::class)->apply(sipzakatFixture());
    Sanctum::actingAs($this->admin);
});

it('requires the active module and an explicit allowed Core role for every private endpoint', function () {
    Sanctum::actingAs(sipzakatActor('unrecognized'));
    $this->getJson('/api/v1/sipzakat/overview')->assertForbidden();
    $this->getJson('/api/v1/sipzakat/incomes/legacy-20')->assertForbidden();
    Sanctum::actingAs(app(UserService::class)->create(['name' => 'No access', 'password' => 'test-password']));
    $this->getJson('/api/v1/sipzakat/muzakkis')->assertForbidden();
    Sanctum::actingAs($this->admin);
    DB::table('modules')->where('slug', 'sipzakat')->update(['is_active' => false]);
    $this->getJson('/api/v1/sipzakat/overview')->assertForbidden();
});

it('keeps imports private, repeated imports idempotent and does not create legacy login accounts', function () {
    $users = DB::table('users')->count();
    $again = app(LegacyImport::class)->apply(sipzakatFixture());
    expect($again['created'])->toBe(0)->and($again['skipped'])->toBe(5);
    expect(Muzakki::count())->toBe(1)->and(Income::count())->toBe(1)->and(DB::table('users')->count())->toBe($users);
    $raw = DB::table('sipzakat_muzakkis')->value('payload');
    expect($raw)->not->toContain('0011223344556677');
    $this->getJson('/api/v1/sipzakat/muzakkis/legacy-10')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.nik', '0011223344556677')->assertJsonMissingPath('data.user_id');
    $changed = sipzakatFixture();
    $changed['tables']['incomes'][0]['nominal'] = '999';
    expect(fn () => app(LegacyImport::class)->apply($changed))->toThrow(RuntimeException::class);
    expect(Income::first()->amount)->toBe('4000000');
});

it('records manual receipts once, retains exact rupiah and does not post to other finance modules', function () {
    Sanctum::actingAs($this->operator);
    $payload = sipzakatInput(['muzakkiId' => 'legacy-10', 'fundTypeId' => '2', 'programId' => '11', 'amount' => '4000000', 'date' => '2026-12-07', 'status' => 'paid']);
    $id = $this->postJson('/api/v1/sipzakat/incomes', $payload)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/sipzakat/incomes', $payload)->assertCreated()->assertJsonPath('data.id', $id);
    $this->postJson('/api/v1/sipzakat/incomes', [...$payload, 'amount' => '5000000'])->assertConflict();
    expect(Income::count())->toBe(2)->and(DB::table('sipzakat_events')->count())->toBe(1)->and(DB::table('core_expenses')->count())->toBe(0);
    $this->getJson('/api/v1/sipzakat/incomes/'.$id)->assertOk()->assertJsonPath('data.amount', '4000000')->assertJsonPath('data.muzakkiName', 'Muzakki uji');
});

it('audits partial corrections, rejects stale versions and preserves receipt codes and omitted fields', function () {
    $patch = sipzakatInput(['version' => 1, 'reason' => 'Pembetulan nominal', 'amount' => '4500000']);
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', $patch)->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.amount', '4500000')->assertJsonPath('data.code', 'KODE-LAMA')->assertJsonPath('data.notes', 'Catatan uji');
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 1, 'reason' => 'Koreksi yang basi', 'amount' => '10']))->assertConflict();
    $event = DB::table('sipzakat_events')->first();
    $audit = json_decode(Crypt::decryptString($event->payload), true);
    expect((string) $audit['before']['amount'])->toBe('4000000')->and((string) $audit['after']['amount'])->toBe('4500000');
    $this->patchJson('/api/v1/sipzakat/muzakkis/legacy-10', sipzakatInput(['version' => 1, 'reason' => 'Koreksi alamat lengkap', 'address' => 'Alamat uji baru']))->assertOk()->assertJsonPath('data.name', 'Muzakki uji')->assertJsonPath('data.typeId', '1')->assertJsonPath('data.nik', '0011223344556677');
});

it('limits viewers to reading and restricts master additions to administrators', function () {
    Sanctum::actingAs($this->viewer);
    $this->getJson('/api/v1/sipzakat/overview')->assertOk()->assertJsonPath('data.canWrite', false);
    $this->postJson('/api/v1/sipzakat/incomes', [])->assertForbidden();
    $this->patchJson('/api/v1/sipzakat/muzakkis/legacy-10', [])->assertForbidden();
    Sanctum::actingAs($this->operator);
    $this->postJson('/api/v1/sipzakat/references', sipzakatInput(['kind' => 'programs', 'name' => 'Tambahan']))->assertForbidden();
    Sanctum::actingAs($this->admin);
    $this->postJson('/api/v1/sipzakat/references', sipzakatInput(['kind' => 'programs', 'name' => 'Tambahan']))->assertCreated()->assertHeader('Location');
});

it('validates filters, paginates results and counts only paid receipts in the selected period', function () {
    $this->postJson('/api/v1/sipzakat/incomes', sipzakatInput(['muzakkiId' => 'legacy-10', 'fundTypeId' => '2', 'amount' => '9000', 'date' => '2026-12-07', 'status' => 'waiting']))->assertCreated();
    $this->getJson('/api/v1/sipzakat/overview')->assertOk()->assertJsonPath('data.paidAmount', '4000000')->assertJsonPath('data.waitingCount', 1);
    $this->getJson('/api/v1/sipzakat/overview?filter[from]=2026-01-01&filter[to]=2026-12-31')->assertOk()->assertJsonPath('data.paidAmount', '0');
    $this->getJson('/api/v1/sipzakat/overview?filter[to]=2025-12-31')->assertOk()->assertJsonPath('data.paidAmount', '4000000');
    $this->getJson('/api/v1/sipzakat/incomes?per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)->assertJsonStructure(['links' => ['next']]);
    $this->getJson('/api/v1/sipzakat/incomes?per_page=101')->assertUnprocessable();
    $this->getJson('/api/v1/sipzakat/incomes?filter[status]=unknown')->assertUnprocessable();
    $this->getJson('/api/v1/sipzakat/incomes?filter[from]=2026-12-10&filter[to]=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/sipzakat/references?kind=districts')->assertUnprocessable();
});

it('stores the selected receiving officer privately and preserves missing legacy officers', function () {
    $this->getJson('/api/v1/sipzakat/references')->assertOk()->assertJsonPath('data.receivingOfficers', ['Muhamad Irfandi']);
    $this->getJson('/api/v1/sipzakat/incomes/legacy-20')->assertOk()->assertJsonPath('data.receivingOfficerName', null);
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 1, 'reason' => 'Mencatat petugas penerima', 'receivingOfficerName' => 'Muhamad Irfandi']))
        ->assertOk()->assertJsonPath('data.receivingOfficerName', 'Muhamad Irfandi')->assertJsonPath('data.code', 'KODE-LAMA');
    expect(DB::table('sipzakat_incomes')->value('payload'))->not->toContain('Muhamad Irfandi');
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 2, 'reason' => 'Melengkapi keterangan', 'notes' => 'Keterangan baru']))
        ->assertOk()->assertJsonPath('data.receivingOfficerName', 'Muhamad Irfandi');
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 3, 'reason' => 'Pilihan petugas dinonaktifkan', 'receivingOfficerName' => 'Amru Bahrul Ulum']))->assertUnprocessable();
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 3, 'reason' => 'Pilihan tidak tersedia', 'receivingOfficerName' => 'Nama bebas']))->assertUnprocessable();
    expect(DB::table('sipzakat_events')->count())->toBe(2);
});

it('serves the private stamp only for paid receipts assigned to the current officer', function () {
    $url = '/api/v1/sipzakat/incomes/legacy-20/signature';
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8ksAAAAASUVORK5CYII=');
    $this->getJson($url)->assertNotFound();
    $income = Income::first();
    $income->update(['payload' => [...$income->payload, 'receivingOfficerName' => 'Muhamad Irfandi']]);
    $this->getJson($url)->assertNotFound();
    Storage::disk('local')->put(SignatureTemplate::PATH, $png);
    $this->getJson('/api/v1/sipzakat/incomes/legacy-20')->assertOk()->assertJsonPath('data.signatureAvailable', true);
    Sanctum::actingAs($this->viewer);
    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->getContent())->toBe($png);
    $income->update(['status' => 'waiting']);
    $this->getJson($url)->assertNotFound();
    $this->getJson('/api/v1/sipzakat/incomes/legacy-20')->assertOk()->assertJsonPath('data.signatureAvailable', false);
    $income->update(['status' => 'paid', 'payload' => [...$income->payload, 'receivingOfficerName' => 'Amru Bahrul Ulum']]);
    $this->getJson($url)->assertNotFound();
    Sanctum::actingAs($this->admin);
    $this->patchJson('/api/v1/sipzakat/incomes/legacy-20', sipzakatInput(['version' => 1, 'reason' => 'Koreksi catatan tanpa mengganti petugas lama', 'notes' => 'Catatan baru']))
        ->assertOk()->assertJsonPath('data.receivingOfficerName', 'Amru Bahrul Ulum')->assertJsonPath('data.signatureAvailable', false);
    Sanctum::actingAs(sipzakatActor('unrecognized'));
    $this->getJson($url)->assertForbidden();
    Sanctum::actingAs($this->admin);
    DB::table('modules')->where('slug', 'sipzakat')->update(['is_active' => false]);
    $this->getJson($url)->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->getJson($url)->assertUnauthorized();
});

it('accepts the same private session cookie used by browser signature images', function () {
    $income = Income::first();
    $income->update(['payload' => [...$income->payload, 'receivingOfficerName' => 'Muhamad Irfandi']]);
    Storage::disk('local')->put(SignatureTemplate::PATH, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8ksAAAAASUVORK5CYII='));
    $token = $this->viewer->createToken('signature-cookie-test')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withUnencryptedCookie('sip_session', $token)->get('/api/v1/sipzakat/incomes/legacy-20/signature')
        ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');
});

it('calculates maal with due debt and haul without saving financial inputs or receipts', function () {
    Sanctum::actingAs($this->viewer);
    $input = ['type' => 'maal', 'wealth' => '100000000', 'dueDebt' => '10000000', 'goldPricePerGram' => '1000000', 'haulCompleted' => true];
    $this->postJson('/api/v1/sipzakat/calculations', $input)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.amount', '2250000')->assertJsonPath('data.baseAmount', '90000000')->assertJsonPath('data.nisabAnnual', '85000000')->assertJsonPath('data.eligible', true);
    $this->postJson('/api/v1/sipzakat/calculations', [...$input, 'haulCompleted' => false])->assertOk()->assertJsonPath('data.amount', '0')->assertJsonPath('data.reason', 'haul_pending');
    $this->postJson('/api/v1/sipzakat/calculations', [...$input, 'dueDebt' => '110000000'])->assertOk()->assertJsonPath('data.baseAmount', '0')->assertJsonPath('data.reason', 'below_nisab');
    expect(Income::count())->toBe(1)->and(DB::table('sipzakat_events')->count())->toBe(0);
});

it('compares the exact monthly nisab and rounds fractional rupiah upward', function () {
    $input = ['type' => 'income', 'period' => 'monthly', 'income' => '7083340', 'goldPricePerGram' => '1000001'];
    $this->postJson('/api/v1/sipzakat/calculations', $input)->assertOk()->assertJsonPath('data.eligible', false)->assertJsonPath('data.nisabPeriod', '7083341');
    $this->postJson('/api/v1/sipzakat/calculations', [...$input, 'income' => '7083341'])->assertOk()->assertJsonPath('data.eligible', true)->assertJsonPath('data.amount', '177084');
    $this->postJson('/api/v1/sipzakat/calculations', [...$input, 'period' => 'yearly', 'income' => '80000000', 'additionalIncome' => '5000085'])->assertOk()->assertJsonPath('data.eligible', true)->assertJsonPath('data.amount', '2125003');
});

it('calculates fitrah using an explicit local value and rejects invalid or inaccessible calculations', function () {
    $this->postJson('/api/v1/sipzakat/calculations', ['type' => 'fitrah', 'people' => 4, 'fitrahPerPerson' => '45000'])->assertOk()->assertJsonPath('data.amount', '180000')->assertJsonPath('data.nisabAnnual', null);
    foreach ([['type' => 'fitrah', 'people' => 1.5, 'fitrahPerPerson' => '45000'], ['type' => 'income', 'period' => 'monthly', 'income' => '9000000000001', 'goldPricePerGram' => '1000000'], ['type' => 'income', 'period' => 'monthly', 'income' => 10000000, 'goldPricePerGram' => '1000000'], ['type' => 'maal', 'wealth' => '100000000', 'haulCompleted' => true, 'goldPricePerGram' => '0']] as $bad) {
        $this->postJson('/api/v1/sipzakat/calculations', $bad)->assertUnprocessable();
    }
    Sanctum::actingAs(sipzakatActor('unrecognized'));
    $this->postJson('/api/v1/sipzakat/calculations', ['type' => 'fitrah', 'people' => 1, 'fitrahPerPerson' => '45000'])->assertForbidden();
    Sanctum::actingAs($this->admin);
    DB::table('modules')->where('slug', 'sipzakat')->update(['is_active' => false]);
    $this->postJson('/api/v1/sipzakat/calculations', ['type' => 'fitrah', 'people' => 1, 'fitrahPerPerson' => '45000'])->assertForbidden();
});

it('round trips all real backup records in isolated test storage when a private fixture is supplied', function () {
    $file = getenv('SIPZAKAT_IMPORT_FIXTURE');
    if (! $file) {
        test()->markTestSkipped('Private backup fixture not supplied.');
    }
    $service = app(LegacyImport::class);
    $data = $service->read($file);
    // Fixture IDs are separate from this test's synthetic records.
    DB::table('sipzakat_incomes')->delete();
    DB::table('sipzakat_muzakkis')->delete();
    DB::table('sipzakat_references')->delete();
    DB::table('sipzakat_legacy_rows')->delete();
    $service->apply($data);
    expect(Muzakki::count())->toBe(count($data['tables']['muzakkis']))->and(Income::count())->toBe(count($data['tables']['incomes']));
    $total = array_sum(array_map(fn ($row) => (int) $row['nominal'], $data['tables']['incomes']));
    expect((int) Income::sum('amount'))->toBe($total);
    $service->apply($data);
    expect(Income::count())->toBe(count($data['tables']['incomes']));
});
