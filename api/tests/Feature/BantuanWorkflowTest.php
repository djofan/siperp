<?php

use App\Modules\Bantuan\Models\Application;
use App\Modules\Bantuan\Services\Reminders;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('work audit keeps overdue assigned handovers in matching dashboard and list scopes', function () {
    $other = bantuanUser('verifier');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'disbursed', 'distribution_type' => 'verifier', 'distributor_id' => $this->verifier->id, 'disbursed_at' => now()->subDays(35)])->save();
    $second = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($second)->forceFill(['status' => 'disbursed', 'distribution_type' => 'verifier', 'distributor_id' => $other->id])->save();
    bantuanRoles($this->verifier, ['verifier', 'volunteer', 'treasurer']);
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.distribution.disbursed', 1);
    $this->getJson('/api/v1/bantuan/applications?states=disbursed&task=distribution')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    Application::findOrFail($id)->forceFill(['status' => 'completed'])->save();
    $this->getJson('/api/v1/bantuan/applications?states=disbursed&task=distribution')->assertOk()->assertJsonCount(0, 'data');
});

it('work audit counts pending santunan transfers and only authorized handover assignments', function () {
    $volunteer = bantuanUser('volunteer');
    $other = bantuanUser('volunteer');
    $create = function (string $owner, ?string $companion, string $transfer, string $distribution = 'process') {
        return (new \App\Modules\Bantuan\Models\Santunan)->forceFill([
            'id' => (string) Str::uuid(), 'number' => 'SNT-'.Str::uuid(), 'frequency' => 'routine', 'category' => 'general', 'period' => '2025-01-01', 'recipient' => ['name' => 'Penerima pengujian'],
            'volunteer_id' => $owner, 'companion_id' => $companion, 'amount' => 100000,
            'transfer_status' => $transfer, 'distribution_status' => $distribution,
        ])->save();
    };
    $create($volunteer->id, null, 'pending');
    $create($volunteer->id, $this->verifier->id, 'transferred');
    $create($other->id, null, 'transferred');
    $create($volunteer->id, $this->verifier->id, 'transferred', 'completed');
    $this->actingAs($volunteer, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.santunanTasks.transfer_pending', 0)->assertJsonPath('data.santunanTasks.handover_pending', 1);
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.santunanTasks.handover_pending', 1);
    $this->actingAs($this->treasurer, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.santunanTasks.transfer_pending', 1)->assertJsonPath('data.santunanTasks.handover_pending', 0);
    $this->actingAs($this->cc, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.santunanTasks.transfer_pending', 0)->assertJsonPath('data.santunanTasks.handover_pending', 0);
});

function bantuanSurvey(): array
{
    return ['date' => now()->toDateString(), 'sunnahKnowledge' => 'Sudah mulai', 'hasSktm' => false, 'sktmExplanation' => 'Sedang mengurus',
        'background' => 'Latar belakang', 'currentCondition' => 'Kondisi uji', 'needs' => 'Biaya pengobatan',
        'efforts' => 'Bekerja', 'homeObservation' => 'Rumah sederhana', 'stayDuration' => 5, 'stayUnit' => 'tahun',
        'socialRecord' => 'Baik', 'recommendation' => 'layak'];
}

it('keeps Call Center monitoring separate from their own verifier tasks', function () {
    bantuanRoles($this->cc, ['call_center', 'verifier']);
    foreach ([$this->cc->id, $this->verifier->id] as $verifier) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $verifier])->save();
    }
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()
        ->assertJsonPath('data.byStatus.survey_assigned', 2)
        ->assertJsonPath('data.taskCounts.survey.survey_assigned', 1);
    $this->getJson('/api/v1/bantuan/applications?states=survey_assigned&task=survey')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/bantuan/applications?states=survey_assigned')->assertOk()->assertJsonCount(2, 'data');
});

it('allows assigned verifier and call center to append missing survey documents during CC review', function (string $kind) {
    Storage::fake('local');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_cc_review', 'verifier_id' => $this->verifier->id])->save();
    $old = bantuanDoc($id, 'survey_front');
    DB::table('bantuan_documents')->where('id', $old)->update(['used_at' => now()]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    foreach ([$this->verifier, $this->cc] as $actor) {
        $this->actingAs($actor, 'sanctum')->post('/api/v1/bantuan/applications/'.$id.'/documents',
            ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('tambahan.png', $png)], ['Accept' => 'application/json'])->assertCreated();
    }
    expect(DB::table('bantuan_documents')->where('id', $old)->value('deleted_at'))->toBeNull();
    expect(Application::findOrFail($id)->status)->toBe('survey_cc_review');
    $this->actingAs(bantuanUser('verifier'), 'sanctum')->post('/api/v1/bantuan/applications/'.$id.'/documents',
        ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('lain.png', $png)], ['Accept' => 'application/json'])->assertStatus(404);
})->with(['sktm', 'survey_other', 'ktp', 'kk', 'supporting']);

it('allows a Call Center verifier to review their own survey before forwarding to an independent approver', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    bantuanRoles($this->verifier, ['verifier', 'call_center']);
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_submit', ['version' => 1, 'survey' => bantuanSurvey()])
        ->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
    $this->postJson($url.'survey_review_save', ['version' => 2, 'survey' => ['background' => 'Koreksi hasil sendiri']])
        ->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
    $this->postJson($url.'survey_review_submit', ['version' => 3])
        ->assertOk()->assertJsonPath('data.status', 'survey_submitted');
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->approver->id)->exists())->toBeTrue();
    bantuanRoles($this->verifier, ['verifier', 'call_center', 'approver']);
    $this->postJson($url.'approve', ['version' => 4, 'amount' => 100])->assertForbidden();
    expect(Application::findOrFail($id)->status)->toBe('survey_submitted');
});

it('reviews and corrects a full survey and applicant before explicitly forwarding without new evidence', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    DB::table('bantuan_notifications')->where('application_id', $id)->delete();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_submit', ['version' => 1, 'survey' => bantuanSurvey()])
        ->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
    expect(DB::table('bantuan_documents')->where('application_id', $id)->whereNull('used_at')->count())->toBe(2);
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->approver->id)->count())->toBe(0);
    $this->actingAs($this->approver, 'sanctum')->postJson($url.'approve', ['version' => 2, 'amount' => 100])->assertConflict();
    $reviewer = $this->cc; // Intake ownership must not prevent reviewing another verifier's survey.
    $this->actingAs($reviewer, 'sanctum')->postJson($url.'survey_review_submit', ['version' => 1])->assertConflict();
    $notifications = DB::table('bantuan_notifications')->where('application_id', $id)->count();
    $this->postJson($url.'survey_review_save', ['version' => 2, 'survey' => ['background' => 'Koreksi CC', 'needs' => null],
        'applicant' => ['name' => 'Nama dikoreksi', 'nik' => '3271051234567891', 'income' => 200000]])
        ->assertOk()->assertJsonPath('data.status', 'survey_cc_review')->assertJsonPath('data.version', 3);
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->count())->toBe($notifications);
    $this->postJson($url.'survey_review_submit', ['version' => 3])->assertUnprocessable();
    $original = DB::table('bantuan_documents')->where('application_id', $id)->where('kind', 'survey_front')->value('id');
    DB::table('bantuan_documents')->where('id', $original)->update(['deleted_at' => now()]);
    $replacement = bantuanDoc($id, 'survey_front'); // CC validates the corrected evidence before forwarding.
    $this->postJson($url.'survey_review_submit', ['version' => 3, 'survey' => ['needs' => 'Kebutuhan dikoreksi']])
        ->assertOk()->assertJsonPath('data.status', 'survey_submitted');
    expect(DB::table('bantuan_documents')->where('id', $replacement)->value('used_at'))->not->toBeNull();
    expect(DB::table('bantuan_documents')->where('id', $original)->value('deleted_at'))->not->toBeNull();
    $row = Application::findOrFail($id);
    expect($row->applicant['name'])->toBe('Nama dikoreksi')->and($row->applicant['income'])->toBe(200000)
        ->and($row->nik_hash)->toBe(app(\App\Modules\Bantuan\Services\Intake::class)->nikHash('3271051234567891'))
        ->and($row->survey['background'])->toBe('Koreksi CC')->and($row->survey['needs'])->toBe('Kebutuhan dikoreksi');
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->approver->id)->exists())->toBeTrue();
    $event = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'survey_review_save')->first();
    $details = json_decode(Crypt::decryptString($event->details), true);
    expect($event->actor_role)->toBe('call_center')->and($details['applicant']['name'])->toBe('Nama dikoreksi');
});

it('protects CC survey review from unauthorized roles across multiple grants', function (string $relationship) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $user = bantuanUser('verifier');
    bantuanRoles($user, ['verifier', 'call_center', 'approver']);
    Application::findOrFail($id)->forceFill(['status' => 'survey_cc_review', $relationship => $user->id, 'survey' => bantuanSurvey()])->save();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    DB::table('bantuan_documents')->where('application_id', $id)->update(['used_at' => now()]);
    foreach (['survey_review_save', 'survey_review_submit', 'survey_return'] as $action) {
        $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action,
            ['version' => 1, 'reason' => 'Perbaiki informasi survei.'])->assertForbidden();
    }
    $this->actingAs(bantuanUser('admin'), 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_review_submit', ['version' => 1])->assertOk();
})->with(['verifier_id']);

it('returns surveys to the assigned verifier and retains evidence when correcting data', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_submit', ['version' => 1, 'survey' => bantuanSurvey()])->assertOk();
    $reviewer = bantuanUser('call_center');
    $this->actingAs($reviewer, 'sanctum')->postJson($url.'survey_return', ['version' => 2])->assertUnprocessable();
    $this->postJson($url.'survey_return', ['version' => 2, 'reason' => 'Periksa kembali kondisi rumah.'])->assertOk()
        ->assertJsonPath('data.status', 'survey_assigned')->assertJsonPath('data.verifierId', $this->verifier->id);
    $evidence = DB::table('bantuan_documents')->where('application_id', $id)->pluck('used_at', 'id')->all();
    $corrected = [...bantuanSurvey(), 'currentCondition' => 'Kondisi rumah sudah diperiksa dan dilengkapi.'];
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_submit', ['version' => 3, 'survey' => $corrected])
        ->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
    expect(Application::findOrFail($id)->survey['currentCondition'])->toBe($corrected['currentCondition']);
    expect(DB::table('bantuan_documents')->where('application_id', $id)->pluck('used_at', 'id')->all())->toBe($evidence);
    $this->actingAs($reviewer, 'sanctum')->postJson($url.'survey_review_submit', ['version' => 4])
        ->assertOk()->assertJsonPath('data.status', 'survey_submitted');
});

it('allows only the assigned verifier to decline with a reason and lets CC reassign', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id, 'survey' => ['background' => 'Draft']])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    $other = bantuanUser('verifier');
    bantuanRoles($other, ['verifier', 'call_center']);
    $this->actingAs($other, 'sanctum')->postJson($url.'survey_decline', ['version' => 1, 'reason' => 'Tidak dapat bertugas.'])->assertForbidden();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_decline', ['version' => 1])->assertUnprocessable();
    $this->postJson($url.'survey_decline', ['version' => 9, 'reason' => 'Tidak dapat bertugas.'])->assertConflict();
    $this->postJson($url.'survey_decline', ['version' => 1, 'reason' => 'Tidak dapat bertugas.'])->assertOk()
        ->assertJsonPath('data.status', 'survey_assignment')->assertJsonPath('data.verifierId', null);
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->cc->id)
        ->where('message', 'like', '%Tidak dapat bertugas.%')->exists())->toBeTrue();
    $this->postJson($url.'survey_save', ['version' => 2, 'survey' => []])->assertNotFound();
    $this->actingAs($this->cc, 'sanctum')->postJson($url.'assign_survey', ['version' => 2, 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $other->id,
        'reason' => 'Pengganti sesuai wilayah tugas.'])->assertOk();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_submit', ['version' => 3, 'survey' => bantuanSurvey()])->assertNotFound();
    $event = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'survey_decline')->first();
    expect(json_decode(Crypt::decryptString($event->details), true)['previousVerifierId'])->toBe($this->verifier->id);
    expect(json_decode(Crypt::decryptString($event->details), true)['reason'])->toBe('Tidak dapat bertugas.');
    $assignment = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'assign_survey')->first();
    expect(json_decode(Crypt::decryptString($assignment->details), true)['reason'])->toBe('Pengganti sesuai wilayah tugas.');
});

it('migrates pending legacy surveys once without changing decided or already reviewed applications', function () {
    $ids = [];
    foreach (['legacy', 'reviewed', 'approved'] as $kind) {
        $ids[$kind] = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($ids[$kind])->forceFill(['status' => $kind === 'approved' ? 'approved' : 'survey_submitted', 'survey' => bantuanSurvey()])->save();
    }
    DB::table('bantuan_events')->insert(['id' => (string) Str::uuid(), 'application_id' => $ids['reviewed'], 'actor_id' => $this->cc->id,
        'actor_role' => 'call_center', 'action' => 'survey_review_submit', 'details' => Crypt::encryptString('{}'), 'created_at' => now()]);
    $doc = bantuanDoc($ids['legacy'], 'survey_front');
    $migration = require database_path('migrations/2026_11_01_000000_add_bantuan_survey_cc_review.php');
    $migration->up(); $migration->up(); $migration->down();
    expect(Application::findOrFail($ids['legacy'])->status)->toBe('survey_cc_review')
        ->and(Application::findOrFail($ids['legacy'])->version)->toBe(2)
        ->and(Application::findOrFail($ids['legacy'])->survey)->toBe(bantuanSurvey())
        ->and(Application::findOrFail($ids['reviewed'])->status)->toBe('survey_submitted')
        ->and(Application::findOrFail($ids['approved'])->status)->toBe('approved')
        ->and(DB::table('bantuan_documents')->where('id', $doc)->value('used_at'))->not->toBeNull();
});

it('persists explicit destination pins with assignment roles version checks and encrypted audit', function (string $status) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => $status, 'verifier_id' => $this->verifier->id,
        'survey' => ['latitude' => -7, 'longitude' => 108]])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/survey_location';
    $this->actingAs($this->approver, 'sanctum')->postJson($url, ['version' => 1, 'latitude' => -6.9, 'longitude' => 107.6])->assertForbidden();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url, ['version' => 1, 'latitude' => -6.9])->assertUnprocessable();
    $this->postJson($url, ['version' => 1, 'latitude' => -91, 'longitude' => 107.6])->assertUnprocessable();
    $this->postJson($url, ['version' => 9, 'latitude' => -6.9, 'longitude' => 107.6])->assertConflict();
    $this->postJson($url, ['version' => 1, 'latitude' => -6.9, 'longitude' => 107.6])->assertOk()
        ->assertJsonPath('data.status', $status)->assertJsonPath('data.version', 2);
    $row = Application::findOrFail($id);
    expect($row->survey_location['latitude'])->toBe(-6.9)->and($row->survey_location['longitude'])->toBe(107.6)
        ->and($row->survey['latitude'])->toBe(-7);
    expect(DB::table('bantuan_applications')->where('id', $id)->value('survey_location'))->not->toContain('107.6');
    $this->actingAs($this->cc, 'sanctum')->postJson($url, ['version' => 2, 'latitude' => 0, 'longitude' => 0])->assertOk();
    $event = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'survey_location')->where('actor_role', 'verifier')->first();
    expect(json_decode(Crypt::decryptString($event->details), true)['surveyLocation']['latitude'])->toBe(-6.9);
    Application::findOrFail($id)->forceFill(['status' => 'survey_submitted'])->save();
    $this->postJson($url, ['version' => 3, 'latitude' => 0, 'longitude' => 0])->assertConflict();
})->with(['survey_assignment', 'survey_assigned', 'survey_cc_review']);

it('validates nullable paired applicant coordinates without deriving destination from visit position', function () {
    foreach ([['latitude' => -6.9], ['longitude' => 107.6], ['latitude' => null, 'longitude' => 107.6],
        ['latitude' => -91, 'longitude' => 107], ['latitude' => 0, 'longitude' => 181]] as $location) {
        $input = bantuanInput(); $input['applicant'] = [...$input['applicant'], ...$location];
        $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertUnprocessable();
    }
    foreach ([[], ['latitude' => null, 'longitude' => null], ['latitude' => -6.9, 'longitude' => -107.6], ['latitude' => 0, 'longitude' => 0]] as $location) {
        $input = bantuanInput(); $input['applicant'] = [...$input['applicant'], ...$location];
        $id = $this->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
        expect(Application::findOrFail($id)->applicant['latitude'] ?? null)->toBe($location['latitude'] ?? null);
    }
});

function bantuanUser(string $role): User
{
    $user = new User;
    $user->forceFill(['name' => $role, 'email' => Str::uuid().'@example.test', 'password_hash' => Hash::make('password-test-long'), 'is_active' => true, 'is_superadmin' => false])->save();
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id,
        'module_id' => DB::table('modules')->where('slug', 'bantuan')->value('id'), 'role' => $role]);

    return $user;
}

function bantuanInput(): array
{
    return ['source' => 'online', 'program' => 'Kesehatan', 'region' => 'Bandung',
        'applicant' => ['bypassKnowledge' => 'Kondisi telah diperiksa langsung', 'bypassCondition' => 'Kondisi telah diperiksa langsung', 'bypassHome' => 'Kondisi telah diperiksa langsung', 'bypassExpenses' => 'Kondisi telah diperiksa langsung', 'bypassEfforts' => 'Kondisi telah diperiksa langsung', 'bypassNeeds' => 'Kondisi telah diperiksa langsung', 'bypassRecommendation' => 'Kondisi telah diperiksa langsung', 'name' => 'Pemohon Uji', 'nik' => '3271051234567890', 'birthPlace' => 'Bandung', 'birthDate' => '1980-01-01',
            'gender' => 'laki_laki', 'maritalStatus' => 'Menikah', 'street' => 'Alamat uji', 'rtRw' => '01/02', 'village' => 'Desa',
            'district' => 'Kecamatan', 'city' => 'Bandung', 'housing' => 'Menumpang', 'job' => 'Buruh', 'income' => 1000000,
            'incomePeriod' => 'bulan', 'dependentCount' => 2, 'dependents' => [
                ['name'=>'Siti','relationship'=>'Istri','gender'=>'perempuan','age'=>40,'status'=>'Tidak bekerja'],
                ['name'=>'Ahmad','relationship'=>'Anak','gender'=>'laki_laki','age'=>12,'status'=>'Sekolah'],
            ], 'phone' => '08123456789', 'prayer' => 'Ya', 'smoking' => 'Tidak',
            'previousAid' => false, 'publicationConsent' => false, 'hasSktm' => false, 'willingSktm' => true, 'informationSource' => 'Tetangga', 'problem' => 'Memerlukan biaya pengobatan'],
        'reporter' => ['name' => 'Pelapor Uji', 'date' => now()->toDateString(), 'maritalStatus' => 'Menikah', 'type' => 'Perorangan', 'phone' => '08123456700', 'address' => 'Alamat pelapor']];
}

function bantuanRoles(User $user, array $roles, bool $canBypass = false): void
{
    DB::table('module_access')->where('user_id', $user->id)->update(['role' => $roles[0]]);
    DB::table('bantuan_staff')->updateOrInsert(['user_id' => $user->id], ['roles' => json_encode($roles), 'can_bypass' => $canBypass]);
}

function bantuanDoc(string $id, string $kind): string
{
    $doc = (string) Str::uuid();
    DB::table('bantuan_documents')->insert(['id' => $doc, 'application_id' => $id, 'kind' => $kind, 'path' => 'not-public.enc',
        'mime' => 'image/png', 'uploaded_by' => 'test', 'created_at' => now()]);

    return $doc;
}

beforeEach(function () {
    Storage::fake('local');
    $this->cc = bantuanUser('call_center');
    $this->approver = bantuanUser('approver');
    $this->verifier = bantuanUser('verifier');
    $this->fund = bantuanUser('fund_requester');
    $this->treasurer = bantuanUser('treasurer');
});

it('routes staff applications directly to approver before Call Center assigns a verifier', function (string $source) {
    $requester = bantuanUser('requester');
    $input = [...bantuanInput(), 'source' => $source, 'intakeRole' => 'call_center'];
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)
        ->assertCreated()->assertJsonPath('data.intakeRole', 'requester')->json('data.id');
    if ($source === 'walk_in') { bantuanDoc($id, 'ktp'); bantuanDoc($id, 'face'); }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_pass', ['version' => 2])->assertForbidden();
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/assign_survey', ['version' => 2, 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $this->verifier->id])->assertConflict();
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->approver->id)->exists())->toBeTrue();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_pass', ['version' => 2])->assertConflict();
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'survey_assignment');
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/assign_survey', ['version' => 3, 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $this->verifier->id])->assertOk()->assertJsonPath('data.status', 'survey_assigned');
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertOk();
})->with(['online', 'walk_in']);

it('lets staff see only their own applications and edit only drafts or returned data', function () {
    $other = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
    $requester = bantuanUser('requester');
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->getJson('/api/v1/bantuan/applications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/bantuan/dashboard')->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/bantuan/applications/'.$other)->assertNotFound();
    $this->putJson('/api/v1/bantuan/applications/'.$other, [...bantuanInput(), 'version' => 1])->assertNotFound();
    $this->postJson('/api/v1/bantuan/duplicate-check', ['nik' => bantuanInput()['applicant']['nik'], 'excludeId' => $id])->assertJsonPath('data.count', 0);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...bantuanInput(), 'version' => 2])->assertConflict();
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/request_data', ['version' => 2, 'reason' => 'Lengkapi kebutuhan pemohon.'])->assertOk();
    $this->actingAs($requester, 'sanctum')->putJson('/api/v1/bantuan/applications/'.$id, [...bantuanInput(), 'version' => 3, 'intakeRole' => 'call_center'])->assertOk()->assertJsonPath('data.intakeRole', 'requester');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 4])->assertOk()->assertJsonPath('data.status', 'review1');
});

it('preserves the creating role after new grants and legacy switches and forbids reviewing a staff application yourself', function () {
    $requester = bantuanUser('requester');
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    bantuanRoles($requester, ['requester', 'call_center']);
    $this->putJson('/api/v1/bantuan/active-role', ['role' => 'call_center'])->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_pass', ['version' => 2])->assertConflict();
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_pass', ['version' => 2])->assertConflict();
});

it('returns reopened staff rejections to Approver review', function () {
    $requester = bantuanUser('requester');
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_reject', ['version' => 2, 'reason' => 'Data perlu ditinjau kembali.'])->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version' => 3, 'reason' => 'Ada informasi baru dari pemohon.'])->assertOk()->assertJsonPath('data.status', 'review1');
});

it('lets staff upload private intake photos and blocks bypass and operational decisions', function () {
    $requester = bantuanUser('requester');
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'supporting', 'file' => UploadedFile::fake()->createWithContent('foto.png', $png)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertContent($png);
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    $this->postJson('/api/v1/bantuan/applications', [...bantuanInput(), 'source' => 'bypass', 'bypassReason' => 'Harus langsung ditinjau.'])->assertUnprocessable();
    foreach (['approve', 'assign_survey', 'fund_submit', 'fund_approve', 'disburse', 'handover'] as $action) {
        $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 1])->assertForbidden();
    }
});

it('allows staff cancellation in draft and protects applications already sent to Approver', function () {
    $requester = bantuanUser('requester');
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version' => 1, 'reason' => 'Pemohon tidak melanjutkan.'])->assertOk();
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version' => 2, 'reason' => 'Pemohon melanjutkan kembali.'])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version' => 3, 'reason' => 'Tidak jadi melanjutkan.'])->assertForbidden();
});

it('backfills the original intake role from the creation audit without resetting application data', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['intake_role' => null]);
    $migration = require database_path('migrations/2026_10_30_000000_add_bantuan_intake_role.php');
    $migration->up();
    expect(Application::findOrFail($id)->intake_role)->toBe('call_center')->and(Application::findOrFail($id)->status)->toBe('draft');
    $migration->up();
    expect(Application::findOrFail($id)->applicant['name'])->toBe(bantuanInput()['applicant']['name']);
});

it('lets module admins grant the staff application role through the team form', function () {
    $admin = bantuanUser('admin');
    $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', ['name' => 'Petugas Pengajuan', 'password' => 'password-aman-123',
        'roles' => ['requester'], 'canBypass' => false])->assertCreated()->json('data.id');
    $this->actingAs(User::findOrFail($id), 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.role', 'requester');
    $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated();
});

it('deletes only owned drafts and removes related evidence and notifications', function () {
    $input = [...bantuanInput(), 'draft' => true];
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $doc = bantuanDoc($id, 'face');
    $path = 'bantuan/'.$id.'/'.$doc.'.enc';
    DB::table('bantuan_documents')->where('id', $doc)->update(['path' => $path]);
    Storage::disk('local')->put($path, 'test evidence');
    $this->deleteJson('/api/v1/bantuan/applications/'.$id, ['version' => 9])->assertConflict();
    $this->actingAs($this->approver, 'sanctum')->deleteJson('/api/v1/bantuan/applications/'.$id, ['version' => 1])->assertForbidden();
    $this->actingAs($this->cc, 'sanctum')->deleteJson('/api/v1/bantuan/applications/'.$id, ['version' => 1])->assertOk();
    $this->assertDatabaseMissing('bantuan_applications', ['id' => $id]);
    $this->assertDatabaseMissing('bantuan_documents', ['application_id' => $id]);
    $this->assertDatabaseMissing('bantuan_events', ['application_id' => $id]);
    Storage::disk('local')->assertMissing($path);
    $sent = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$sent.'/actions/submit', ['version' => 1])->assertOk();
    $this->deleteJson('/api/v1/bantuan/applications/'.$sent, ['version' => 2])->assertUnprocessable();
    expect(Application::findOrFail($sent))->not->toBeNull();
});

it('records the actual handover amount without a separate difference reason', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'disbursed', 'distribution_type' => 'direct', 'amount' => 1000000])->save();
    bantuanDoc($id, 'handover');
    bantuanDoc($id, 'certificate');
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/handover', [
        'version' => 1, 'handover' => ['method' => 'tunai', 'date' => now()->toDateString(), 'amount' => 900000],
    ])->assertOk()->assertJsonPath('data.status', 'completed');
    expect(Application::findOrFail($id)->handover['amount'])->toBe(900000);
});

it('cancels an intake draft and prevents autosave from reviving it', function () {
    $input = [...bantuanInput(), 'draft' => true];
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version' => 1, 'reason' => 'Tidak jadi mengajukan bantuan.'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'version' => 2])->assertConflict();
    expect(Application::findOrFail($id)->status)->toBe('cancelled');
});

it('lets verifiers cancel only their own drafts', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', [...bantuanInput(), 'draft' => true])->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['created_by' => $this->verifier->id])->save();
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version' => 1, 'reason' => 'Tidak jadi mengajukan bantuan.'])->assertOk();
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version' => 2, 'reason' => 'Tidak jadi mengajukan bantuan.'])->assertForbidden();
});

it('requires login and explicit module access, including direct API access', function () {
    $this->getJson('/api/v1/bantuan/applications')->assertUnauthorized();
    $user = new User;
    $user->forceFill(['name' => 'Other admin', 'email' => 'other@example.test', 'password_hash' => Hash::make('password-test-long'), 'is_active' => true, 'is_superadmin' => false])->save();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/bantuan/applications')->assertForbidden();
    $this->actingAs($this->cc, 'sanctum')->getJson('/api/v1/bantuan/applications')->assertOk();
    $this->getJson('/api/v1/bantuan/settings')->assertForbidden();
    $this->postJson('/api/v1/bantuan/staff', [])->assertForbidden();
});

it('encrypts personal information and detects duplicate NIK without blocking intake', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    expect(DB::table('bantuan_applications')->where('id', $id)->value('applicant'))->not->toContain('3271051234567890');
    $this->postJson('/api/v1/bantuan/duplicate-check', ['nik' => '3271051234567890'])->assertOk()->assertJsonPath('data.count', 1);
    $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated();
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertJsonPath('data.duplicateCount', 1);
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertNotFound();
    $this->getJson('/api/v1/bantuan/applications')->assertJsonCount(0, 'data');
});

it('shows same NIK application history without blocking new applications or leaking unassigned records', function () {
    $input = bantuanInput();
    $first = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    Application::findOrFail($first)->forceFill(['status' => 'completed', 'amount' => 2500000, 'disbursed_at' => '2026-11-01', 'completed_at' => '2026-11-03', 'handover' => ['date' => '2026-11-03', 'amount' => 2400000, 'notes' => 'PRIVATE HANDOVER NOTES']])->save();
    $second = $this->postJson('/api/v1/bantuan/applications', [...$input, 'program' => 'Kesehatan'])->assertCreated()->json('data.id');
    $other = bantuanInput(); $other['applicant']['nik'] = '3271051234567891';
    $this->postJson('/api/v1/bantuan/applications', $other)->assertCreated();
    $this->postJson('/api/v1/bantuan/duplicate-check', ['nik' => $input['applicant']['nik'], 'excludeId' => $second])
        ->assertOk()->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.applications')->assertJsonPath('data.applications.0.id', $first)
        ->assertJsonPath('data.applications.0.createdByName', $this->cc->name)
        ->assertJsonPath('data.applications.0.disbursedAt', '2026-11-01')
        ->assertJsonPath('data.applications.0.handedOverAt', '2026-11-03')
        ->assertJsonPath('data.applications.0.handedOverAmount', 2400000);
    expect($this->getJson('/api/v1/bantuan/applications/'.$second)->json('data.duplicateApplications.0'))->not->toHaveKey('handover');
    $this->getJson('/api/v1/bantuan/applications/'.$second)->assertOk()->assertJsonPath('data.duplicateCount', 1)->assertJsonCount(1, 'data.duplicateApplications');
    $history = $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/duplicate-check', ['nik' => $input['applicant']['nik']])
        ->assertOk()->assertJsonPath('data.count', 0)->assertJsonCount(0, 'data.applications');
    expect($history->json('data'))->not->toHaveKey('nik');
    Application::findOrFail($second)->forceFill(['verifier_id' => $this->verifier->id])->save();
    $this->getJson('/api/v1/bantuan/applications/'.$second)->assertOk()->assertJsonCount(0, 'data.duplicateApplications');
});

it('allows a completed survey without a SKTM photo even when the applicant already has SKTM', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $survey = ['date' => now()->toDateString(), 'sunnahKnowledge' => 'Ya', 'hasSktm' => true, 'background' => 'Latar belakang',
        'currentCondition' => 'Kondisi uji', 'needs' => 'Biaya pengobatan', 'efforts' => 'Bekerja', 'homeObservation' => 'Rumah sederhana',
        'stayDuration' => 5, 'stayUnit' => 'tahun', 'socialRecord' => 'Baik', 'recommendation' => 'layak'];
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit', ['version' => 1, 'survey' => $survey])->assertUnprocessable();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit', ['version' => 1, 'survey' => $survey])->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
    expect(DB::table('bantuan_documents')->where('application_id', $id)->where('kind', 'sktm')->count())->toBe(0);
});

it('finds returning applicants by name or exact NIK and creates a separate application', function () {
    $input = bantuanInput();
    $first = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => '327105'])->assertOk()->assertJsonCount(0, 'data');
    $match = $this->postJson('/api/v1/bantuan/applicants/search', ['query' => $input['applicant']['nik']])->assertOk()->assertJsonPath('data.0.id', $first);
    expect($match->json('data.0'))->not->toHaveKey('applicant');
    expect($match->json('data.0.nikLabel'))->not->toBe($input['applicant']['nik']);
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon', 'excludeId' => $first])->assertOk()->assertJsonCount(0, 'data');
    $input['applicant']['intakeType'] = 'returning';
    $input['applicant']['problem'] = 'Kebutuhan baru kali ini';
    $second = $this->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    expect($second)->not->toBe($first);
    expect(Application::findOrFail($first)->applicant['problem'])->toBe('Memerlukan biaya pengobatan');
    expect(Application::findOrFail($second)->applicant['intakeType'])->toBe('returning');
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon'])->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon'])->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon'])->assertForbidden();
});

it('requires private documents before submission and protects encrypted file downloads', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', [...bantuanInput(), 'source' => 'walk_in'])->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertUnprocessable();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'ktp', 'file' => UploadedFile::fake()->createWithContent('ktp.png', $png)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $path = DB::table('bantuan_documents')->where('id', $doc)->value('path');
    expect(Storage::disk('local')->get($path))->not->toBe($png);
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertContent($png)->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/documents/'.$doc)->assertNotFound();
});

it('creates updates and submits a complete application without an assignment region', function () {
    $input = bantuanInput();
    unset($input['region']);
    $created = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)
        ->assertCreated()->assertJsonPath('data.region', '');
    $id = $created->json('data.id');
    $updated = $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'version' => 1])
        ->assertOk()->assertJsonPath('data.region', '');
    foreach (['face', 'ktp'] as $kind) bantuanDoc($id, $kind);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => $updated->json('data.version')])
        ->assertOk()->assertJsonPath('data.status', 'review1');
});

it('creates edits and submits without collecting reporter information', function () {
    $input = bantuanInput();
    unset($input['reporter'], $input['region']);
    $created = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated();
    $id = $created->json('data.id');
    $updated = $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'version' => 1])->assertOk();
    foreach (['face', 'ktp'] as $kind) bantuanDoc($id, $kind);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => $updated->json('data.version')])
        ->assertOk()->assertJsonPath('data.status', 'review1');
});

it('does not expose removed reporter information when editing an application', function () {
    $input = bantuanInput();
    $created = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated();
    $id = $created->json('data.id');
    unset($input['reporter']);
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'version' => 1])->assertOk();
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonMissingPath('data.reporter');
});

it('allows WhatsApp submission without photos and stores multiple private supporting captions', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    foreach (['kk', 'supporting', 'supporting'] as $i => $kind) {
        $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => $kind, 'caption' => 'Catatan foto '.$i, 'file' => UploadedFile::fake()->createWithContent('foto.png', $png)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        expect(DB::table('bantuan_documents')->where('id', $doc)->value('caption'))->not->toContain('Catatan foto');
    }
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonCount(3, 'data.documents');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    $empty = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$empty.'/actions/submit', ['version' => 1])->assertOk();
});

it('changes WhatsApp and walk in sources in a draft without losing documents and rechecks requirements', function () {
    $input = bantuanInput();
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $kk = bantuanDoc($id, 'kk');
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'source' => 'walk_in', 'draft' => true, 'version' => 1])->assertOk()->assertJsonPath('data.source', 'walk_in');
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertJsonPath('data.applicant.name', $input['applicant']['name'])->assertJsonPath('data.documents.0.id', $kk);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 2])->assertUnprocessable();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'draft' => true, 'version' => 2])->assertOk()->assertJsonPath('data.source', 'online');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 3])->assertOk();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'source' => 'walk_in', 'version' => 4])->assertUnprocessable();
});

it('sends Call Center walk in applications to the approver before verifier assignment', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', [...bantuanInput(), 'source' => 'walk_in'])->assertCreated()->json('data.id');
    bantuanDoc($id, 'ktp');
    bantuanDoc($id, 'face');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/assign_survey', ['version' => 2, 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $this->verifier->id])->assertConflict();
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'survey_assignment');
});

it('removes legacy reporter storage without deleting applicants evidence or other audit details', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $doc = bantuanDoc($id, 'ktp');
    Schema::create('bantuan_reporters', function (Blueprint $table) { $table->uuid('id')->primary(); $table->text('details'); });
    Schema::table('bantuan_applications', fn (Blueprint $table) => $table->uuid('reporter_id')->nullable());
    $reporter = (string) Str::uuid();
    DB::table('bantuan_reporters')->insert(['id' => $reporter, 'details' => Crypt::encryptString('legacy reporter')]);
    DB::table('bantuan_applications')->where('id', $id)->update(['reporter_id' => $reporter]);
    DB::table('bantuan_events')->where('application_id', $id)->update(['details' => Crypt::encryptString(json_encode(['reporter' => ['name' => 'Old reporter'], 'nested' => ['reporterId' => $reporter, 'keep' => true], 'reason' => 'Keep this audit note']))]);
    $migration = require database_path('migrations/2026_10_26_000000_remove_bantuan_reporter_data.php');
    $migration->up();
    expect(Schema::hasTable('bantuan_reporters'))->toBeFalse();
    expect(Schema::hasColumn('bantuan_applications', 'reporter_id'))->toBeFalse();
    expect(Application::findOrFail($id)->applicant['name'])->toBe('Pemohon Uji');
    expect(DB::table('bantuan_documents')->where('id', $doc)->exists())->toBeTrue();
    $details = json_decode(Crypt::decryptString(DB::table('bantuan_events')->where('application_id', $id)->value('details')), true);
    expect($details)->not->toHaveKey('reporter');
    expect($details['nested'])->toBe(['keep' => true]);
    expect($details['reason'])->toBe('Keep this audit note');
});

it('saves dependent gender and validates its choices', function () {
    $input = bantuanInput();
    $input['applicant']['dependentCount'] = 1;
    $input['applicant']['dependents'] = [['name' => 'Anak Uji', 'relationship' => 'Anak', 'gender' => 'perempuan', 'age' => 12, 'status' => 'Sekolah']];
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonPath('data.applicant.dependents.0.gender', 'perempuan');
    $input['applicant']['dependents'][0]['gender'] = 'invalid';
    $this->postJson('/api/v1/bantuan/applications', $input)->assertUnprocessable()->assertJsonValidationErrors('applicant.dependents.0.gender', 'error.details');
    $input['applicant']['dependents'][0]['gender'] = '';
    $this->postJson('/api/v1/bantuan/applications', $input)->assertUnprocessable()->assertJsonValidationErrors('applicant.dependents.0.gender', 'error.details');
});

it('only requires willingness to arrange SKTM when the applicant does not have one', function () {
    $input = bantuanInput();
    unset($input['applicant']['willingSktm']);
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)
        ->assertUnprocessable()->assertJsonValidationErrors('applicant.willingSktm', 'error.details');
    $input['applicant']['hasSktm'] = true;
    $id = $this->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    expect(Application::findOrFail($id)->applicant)->not->toHaveKey('willingSktm');
    $input['applicant']['hasSktm'] = false;
    $input['applicant']['willingSktm'] = false;
    $this->postJson('/api/v1/bantuan/applications', $input)->assertCreated();
});

it('completes the normal workflow only after the approved funding and mandatory evidence', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    foreach (['face', 'ktp'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $version = 1;
    $action = function ($user, $key, array $data = []) use ($id, &$version) {
        $result = $this->actingAs($user, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$key, [...$data, 'version' => $version])->assertOk();
        $version = $result->json('data.version');

        return $result;
    };
    $action($this->cc, 'submit')->assertJsonPath('data.status', 'review1');
    $action($this->approver, 'review1_approve');
    $action($this->cc, 'assign_survey', ['surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $this->verifier->id]);
    $survey = ['date' => now()->toDateString(), 'sunnahKnowledge' => 'Sudah mulai', 'hasSktm' => false, 'sktmExplanation' => 'Sedang mengurus', 'background' => 'Latar belakang',
        'currentCondition' => 'Kondisi uji', 'needs' => 'Biaya pengobatan', 'efforts' => 'Bekerja', 'homeObservation' => 'Rumah sederhana',
        'stayDuration' => 5, 'stayUnit' => 'tahun', 'socialRecord' => 'Baik', 'recommendation' => 'layak'];
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit', ['version' => $version, 'survey' => $survey])->assertUnprocessable();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $action($this->verifier, 'survey_submit', ['survey' => $survey]);
    $action(bantuanUser('call_center'), 'survey_review_submit')->assertJsonPath('data.status', 'survey_submitted');
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve', ['version' => $version, 'amount' => 2500000])->assertForbidden();
    $action($this->approver, 'approve', ['amount' => 2500000]);
    $action($this->cc, 'assign_distributor', ['distributionType' => 'verifier', 'distributorId' => $this->verifier->id]);
    $action($this->fund, 'fund_submit', ['reference' => 'EXT-123']);
    $action($this->fund, 'fund_approve')->assertJsonPath('data.status', 'fund_approved');
    $this->actingAs($this->fund, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertJsonPath('data.applicant.nik', '327105xxxxxxxxxx')->assertJsonPath('data.survey', null);
    bantuanDoc($id, 'transfer');
    $action($this->treasurer, 'disburse', ['transferDate' => now()->toDateString(), 'transferAmount' => 2500000, 'account' => 'Bank uji 123']);
    $handover = ['method' => 'tunai', 'date' => now()->toDateString(), 'amount' => 2500000];
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/handover', ['version' => $version, 'handover' => $handover])->assertUnprocessable();
    foreach (['handover', 'certificate'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $action($this->verifier, 'handover', ['handover' => $handover])->assertJsonPath('data.status', 'completed');
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve', ['version' => $version, 'amount' => 1])->assertConflict();
    expect(DB::table('bantuan_events')->where('application_id', $id)->count())->toBeGreaterThan(10);
    expect(DB::table('bantuan_notifications')->where('user_id', $this->fund->id)->count())->toBeGreaterThan(0);
});

it('gates bypass permission and uses first-decision-wins optimistic locking', function () {
    $data = [...bantuanInput(), 'source' => 'bypass', 'bypassReason' => 'Arahan pimpinan'];
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications', $data)->assertUnprocessable();
    DB::table('bantuan_staff')->insert(['user_id' => $this->verifier->id, 'can_bypass' => true]);
    $id = $this->postJson('/api/v1/bantuan/applications', $data)->assertCreated()->json('data.id');
    foreach (['face', 'ktp'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'bypass_review');
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve', ['version' => 2, 'amount' => 1500000])->assertOk();
    $chair = bantuanUser('chair');
    $this->actingAs($chair, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve', ['version' => 2, 'amount' => 5000000])->assertConflict();
    expect(Application::find($id)->amount)->toBe(1500000);
});

it('rolls back a mass action if any item is stale and never permits self approval', function () {
    $ids = [];
    for ($i = 0; $i < 2; $i++) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
        Application::find($id)->forceFill(['status' => 'bypass_review'])->save();
        $ids[] = $id;
    }
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/batch', ['action' => 'approve', 'items' => [
        ['id' => $ids[0], 'version' => 1, 'amount' => 1000000], ['id' => $ids[1], 'version' => 99, 'amount' => 1000000]]])->assertConflict();
    foreach ($ids as $id) {
        expect(Application::find($id)->status)->toBe('bypass_review');
    }
    DB::table('bantuan_applications')->where('id', $ids[0])->update(['created_by' => $this->approver->id]);
    $this->postJson('/api/v1/bantuan/applications/'.$ids[0].'/actions/approve', ['version' => 1, 'amount' => 1000000])->assertForbidden();
});

it('saves a partial intake draft but never submits incomplete personal data', function () {
    $input = ['draft' => true, 'source' => 'online', 'program' => 'Kesehatan', 'region' => '',
        'applicant' => ['name' => 'Draft uji', 'nik' => '3271051234567890'], 'reporter' => []];
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    foreach (['face', 'ktp'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertUnprocessable();
    expect(Application::find($id)->status)->toBe('draft');
});

it('keeps an existing bypass valid after permission is revoked and prevents changing its source', function () {
    DB::table('bantuan_staff')->insert(['user_id' => $this->verifier->id, 'can_bypass' => true]);
    $input = [...bantuanInput(), 'source' => 'bypass', 'bypassReason' => 'Arahan pimpinan'];
    $id = $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    DB::table('bantuan_staff')->where('user_id', $this->verifier->id)->update(['can_bypass' => false]);
    foreach (['face', 'ktp'] as $kind) {
        bantuanDoc($id, $kind);
    }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    $this->actingAs($this->cc, 'sanctum')->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'source' => 'online', 'version' => 2])->assertUnprocessable();
});

it('records disbursement without an optional receipt but still validates the amount', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'fund_approved', 'amount' => 1000000])->save();
    $data = ['version' => 1, 'transferDate' => now()->toDateString(), 'transferAmount' => 500000, 'account' => 'Rekening uji'];
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/disburse', $data)->assertUnprocessable();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/disburse', [...$data, 'transferAmount' => 1000000])->assertOk()->assertJsonPath('data.status', 'disbursed');
    expect(DB::table('bantuan_documents')->where('application_id', $id)->where('kind', 'transfer')->count())->toBe(0);
});

it('keeps reasons mandatory and never consumes an already used optional transfer receipt again', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
    $row = Application::find($id);
    $row->forceFill(['status' => 'screening'])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_reject', ['version' => 1])->assertUnprocessable();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/screen_reject', ['version' => 1, 'reason' => 'Tidak memenuhi kriteria'])->assertOk();
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertJsonPath('data.events.1.reason', 'Tidak memenuhi kriteria');
    $row->refresh()->forceFill(['status' => 'fund_approved', 'amount' => 1000000])->save();
    $doc = bantuanDoc($id, 'transfer');
    $usedAt = now()->subDay()->format('Y-m-d H:i:s');
    DB::table('bantuan_documents')->where('id', $doc)->update(['used_at' => $usedAt]);
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/disburse',
        ['version' => 2, 'transferDate' => now()->toDateString(), 'transferAmount' => 1000000, 'account' => 'Rekening uji'])->assertOk();
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('used_at'))->toBe($usedAt);
});

it('sends deadline reminders at most once per recipient per day', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
    Application::find($id)->forceFill(['status' => 'disbursed', 'distributor_id' => $this->verifier->id, 'disbursed_at' => now()->subDays(10)])->save();
    $service = app(Reminders::class);
    $service->send();
    $count = DB::table('bantuan_notifications')->count();
    $service->send();
    expect(DB::table('bantuan_notifications')->count())->toBe($count)->and($count)->toBeGreaterThan(0);
});

it('warns only after the configurable survey deadline and ignores unrelated draft edits', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    DB::table('bantuan_events')->where('application_id', $id)->where('action', 'create')
        ->update(['action' => 'assign_survey', 'created_at' => now()->subDays(4)]);
    $this->actingAs(bantuanUser('admin'), 'sanctum');
    $notices = fn () => DB::table('bantuan_notifications')->where('application_id', $id)->where('message', 'like', '%Survei belum selesai%');
    app(Reminders::class)->send();
    expect($notices()->count())->toBe(0);
    DB::table('bantuan_events')->where('application_id', $id)->where('action', 'assign_survey')->update(['created_at' => now()->subDays(6)]);
    app(Reminders::class)->send();
    expect($notices()->pluck('user_id')->sort()->values()->all())->toBe(collect([$this->cc->id, $this->verifier->id])->sort()->values()->all());
    app(Reminders::class)->send();
    expect($notices()->count())->toBe(2);
    $settings = json_decode(DB::table('bantuan_settings')->where('key', 'general')->value('value'), true);
    $settings['surveyReminderDays'] = 10;
    DB::table('bantuan_settings')->where('key', 'general')->update(['value' => json_encode($settings)]);
    $notices()->delete();
    app(Reminders::class)->send();
    expect($notices()->count())->toBe(0);
});

it('allows module admins and superadmins to edit and remove bantuan accounts', function (bool $superadmin) {
    $admin = bantuanUser('admin');
    if ($superadmin) $admin->forceFill(['is_superadmin' => true])->save();
    $target = bantuanUser('call_center');
    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/bantuan/staff/'.$target->id, [
        'name' => 'Petugas diperbarui', 'email' => 'updated-'.Str::uuid().'@example.test',
        'password' => 'password-baru-123', 'role' => 'verifier', 'canBypass' => true, 'active' => true,
    ])->assertOk();
    $target->refresh();
    expect($target->name)->toBe('Petugas diperbarui')->and(Hash::check('password-baru-123', $target->password_hash))->toBeTrue();
    $this->deleteJson('/api/v1/bantuan/staff/'.$target->id)->assertOk()->assertJsonPath('sharedAccount', false);
    expect($target->refresh()->is_active)->toBeFalse();
    expect(DB::table('module_access')->where('user_id', $target->id)->exists())->toBeFalse();
    $this->deleteJson('/api/v1/bantuan/staff/'.$admin->id)->assertForbidden();
})->with([false, true]);

it('protects shared identities and other module access when deleting from bantuan', function () {
    $admin = bantuanUser('admin');
    $target = bantuanUser('call_center');
    $other = (string) Str::uuid();
    DB::table('modules')->insert(['id' => $other, 'slug' => 'account-test', 'name' => 'Other', 'is_active' => true]);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $target->id, 'module_id' => $other, 'role' => 'admin']);
    $data = ['role' => 'call_center', 'canBypass' => false, 'active' => true, 'name' => 'Changed identity'];
    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/bantuan/staff/'.$target->id, $data)->assertForbidden();
    $admin->forceFill(['is_superadmin' => true])->save();
    $this->actingAs($admin->fresh(), 'sanctum')->putJson('/api/v1/bantuan/staff/'.$target->id, $data)->assertOk();
    $this->deleteJson('/api/v1/bantuan/staff/'.$target->id)->assertOk()->assertJsonPath('sharedAccount', true);
    expect($target->refresh()->is_active)->toBeTrue()->and($target->name)->toBe('Changed identity');
    expect(DB::table('module_access')->where('user_id', $target->id)->where('module_id', $other)->exists())->toBeTrue();
});

it('denies operational roles and protects active assignments and superadmin accounts', function () {
    $this->actingAs($this->cc, 'sanctum')->deleteJson('/api/v1/bantuan/staff/'.$this->verifier->id)->assertForbidden();
    $id = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $admin = bantuanUser('admin');
    $this->actingAs($admin, 'sanctum')->deleteJson('/api/v1/bantuan/staff/'.$this->verifier->id)->assertConflict();
    $protected = bantuanUser('admin'); $protected->forceFill(['is_superadmin' => true])->save();
    $this->deleteJson('/api/v1/bantuan/staff/'.$protected->id)->assertForbidden();
    $this->getJson('/api/v1/bantuan/staff')->assertOk();
});

it('supports simultaneous fund requester and verifier roles with immediate revocation', function () {
    $admin = bantuanUser('admin');
    $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', [
        'name' => 'Petugas dua peran', 'email' => 'multi@example.test', 'password' => 'password-aman-123',
        'roles' => ['fund_requester', 'verifier'], 'canBypass' => true,
    ])->assertCreated()->json('data.id');
    $target = User::findOrFail($id);
    expect(app(\App\Modules\Bantuan\Services\Access::class)->assigned($id, 'verifier'))->toBeTrue();
    $rowId = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($rowId)->forceFill(['status' => 'survey_assignment'])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$rowId.'/actions/assign_survey', ['version' => 1, 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $id])->assertOk();
    $this->actingAs($target, 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.role', 'fund_requester')->assertJsonPath('data.roles', ['fund_requester', 'verifier']);
    $this->getJson('/api/v1/bantuan/applications/'.$rowId)->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$rowId.'/actions/survey_save', ['version' => 2, 'survey' => ['background' => 'Draft hasil survei.']])->assertOk();
    $this->putJson('/api/v1/bantuan/active-role', ['role' => 'verifier'])->assertOk();
    $this->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.role', 'fund_requester');
    $this->getJson('/api/v1/bantuan/applications/'.$rowId)->assertOk();
    Application::findOrFail($rowId)->forceFill(['status' => 'fund_ready', 'amount' => 1000000])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$rowId.'/actions/fund_submit', ['version' => 3])->assertOk();
    expect(DB::table('bantuan_events')->where('application_id', $rowId)->where('action', 'fund_submit')->value('actor_role'))->toBe('fund_requester');
    $this->putJson('/api/v1/bantuan/active-role', ['role' => 'admin'])->assertForbidden();
    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/bantuan/staff/'.$id, ['roles' => ['fund_requester'], 'active' => true, 'canBypass' => false])->assertOk();
    $this->actingAs($target, 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.role', 'fund_requester');
    $this->getJson('/api/v1/bantuan/applications/'.$rowId)->assertOk()->assertJsonPath('data.survey', null)->assertJsonPath('data.applicant.nik', '327105xxxxxxxxxx');
    $this->postJson('/api/v1/bantuan/applications/'.$rowId.'/actions/survey_save', ['version' => 4, 'survey' => []])->assertForbidden();
    Application::findOrFail($rowId)->forceFill(['amount' => null])->save();
    // Fund requesters can monitor ongoing cases, but never read private survey data.
    $this->getJson('/api/v1/bantuan/applications/'.$rowId)->assertOk()->assertJsonPath('data.survey', null)->assertJsonPath('data.applicant.nik', '327105xxxxxxxxxx');
    $this->putJson('/api/v1/bantuan/active-role', ['role' => 'verifier'])->assertForbidden();
    expect(app(\App\Modules\Bantuan\Services\Access::class)->assigned($id, 'verifier'))->toBeFalse();
});

it('ignores legacy active roles for every login token and obsolete grants after a Core change', function () {
    $user = bantuanUser('fund_requester');
    DB::table('bantuan_staff')->insert(['user_id' => $user->id, 'roles' => json_encode(['fund_requester', 'verifier']), 'can_bypass' => false]);
    $one = $user->createToken('one')->accessToken;
    $two = $user->createToken('two')->accessToken;
    DB::table('bantuan_active_roles')->insert(['session_key' => 'token:'.$one->id, 'user_id' => $user->id, 'role' => 'verifier']);
    $access = app(\App\Modules\Bantuan\Services\Access::class);
    foreach ([$one, $two] as $token) {
        $request = Illuminate\Http\Request::create('/');
        $request->setUserResolver(fn () => $user->fresh()->withAccessToken($token));
        $request->attributes->set('module_role', 'fund_requester');
        $request->attributes->set('bantuan_active_role', 'admin');
        expect($access->role($request))->toBe('fund_requester');
        expect($access->allow($request, ['verifier']))->toBe('verifier');
        expect($access->sensitive($request))->toBeTrue();
    }
    expect(\App\Modules\Bantuan\Services\Access::expandRoles('call_center', json_encode(['fund_requester', 'verifier'])))->toBe(['call_center']);
});

it('keeps secondary approver unique and prevents approving an application assigned to oneself', function () {
    DB::table('module_access')->where('user_id', $this->approver->id)->delete();
    $admin = bantuanUser('admin');
    $payload = ['name' => 'Dua peran', 'email' => 'two-roles@example.test', 'password' => 'password-aman-123', 'roles' => ['verifier', 'approver'], 'canBypass' => false];
    $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', $payload)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/staff', [...$payload, 'email' => 'second@example.test'])->assertUnprocessable();
    $rowId = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($rowId)->forceFill(['status' => 'survey_submitted', 'verifier_id' => $id])->save();
    $this->actingAs(User::findOrFail($id), 'sanctum')->putJson('/api/v1/bantuan/active-role', ['role' => 'approver'])->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$rowId.'/actions/approve', ['version' => 1, 'amount' => 1000000])->assertForbidden();
});

it('opens the Dashboard after operational login while keeping volunteer santunan scoped', function () {
    $session = new \App\Modules\Bantuan\Services\BantuanSession;
    foreach (['call_center', 'verifier', 'fund_requester', 'treasurer', 'approver', 'chair'] as $role) {
        expect($session->redirect(['moduleRoles' => ['bantuan' => $role]], null))->toBe('/admin/bantuan');
        expect($session->preferredPanel([(object) ['slug' => 'bantuan', 'role' => $role]]))->toBe('/admin/bantuan');
    }
    expect($session->redirect(['moduleRoles' => ['bantuan' => 'volunteer']], null))->toBe('/admin/bantuan/santunan');
});

it('counts only assigned work in verifier task badges while preserving scoped totals', function () {
    $first = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $second = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($first)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    Application::findOrFail($second)->forceFill(['status' => 'survey_assigned', 'created_by' => $this->verifier->id])->save();
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()
        ->assertJsonPath('data.total', 2)->assertJsonPath('data.byStatus.survey_assigned', 2)
        ->assertJsonPath('data.taskCounts.survey.survey_assigned', 1);
});

it('limits account administration to this module and enforces a single approver', function () {
    $admin = bantuanUser('admin');
    $payload = ['name' => 'Verifikator baru', 'email' => 'baru@example.test', 'password' => 'password-aman-123',
        'role' => 'verifier', 'region' => 'Bandung', 'canBypass' => true, 'isSuperadmin' => true];
    $newId = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', $payload)->assertCreated()->json('data.id');
    expect(User::find($newId)->is_superadmin)->toBeFalse();
    expect(DB::table('module_access')->where('user_id', $newId)->count())->toBe(1);
    $this->postJson('/api/v1/bantuan/staff', [...$payload, 'email' => 'approver-baru@example.test', 'role' => 'approver', 'canBypass' => false])->assertUnprocessable();
    $this->postJson('/api/v1/bantuan/staff', [...$payload, 'email' => 'treasurer-baru@example.test', 'role' => 'treasurer'])->assertUnprocessable();
    $moduleId = (string) Str::uuid();
    DB::table('modules')->insert(['id' => $moduleId, 'slug' => 'test-other', 'name' => 'Other', 'is_active' => true]);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $newId, 'module_id' => $moduleId, 'role' => 'admin']);
    $this->putJson('/api/v1/bantuan/staff/'.$newId, ['role' => 'verifier', 'canBypass' => false, 'active' => false])->assertOk();
    expect(DB::table('module_access')->where('user_id', $newId)->where('module_id', $moduleId)->exists())->toBeTrue()
        ->and(User::find($newId)->is_active)->toBeTrue();
});

it('validates grouped transfers and atomically records every recipient for the same verifier', function () {
    $items = [];
    foreach ([1000000, 2000000] as $amount) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
        Application::find($id)->forceFill(['amount' => $amount, 'status' => 'fund_approved', 'distribution_type' => 'verifier', 'distributor_id' => $this->verifier->id])->save();
        bantuanDoc($id, 'transfer');
        $items[] = ['id' => $id, 'version' => 1, 'transferAmount' => $amount];
    }
    $payload = ['action' => 'disburse', 'items' => $items, 'totalAmount' => 100, 'transferDate' => now()->toDateString(), 'account' => 'Bank uji'];
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/batch', $payload)->assertUnprocessable();
    foreach ($items as $item) expect(Application::find($item['id'])->status)->toBe('fund_approved');
    $this->postJson('/api/v1/bantuan/batch', [...$payload, 'totalAmount' => 3000000])->assertOk()->assertJsonCount(2, 'data');
    foreach ($items as $item) expect(Application::find($item['id'])->status)->toBe('disbursed');
});

it('permits draft surveys without photos but does not submit incomplete surveys', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->json('data.id');
    Application::find($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_save',
        ['version' => 1, 'survey' => ['background' => 'Catatan kunjungan sementara']])->assertOk()->assertJsonPath('data.status', 'survey_assigned');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit', ['version' => 2, 'survey' => []])->assertUnprocessable();
});

it('records routine and non-routine santunan from transfer through volunteer report', function (string $frequency, bool $receipt) {
    $volunteer = bantuanUser('volunteer');
    $otherVolunteer = bantuanUser('volunteer');
    $payload = ['frequency' => $frequency, 'category' => $frequency === 'routine' ? 'widow' : 'orphan', 'period' => now()->format('Y-m'),
        'recipientName' => 'Penerima Santunan', 'volunteerId' => $volunteer->id, 'amount' => 300000];

    $id = $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', $payload)
        ->assertCreated()->assertJsonPath('data.transferStatus', 'pending')->json('data.id');
    $this->actingAs($volunteer, 'sanctum')->getJson('/api/v1/bantuan/santunan')->assertJsonCount(1, 'data');
    $this->actingAs($otherVolunteer, 'sanctum')->getJson('/api/v1/bantuan/santunan')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/bantuan/applications')->assertJsonCount(0, 'data');
    $this->actingAs($volunteer, 'sanctum')->postJson('/api/v1/bantuan/santunan/'.$id.'/complete', [
        'version' => 1, 'distributionDate' => now()->toDateString(), 'location' => 'Bandung',
        'recipient' => 'Penerima Santunan', 'description' => 'Santunan telah diserahkan.',
    ])->assertStatus(409);

    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan/'.$id.'/transferred', [
        'version' => 1, 'transferredAt' => now()->toDateString(),
    ])->assertOk()->assertJsonPath('data.transferStatus', 'transferred');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $this->actingAs($volunteer, 'sanctum')->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
        'kind' => 'aid_paper', 'file' => UploadedFile::fake()->createWithContent('kertas.png', $png),
    ], ['Accept' => 'application/json'])->assertCreated();
    if ($receipt) {
        $receiptId = $this->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
            'kind' => 'transfer_receipt', 'file' => UploadedFile::fake()->createWithContent('transfer.png', $png),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->get('/api/v1/bantuan/santunan-documents/'.$receiptId)->assertOk()->assertContent($png);
        $this->actingAs($otherVolunteer, 'sanctum')->get('/api/v1/bantuan/santunan-documents/'.$receiptId)->assertNotFound();
        $this->actingAs($volunteer, 'sanctum')->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
            'kind' => 'transfer_receipt', 'file' => UploadedFile::fake()->createWithContent('duplikat.png', $png),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }
    $this->postJson('/api/v1/bantuan/santunan/'.$id.'/complete', [
        'version' => 2, 'distributionDate' => now()->toDateString(), 'location' => 'Bandung',
        'recipient' => 'Penerima Santunan', 'description' => 'Santunan telah diserahkan.',
    ])->assertUnprocessable();
    $photoId = $this->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
        'kind' => 'recipient_photo', 'file' => UploadedFile::fake()->createWithContent('bersama.png', $png),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/santunan/'.$id.'/complete', [
        'version' => 2, 'distributionDate' => now()->toDateString(), 'location' => 'Bandung',
        'recipient' => 'Penerima Santunan', 'description' => 'Santunan telah diserahkan.',
    ])->assertOk()->assertJsonPath('data.distributionStatus', 'completed');
    $this->get('/api/v1/bantuan/santunan-documents/'.$photoId)->assertOk()->assertContent($png);

    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', [
        ...$payload, 'frequency' => 'non_routine', 'category' => 'widow', 'recipientName' => 'Penerima Lain',
    ])->assertUnprocessable();
})->with([['routine', false], ['routine', true], ['non_routine', false], ['non_routine', true]]);

it('combines detailed application filters and exports exactly the filtered report', function () {
    $target = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $other = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::find($target)->forceFill(['status' => 'completed', 'amount' => 3500000, 'verifier_id' => $this->verifier->id,
        'distributor_id' => $this->verifier->id, 'distribution_type' => 'verifier', 'created_at' => '2026-10-02 08:00:00',
        'disbursed_at' => '2026-10-08 08:00:00', 'completed_at' => '2026-10-09 08:00:00', 'handover' => ['amount' => 3400000]])->save();
    Application::find($other)->forceFill(['status' => 'completed', 'amount' => 1000000, 'program' => 'Pendidikan', 'region' => 'Jakarta'])->save();
    $filters = ['program' => 'Kesehatan', 'status' => 'completed', 'source' => 'online', 'region' => 'Bandung',
        'dateField' => 'completed', 'from' => '2026-10-01', 'to' => '2026-10-31', 'surveyAddress' => 'Jalan Lokasi Survei 10, Bogor', 'verifierId' => $this->verifier->id,
        'distributorId' => $this->verifier->id, 'createdBy' => $this->cc->id, 'amountState' => 'set', 'distributionType' => 'verifier',
        'amountMin' => '3000000', 'amountMax' => '4000000', 'perPage' => '12', 'sort' => 'amount_high', 'summary' => '1'];
    $this->actingAs($this->approver, 'sanctum')->getJson('/api/v1/bantuan/applications?'.http_build_query($filters))
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('per_page', 12)->assertJsonPath('data.0.id', $target)
        ->assertJsonPath('summary.total', 1)->assertJsonPath('summary.completedAmount', 3400000)->assertJsonPath('summary.disbursedAmount', 3500000);
    $csv = $this->get('/api/v1/bantuan/export?'.http_build_query($filters))->assertOk()->streamedContent();
    expect($csv)->toContain(Application::find($target)->number)->not->toContain(Application::find($other)->number);
    $this->getJson('/api/v1/bantuan/dashboard?'.http_build_query(['program' => 'Kesehatan', 'from' => '2026-10-01', 'to' => '2026-10-31']))
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.byStatus.completed', 1);
});

it('paginates and sorts the complete filtered result and supports unassigned or missing amounts', function () {
    $first = null;
    for ($i = 1; $i <= 14; $i++) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::find($id)->forceFill(['amount' => $i * 100000, 'created_at' => now()->subDays(15 - $i)])->save();
        if ($i === 1) $first = $id;
    }
    $page1 = $this->getJson('/api/v1/bantuan/applications?perPage=12&sort=amount_low&verifierId=unassigned')->assertOk()
        ->assertJsonPath('total', 14)->assertJsonPath('last_page', 2)->assertJsonCount(12, 'data')->assertJsonPath('data.0.id', $first)->json('data');
    $page2 = $this->getJson('/api/v1/bantuan/applications?perPage=12&page=2&sort=amount_low&verifierId=unassigned')->assertOk()->assertJsonCount(2, 'data')->json('data');
    expect(array_intersect(array_column($page1, 'id'), array_column($page2, 'id')))->toBe([]);
    Application::find($first)->forceFill(['amount' => null])->save();
    $this->getJson('/api/v1/bantuan/applications?amountState=unset')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $first);
    $this->getJson('/api/v1/bantuan/applications?dateField=completed&from=2026-01-01')->assertOk()->assertJsonPath('total', 0);
});

it('validates detailed filters and never widens verifier scope through status search or staff filters', function () {
    $other = bantuanUser('verifier');
    $own = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $hidden = $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::find($own)->forceFill(['status' => 'disbursed', 'amount' => 500000, 'distributor_id' => $this->verifier->id, 'disbursed_at' => now()->subDays(30)])->save();
    Application::find($hidden)->forceFill(['status' => 'disbursed', 'amount' => 900000, 'distributor_id' => $other->id, 'region' => 'Wilayah Privat', 'disbursed_at' => now()->subDays(30)])->save();
    $response = $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/applications?task=distribution&distributorId=me&overdue=1&summary=1')->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $own)->assertJsonPath('summary.total', 1);
    expect($response->json('filterOptions.regions'))->not->toContain('Wilayah Privat');
    $this->getJson('/api/v1/bantuan/applications?distributorId='.$other->id)->assertOk()->assertJsonPath('total', 0);
    $this->getJson('/api/v1/bantuan/applications?states=disbursed&status=draft')->assertOk()->assertJsonPath('total', 0);
    foreach (['from=2026-10-28&to=2026-10-01', 'amountMin=200&amountMax=100', 'amountMin=-1', 'perPage=10000', 'sort=amount%20DESC%3B--', 'dateField=unknown'] as $filter) {
        $this->getJson('/api/v1/bantuan/applications?'.$filter)->assertUnprocessable();
    }
});

it('unions application visibility without widening subsequent filters', function (array $roles, array $visible, bool $sensitive) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $ids = [];
    foreach (['own', 'survey', 'distribution', 'finance', 'hidden'] as $name) {
        $ids[$name] = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    }
    Application::findOrFail($ids['own'])->forceFill(['created_by' => $user->id])->save();
    Application::findOrFail($ids['survey'])->forceFill(['verifier_id' => $user->id])->save();
    Application::findOrFail($ids['distribution'])->forceFill(['distributor_id' => $user->id])->save();
    Application::findOrFail($ids['finance'])->forceFill(['amount' => 500000])->save();
    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/bantuan/applications?summary=1')->assertOk()
        ->assertJsonPath('total', count($visible))->assertJsonPath('summary.total', count($visible));
    expect($response->json('data.*.id'))->toEqualCanonicalizing(array_map(fn ($name) => $ids[$name], $visible));
    $this->getJson('/api/v1/bantuan/dashboard')->assertJsonPath('data.total', count($visible));
    $this->getJson('/api/v1/bantuan/applications?status=completed&search=Pemohon')->assertJsonPath('total', 0);
    foreach ($ids as $name => $id) {
        $detail = $this->getJson('/api/v1/bantuan/applications/'.$id);
        if (! in_array($name, $visible, true)) { $detail->assertNotFound(); continue; }
        $private = (bool) array_intersect($roles, ['admin', 'call_center', 'approver', 'chair']) || ($sensitive && ($name === 'own' || in_array($name, ['survey', 'distribution'], true) && in_array('verifier', $roles, true)));
        $detail->assertOk()->assertJsonPath('data.applicant.nik', $private ? '3271051234567890' : '327105xxxxxxxxxx');
        $detail->assertJsonPath('data.duplicateCount', count($visible) - 1)->assertJsonCount(count($visible) - 1, 'data.duplicateApplications');
    }
})->with([
    'requester only' => [['requester'], ['own', 'survey', 'distribution'], true],
    'verifier only' => [['verifier'], ['own', 'survey', 'distribution'], true],
    'three restricted roles' => [['requester', 'verifier', 'volunteer'], ['own', 'survey', 'distribution'], true],
    'four roles including treasurer' => [['requester', 'verifier', 'volunteer', 'treasurer'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
    'fund requester only' => [['fund_requester'], ['own', 'survey', 'distribution', 'finance', 'hidden'], false],
    'treasurer only' => [['treasurer'], ['own', 'survey', 'distribution', 'finance', 'hidden'], false],
    'requester plus finance' => [['requester', 'fund_requester'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
    'finance plus verifier' => [['fund_requester', 'verifier'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
    'verifier plus finance' => [['verifier', 'fund_requester'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
    'volunteer only' => [['volunteer'], ['own', 'survey', 'distribution'], false],
    'volunteer plus verifier' => [['volunteer', 'verifier'], ['own', 'survey', 'distribution'], true],
    'volunteer plus finance stays masked' => [['volunteer', 'treasurer'], ['own', 'survey', 'distribution', 'finance', 'hidden'], false],
    'secondary call center' => [['requester', 'call_center'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
    'secondary chair' => [['volunteer', 'chair'], ['own', 'survey', 'distribution', 'finance', 'hidden'], true],
]);

it('selects intake actors by source and keeps their provenance immutable', function (array $roles, string $source, string $actor, string $stage) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles, true);
    $input = [...bantuanInput(), 'source' => $source, 'bypassReason' => 'Penanganan segera dibutuhkan.', 'intakeRole' => 'admin', 'role' => 'admin'];
    $id = $this->actingAs($user, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()
        ->assertJsonPath('data.intakeRole', $actor)->json('data.id');
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'create')->value('actor_role'))->toBe($actor);
    $this->putJson('/api/v1/bantuan/active-role', ['role' => $roles[0]])->assertOk();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input, 'version' => 1])->assertOk()->assertJsonPath('data.intakeRole', $actor);
    if ($source !== 'online') { bantuanDoc($id, 'face'); bantuanDoc($id, 'ktp'); }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 2])->assertOk()
        ->assertJsonPath('data.status', $stage)->assertJsonPath('data.intakeRole', $actor);
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'submit')->value('actor_role'))->toBe($actor);
})->with([
    'verifier requester normal' => [['verifier', 'requester'], 'online', 'requester', 'review1'],
    'requester verifier normal' => [['requester', 'verifier'], 'online', 'requester', 'review1'],
    'requester verifier bypass' => [['requester', 'verifier'], 'bypass', 'verifier', 'bypass_review'],
    'verifier requester bypass' => [['verifier', 'requester'], 'bypass', 'verifier', 'bypass_review'],
    'call center wins normal' => [['requester', 'call_center'], 'online', 'call_center', 'review1'],
    'call center wins walk in' => [['verifier', 'requester', 'call_center'], 'walk_in', 'call_center', 'review1'],
    'call center wins bypass' => [['requester', 'verifier', 'call_center'], 'bypass', 'call_center', 'bypass_review'],
]);

it('selects the request data actor for its review stage', function (array $roles) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    foreach (['screening' => 'call_center', 'review1' => 'approver'] as $status => $actor) {
        Application::findOrFail($id)->forceFill(['status' => $status])->save();
        $version = Application::findOrFail($id)->version;
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/request_data', [
            'version' => $version, 'reason' => 'Lengkapi data pada tahap ini.', 'role' => 'admin',
        ])->assertOk()->assertJsonPath('data.status', 'needs_data');
        expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'request_data')->where('from_status', $status)->value('actor_role'))->toBe($actor);
    }
})->with([
    [['approver', 'call_center']],
    [['call_center', 'approver']],
]);

it('selects the delivery actor for its distribution context and keeps assignment checks', function (array $roles, string $type, string $action) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'disbursed', 'distribution_type' => $type, 'distributor_id' => $this->verifier->id, 'amount' => 500000])->save();
    $input = ['version' => 1, 'reason' => 'Penerima tidak dapat ditemui.',
        'handover' => ['method' => 'tunai', 'date' => now()->toDateString(), 'amount' => 500000]];
    bantuanDoc($id, 'handover'); bantuanDoc($id, 'certificate');
    $this->actingAs($user, 'sanctum');
    if ($type === 'verifier') {
        $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, $input)->assertForbidden();
        Application::findOrFail($id)->forceFill(['distributor_id' => $user->id])->save();
    }
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, $input)->assertOk()
        ->assertJsonPath('data.status', $action === 'handover' ? 'completed' : 'delivery_failed');
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', $action)->value('actor_role'))->toBe($type === 'direct' ? 'treasurer' : 'verifier');
})->with([
    [['verifier', 'treasurer'], 'direct', 'handover'],
    [['treasurer', 'verifier'], 'direct', 'handover'],
    [['verifier', 'treasurer'], 'verifier', 'handover'],
    [['treasurer', 'verifier'], 'verifier', 'handover'],
    [['verifier', 'treasurer'], 'direct', 'delivery_fail'],
    [['treasurer', 'verifier'], 'verifier', 'delivery_fail'],
]);

it('uses every document permission while preserving ownership assignment and evidence locks', function (array $roles) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $upload = fn (string $kind) => $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('foto.png', $png),
    ], ['Accept' => 'application/json']);
    $this->actingAs($user, 'sanctum');
    Application::findOrFail($id)->forceFill(['amount' => 500000, 'status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $upload('survey_front')->assertForbidden();
    Application::findOrFail($id)->forceFill(['verifier_id' => $user->id])->save();
    $doc = $upload('survey_front')->assertCreated()->json('data.id');
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertContent($png);
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'remove_document')->value('actor_role'))->toBe('verifier');
    Application::findOrFail($id)->forceFill(['status' => 'fund_approved'])->save();
    $doc = $upload('transfer')->assertCreated()->json('data.id');
    DB::table('bantuan_documents')->where('id', $doc)->update(['uploaded_by' => $this->treasurer->id]);
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertForbidden();
    DB::table('bantuan_documents')->where('id', $doc)->update(['uploaded_by' => $user->id]);
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    Application::findOrFail($id)->forceFill(['status' => 'disbursed', 'distribution_type' => 'direct'])->save();
    $doc = $upload('handover')->assertCreated()->json('data.id');
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    $doc = $upload('certificate')->assertCreated()->json('data.id');
    DB::table('bantuan_documents')->where('id', $doc)->update(['used_at' => now()]);
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertConflict();
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'upload_document')->where('actor_role', 'treasurer')->count())->toBe(3);
})->with([
    [['verifier', 'treasurer']],
    [['treasurer', 'verifier']],
]);

it('matches task lists and badges to the union of verifier call center admin and treasurer grants', function (array $roles, int $surveyCount, int $distributionCount) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    foreach (['assigned', 'own', 'other'] as $name) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'amount' => 500000,
            'created_by' => $name === 'own' ? $user->id : $this->cc->id,
            'verifier_id' => $name === 'assigned' ? $user->id : $this->verifier->id,
            'distributor_id' => $name === 'assigned' ? $user->id : $this->verifier->id])->save();
    }
    $this->actingAs($user, 'sanctum');
    foreach (['survey' => $surveyCount, 'distribution' => $distributionCount] as $task => $count) {
        $this->getJson('/api/v1/bantuan/applications?task='.$task.'&summary=1')->assertOk()->assertJsonPath('total', $count)->assertJsonPath('summary.total', $count);
        $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.'.$task.'.survey_assigned', $count);
    }
})->with([
    'secondary verifier restricts both' => [['fund_requester', 'verifier'], 1, 1],
    'treasurer retains assigned distribution' => [['verifier', 'treasurer'], 1, 1],
    'secondary verifier retains assigned distribution' => [['treasurer', 'verifier'], 1, 1],
    'secondary call center retains own field tasks' => [['verifier', 'call_center'], 1, 1],
    'admin frees both' => [['admin', 'verifier'], 3, 3],
]);

it('unions santunan visibility and actions while retaining volunteer assignments', function (array $roles, int $count) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $volunteer = bantuanUser('volunteer');
    $input = ['frequency' => 'routine', 'category' => 'widow', 'period' => now()->format('Y-m'), 'recipientName' => 'Penerima', 'amount' => 300000];
    $ids = [];
    foreach ([$user->id, $volunteer->id] as $volunteerId) {
        $ids[] = $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', [...$input, 'volunteerId' => $volunteerId])->assertCreated()->json('data.id');
    }
    $this->postJson('/api/v1/bantuan/santunan/'.$ids[0].'/transferred', ['version' => 1, 'transferredAt' => now()->toDateString()])->assertOk();
    $this->postJson('/api/v1/bantuan/santunan/'.$ids[1].'/transferred', ['version' => 1, 'transferredAt' => now()->toDateString()])->assertOk();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/bantuan/santunan')->assertOk()->assertJsonCount($count, 'data');
    if (in_array('treasurer', $roles, true)) {
        $this->postJson('/api/v1/bantuan/santunan', [...$input, 'volunteerId' => $volunteer->id])->assertCreated();
    }
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    foreach (['aid_paper', 'recipient_photo'] as $kind) {
        $doc = $this->post('/api/v1/bantuan/santunan/'.$ids[0].'/documents', ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('foto.png', $png)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->get('/api/v1/bantuan/santunan-documents/'.$doc)->assertOk()->assertContent($png);
    }
    $report = ['version' => 2, 'distributionDate' => now()->toDateString(), 'location' => 'Bandung', 'recipient' => 'Penerima', 'description' => 'Santunan telah diserahkan.'];
    $this->postJson('/api/v1/bantuan/santunan/'.$ids[1].'/complete', $report)->assertStatus($count === 1 ? 404 : 403);
    $this->postJson('/api/v1/bantuan/santunan/'.$ids[0].'/complete', $report)->assertOk()->assertJsonPath('data.distributionStatus', 'completed');
    expect(DB::table('bantuan_santunan_events')->where('santunan_id', $ids[0])->where('action', 'completed')->value('actor_role'))->toBe('volunteer');
})->with([
    [['treasurer', 'volunteer'], 2],
    [['volunteer', 'treasurer'], 2],
    [['chair', 'volunteer'], 2],
    [['verifier', 'volunteer'], 1],
]);

it('exposes the module launcher only for superadmins or an admin of any module', function () {
    $this->actingAs($this->cc, 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertOk()->assertJsonPath('data.canChooseModules', false);
    $module = (string) Str::uuid();
    DB::table('modules')->insert(['id' => $module, 'slug' => 'launcher-test', 'name' => 'Other', 'is_active' => true]);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'module_id' => $module, 'user_id' => $this->cc->id, 'role' => 'editor']);
    $this->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.canChooseModules', false);
    DB::table('module_access')->where('module_id', $module)->update(['role' => 'admin']);
    $this->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.canChooseModules', true);
    $admin = bantuanUser('admin');
    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.canChooseModules', true);
    $admin->forceFill(['is_superadmin' => true])->save();
    DB::table('module_access')->where('user_id', $admin->id)->delete();
    $this->actingAs($admin->fresh(), 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.canChooseModules', true)->assertJsonPath('data.roles', ['admin']);
});

it('keeps private data documents and NIK searches scoped to the role that grants sensitive access', function (array $roles) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $ids = []; $docs = [];
    foreach (['own', 'foreign'] as $name) {
        $input = bantuanInput();
        if ($name === 'foreign') $input['applicant']['nik'] = '3271051234567891';
        $ids[$name] = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
        $docs[$name] = $this->post('/api/v1/bantuan/applications/'.$ids[$name].'/documents', [
            'kind' => 'ktp', 'file' => UploadedFile::fake()->createWithContent('foto.png', $png),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        Application::findOrFail($ids[$name])->forceFill(['amount' => 500000, 'survey' => ['background' => 'Informasi rahasia.'],
            'created_by' => $name === 'own' ? $user->id : $this->cc->id])->save();
    }
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$ids['own'])->assertOk()
        ->assertJsonPath('data.applicant.nik', '3271051234567890')->assertJsonPath('data.survey.background', 'Informasi rahasia.')->assertJsonCount(1, 'data.documents');
    $this->get('/api/v1/bantuan/documents/'.$docs['own'])->assertOk()->assertContent($png);
    $this->getJson('/api/v1/bantuan/applications/'.$ids['foreign'])->assertOk()->assertJsonPath('data.applicant.nik', '327105xxxxxxxxxx')
        ->assertJsonPath('data.survey', null)->assertJsonCount(0, 'data.documents');
    $this->get('/api/v1/bantuan/documents/'.$docs['foreign'], ['Accept' => 'application/json'])->assertForbidden();
    $this->getJson('/api/v1/bantuan/applications?search=3271051234567891')->assertOk()->assertJsonPath('total', 0);
    $this->get('/api/v1/bantuan/export?search=3271051234567891')->assertOk()->assertStreamedContent("\xEF\xBB\xBFNomor,Nama,Program,Wilayah,Jalur,Status,Nominal,Tanggal\n");
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => '3271051234567891'])->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/bantuan/applicants/search', ['query' => 'Pemohon'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids['own']);
    if (in_array('verifier', $roles, true)) {
        Application::findOrFail($ids['foreign'])->forceFill(['verifier_id' => $user->id])->save();
        $this->getJson('/api/v1/bantuan/applications/'.$ids['foreign'])->assertJsonPath('data.applicant.nik', '3271051234567891')->assertJsonCount(1, 'data.documents');
        $this->get('/api/v1/bantuan/documents/'.$docs['foreign'])->assertOk();
        $this->getJson('/api/v1/bantuan/applications?search=3271051234567891')->assertJsonPath('total', 1);
        Application::findOrFail($ids['foreign'])->forceFill(['verifier_id' => null, 'distributor_id' => $user->id])->save();
        $this->getJson('/api/v1/bantuan/applications/'.$ids['foreign'])->assertJsonPath('data.applicant.nik', '3271051234567891');
        Application::findOrFail($ids['foreign'])->forceFill(['distributor_id' => null])->save();
        $this->get('/api/v1/bantuan/documents/'.$docs['foreign'], ['Accept' => 'application/json'])->assertForbidden();
    }
})->with([
    [['fund_requester', 'verifier']],
    [['verifier', 'treasurer']],
    [['fund_requester', 'requester']],
    [['requester', 'treasurer']],
]);

it('authorizes intake edits submissions cancellations and photos per owned row even with finance visibility', function (array $roles, string $source, string $actor) {
    $user = bantuanUser($roles[0]);
    bantuanRoles($user, $roles, true);
    $input = [...bantuanInput(), 'source' => $source, 'bypassReason' => 'Penanganan segera dibutuhkan.'];
    $own = $this->actingAs($user, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    if ($source === 'bypass') bantuanRoles($this->cc, ['call_center'], true);
    $foreign = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    Application::findOrFail($foreign)->forceFill(['amount' => 500000])->save();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$foreign)->assertOk();
    $this->putJson('/api/v1/bantuan/applications/'.$foreign, [...$input, 'version' => 1])->assertForbidden();
    $this->postJson('/api/v1/bantuan/applications/'.$foreign.'/actions/submit', ['version' => 1])->assertForbidden();
    $this->postJson('/api/v1/bantuan/applications/'.$foreign.'/actions/cancel', ['version' => 1, 'reason' => 'Tidak jadi diajukan.'])->assertForbidden();
    $this->deleteJson('/api/v1/bantuan/applications/'.$foreign, ['version' => 1])->assertForbidden();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $this->post('/api/v1/bantuan/applications/'.$foreign.'/documents', ['kind' => 'ktp', 'file' => UploadedFile::fake()->createWithContent('foto.png', $png)], ['Accept' => 'application/json'])->assertForbidden();
    $this->putJson('/api/v1/bantuan/applications/'.$own, [...$input, 'version' => 1, 'intakeRole' => 'call_center'])->assertOk()->assertJsonPath('data.intakeRole', $actor);
    expect(DB::table('bantuan_events')->where('application_id', $own)->where('action', 'edit_intake')->value('actor_role'))->toBe($actor);
    Application::findOrFail($own)->forceFill(['status' => $actor === 'requester' ? 'screening' : 'bypass_review'])->save();
    $this->putJson('/api/v1/bantuan/applications/'.$own, [...$input, 'version' => 2])->assertStatus($actor === 'requester' ? 403 : 200);
    Application::findOrFail($own)->forceFill(['status' => 'needs_data'])->save();
    $this->putJson('/api/v1/bantuan/applications/'.$own, [...$input, 'version' => $actor === 'requester' ? 2 : 3])->assertOk();
})->with([
    [['fund_requester', 'requester'], 'online', 'requester'],
    [['requester', 'fund_requester'], 'online', 'requester'],
    [['fund_requester', 'verifier'], 'bypass', 'verifier'],
    [['verifier', 'fund_requester'], 'bypass', 'verifier'],
]);

it('preserves self review safeguards across simultaneous operational grants', function (string $relationship) {
    $user = bantuanUser('call_center');
    bantuanRoles($user, ['call_center', 'approver', 'verifier']);
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill([$relationship => $user->id, 'status' => 'review1'])->save();
    $this->actingAs($user, 'sanctum');
    foreach ($relationship === 'created_by' ? ['review1_reject'] : ['review1_approve', 'review1_reject'] as $action) {
        $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 1, 'reason' => 'Alasan review lengkap.'])->assertForbidden();
    }
    Application::findOrFail($id)->forceFill(['status' => 'survey_submitted'])->save();
    foreach (['approve', 'review_reject', 'survey_again'] as $action) {
        $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 1, 'amount' => 500000, 'reason' => 'Alasan review lengkap.', 'role' => 'admin'])->assertForbidden();
    }
    expect(Application::findOrFail($id)->version)->toBe(1);
})->with(['created_by', 'verifier_id']);

it('filters audit records across the entire log and preserves management access', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $number = Application::find($id)->number;
    $this->getJson('/api/v1/bantuan/audit')->assertForbidden();
    $admin = bantuanUser('admin');
    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/bantuan/audit?'.http_build_query(['search' => $number, 'role' => 'call_center', 'action' => 'create', 'from' => now()->toDateString()]))
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.applicationNumber', $number)->assertJsonPath('data.0.actorName', $this->cc->name);
    $this->getJson('/api/v1/bantuan/audit?role=treasurer')->assertOk()->assertJsonPath('total', 0);
});


it('requires online identity documents only when sending survey and permits the assigned verifier to upload them', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    foreach (['survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) bantuanDoc($id, $kind);
    $url = '/api/v1/bantuan/applications/'.$id;
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'/actions/survey_save', ['version' => 1, 'survey' => bantuanSurvey()])->assertOk();
    $this->postJson($url.'/actions/survey_submit', ['version' => 2, 'survey' => bantuanSurvey()])->assertUnprocessable();
    expect(Application::findOrFail($id)->status)->toBe('survey_assigned');
    $access = app(\App\Modules\Bantuan\Services\Access::class);
    $request = \Illuminate\Http\Request::create('/');
    $request->setUserResolver(fn () => $this->verifier);
    $request->attributes->set('module_role', 'verifier');
    foreach (['ktp', 'kk'] as $kind) {
        expect($access->documentRole($request, Application::findOrFail($id), $kind))->toBe('verifier');
        bantuanDoc($id, $kind);
    }
    $this->postJson($url.'/actions/survey_submit', ['version' => 2, 'survey' => bantuanSurvey()])->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
});

it('requires a detailed bypass assessment but no photos on submission', function () {
    bantuanRoles($this->verifier, ['verifier'], true);
    $input = [...bantuanInput(), 'source' => 'bypass', 'bypassReason' => 'Kondisi sudah diperiksa langsung'];
    unset($input['applicant']['bypassNeeds']);
    $id = $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $url = '/api/v1/bantuan/applications/'.$id;
    $this->postJson($url.'/actions/submit', ['version' => 1])->assertUnprocessable();
    $input['applicant']['bypassNeeds'] = 'Biaya obat Rp500.000 berdasarkan resep.';
    $this->putJson($url, [...$input, 'version' => 1])->assertOk();
    $this->postJson($url.'/actions/submit', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'bypass_review');
    expect(DB::table('bantuan_documents')->where('application_id', $id)->count())->toBe(0);
});


it('accepts optional reporter and address details and preserves workflow during CC corrections', function () {
    $input=bantuanInput();
    foreach(['rtRw','city','district','village'] as $key)unset($input['applicant'][$key]);
    $input['applicant']['reporterName']='Istri pemohon';
    $input['applicant']['reporterPhone']='081234567890';
    $input['applicant']['assessment_background']='Hasil wawancara awal';
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',$input)->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'fund_approved','amount'=>2500000,'verifier_id'=>$this->verifier->id,'distributor_id'=>$this->verifier->id])->save();
    $input['applicant']['problem']='Keterangan diperbaiki oleh Call Center';
    $this->putJson('/api/v1/bantuan/applications/'.$id,[...$input,'version'=>1])->assertOk()->assertJsonPath('data.status','fund_approved');
    $row=Application::findOrFail($id);
    expect($row->amount)->toBe(2500000)->and($row->distributor_id)->toBe($this->verifier->id)->and($row->applicant['reporterName'])->toBe('Istri pemohon');
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonPath('data.applicant.assessment_background','Hasil wawancara awal');
    $this->actingAs($this->verifier,'sanctum')->putJson('/api/v1/bantuan/applications/'.$id,[...$input,'version'=>2])->assertForbidden();
});

it('automatically assigns the survey verifier as distributor after amount approval', function () {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'survey_submitted','verifier_id'=>$this->verifier->id])->save();
    $this->actingAs($this->approver,'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve',['version'=>1,'amount'=>1200000])->assertOk()->assertJsonPath('data.status','fund_ready')->assertJsonPath('data.distributorId',$this->verifier->id);
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->where('user_id',$this->fund->id)->exists())->toBeTrue();
});

it('allows admin and call center full reports while enforcing filters and other roles',function(){
    $input=bantuanInput();$input['applicant']['reporterName']='Pelapor uji';
    $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',$input)->assertCreated();
    $this->getJson('/api/v1/bantuan/reports/full?status=draft')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.reporterName','Pelapor uji')->assertHeader('Cache-Control','no-store, private');
    $this->getJson('/api/v1/bantuan/reports/full?status=completed')->assertOk()->assertJsonCount(0,'data');
    foreach (['verifier','volunteer','requester','observer','approver','treasurer','fund_requester','chair'] as $role) {
        $this->actingAs(bantuanUser($role),'sanctum')->getJson('/api/v1/bantuan/reports/full')->assertForbidden();
    }
    bantuanRoles($this->cc,['call_center','verifier']);
    $this->actingAs($this->cc,'sanctum')->getJson('/api/v1/bantuan/reports/full?status=draft')->assertOk()->assertJsonCount(1,'data');
    $this->actingAs(bantuanUser('admin'),'sanctum')->getJson('/api/v1/bantuan/reports/full?status=draft')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.reporterName','Pelapor uji');
    $this->getJson('/api/v1/bantuan/reports/full?status=completed')->assertOk()->assertJsonCount(0,'data');
});


it('prepares an overdue survey WhatsApp reminder only for the responsible CC and verifier',function(){
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id])->save();
    DB::table('bantuan_staff')->updateOrInsert(['user_id'=>$this->verifier->id],['phone'=>Crypt::encryptString('081234567890')]);
    DB::table('bantuan_events')->where('application_id',$id)->update(['action'=>'assign_survey','created_at'=>now()->subDays(6)]);
    $url='/api/v1/bantuan/applications/'.$id.'/remind-survey';
    $this->postJson($url)->assertOk()->assertJsonPath('data.url',fn($url)=>str_starts_with($url,'https://wa.me/6281234567890?text='));
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->where('user_id',$this->verifier->id)->count())->toBe(1);
    $this->postJson($url)->assertOk();
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->where('user_id',$this->verifier->id)->count())->toBe(1);
    $this->getJson('/api/v1/bantuan/applications?surveyOverdue=1')->assertJsonCount(1,'data');
    $this->actingAs($this->verifier,'sanctum')->postJson($url)->assertForbidden();
    Application::findOrFail($id)->forceFill(['status'=>'survey_cc_review'])->save();
    $this->actingAs($this->cc,'sanctum')->postJson($url)->assertConflict();
});

it('counts personal achievements once per application and respects report filters',function(){
 $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
 Application::findOrFail($id)->forceFill(['status'=>'completed','verifier_id'=>$this->verifier->id,'distributor_id'=>$this->verifier->id,'amount'=>2000000,'handover'=>['amount'=>1900000]])->save();
 DB::table('bantuan_events')->where('application_id',$id)->update(['action'=>'survey_submit','actor_id'=>$this->verifier->id]);
 $this->actingAs($this->verifier,'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.personal.surveyed',1)->assertJsonPath('data.personal.distributed',1)->assertJsonPath('data.personal.distributedAmount',1900000);
 $this->getJson('/api/v1/bantuan/dashboard?program=TidakAda')->assertOk()->assertJsonPath('data.personal.surveyed',0);
});


it('serves authenticated cascading region choices and fails gracefully without requiring them',function(){
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Http::fake(['*provinces.json'=>\Illuminate\Support\Facades\Http::response([['id'=>'32','name'=>'JAWA BARAT']]),'*regencies/32.json'=>\Illuminate\Support\Facades\Http::response([],503)]);
    $this->actingAs($this->cc,'sanctum')->getJson('/api/v1/bantuan/regions/province')->assertOk()->assertJsonPath('data.0.name','Jawa Barat');
    $this->getJson('/api/v1/bantuan/regions/city')->assertUnprocessable();
    $this->getJson('/api/v1/bantuan/regions/city?parent=32')->assertStatus(503);
    $this->getJson('/api/v1/bantuan/regions/city?parent=../secret')->assertUnprocessable();
});

it('stores optional education evidence privately for the assigned distributor',function(){
    $input=bantuanInput();$input['program']='Pendidikan';
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',$input)->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'disbursed','distribution_type'=>'verifier','distributor_id'=>$this->verifier->id])->save();
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    $url='/api/v1/bantuan/applications/'.$id.'/documents';
    $data=['kind'=>'education_other','file'=>UploadedFile::fake()->createWithContent('bukti.png',$png),'caption'=>'Bukti pembelian perlengkapan'];
    $this->actingAs(bantuanUser('verifier'),'sanctum')->post($url,$data,['Accept'=>'application/json'])->assertNotFound();
    $this->actingAs($this->cc,'sanctum')->post($url,$data,['Accept'=>'application/json'])->assertCreated();
    $doc=$this->actingAs($this->verifier,'sanctum')->post($url,$data,['Accept'=>'application/json'])->assertCreated()->json('data.id');
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertContent($png);
});

it('limits treasury delivery tasks to direct handovers and their own verifier assignments', function () {
    $user = bantuanUser('treasurer');
    bantuanRoles($user, ['treasurer', 'verifier']);
    foreach (['other', 'own', 'direct'] as $kind) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status'=>'disbursed','amount'=>500000,'distribution_type'=>$kind==='direct'?'direct':'verifier','distributor_id'=>$kind==='own'?$user->id:$this->verifier->id])->save();
    }
    $this->actingAs($user, 'sanctum');
    $this->getJson('/api/v1/bantuan/applications?task=distribution')->assertOk()->assertJsonPath('total', 2);
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.distribution.disbursed', 2);
    bantuanRoles($user, ['treasurer']);
    $this->getJson('/api/v1/bantuan/applications?task=distribution')->assertOk()->assertJsonPath('total', 1);
});
it('copies only routine santunan into the next month once with fresh reports and statuses', function () {
    $this->verifier = bantuanUser('volunteer');
    $payload = ['frequency' => 'routine', 'category' => 'widow', 'period' => '2026-12',
        'recipientName' => 'Penerima rutin', 'volunteerId' => $this->verifier->id, 'amount' => 300000];
    $id = $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', $payload)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/santunan', [...$payload, 'frequency' => 'non_routine', 'category' => 'orphan'])->assertCreated();
    \App\Modules\Bantuan\Models\Santunan::findOrFail($id)->forceFill([
        'transfer_status' => 'transferred', 'distribution_status' => 'completed',
        'report' => ['description' => 'Laporan lama'], 'completed_at' => '2026-12-05', 'version' => 3,
    ])->save();
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-12'])->assertForbidden();
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-12'])
        ->assertCreated()->assertJsonPath('data.period', '2027-01')->assertJsonPath('data.createdCount', 1);
    $this->getJson('/api/v1/bantuan/santunan?period=2027-01')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.recipientName', 'Penerima rutin')->assertJsonPath('data.0.amount', 300000)
        ->assertJsonPath('data.0.volunteerId', $this->verifier->id)->assertJsonPath('data.0.transferStatus', 'pending')
        ->assertJsonPath('data.0.distributionStatus', 'process')->assertJsonPath('data.0.report', null)
        ->assertJsonPath('data.0.completedAt', null)->assertJsonPath('data.0.transferredAt', null)->assertJsonCount(0, 'data.0.documents');
    $this->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-12'])->assertConflict();
    $this->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2025-01'])->assertUnprocessable();
    expect(\App\Modules\Bantuan\Models\Santunan::findOrFail($id)->report['description'])->toBe('Laporan lama');
});


it('copies fifty routine recipients and rejects inactive distributors without partial results', function () {
    $this->verifier = bantuanUser('volunteer');
    for ($i = 1; $i <= 50; $i++) {
        \App\Modules\Bantuan\Models\Santunan::forceCreate([
            'id' => (string) Str::uuid(), 'number' => 'TEST-ROUTINE-'.$i,
            'frequency' => 'routine', 'category' => 'widow', 'period' => '2026-10-01',
            'recipient' => ['name' => 'Penerima '.$i], 'volunteer_id' => $this->verifier->id,
            'amount' => 300000, 'transfer_status' => 'pending', 'distribution_status' => 'process', 'version' => 1,
        ]);
    }
    $this->verifier->forceFill(['is_active' => false])->save();
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-10'])->assertUnprocessable();
    expect(\App\Modules\Bantuan\Models\Santunan::count())->toBe(50);
    $this->verifier->forceFill(['is_active' => true])->save();
    $this->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-10'])->assertCreated()->assertJsonPath('data.createdCount', 50);
    expect(\App\Modules\Bantuan\Models\Santunan::whereDate('period', '2026-11-01')->count())->toBe(50);
});


it('accepts routine santunan programs and validates non-routine programs', function (string $category) {
    $distributor = bantuanUser('volunteer');
    $input = ['frequency' => 'routine', 'category' => $category, 'period' => '2026-11',
        'recipientName' => 'Penerima Program', 'volunteerId' => $distributor->id, 'amount' => 500000];
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', $input)
        ->assertCreated()->assertJsonPath('data.category', $category);
    $result = $this->postJson('/api/v1/bantuan/santunan', [...$input, 'frequency' => 'non_routine']);
    if (in_array($category, ['orphan', 'tahfidz', 'education', 'general'], true)) $result->assertCreated();
    else $result->assertUnprocessable();
})->with(['widow', 'orphan', 'foster_child', 'tahfidz', 'education', 'general']);


it('prepares immediate survey assignment details only for call center with an active assignment',function(){
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id,'survey_location'=>['address'=>'Jalan Melati Nomor 10, Bogor']])->save();
    DB::table('bantuan_staff')->updateOrInsert(['user_id'=>$this->verifier->id],['phone'=>Crypt::encryptString('081234567890')]);
    $url='/api/v1/bantuan/applications/'.$id.'/remind-survey';
    $this->postJson($url)->assertConflict();
    $response = $this->postJson($url,['purpose'=>'assignment'])->assertOk();
    $message = $response->json('data.message');
    $row = Application::findOrFail($id);
    expect($message)->toContain('Jalan Melati Nomor 10, Bogor', 'Anda mendapat tugas survei bantuan',
        $this->verifier->name, $row->number, $row->name, $row->program, 'Mohon konfirmasi kesiapan kunjungan');
    expect($message)->toContain('No. HP calon penerima: '.$row->applicant['phone']);
    expect($message)->toContain('https://www.google.com/maps/search/?api=1&query='.rawurlencode('Jalan Melati Nomor 10, Bogor'), 'https://erp.lazsip.or.id/admin', 'login menggunakan akun Anda');
    expect($response->json('data.url'))->toBe('https://wa.me/6281234567890?text='.rawurlencode($message));
    $this->actingAs($this->verifier,'sanctum')->postJson($url,['purpose'=>'assignment'])->assertForbidden();
    Application::findOrFail($id)->forceFill(['status'=>'completed'])->save();
    $this->actingAs($this->cc,'sanctum')->postJson($url,['purpose'=>'assignment'])->assertConflict();
});

it('lets module admins permanently delete every stage with explicit confirmation and version protection', function (string $status) {
    Storage::fake('local');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status' => $status])->save();
    $doc = bantuanDoc($id, 'ktp');
    $path = 'bantuan/'.$id.'/test.enc';
    DB::table('bantuan_documents')->where('id', $doc)->update(['path' => $path]);
    Storage::disk('local')->put($path, 'test');
    $url = '/api/v1/bantuan/applications/'.$id;
    if ($status !== 'draft') $this->deleteJson($url, ['version' => 1, 'confirmation' => 'wrong'])->assertUnprocessable();
    $this->actingAs(bantuanUser('admin'), 'sanctum');
    $this->deleteJson($url, ['version' => 99, 'confirmation' => $row->number])->assertConflict();
    if ($status !== 'draft') $this->deleteJson($url, ['version' => 1, 'confirmation' => 'wrong'])->assertUnprocessable();
    $this->deleteJson($url, ['version' => 1, 'confirmation' => $row->number])->assertOk();
    $this->assertDatabaseMissing('bantuan_applications', ['id' => $id]);
    $this->assertDatabaseMissing('bantuan_documents', ['application_id' => $id]);
    $this->assertDatabaseMissing('bantuan_events', ['application_id' => $id]);
    $this->assertDatabaseMissing('bantuan_notifications', ['application_id' => $id]);
    Storage::disk('local')->assertMissing($path);
})->with(['draft', 'survey_assigned', 'fund_submitted', 'disbursed', 'completed', 'cancelled']);

it('removes funding snapshots and recalculates shared groups without deleting other applications', function () {
    $ids = [];
    for ($i=0; $i<2; $i++) $ids[] = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $group = (string) Str::uuid();
    DB::table('bantuan_funding_requests')->insert(['id'=>$group,'number'=>'TEST-DELETE','title'=>'Uji','total_amount'=>300,'created_by'=>$this->cc->id,'created_at'=>now(),'updated_at'=>now()]);
    foreach ($ids as $i=>$id) {
        $row = Application::findOrFail($id);
        $row->forceFill(['status'=>'completed'])->save();
        DB::table('bantuan_funding_request_items')->insert(['id'=>(string) Str::uuid(),'funding_request_id'=>$group,'application_id'=>$id,'number'=>$row->number,'name'=>'Uji','program'=>'Uji','region'=>'Bogor','amount'=>($i+1)*100,'submitted_version'=>1]);
    }
    $this->actingAs(bantuanUser('admin'), 'sanctum');
    foreach ($ids as $i=>$id) {
        $row = Application::findOrFail($id);
        $this->deleteJson('/api/v1/bantuan/applications/'.$id,['version'=>1,'confirmation'=>$row->number])->assertOk();
        if ($i===0) {
            $this->assertDatabaseHas('bantuan_applications',['id'=>$ids[1]]);
            $this->assertDatabaseHas('bantuan_funding_requests',['id'=>$group,'total_amount'=>200,'version'=>2]);
        }
    }
    $this->assertDatabaseMissing('bantuan_funding_requests',['id'=>$group]);
    expect(DB::table('bantuan_funding_request_items')->where('funding_request_id',$group)->count())->toBe(0);
});


it('shows the rejection decision on application lists without exposing unrelated event notes', function () {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    $row=Application::findOrFail($id);
    $row->forceFill(['status'=>'rejected_t1'])->save();
    DB::table('bantuan_events')->insert(['id'=>(string) Str::uuid(),'application_id'=>$id,'actor_id'=>$this->approver->id,'actor_role'=>'approver','action'=>'review1_reject','from_status'=>'review1','to_status'=>'rejected_t1','details'=>Crypt::encryptString(json_encode(['reason'=>'Kebutuhan sudah ditangani program lain.'])),'created_at'=>now()]);
    DB::table('bantuan_events')->insert(['id'=>(string) Str::uuid(),'application_id'=>$id,'actor_id'=>$this->cc->id,'actor_role'=>'call_center','action'=>'note','from_status'=>'rejected_t1','to_status'=>'rejected_t1','details'=>Crypt::encryptString(json_encode(['reason'=>'Catatan lain bukan alasan penolakan.'])),'created_at'=>now()->addSecond()]);
    $data=$this->getJson('/api/v1/bantuan/applications')->assertOk()->json('data');
    expect(collect($data)->firstWhere('id',$id)['rejectionReason'])->toBe('Kebutuhan sudah ditangani program lain.');
    $row->forceFill(['status'=>'review1'])->save();
    $data=$this->getJson('/api/v1/bantuan/applications')->assertOk()->json('data');
    expect(collect($data)->firstWhere('id',$id)['rejectionReason'])->toBeNull();
});

it('groups bulk reminders by responsible recipient and rolls back stale batches', function () {
    $items=[];
    foreach (['review1','review1','survey_assigned'] as $status) {
        $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status'=>$status,'verifier_id'=>$this->verifier->id])->save();
        $items[]=['id'=>$id,'status'=>$status];
    }
    $url='/api/v1/bantuan/application-reminders';
    $this->actingAs($this->approver,'sanctum')->postJson($url,['applications'=>$items])->assertForbidden();
    $stale=$items;
    $stale[2]['status']='fund_ready';
    $this->actingAs($this->cc,'sanctum')->postJson($url,['applications'=>$stale])->assertConflict();
    expect(DB::table('bantuan_notifications')->count())->toBe(0);
    $data=$this->postJson($url,['applications'=>$items])->assertOk()->assertJsonCount(2,'data.recipients')->json('data');
    $groups=collect($data['recipients'])->keyBy('id');
    expect($groups[$this->approver->id]['count'])->toBe(2);
    expect($groups[$this->verifier->id]['count'])->toBe(1);
    foreach (array_slice($items,0,2) as $item) expect($groups[$this->approver->id]['message'])->toContain(Application::findOrFail($item['id'])->number);
    expect($groups[$this->approver->id]['message'])->not->toContain(Application::findOrFail($items[2]['id'])->number);
    $this->postJson($url,['applications'=>$items])->assertOk();
    expect(DB::table('bantuan_notifications')->count())->toBe(3);
    expect(DB::table('bantuan_whatsapp_outbox')->count())->toBe(0);
    $this->postJson($url,['applications'=>[$items[0],$items[0]]])->assertUnprocessable();
});

it('skips unavailable bulk reminder recipients without losing valid reminders', function () {
    $items = [];
    foreach (['survey_assigned', 'survey_cc_review'] as $status) {
        $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status'=>$status, 'verifier_id'=>$this->verifier->id])->save();
        $items[] = ['id'=>$id, 'status'=>$status];
    }
    $url = '/api/v1/bantuan/application-reminders';
    $this->postJson($url, ['applications'=>$items])->assertOk()
        ->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.recipients')
        ->assertJsonPath('data.recipients.0.id', $this->verifier->id)
        ->assertJsonCount(1, 'data.skipped')->assertJsonPath('data.skipped.0.id', $items[1]['id']);
    expect(DB::table('bantuan_notifications')->where('application_id', $items[0]['id'])->count())->toBe(1);
    expect(DB::table('bantuan_notifications')->where('application_id', $items[1]['id'])->count())->toBe(0);
    expect(DB::table('bantuan_events')->where('application_id', $items[1]['id'])->where('action', 'prepare_task_reminder')->count())->toBe(0);
    $this->postJson($url, ['applications'=>[$items[1]]])->assertOk()
        ->assertJsonPath('data.count', 0)->assertJsonCount(0, 'data.recipients')->assertJsonCount(1, 'data.skipped');
    DB::table('users')->where('id', $this->verifier->id)->update(['is_active'=>false]);
    $this->postJson($url, ['applications'=>[$items[0]]])->assertOk()
        ->assertJsonPath('data.count', 0)->assertJsonCount(0, 'data.recipients')->assertJsonCount(1, 'data.skipped');
    $this->postJson('/api/v1/bantuan/applications/'.$items[0]['id'].'/reminders', ['status'=>'survey_assigned'])->assertUnprocessable();
});

it('sends card reminders only to the responsible active task recipients', function (string $status, string $recipient) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    \App\Modules\Bantuan\Models\Application::findOrFail($id)->forceFill(['status'=>$status, 'verifier_id'=>$this->verifier->id, 'distribution_type'=>'verifier', 'distributor_id'=>$this->verifier->id])->save();
    $url='/api/v1/bantuan/applications/'.$id.'/reminders';
    $this->postJson($url,['status'=>$status])->assertOk()->assertJsonCount(1,'data.recipients')->assertJsonPath('data.recipients.0.id',$this->{$recipient}->id)->assertJsonPath('data.recipients.0.url',null);
    $this->postJson($url,['status'=>$status])->assertOk();
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->count())->toBe(1);
    expect(DB::table('bantuan_whatsapp_outbox')->where('application_id',$id)->count())->toBe(0);
    expect(\App\Modules\Bantuan\Models\Application::findOrFail($id)->status)->toBe($status);
})->with([['review1','approver'],['survey_assigned','verifier'],['fund_ready','fund'],['fund_submitted','fund'],['fund_approved','treasurer'],['disbursed','verifier']]);

it('rejects unauthorized stale and closed card reminders', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row=\App\Modules\Bantuan\Models\Application::findOrFail($id);
    $row->forceFill(['status'=>'review1'])->save();
    $url='/api/v1/bantuan/applications/'.$id.'/reminders';
    $this->actingAs($this->approver,'sanctum')->postJson($url,['status'=>'review1'])->assertForbidden();
    $this->actingAs($this->cc,'sanctum')->postJson($url,['status'=>'fund_ready'])->assertConflict();
    $row->forceFill(['status'=>'completed'])->save();
    $this->postJson($url,['status'=>'completed'])->assertConflict();
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->count())->toBe(0);
});


it('lists involved reminder recipients without sending and accepts only explicitly related members', function () {
    $id = $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    \App\Modules\Bantuan\Models\Application::findOrFail($id)->forceFill(['status'=>'fund_ready','verifier_id'=>$this->verifier->id])->save();
    bantuanRoles($this->verifier,['verifier']);
    DB::table('bantuan_staff')->where('user_id',$this->verifier->id)->update(['phone'=>\Illuminate\Support\Facades\Crypt::encryptString('081234567890')]);
    $base='/api/v1/bantuan/applications/'.$id;
    $this->getJson($base.'/reminder-recipients?status=fund_ready')->assertOk()->assertJsonCount(2,'data.recipients');
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->count())->toBe(0);
    $this->postJson($base.'/reminders',['status'=>'fund_ready','recipientIds'=>[$this->treasurer->id]])->assertUnprocessable();
    $this->postJson($base.'/reminders',['status'=>'fund_ready','recipientIds'=>[$this->verifier->id],'note'=>'Mohon koordinasi kesiapan penyaluran.'])->assertOk()->assertJsonCount(1,'data.recipients')->assertJsonPath('data.recipients.0.id',$this->verifier->id);
    expect(DB::table('bantuan_notifications')->where('application_id',$id)->pluck('user_id')->all())->toBe([$this->verifier->id]);
});

it('lists a compact district and city without exposing the full address', function () {
    $input = bantuanInput();
    $input['applicant']['district'] = 'Kec. Cibinong';
    $input['applicant']['city'] = 'Kabupaten Bogor';
    $input['applicant']['street'] = 'Jalan Rahasia nomor 22';
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $response = $this->getJson('/api/v1/bantuan/applications')->assertOk();
    $row = collect($response->json('data'))->firstWhere('id', $id);
    expect($row['shortLocation'])->toBe('Cibinong, Bogor');
    expect(json_encode($row))->not->toContain('Jalan Rahasia');
});

it('lets Pengurus monitor every application and add only internal notes', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $observer = bantuanUser('observer');
    foreach (['draft', 'review1', 'survey_assigned', 'fund_approved', 'completed', 'cancelled'] as $status) {
        Application::findOrFail($id)->forceFill(['status' => $status])->save();
        $this->actingAs($observer, 'sanctum')->getJson('/api/v1/bantuan/applications')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonPath('data.applicant.street', 'Alamat uji');
    }
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/bantuan/funding-requests')->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/comment', ['version' => 1, 'reason' => 'Apakah kondisi pemohon sudah dikonfirmasi?'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'comment')->value('actor_role'))->toBe('observer');
    foreach (array_keys(\App\Modules\Bantuan\Services\Workflow::RULES) as $action) {
        if ($action === 'comment') continue;
        $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 2])->assertForbidden();
    }
    $this->putJson('/api/v1/bantuan/applications/'.$id, bantuanInput())->assertForbidden();
    $this->deleteJson('/api/v1/bantuan/applications/'.$id)->assertForbidden();
    $this->postJson('/api/v1/bantuan/applications', bantuanInput())->assertForbidden();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/reminders', ['status' => 'cancelled'])->assertForbidden();
    $this->postJson('/api/v1/bantuan/funding-requests', [])->assertForbidden();
    expect(Application::findOrFail($id)->status)->toBe('cancelled');
});

it('registers Pengurus through module administration without management privileges', function () {
    $admin = bantuanUser('admin');
    $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', [
        'name' => 'Pengurus Uji', 'password' => 'test-pengurus-password', 'roles' => ['observer'], 'canBypass' => false,
    ])->assertCreated()->json('data.id');
    $this->actingAs(User::findOrFail($id), 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertOk()->assertJsonPath('data.role', 'observer')->assertJsonPath('data.canBypass', false);
    $this->postJson('/api/v1/bantuan/staff', [])->assertForbidden();
    $this->putJson('/api/v1/bantuan/settings', [])->assertForbidden();
});

it('limits survey approvers to first stage decisions without changing an aid amount', function (string $action, string $target) {
    $input = bantuanInput();
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'review1'])->save();
    $person = bantuanUser('survey_approver');
    $this->actingAs($person, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 1, 'amount' => 999999, 'reason' => 'Keputusan pemeriksaan awal'])->assertOk()->assertJsonPath('data.status', $target)->assertJsonPath('data.amount', null);
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 1])->assertConflict();
})->with([['review1_approve', 'survey_assignment'], ['review1_reject', 'rejected_t1'], ['request_data', 'needs_data']]);

it('allows survey approvers own early approval but denies later approval while preserving combined funding access', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $person = bantuanUser('fund_requester');
    bantuanRoles($person, ['fund_requester', 'survey_approver']);
    foreach (['survey_submitted', 'review2', 'bypass_review'] as $status) {
        Application::findOrFail($id)->forceFill(['status' => $status])->save();
        foreach (['approve', 'review_reject', 'survey_again'] as $action) {
            $this->actingAs($person, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version' => 1, 'amount' => 500000, 'reason' => 'Tidak berhak memutuskan'])->assertForbidden();
        }
    }
    Application::findOrFail($id)->forceFill(['status' => 'review1', 'created_by' => $person->id])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 1])->assertOk();
    $this->getJson('/api/v1/bantuan/funding-requests/ready')->assertOk();
    $this->getJson('/api/v1/bantuan/viewer')->assertJsonPath('data.roles.1', 'survey_approver');
});

it('registers survey approvers alongside the existing approver and notifies only early review', function () {
    $admin = bantuanUser('admin');
    $personId = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/bantuan/staff', [
        'name' => 'Penyetuju Survei Uji', 'password' => 'test-survey-approval', 'roles' => ['survey_approver'], 'canBypass' => false,
    ])->assertCreated()->json('data.id');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $personId)->exists())->toBeTrue();
    $this->getJson('/api/v1/bantuan/applications/'.$id.'/reminder-recipients?status=review1')->assertOk()->assertJsonFragment(['id' => $personId]);
    $this->actingAs(User::findOrFail($personId), 'sanctum')->getJson('/api/v1/bantuan/viewer')->assertOk()->assertJsonPath('data.role', 'survey_approver');
});


it('preserves optional application notes for each intake source', function (string $source) {
    $payload = bantuanInput();
    $payload['source'] = $source;
    $payload['applicant']['applicationNotes'] = "Mohon hubungi sore hari.\nPemohon bekerja pagi hari.";
    if ($source === 'bypass') {
        bantuanRoles($this->cc, ['call_center'], true);
        $payload['bypassReason'] = 'Kondisi pemohon telah diketahui langsung.';
    }
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $payload)
        ->assertCreated()->json('data.id');
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()
        ->assertJsonPath('data.applicant.applicationNotes', $payload['applicant']['applicationNotes']);
    expect(Application::findOrFail($id)->applicant['applicationNotes'])->toBe($payload['applicant']['applicationNotes']);
})->with(['online', 'walk_in', 'bypass']);


it('allows Call Center to withdraw and resubmit survey review without losing evidence', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status' => 'survey_submitted', 'verifier_id' => $this->verifier->id, 'survey' => bantuanSurvey()])->save();
    foreach (['ktp', 'kk', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_inside', 'survey_environment'] as $kind) {
        $doc = bantuanDoc($id, $kind);
        DB::table('bantuan_documents')->where('id', $doc)->update(['used_at' => now()]);
    }
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'survey_review_withdraw', ['version' => 1])->assertForbidden();
    for ($version = 1; $version <= 3; $version += 2) {
        $this->actingAs($this->cc, 'sanctum')->postJson($url.'survey_review_withdraw', ['version' => $version])
            ->assertOk()->assertJsonPath('data.status', 'survey_cc_review');
        $this->actingAs($this->approver, 'sanctum')->postJson($url.'approve', ['version' => $version, 'amount' => 100])->assertConflict();
        $this->actingAs($this->cc, 'sanctum')->postJson($url.'survey_review_submit', ['version' => $version + 1])
            ->assertOk()->assertJsonPath('data.status', 'survey_submitted');
    }
    expect(Application::findOrFail($id)->survey)->toBe(bantuanSurvey());
    expect(DB::table('bantuan_documents')->where('application_id', $id)->whereNull('deleted_at')->count())->toBe(7);
    $this->actingAs($this->approver, 'sanctum')->postJson($url.'approve', ['version' => 5, 'amount' => 100])->assertOk();
    $this->actingAs($this->cc, 'sanctum')->postJson($url.'survey_review_withdraw', ['version' => 5])->assertConflict();
    $this->postJson($url.'survey_review_withdraw', ['version' => 6])->assertConflict();
});


it('allows Call Center to permanently delete another officers application at every stage', function (string $status) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status' => $status, 'created_by' => $this->verifier->id])->save();
    $url = '/api/v1/bantuan/applications/'.$id;
    $this->deleteJson($url, ['version' => 99, 'confirmation' => $row->number])->assertConflict();
    if ($status !== 'draft') $this->deleteJson($url, ['version' => 1, 'confirmation' => 'wrong'])->assertUnprocessable();
    $this->deleteJson($url, ['version' => 1, 'confirmation' => $row->number])->assertOk();
    $this->assertDatabaseMissing('bantuan_applications', ['id' => $id]);
})->with(['draft','review1','survey_submitted','fund_submitted','completed','rejected_t2']);


it('records a complete external workflow without turning the recorder into the verifier', function (string $recorderRole) {
    $recorder = $recorderRole === 'call_center' ? $this->cc : bantuanUser('admin');
    if ($recorderRole === 'superadmin') $recorder->forceFill(['is_superadmin' => true])->save();
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status'=>'review1'])->save();
    $version = 1;
    $run = function (string $action, string $name, array $extra = []) use ($id, $recorder, &$version) {
        return $this->actingAs($recorder, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/manual-processes', [
            'action'=>$action, 'version'=>$version++,
            'manual'=>['name'=>$name,'phone'=>'081234567890','channel'=>'telegram','date'=>now()->toDateString(),'note'=>'Laporan kegiatan diterima dari petugas melalui Telegram.'], ...$extra,
        ])->assertOk();
    };
    $run('review1_approve', 'Penyetuju Eksternal')->assertJsonPath('data.status','survey_assignment');
    $run('assign_survey', 'Petugas Survei Eksternal', ['surveyAddress'=>'Jalan Melati nomor 12, Bogor'])
        ->assertJsonPath('data.verifierId',null)->assertJsonPath('data.manualVerifierName','Petugas Survei Eksternal');
    $run('survey_save', 'Petugas Survei Eksternal', ['survey'=>['background'=>'Kondisi dari petugas']]);
    foreach (['ktp','kk','survey_recipient','survey_front','survey_inside','survey_inside','survey_environment'] as $kind) bantuanDoc($id,$kind);
    $run('survey_submit','Petugas Survei Eksternal',['survey'=>bantuanSurvey()])->assertJsonPath('data.status','survey_cc_review');
    $run('survey_review_submit',$recorder->name)->assertJsonPath('data.status','survey_submitted');
    $run('approve','Penyetuju Eksternal',['amount'=>1500000])->assertJsonPath('data.status','fund_ready')
        ->assertJsonPath('data.manualDistributorName','Petugas Survei Eksternal');
    $run('fund_submit','Pengaju Dana Eksternal');
    $run('fund_approve','Pengaju Dana Eksternal');
    $run('disburse','Bendahara Eksternal',['transferDate'=>now()->toDateString(),'transferAmount'=>1500000,'account'=>'Rekening penyalur uji'])->assertJsonPath('data.status','disbursed');
    foreach (['handover','certificate'] as $kind) bantuanDoc($id,$kind);
    $run('handover','Petugas Survei Eksternal',['handover'=>['date'=>now()->toDateString(),'method'=>'tunai','amount'=>1500000]])
        ->assertJsonPath('data.status','completed')->assertJsonPath('data.manualProcess.last.recordedBy',$recorder->id);
    $row = Application::findOrFail($id);
    expect($row->verifier_id)->toBeNull()->and($row->distributor_id)->toBeNull()
        ->and($row->manual_process['verifier']['name'])->toBe('Petugas Survei Eksternal')
        ->and($row->manual_process['last']['name'])->toBe('Petugas Survei Eksternal');
    $events = DB::table('bantuan_events')->where('application_id',$id)->where('action','survey_submit')->first();
    expect($events->actor_id)->toBe($recorder->id);
    $details = json_decode(Crypt::decryptString($events->details),true);
    expect($details['manual']['name'])->toBe('Petugas Survei Eksternal');
})->with(['call_center','admin','superadmin']);

it('protects manual process authorization evidence stage and assigned identity', function () {
    $id = $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id])->save();
    $url='/api/v1/bantuan/applications/'.$id.'/manual-processes';
    $data=['action'=>'survey_submit','version'=>1,'manual'=>['actorId'=>$this->verifier->id,'channel'=>'whatsapp','date'=>now()->toDateString(),'note'=>'Hasil diterima melalui WhatsApp.'],'survey'=>bantuanSurvey()];
    foreach (['requester','verifier','approver','observer','fund_requester','treasurer'] as $role) {
        $this->actingAs(bantuanUser($role),'sanctum')->postJson($url,$data)->assertForbidden();
    }
    $this->actingAs($this->cc,'sanctum')->postJson($url,$data)->assertUnprocessable(); // Evidence cannot be skipped.
    foreach (['ktp','kk','survey_recipient','survey_front','survey_inside','survey_inside','survey_environment'] as $kind) bantuanDoc($id,$kind);
    $wrong=$data;unset($wrong['manual']['actorId']);$wrong['manual']['name']='Petugas berbeda';
    $this->postJson($url,$wrong)->assertUnprocessable();
    $wrong=$data;$wrong['manual']['actorId']=$this->approver->id;
    $this->postJson($url,$wrong)->assertUnprocessable();
    $wrong=$data;$wrong['version']=99;$this->postJson($url,$wrong)->assertConflict();
    $wrong=$data;$wrong['action']='handover';$this->postJson($url,$wrong)->assertConflict();
    $wrong=$data;$wrong['manual']['date']=now()->addDay()->toDateString();$this->postJson($url,$wrong)->assertUnprocessable();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit',$data)->assertForbidden(); // JSON cannot grant manual authority.
    $this->postJson($url,$data)->assertOk()->assertJsonPath('data.verifierId',$this->verifier->id)->assertJsonPath('data.status','survey_cc_review');
});


it('searches address and combined fields without widening visibility or private access', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-04 09:00:00'));
    $input=bantuanInput();$input['applicant']['street']='Jalan Cempaka Nomor 12';$input['applicant']['district']='Cibinong';$input['applicant']['city']='Bogor';
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',$input)->assertCreated()->json('data.id');
    $row=Application::findOrFail($id);
    $row->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id,'amount'=>2500000,'survey_location'=>['address'=>'Gang Anggrek dekat Masjid Bogor']])->save();
    $other=bantuanInput();$other['applicant']['name']='Pemohon lain';$other['applicant']['nik']='3271051234567891';
    $other['applicant']['street']='Jalan Cempaka Nomor 99';
    $this->postJson('/api/v1/bantuan/applications',$other)->assertCreated();
    foreach (['CEMPAKA 12','Cibinong Kesehatan','Anggrek Masjid',$this->verifier->name.' Cempaka','2.500.000','sedang survei','3271051234567890'] as $term) {
        $this->getJson('/api/v1/bantuan/applications?'.http_build_query(['search'=>$term]))->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',$id);
    }
    $this->getJson('/api/v1/bantuan/applications?'.http_build_query(['search'=>'Cempaka','status'=>'completed']))->assertOk()->assertJsonPath('total',0);
    $this->getJson('/api/v1/bantuan/applications?'.http_build_query(['search'=>'%_']))->assertOk()->assertJsonPath('total',0);
    $this->actingAs($this->verifier,'sanctum')->getJson('/api/v1/bantuan/applications?search=Cempaka')->assertOk()->assertJsonPath('total',1);
    $this->actingAs($this->treasurer,'sanctum')->getJson('/api/v1/bantuan/applications?search=Cempaka')->assertOk()->assertJsonPath('total',0);
    $this->getJson('/api/v1/bantuan/applications?search=Kesehatan')->assertOk()->assertJsonPath('total',2);
    $raw=DB::table('bantuan_applications')->where('id',$id)->value('applicant');expect($raw)->not->toContain('Cempaka');
});


it('records manual funding decisions for the whole card atomically without bypassing item versions', function () {
    $ids=[];
    for($i=0;$i<2;$i++) {
        $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status'=>'fund_ready','amount'=>1000000,'distribution_type'=>'manual','manual_process'=>['distributor'=>['name'=>'Petugas eksternal']]])->save();
        $ids[]=$id;
    }
    $group=$this->actingAs(bantuanUser('fund_requester'),'sanctum')->postJson('/api/v1/bantuan/funding-requests',['title'=>'Kartu dana uji','items'=>array_map(fn($id)=>['id'=>$id,'version'=>1],$ids)])->assertCreated()->json('data');
    $data=['version'=>$group['version'],'decision'=>'approved','items'=>array_map(fn($id)=>['id'=>$id,'version'=>2],$ids),
        'manual'=>['name'=>'Pengaju dana eksternal','date'=>now()->toDateString(),'channel'=>'telegram','note'=>'Persetujuan diterima lewat Telegram.']];
    $url='/api/v1/bantuan/funding-requests/'.$group['id'].'/manual-decision';
    $this->postJson($url,$data)->assertForbidden();
    $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications/'.$ids[0].'/manual-processes',['action'=>'fund_approve','version'=>2,'manual'=>$data['manual']])->assertConflict();
    $stale=$data;$stale['items'][1]['version']=99;$this->postJson($url,$stale)->assertConflict();
    foreach($ids as $id)expect(Application::findOrFail($id)->status)->toBe('fund_submitted');
    $this->postJson($url,$data)->assertOk()->assertJsonPath('data.status','approved');
    foreach($ids as $id){$row=Application::findOrFail($id);expect($row->status)->toBe('fund_approved')->and($row->manual_process['last']['recordedBy'])->toBe($this->cc->id);}
});

it('stores photo pins encrypted and exposes them only with authorized application photos', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $location = ['latitude' => -6.2345678, 'longitude' => 106.8765432, 'source' => 'exif'];
    $clientId = (string) Str::uuid();
    $url = '/api/v1/bantuan/applications/'.$id.'/documents';
    $docId = $this->post($url, ['kind' => 'supporting', 'clientId' => $clientId, 'location' => $location,
        'file' => UploadedFile::fake()->image('house.jpg')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $stored = DB::table('bantuan_documents')->where('id', $docId)->value('photo_location');
    expect($stored)->not->toContain('106.8765432');
    expect(json_decode(Crypt::decryptString($stored), true)['latitude'])->toBe(-6.2345678);
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()
        ->assertJsonPath('data.documents.0.location.source', 'exif')
        ->assertJsonPath('data.documents.0.location.longitude', 106.8765432)
        ->assertJsonMissingPath('data.documents.0.photo_location');
    $this->post($url, ['kind' => 'supporting', 'clientId' => $clientId,
        'location' => ['latitude' => 1, 'longitude' => 2, 'source' => 'device'],
        'file' => UploadedFile::fake()->image('retry.jpg')], ['Accept' => 'application/json'])->assertOk();
    expect(DB::table('bantuan_documents')->where('id', $docId)->value('photo_location'))->toBe($stored);
    $this->actingAs($this->treasurer, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonCount(0, 'data.documents');
    $this->actingAs(bantuanUser('verifier'), 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertNotFound();
});

it('rejects incomplete or invalid photo pins without creating documents', function ($location) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'supporting', 'location' => $location,
        'file' => UploadedFile::fake()->image('house.jpg')], ['Accept' => 'application/json'])->assertUnprocessable();
    expect(DB::table('bantuan_documents')->where('application_id', $id)->count())->toBe(0);
})->with([
    'missing longitude' => [['latitude' => 1, 'source' => 'device']],
    'out of range' => [['latitude' => 91, 'longitude' => 2, 'source' => 'exif']],
    'invalid source' => [['latitude' => 1, 'longitude' => 2, 'source' => 'home']],
    'negative accuracy' => [['latitude' => 1, 'longitude' => 2, 'source' => 'device', 'accuracy' => -1]],
    'unknown field' => [['latitude' => 1, 'longitude' => 2, 'source' => 'device', 'url' => 'https://example.org']],
    'empty' => [[]],
]);

it('keeps santunan photo pins private and allows old photos without a pin', function () {
    $volunteer = bantuanUser('volunteer');
    $id = $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', [
        'frequency' => 'routine', 'category' => 'widow', 'period' => now()->format('Y-m'),
        'recipientName' => 'Penerima lokasi', 'volunteerId' => $volunteer->id, 'amount' => 300000,
    ])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/santunan/'.$id.'/transferred', ['version' => 1, 'transferredAt' => now()->toDateString()])->assertOk();
    $location = ['latitude' => 0, 'longitude' => 0, 'source' => 'device', 'accuracy' => 25];
    $this->actingAs($volunteer, 'sanctum')->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
        'kind' => 'recipient_photo', 'location' => $location, 'file' => UploadedFile::fake()->image('recipient.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();
    $this->post('/api/v1/bantuan/santunan/'.$id.'/documents', [
        'kind' => 'aid_paper', 'file' => UploadedFile::fake()->image('paper.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();
    $documents = $this->getJson('/api/v1/bantuan/santunan')->assertOk()->json('data.0.documents');
    $photos = collect($documents)->keyBy('kind');
    expect($photos['recipient_photo']['location']['source'])->toBe('device');
    expect($photos['recipient_photo']['location']['accuracy'])->toBe(25);
    expect($photos['aid_paper']['location'])->toBeNull();
    $this->actingAs(bantuanUser('volunteer'), 'sanctum')->getJson('/api/v1/bantuan/santunan')->assertOk()->assertJsonCount(0, 'data');
});


it('allows assigned verifiers to replace incorrect survey evidence before approval', function (string $status, string $kind, bool $used) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => $status, 'verifier_id' => $this->verifier->id])->save();
    $doc = bantuanDoc($id, $kind);
    DB::table('bantuan_documents')->where('id', $doc)->update(['uploaded_by' => $this->verifier->id, 'used_at' => $used ? now() : null]);
    $this->actingAs($this->verifier, 'sanctum')->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('deleted_at'))->not->toBeNull();
})->with([
    ['survey_assigned', 'ktp', false], ['survey_assigned', 'kk', false],
    ['survey_assigned', 'survey_front', true], ['survey_cc_review', 'survey_front', true],
    ['survey_cc_review', 'sktm', false],
]);

it('locks survey evidence again after it is forwarded to approval', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_submitted', 'verifier_id' => $this->verifier->id])->save();
    $doc = bantuanDoc($id, 'survey_front');
    DB::table('bantuan_documents')->where('id', $doc)->update(['uploaded_by' => $this->verifier->id, 'used_at' => now()]);
    $this->actingAs($this->verifier, 'sanctum')->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertStatus(409);
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('deleted_at'))->toBeNull();
});

it('imports routine santunan atomically and prevents duplicate imports', function () {
    $volunteer = bantuanUser('volunteer');
    $input = ['period' => '2026-11', 'volunteerId' => $volunteer->id, 'rows' => [
        ['recipientName' => 'Anak Impor', 'category' => 'orphan', 'amount' => 300000],
        ['recipientName' => 'Ibu Impor', 'category' => 'widow', 'amount' => 250000],
    ]];
    $url = '/api/v1/bantuan/santunan/imports';
    $this->actingAs($this->verifier, 'sanctum')->postJson($url, $input)->assertForbidden();
    $this->actingAs($this->treasurer, 'sanctum')->postJson($url, $input)->assertOk()->assertJsonPath('data.createdCount', 2);
    $this->assertDatabaseCount('bantuan_santunan', 2);
    $this->assertDatabaseHas('bantuan_santunan', ['category' => 'widow', 'frequency' => 'routine', 'transfer_status' => 'pending', 'distribution_status' => 'process']);
    $input['rows'] = [
        ['recipientName' => 'Penerima baru', 'category' => 'orphan', 'amount' => 100000],
        ['recipientName' => ' anak impor ', 'category' => 'orphan', 'amount' => 300000],
    ];
    $this->postJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('bantuan_santunan', 2);
    $this->assertDatabaseCount('bantuan_santunan_events', 2);
    $input['rows'][1]['amount'] = -1;
    $this->postJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('bantuan_santunan', 2);
    $input['volunteerId'] = $this->verifier->id;
    $this->postJson($url, $input)->assertUnprocessable();
});


it('matches imported verifier names to active volunteers and rolls back unknown or ambiguous names', function () {
    $one = bantuanUser('volunteer');
    $two = bantuanUser('volunteer');
    $one->forceFill(['name' => 'Petugas Satu'])->save();
    $two->forceFill(['name' => 'Petugas Dua'])->save();
    $input = ['period' => '2026-11', 'rows' => [
        ['recipientName' => 'Dummy Anak', 'category' => 'orphan', 'amount' => 300000, 'verifierName' => ' petugas  satu '],
        ['recipientName' => 'Dummy Ibu', 'category' => 'widow', 'amount' => 250000, 'verifierName' => 'Petugas Dua'],
    ]];
    $url = '/api/v1/bantuan/santunan/imports';
    $this->actingAs($this->treasurer, 'sanctum')->postJson($url, $input)->assertOk()->assertJsonPath('data.createdCount', 2);
    $this->assertDatabaseHas('bantuan_santunan', ['category' => 'orphan', 'volunteer_id' => $one->id]);
    $this->assertDatabaseHas('bantuan_santunan', ['category' => 'widow', 'volunteer_id' => $two->id]);
    $input['period'] = '2026-12';
    $input['rows'][1]['verifierName'] = 'Tidak Terdaftar';
    $this->postJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('bantuan_santunan', 2);
    $input['rows'][1]['verifierName'] = 'Petugas Dua';
    $two->forceFill(['is_active' => false])->save();
    $this->postJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('bantuan_santunan', 2);
    $two->forceFill(['is_active' => true, 'name' => 'Petugas Satu'])->save();
    $this->postJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('bantuan_santunan', 2);
});

it('lets only the assigned verifier reopen a pending survey for corrections without losing evidence', function (string $state) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $survey = bantuanSurvey();
    Application::findOrFail($id)->forceFill(['status'=>$state,'verifier_id'=>$this->verifier->id,'survey'=>$survey])->save();
    $doc = bantuanDoc($id, 'survey_front');
    $url='/api/v1/bantuan/applications/'.$id.'/actions/survey_revise';
    $this->actingAs(bantuanUser('verifier'), 'sanctum')->postJson($url,['version'=>1])->assertNotFound();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url,['version'=>1])->assertOk();
    $row=Application::findOrFail($id);
    expect($row->status)->toBe('survey_assigned')->and($row->survey)->toBe($survey);
    expect(DB::table('bantuan_documents')->where('id',$doc)->value('deleted_at'))->toBeNull();
    $this->postJson($url,['version'=>1])->assertConflict();
    $row->forceFill(['status'=>'approved'])->save();
    $this->postJson($url,['version'=>$row->version])->assertConflict();
})->with(['survey_cc_review','survey_submitted']);

it('summarizes locality from a full street address when region dropdowns were not filled', function () {
    expect(\App\Modules\Bantuan\Services\AddressSummary::make(['street'=>'Jl. Swadaya 3, RT.05/RW.11, Mekarsari, Kec. Cimanggis, Kota Depok, Jawa Barat 16452']))->toBe('Cimanggis, Depok');
    expect(\App\Modules\Bantuan\Services\AddressSummary::make(['street'=>'Jalan Mawar No. 12, Cileungsi, Bogor, Jawa Barat']))->toBe('Cileungsi, Bogor');
    expect(\App\Modules\Bantuan\Services\AddressSummary::make(['street'=>'Jalan Mawar No.12']))->toBe('');
});

it('lets a verifier correct their own submitted intake without changing its stage or another officers application', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['created_by' => $this->verifier->id, 'status' => 'review1'])->save();
    $input = [...bantuanInput(), 'version' => 1];
    $input['applicant']['problem'] = 'Perbaikan keterangan kebutuhan biaya pengobatan';
    $url = '/api/v1/bantuan/applications/'.$id;
    $this->actingAs($this->verifier, 'sanctum')->putJson($url, $input)->assertOk()->assertJsonPath('data.status', 'review1');
    expect($row->fresh()->applicant['problem'])->toBe($input['applicant']['problem']);
    $this->putJson($url, $input)->assertConflict();
    $this->actingAs(bantuanUser('verifier'), 'sanctum')->putJson($url, [...$input, 'version' => 2])->assertNotFound();
    $row->refresh()->forceFill(['status' => 'approved'])->save();
    $this->actingAs($this->verifier, 'sanctum')->putJson($url, [...$input, 'version' => 2])->assertConflict();
});


function bantuanOtherInput(): array
{
    return ['source' => 'online', 'program' => 'Lainnya', 'applicant' => [
        'intakeType' => 'other', 'name' => 'Ahmad Ketua RT', 'nik' => '3201011234567890',
        'street' => 'Jalan Melati RT 03, Cileungsi, Bogor', 'phone' => '081234567890',
        'reporterRelationship' => 'Ketua RT mewakili warga', 'otherCategory' => 'Sedekah air bersih',
        'customTitle' => 'Pemasangan tandon untuk 20 keluarga', 'problem' => 'Sumur warga mengering saat kemarau.',
        'customBudget' => 'Tandon 2000 liter dan pipa distribusi Rp5000000.',
    ]];
}

it('routes custom requests through assigned distributor and completes only after handover', function (bool $manual, string $creatorRole) {
    $requester = $creatorRole === 'call_center' ? $this->cc : bantuanUser('requester');
    $distributor = bantuanUser('volunteer');
    $row = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $url = '/api/v1/bantuan/applications/'.$row['id'].'/actions/';
    $this->postJson($url.'submit', ['version'=>1])->assertOk()->assertJsonPath('data.status','screening');
    $this->actingAs($this->cc,'sanctum')->postJson($url.'screen_pass',['version'=>2])->assertOk()->assertJsonPath('data.status','review2');
    $this->actingAs($this->approver,'sanctum')->postJson($url.'approve',['version'=>3,'amount'=>5000000])->assertOk()->assertJsonPath('data.status','approved');
    $this->actingAs($this->fund,'sanctum')->postJson($url.'fund_submit',['version'=>4])->assertConflict();
    $this->actingAs($this->cc,'sanctum')->postJson($url.'assign_distributor',['version'=>4,'distributionType'=>'verifier','distributorId'=>$distributor->id])->assertOk()->assertJsonPath('data.status','fund_ready');
    $this->actingAs($this->fund,'sanctum')->postJson($url.'fund_submit',['version'=>5])->assertOk();
    $this->postJson($url.'fund_approve',['version'=>6])->assertOk();
    $transfer=['version'=>7,'transferDate'=>now()->toDateString(),'transferAmount'=>5000000,'account'=>'1234567890','bank'=>'Bank Syariah Indonesia','recipientName'=>$distributor->name,'recipientRelationship'=>'Penyalur bantuan'];
    $this->actingAs($this->treasurer,'sanctum');
    if ($manual) {
        $this->postJson('/api/v1/bantuan/batch', [...$transfer, 'action'=>'disburse', 'totalAmount'=>5000000,
            'items'=>[['id'=>$row['id'],'version'=>7,'transferAmount'=>5000000]]])->assertOk()->assertJsonPath('data.0.status','disbursed');
    } else $this->postJson($url.'disburse',$transfer)->assertOk()->assertJsonPath('data.status','disbursed');
    expect(Application::findOrFail($row['id'])->completed_at)->toBeNull();
    $handover=['version'=>8,'handover'=>['method'=>'tunai','date'=>now()->toDateString(),'amount'=>5000000,'notes'=>'Bantuan air bersih telah diterima warga.']];
    $this->actingAs(bantuanUser('volunteer'),'sanctum')->postJson($url.'handover',$handover)->assertNotFound();
    $this->actingAs($distributor,'sanctum')->getJson('/api/v1/bantuan/applications?task=distribution')->assertOk()->assertJsonPath('total',1);
    $this->postJson($url.'handover',$handover)->assertUnprocessable();
    bantuanDoc($row['id'],'handover'); bantuanDoc($row['id'],'certificate');
    if ($manual) {
        $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications/'.$row['id'].'/manual-processes',[
            ...$handover,'action'=>'handover','manual'=>['actorId'=>$distributor->id,'channel'=>'whatsapp','date'=>now()->toDateString(),'note'=>'Laporan dan bukti diterima dari penyalur.'],
        ])->assertOk()->assertJsonPath('data.status','completed');
        expect(Application::findOrFail($row['id'])->manual_process['last']['actorId'])->toBe($distributor->id);
        expect(Application::findOrFail($row['id'])->manual_process['last']['recordedBy'])->toBe($this->cc->id);
    } else $this->postJson($url.'handover',$handover)->assertOk()->assertJsonPath('data.status','completed');
    expect(Application::findOrFail($row['id'])->distributor_id)->toBe($distributor->id);
})->with([[false,'requester'],[true,'requester'],[false,'call_center']]);

it('validates other application fields and prevents changing its route after submission', function () {
    $input = bantuanOtherInput();
    unset($input['applicant']['customBudget']);
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertUnprocessable();
    $row = $this->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $this->postJson('/api/v1/bantuan/applications/'.$row['id'].'/actions/submit', ['version' => 1])->assertOk();
    $this->putJson('/api/v1/bantuan/applications/'.$row['id'], [...bantuanInput(), 'version' => 2])->assertConflict();
    $this->actingAs($this->verifier, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$row['id'].'/actions/screen_pass', ['version' => 2])->assertNotFound();
});


it('accepts private PDF Word and text attachments over the former 2 MB limit', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $docx = base64_decode('UEsDBBQAAAAIAHNIbV3mdcR+0gAAAIsBAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbH2QvVLDMAzHX8XnlasVGBh6SToAKzD0BXSOkvjw11luad++Sls6cIVR+n/8ZLebQ/BqT4Vdip1+NI3e9O32mImVKJE7Pdea1wBsZwrIJmWKooypBKwylgky2i+cCJ6a5hlsipViXdWlQ/ftK42481W9HWR9oRTyrNXLxbiwOo05e2exig77OPyirK4EI8mzh2eX+UEMGu4SFuVvwDX3Ic8ubiD1iaW+YxAXfKcywJDsLkjS/F9z5840js7SLb+05ZIsMbs4BW9uSkAXf+6H83f3J1BLAwQUAAAACABzSG1dXzOVUpUAAAAHAQAACwAAAF9yZWxzLy5yZWxzjc87DsIwDAbgq0Q+QJ0yMKCmXVi6Ii4QJW5T0TzkhNftycBAEQOjf//6LHfDw6/iRpyXGBS0jYSh70606lKD7JaURW2ErMCVkg6I2TjyOjcxUaibKbLXpY48Y9LmomfCnZR75E8DtqYYrQIebQvi/Ez0jx2naTF0jObqKZQfJ74aVdY8U1Fwj2zRvuOmsoB9h5sX+xdQSwMEFAAAAAgAc0htXb1LXcuPAAAAwwAAABEAAAB3b3JkL2RvY3VtZW50LnhtbEWOUQ6DMAxDr1L1AITtYx8I2BV2hQAdVKJJlZSx3X6EfeznWZYty+39nVb3CqKRqfOXqvb3vt2bicctBSruiEmbvfNLKbkB0HEJCbXiHOjIniwJy2Flhp1lysJjUI00pxWudX2DhJG8TQ48fUyzQQylfwhnVlzdgFQ2JIdR3GBvlqoFaxjlZD75W4H/w/4LUEsBAhQAFAAAAAgAc0htXeZ1xH7SAAAAiwEAABMAAAAAAAAAAAAAAIABAAAAAFtDb250ZW50X1R5cGVzXS54bWxQSwECFAAUAAAACABzSG1dXzOVUpUAAAAHAQAACwAAAAAAAAAAAAAAgAEDAQAAX3JlbHMvLnJlbHNQSwECFAAUAAAACABzSG1dvUtdy48AAADDAAAAEQAAAAAAAAAAAAAAgAHBAQAAd29yZC9kb2N1bWVudC54bWxQSwUGAAAAAAMAAwC5AAAAfwIAAAAA');
    foreach ([['proposal.pdf', "%PDF-1.4\n".str_repeat(' ', 3 * 1024 * 1024)."\n%%EOF", 'application/pdf'],
        ['proposal.docx', $docx, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ['rincian.txt', 'Kebutuhan tandon dan pipa distribusi.', 'text/plain']] as [$name, $bytes, $mime]) {
        $source = UploadedFile::fake()->createWithContent($name, $bytes);
        $actual = new UploadedFile($source->getRealPath(), $name, null, null, true);
        $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
            'kind' => 'supporting', 'file' => $actual, 'caption' => 'Dokumen pendukung',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertHeader('Content-Type', $mime === 'text/plain' ? 'text/plain; charset=utf-8' : $mime)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs(bantuanUser('verifier'), 'sanctum')->get('/api/v1/bantuan/documents/'.$doc)->assertNotFound();
        $this->actingAs($this->cc, 'sanctum');
    }
    $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'supporting',
        'file' => UploadedFile::fake()->createWithContent('terlalu-besar.pdf', "%PDF-1.4\n".str_repeat(' ', 10 * 1024 * 1024))], ['Accept' => 'application/json'])->assertUnprocessable();
    foreach (['script.php', 'script.html', 'script.pdf'] as $name) {
        $source = UploadedFile::fake()->createWithContent($name, '<html><script>alert(1)</script></html>');
        $actual = new UploadedFile($source->getRealPath(), $name, null, null, true);
        $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'supporting',
            'file' => $actual], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $download = $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($download->headers->get('Content-Disposition'))->toStartWith('attachment;');
        expect($download->headers->get('Content-Security-Policy'))->toContain('sandbox');
    }
});


it('validates survey family details rent and sunnah before forwarding', function (string $case, string $field) {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    $applicant=Application::findOrFail($id)->applicant;
    $survey=bantuanSurvey();
    if($case==='missing-sunnah')unset($survey['sunnahKnowledge']);
    if($case==='invalid-sunnah')$survey['sunnahKnowledge']='Mungkin';
    if($case==='missing-dependents')unset($applicant['dependents']);
    if($case==='text-dependents')$applicant['dependents']='2 orang';
    if($case==='count-mismatch')$applicant['dependentCount']=3;
    if($case==='incomplete-dependent')unset($applicant['dependents'][0]['relationship']);
    if(str_starts_with($case,'rent-')){$applicant['housing']='Kontrak / sewa';$applicant['rent']=500000;$applicant['rentPeriod']='bulan';}
    if($case==='rent-missing')unset($applicant['rent']);
    if($case==='rent-zero')$applicant['rent']=0;
    if($case==='rent-period')unset($applicant['rentPeriod']);
    Application::findOrFail($id)->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id,'applicant'=>$applicant])->save();
    foreach(['ktp','kk','survey_recipient','survey_front','survey_inside','survey_inside','survey_environment'] as $kind)bantuanDoc($id,$kind);
    $this->actingAs($this->verifier,'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit',['version'=>1,'survey'=>$survey])
        ->assertUnprocessable()->assertJsonValidationErrors($field,'error.details');
    expect(Application::findOrFail($id)->status)->toBe('survey_assigned');
    expect(Application::findOrFail($id)->version)->toBe(1);
})->with([
    ['missing-sunnah','survey.sunnahKnowledge'],['invalid-sunnah','survey.sunnahKnowledge'],
    ['missing-dependents','applicant.dependents'],['text-dependents','applicant.dependents'],['count-mismatch','applicant.dependents'],
    ['incomplete-dependent','applicant.dependents.0.relationship'],['rent-missing','applicant.rent'],['rent-zero','applicant.rent'],['rent-period','applicant.rentPeriod'],
]);

it('preserves rent from intake and shows sunnah and family data to approver',function(string $knowledge){
    $input=bantuanInput();$input['applicant']['housing']='Sewa';$input['applicant']['rent']=750000;$input['applicant']['rentPeriod']='bulan';
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',$input)->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>'survey_assigned','verifier_id'=>$this->verifier->id])->save();
    foreach(['ktp','kk','survey_recipient','survey_front','survey_inside','survey_inside','survey_environment'] as $kind)bantuanDoc($id,$kind);
    $survey=[...bantuanSurvey(),'sunnahKnowledge'=>$knowledge];
    $this->actingAs($this->verifier,'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_submit',['version'=>1,'survey'=>$survey])->assertOk();
    $this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/survey_review_submit',['version'=>2])->assertOk();
    $this->actingAs($this->approver,'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()
        ->assertJsonPath('data.survey.sunnahKnowledge',$knowledge)->assertJsonPath('data.applicant.rent',750000)
        ->assertJsonPath('data.applicant.rentPeriod','bulan')->assertJsonCount(2,'data.applicant.dependents');
})->with(['Ya','Tidak','Sudah mulai']);


it('lets an independent approver correct the amount before funding submission with audit and version locking', function (string $status) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>$status,'amount'=>1000000,'verifier_id'=>$this->verifier->id,'distributor_id'=>$this->verifier->id,'distribution_type'=>'verifier'])->save();
    $url='/api/v1/bantuan/applications/'.$id.'/actions/revise_amount';
    $body=['version'=>1,'amount'=>1500000,'reason'=>'Koreksi berdasarkan hasil pemeriksaan kebutuhan'];
    $this->actingAs($this->cc,'sanctum')->postJson($url,$body)->assertForbidden();
    $this->actingAs($this->approver,'sanctum')->postJson($url,array_diff_key($body,['reason'=>true]))->assertUnprocessable();
    $this->postJson($url,$body)->assertOk()->assertJsonPath('data.amount',1500000)->assertJsonPath('data.status',$status);
    $this->postJson($url,$body)->assertConflict();
    $event=DB::table('bantuan_events')->where('application_id',$id)->where('action','revise_amount')->first();
    $details=json_decode(Crypt::decryptString($event->details),true);
    expect($details['previousAmount'])->toBe(1000000)->and($details['amount'])->toBe(1500000);
    $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->assertJsonFragment(['previousAmount'=>1000000,'amount'=>1500000]);
})->with(['approved','fund_ready']);

it('locks approver amount correction once funding has been submitted', function (string $status) {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status'=>$status,'amount'=>1000000])->save();
    $this->actingAs($this->approver,'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/revise_amount',['version'=>1,'amount'=>2000000,'reason'=>'Koreksi kebutuhan pemohon'])->assertConflict();
    expect(Application::findOrFail($id)->amount)->toBe(1000000);
})->with(['fund_submitted','fund_approved','disbursed','completed']);

it('only permits module admins to correct completed records and preserves evidence with an audit trail', function () {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    $row=Application::findOrFail($id);
    $row->forceFill(['status'=>'completed','amount'=>1000000,'verifier_id'=>$this->verifier->id,'distributor_id'=>$this->verifier->id,'distribution_type'=>'verifier','disbursed_at'=>now()->subDay(),'completed_at'=>now()])->save();
    $document=bantuanDoc($id,'handover');
    $body=['version'=>1,'confirmation'=>$row->number,'status'=>'completed','amount'=>1250000,'reason'=>'Koreksi nominal sesuai bukti penyerahan asli','verifierId'=>$this->verifier->id,'distributorId'=>$this->verifier->id,'disbursedAt'=>now()->subDay()->toDateString(),'completedAt'=>now()->toDateString(),'survey'=>['sunnahKnowledge'=>'Ya','needs'=>'Kebutuhan dikoreksi']];
    $url='/api/v1/bantuan/applications/'.$id.'/admin-correction';
    $this->putJson($url,$body)->assertForbidden();
    $admin=bantuanUser('admin');
    $this->actingAs($admin,'sanctum')->putJson($url,[...$body,'confirmation'=>'wrong'])->assertUnprocessable();
    $this->putJson($url,$body)->assertOk();
    expect(Application::findOrFail($id)->amount)->toBe(1250000);
    expect(DB::table('bantuan_documents')->where('id',$document)->value('deleted_at'))->toBeNull();
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','admin_correct')->exists())->toBeTrue();
    $this->putJson($url,$body)->assertConflict();
});


it('requires explicit group cancellation for admin correction and preserves all funding snapshots', function () {
    $ids=[];
    foreach (range(1,2) as $i) {
        $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status'=>'fund_ready','amount'=>1000000,'distributor_id'=>$this->verifier->id,'distribution_type'=>'verifier'])->save();$ids[]=$id;
    }
    $group=$this->actingAs($this->fund,'sanctum')->postJson('/api/v1/bantuan/funding-requests',['title'=>'Grup koreksi','items'=>array_map(fn($id)=>['id'=>$id,'version'=>1],$ids)])->assertCreated()->json('data');
    $row=Application::findOrFail($ids[0]);
    $input=['version'=>2,'status'=>'fund_ready','amount'=>1500000,'distributorId'=>$this->verifier->id,'reason'=>'Koreksi nominal berdasarkan dokumen asli','confirmation'=>$row->number];
    $url='/api/v1/bantuan/applications/'.$row->id.'/admin-correction';
    $admin=bantuanUser('admin');
    $this->actingAs($admin,'sanctum')->putJson($url,$input)->assertConflict();
    $this->putJson($url,[...$input,'releaseFundingGroup'=>true])->assertOk();
    expect(Application::findOrFail($ids[0])->amount)->toBe(1500000)->and(Application::findOrFail($ids[1])->status)->toBe('fund_ready');
    expect(DB::table('bantuan_funding_requests')->where('id',$group['id'])->value('total_amount'))->toBe(2000000);
    expect(DB::table('bantuan_funding_requests')->where('id',$group['id'])->value('status'))->toBe('rejected');
    expect(DB::table('bantuan_funding_request_items')->where('funding_request_id',$group['id'])->whereNotNull('active_application_id')->count())->toBe(0);
    $this->actingAs($this->fund,'sanctum')->postJson('/api/v1/bantuan/funding-requests/'.$group['id'].'/decision',['version'=>1,'decision'=>'approved','items'=>array_map(fn($id)=>['id'=>$id,'version'=>2],$ids)])->assertConflict();
});

it('lets superadmin correct status with required financial dates and keeps closed evidence editable', function () {
    $id=$this->actingAs($this->cc,'sanctum')->postJson('/api/v1/bantuan/applications',bantuanInput())->assertCreated()->json('data.id');
    $row=Application::findOrFail($id);$doc=bantuanDoc($id,'ktp');
    DB::table('bantuan_documents')->where('id',$doc)->update(['used_at'=>now()]);
    $admin=bantuanUser('admin');$admin->forceFill(['is_superadmin'=>true])->save();
    $input=['version'=>1,'confirmation'=>$row->number,'status'=>'completed','amount'=>1500000,'distributorId'=>$this->verifier->id,'reason'=>'Koreksi proses sesuai dokumen penyaluran'];
    $url='/api/v1/bantuan/applications/'.$id.'/admin-correction';
    $this->actingAs($admin,'sanctum')->putJson($url,$input)->assertUnprocessable();
    $this->putJson($url,[...$input,'disbursedAt'=>now()->subDay()->toDateString(),'completedAt'=>now()->toDateString()])->assertOk();
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    expect(DB::table('bantuan_documents')->where('id',$doc)->value('deleted_at'))->not->toBeNull();
    expect(Application::findOrFail($id)->status)->toBe('completed');
});


it('imports expanded programs and explicit verifier corrections without guessing identities', function () {
    $person = bantuanUser('volunteer');
    $person->forceFill(['name' => 'Petugas Penyalur'])->save();
    $rows = [];
    foreach (['orphan', 'tahfidz', 'education', 'general'] as $category) {
        foreach (['routine', 'non_routine'] as $frequency) {
            $rows[] = ['recipientName' => 'Penerima '.$category, 'category' => $category, 'frequency' => $frequency, 'amount' => 10000, 'verifierName' => 'Petgas Penyalr', 'verifierId' => $person->id];
        }
    }
    $url = '/api/v1/bantuan/santunan/imports';
    $this->actingAs($this->treasurer, 'sanctum')->postJson($url, ['period' => '2026-11', 'rows' => $rows])->assertOk()->assertJsonPath('data.createdCount', 8);
    $this->postJson($url, ['period' => '2026-11', 'rows' => $rows])->assertUnprocessable();
    expect(DB::table('bantuan_santunan')->count())->toBe(8);
    $rows[0]['verifierId'] = $this->verifier->id;
    $this->postJson($url, ['period' => '2026-12', 'rows' => $rows])->assertUnprocessable();
    unset($rows[0]['verifierId']);
    $this->postJson($url, ['period' => '2026-12', 'rows' => $rows])->assertUnprocessable();
    $rows[0]['verifierId'] = $person->id;
    $person->forceFill(['is_active' => false])->save();
    $this->postJson($url, ['period' => '2026-12', 'rows' => $rows])->assertUnprocessable();
    expect(DB::table('bantuan_santunan')->count())->toBe(8);
});

it('gives only the selected santunan companion access and revokes it without changing the owner', function (string $role) {
    $owner = bantuanUser('volunteer');
    $helper = bantuanUser($role);
    $outsider = bantuanUser($role);
    $id = $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/santunan', [
        'frequency' => 'routine', 'category' => 'education', 'period' => '2026-11',
        'recipientName' => 'Penerima QA', 'volunteerId' => $owner->id, 'amount' => 10000,
    ])->assertCreated()->json('data.id');
    $url = '/api/v1/bantuan/santunan/'.$id;
    $this->actingAs($helper, 'sanctum')->getJson('/api/v1/bantuan/santunan')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson($url.'/companion', ['version' => 1, 'companionId' => $helper->id])->assertForbidden();
    $this->actingAs($this->treasurer, 'sanctum')->putJson($url.'/companion', ['version' => 1, 'companionId' => $helper->id])->assertOk()->assertJsonPath('data.volunteerId', $owner->id);
    $this->putJson($url.'/companion', ['version' => 1, 'companionId' => null])->assertConflict();
    $this->putJson($url.'/companion', ['version' => 2, 'companionId' => $owner->id])->assertUnprocessable();
    $this->putJson($url.'/companion', ['version' => 2, 'companionId' => $this->treasurer->id])->assertUnprocessable();
    $this->putJson($url.'/companion', ['version' => 2, 'companionId' => $helper->id, 'volunteerId' => $helper->id])->assertUnprocessable();
    $this->postJson($url.'/transferred', ['version' => 2, 'transferredAt' => now()->toDateString()])->assertOk();
    $this->actingAs($helper, 'sanctum')->postJson($url.'/transferred', ['version' => 3, 'transferredAt' => now()->toDateString()])->assertForbidden();
    $this->getJson('/api/v1/bantuan/santunan')->assertOk()->assertJsonCount(1, 'data');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j3XcAAAAASUVORK5CYII=');
    $doc = $this->post($url.'/documents', ['kind' => 'aid_paper', 'file' => UploadedFile::fake()->createWithContent('photo.png', $png)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $this->get('/api/v1/bantuan/santunan-documents/'.$doc)->assertOk();
    $this->actingAs($outsider, 'sanctum')->get('/api/v1/bantuan/santunan-documents/'.$doc)->assertNotFound();
    $this->post($url.'/documents', ['kind' => 'recipient_photo', 'file' => UploadedFile::fake()->createWithContent('photo.png', $png)], ['Accept' => 'application/json'])->assertNotFound();
    $this->actingAs($this->treasurer, 'sanctum')->putJson($url.'/companion', ['version' => 3, 'companionId' => null])->assertOk();
    $this->actingAs($helper, 'sanctum')->get('/api/v1/bantuan/santunan-documents/'.$doc)->assertNotFound();
    $this->getJson('/api/v1/bantuan/santunan')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->treasurer, 'sanctum')->putJson($url.'/companion', ['version' => 4, 'companionId' => $helper->id])->assertOk();
    $this->actingAs($helper, 'sanctum')->post($url.'/documents', ['kind' => 'recipient_photo', 'file' => UploadedFile::fake()->createWithContent('photo.png', $png)], ['Accept' => 'application/json'])->assertCreated();
    $this->postJson($url.'/complete', ['version' => 5, 'distributionDate' => now()->toDateString(), 'location' => 'Lokasi QA', 'recipient' => 'Penerima QA', 'description' => 'Bantuan telah diserahkan.'])->assertOk();
    expect(DB::table('bantuan_santunan')->where('id', $id)->value('volunteer_id'))->toBe($owner->id);
    expect(DB::table('bantuan_santunan')->where('id', $id)->value('completed_by'))->toBe($helper->id);
    expect(DB::table('bantuan_santunan_documents')->where('id', $doc)->value('uploaded_by'))->toBe($helper->id);
    $this->actingAs($this->treasurer, 'sanctum')->putJson($url.'/companion', ['version' => 6, 'companionId' => null])->assertConflict();
    $this->postJson('/api/v1/bantuan/santunan/periods', ['sourcePeriod' => '2026-11'])->assertCreated();
    expect(DB::table('bantuan_santunan')->whereDate('period', '2026-12-01')->value('companion_id'))->toBeNull();
})->with(['verifier', 'volunteer']);
it('allows multiple optional handover supporting photos for the assigned distributor and keeps them in the report', function () {
    Storage::fake('local');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'disbursed', 'distribution_type' => 'verifier', 'distributor_id' => $this->verifier->id, 'amount' => 1000000])->save();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
    foreach (['Sudut pertama', 'Sudut kedua'] as $caption) {
        $this->actingAs($this->verifier, 'sanctum')->post('/api/v1/bantuan/applications/'.$id.'/documents', ['kind' => 'handover_supporting', 'caption' => $caption, 'file' => UploadedFile::fake()->createWithContent('pendukung.png', $png)], ['Accept' => 'application/json'])->assertCreated();
    }
    expect(DB::table('bantuan_documents')->where('application_id', $id)->where('kind', 'handover_supporting')->count())->toBe(2);
    bantuanDoc($id, 'handover'); bantuanDoc($id, 'certificate');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/handover', ['version' => 1, 'handover' => ['method' => 'tunai', 'date' => now()->toDateString(), 'amount' => 1000000]])->assertOk()->assertJsonPath('data.status', 'completed');
    $docs = $this->getJson('/api/v1/bantuan/applications/'.$id)->assertOk()->json('data.documents');
    expect(collect($docs)->where('kind', 'handover_supporting')->pluck('caption')->all())->toEqualCanonicalizing(['Sudut pertama', 'Sudut kedua']);
});


it('requires previous aid details on final validation but permits incomplete drafts', function () {
    $intake = app(\App\Modules\Bantuan\Services\Intake::class);
    $input = bantuanInput();
    $input['applicant']['previousAid'] = true;
    foreach (['', '   '] as $notes) {
        $input['applicant']['previousAidNotes'] = $notes;
        try {
            $intake->validateApplicant(\Illuminate\Http\Request::create('/', 'POST', $input));
            $this->fail('Missing previous aid details must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            expect($error->errors())->toHaveKey('applicant.previousAidNotes');
        }
    }
    $input['applicant']['previousAidNotes'] = '';
    expect($intake->validateApplicant(\Illuminate\Http\Request::create('/', 'POST', $input), true)['previousAid'])->toBeTrue();
    $input['applicant']['previousAid'] = false;
    expect($intake->validateApplicant(\Illuminate\Http\Request::create('/', 'POST', $input))['previousAid'])->toBeFalse();
    $input['applicant']['previousAid'] = true;
    $input['applicant']['previousAidNotes'] = 'Januari 2026: sembako senilai Rp 300.000 dari LAZSIP melalui Pak Ahmad, sekali.';
    expect($intake->validateApplicant(\Illuminate\Http\Request::create('/', 'POST', $input))['previousAidNotes'])->toBe($input['applicant']['previousAidNotes']);
});


it('notifies Call Center once on new submission while preserving approver recipients', function (string $source) {
    $requester = bantuanUser('requester');
    $surveyApprover = bantuanUser('survey_approver');
    $secondCc = bantuanUser('call_center');
    bantuanRoles($secondCc, ['call_center', 'approver']);
    $input = [...bantuanInput(), 'source' => $source, 'draft' => true];
    $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->count())->toBe(0);
    if ($source === 'walk_in') { bantuanDoc($id, 'ktp'); bantuanDoc($id, 'face'); }
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/submit';
    $this->postJson($url, ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    foreach ([$this->cc, $secondCc, $this->approver, $surveyApprover] as $recipient) {
        expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $recipient->id)->count())->toBe(1);
    }
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->verifier->id)->count())->toBe(0);
    $count = DB::table('bantuan_notifications')->where('application_id', $id)->count();
    $this->postJson($url, ['version' => 1])->assertConflict();
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->count())->toBe($count);
})->with(['online', 'walk_in']);

it('notifies other Call Center accounts when Call Center submits a new application', function () {
    $otherCc = bantuanUser('call_center');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $otherCc->id)->count())->toBe(1);
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->cc->id)->count())->toBe(0);
});


it('preserves irregular income descriptions and legacy amounts for approver review', function ($income) {
    $input = bantuanInput();
    $input['applicant']['income'] = $income;
    $input['applicant']['incomePeriod'] = 'hari';
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk();
    expect(Application::findOrFail($id)->applicant['income'])->toBe($income);
    $this->actingAs($this->approver, 'sanctum')->getJson('/api/v1/bantuan/applications/'.$id)
        ->assertOk()->assertJsonPath('data.applicant.income', $income)->assertJsonPath('data.applicant.incomePeriod', 'hari');
})->with(['50.000 sampai 60.000', 'Rp 50.000–60.000, tidak menentu', 'Tidak ada penghasilan tetap', 1000000, 0]);

it('rejects missing oversized or structured income values', function ($income) {
    $input = bantuanInput();
    $input['applicant']['income'] = $income;
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertUnprocessable();
})->with(['', str_repeat('x', 1001), [['min' => 50000, 'max' => 60000]], -1]);

function bantuanDisbursementItems($test): array
{
    $items = [];
    foreach ([$test->verifier, bantuanUser('volunteer')] as $index => $distributor) {
        $id = $test->actingAs($test->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
        Application::findOrFail($id)->forceFill(['status' => 'fund_approved', 'amount' => 1000000,
            'distribution_type' => 'verifier', 'distributor_id' => $distributor->id])->save();
        $items[] = ['id' => $id, 'version' => 1, 'transferAmount' => 1000000, 'bank' => 'Bank '.$index,
            'account' => '00123'.$index, 'recipientName' => $distributor->name, 'recipientRelationship' => 'Penyalur '.$index];
    }
    return collect($items)->sortBy('id')->values()->all();
}

it('records mass disbursements for different recipients with dates audit and notifications', function (string $role) {
    $items = bantuanDisbursementItems($this);
    $date = now()->subDay()->toDateString();
    $actor = $role === 'admin' ? bantuanUser('admin') : $this->treasurer;
    $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/disbursements', ['transferDate' => $date, 'items' => array_reverse($items)])
        ->assertOk()->assertJsonPath('data.count', 2)->assertJsonCount(2, 'data.items');
    foreach ($items as $item) {
        $row = Application::findOrFail($item['id']);
        expect($row->status)->toBe('disbursed')->and($row->version)->toBe(2)->and($row->disbursed_at->toDateString())->toBe($date);
        $expected = array_diff_key($item, array_flip(['id', 'version'])) + ['transferDate' => $date];
        expect($row->manual_process['transferRecipient'])->toEqual($expected);
        $event = DB::table('bantuan_events')->where('application_id', $row->id)->where('action', 'disburse')->first();
        expect($event->actor_id)->toBe($actor->id)->and($event->actor_role)->toBe($role)
            ->and(json_decode(Crypt::decryptString($event->details), true)['transfer'])->toEqual($expected);
        $this->assertDatabaseHas('bantuan_notifications', ['application_id' => $row->id, 'user_id' => $row->distributor_id]);
        $this->getJson('/api/v1/bantuan/applications/'.$row->id)->assertOk()->assertJsonPath('data.manualProcess.transferRecipient.account', $item['account']);
    }
})->with(['treasurer', 'admin']);

it('rolls back every mass disbursement on invalid state amount version or role', function (string $failure, int $status) {
    $items = bantuanDisbursementItems($this);
    $last = $items[1]['id'];
    if ($failure === 'stale') $items[1]['version'] = 2;
    if ($failure === 'amount') $items[1]['transferAmount'] = 999;
    if ($failure === 'status') Application::findOrFail($last)->forceFill(['status' => 'fund_submitted'])->save();
    $proof = bantuanDoc($items[0]['id'], 'transfer');
    $events = DB::table('bantuan_events')->count();
    $notifications = DB::table('bantuan_notifications')->count();
    $this->actingAs($failure === 'role' ? $this->cc : $this->treasurer, 'sanctum')
        ->postJson('/api/v1/bantuan/disbursements', ['transferDate' => now()->toDateString(), 'items' => $items])->assertStatus($status);
    foreach ($items as $item) {
        $row = Application::findOrFail($item['id']);
        expect($row->version)->toBe(1)->and($row->disbursed_at)->toBeNull()->and($row->manual_process['transferRecipient'] ?? null)->toBeNull();
    }
    expect(DB::table('bantuan_events')->count())->toBe($events)->and(DB::table('bantuan_notifications')->count())->toBe($notifications)
        ->and(DB::table('bantuan_documents')->where('id', $proof)->value('used_at'))->toBeNull();
})->with([['stale',409], ['amount',422], ['status',409], ['role',403]]);

it('consumes available fresh proof for other mass disbursements', function () {
    $items = bantuanDisbursementItems($this);
    $row = Application::findOrFail($items[1]['id']);
    $row->forceFill(['applicant' => [...$row->applicant, 'intakeType' => 'other']])->save();
    $doc = bantuanDoc($row->id, 'transfer');
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/disbursements', ['transferDate' => now()->toDateString(), 'items' => $items])->assertOk();
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('used_at'))->not->toBeNull();
    expect($row->fresh()->status)->toBe('disbursed')->and($row->fresh()->manual_process['transferRecipient']['bank'])->toBe($items[1]['bank']);
});

it('validates all mass disbursement recipients and batch bounds before writing', function (string $invalid) {
    $items = bantuanDisbursementItems($this);
    if ($invalid === 'empty') $items = [];
    elseif ($invalid === 'duplicate') $items[1]['id'] = strtoupper($items[0]['id']);
    elseif ($invalid === 'limit') $items = array_fill(0, 51, $items[0]);
    else $items[1][$invalid] = str_repeat('x', 192);
    $events = DB::table('bantuan_events')->count();
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/disbursements', ['transferDate' => now()->toDateString(), 'items' => $items])->assertUnprocessable();
    expect(DB::table('bantuan_events')->count())->toBe($events);
})->with(['empty', 'duplicate', 'limit', 'bank', 'account', 'recipientName', 'recipientRelationship']);


it('defaults optional disbursement details without proof for every intake', function (bool $other, bool $bulk, string $details) {
    $items = bantuanDisbursementItems($this);
    $row = Application::findOrFail($items[0]['id']);
    if ($other) $row->forceFill(['applicant' => [...$row->applicant, 'intakeType' => 'other']])->save();
    $input = ['version' => 1];
    if ($details !== 'absent') foreach (['transferDate', 'transferAmount', 'account', 'bank', 'recipientName', 'recipientRelationship'] as $field) {
        $input[$field] = $details === 'null' ? null : '';
    }
    $this->actingAs($this->treasurer, 'sanctum');
    if ($bulk) {
        $date = array_key_exists('transferDate', $input) ? ['transferDate' => $input['transferDate']] : [];
        unset($input['transferDate']);
        $this->postJson('/api/v1/bantuan/disbursements', [...$date, 'items' => [['id' => $row->id, ...$input]]])->assertOk()->assertJsonPath('data.count', 1);
    } else $this->postJson('/api/v1/bantuan/applications/'.$row->id.'/actions/disburse', $input)->assertOk();
    $row->refresh();
    expect($row->status)->toBe('disbursed')->and($row->amount)->toBe(1000000)
        ->and($row->disbursed_at->toDateString())->toBe(now()->toDateString())->and($row->completed_at)->toBeNull();
    $event = DB::table('bantuan_events')->where('application_id', $row->id)->where('action', 'disburse')->first();
    $transfer = json_decode(Crypt::decryptString($event->details), true)['transfer'];
    expect($transfer['transferDate'])->toBe(now()->toDateString())->and($transfer['transferAmount'])->toBe(1000000);
    if ($details === 'absent') expect($row->manual_process['transferRecipient'] ?? null)->toBeNull();
    else foreach (['account', 'bank', 'recipientName', 'recipientRelationship'] as $field) expect($row->manual_process['transferRecipient'][$field])->toBeNull();
})->with([false, true])->with([false, true])->with(['absent', 'null', 'blank']);

it('rejects invalid supplied optional disbursement values atomically', function (bool $bulk, string $field, mixed $value) {
    $items = bantuanDisbursementItems($this);
    $row = Application::findOrFail($items[0]['id']);
    $input = ['version' => 1, $field => $value];
    $this->actingAs($this->treasurer, 'sanctum');
    if ($bulk) {
        $date = $field === 'transferDate' ? ['transferDate' => $value] : [];
        unset($input['transferDate']);
        $this->postJson('/api/v1/bantuan/disbursements', [...$date, 'items' => [['id' => $row->id, ...$input]]])->assertUnprocessable();
    } else $this->postJson('/api/v1/bantuan/applications/'.$row->id.'/actions/disburse', $input)->assertUnprocessable();
    expect($row->fresh()->status)->toBe('fund_approved')->and($row->fresh()->version)->toBe(1);
})->with([false, true])->with([
    ['transferDate', 'not-a-date'], ['transferDate', '2999-01-01'],
    ['transferAmount', 0], ['transferAmount', -1], ['transferAmount', 1.5], ['transferAmount', 999],
    ['account', []], ['bank', 123], ['recipientName', str_repeat('x', 192)], ['recipientRelationship', []],
]);


it('allows other disbursement with only previously consumed transfer evidence', function () {
    $items = bantuanDisbursementItems($this);
    $row = Application::findOrFail($items[0]['id']);
    $row->forceFill(['applicant' => [...$row->applicant, 'intakeType' => 'other']])->save();
    $doc = bantuanDoc($row->id, 'transfer');
    $used = now()->subDay()->format('Y-m-d H:i:s');
    DB::table('bantuan_documents')->where('id', $doc)->update(['used_at' => $used]);
    $this->actingAs($this->treasurer, 'sanctum')->postJson('/api/v1/bantuan/disbursements', [
        'items' => [['id' => $row->id, 'version' => 1]],
    ])->assertOk()->assertJsonPath('data.count', 1);
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('used_at'))->toBe($used);
});

it('accepts large and custom application page sizes while enforcing bounded pagination', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $original = Application::findOrFail($id);
    for ($i = 0; $i < 12; $i++) {
        $copy = $original->replicate();
        $copy->forceFill(['id' => (string) Str::uuid(), 'number' => 'BNT-PAGE-'.$i])->save();
    }
    foreach ([100, 137, 500] as $size) {
        $this->getJson('/api/v1/bantuan/applications?perPage='.$size)->assertOk()
            ->assertJsonPath('per_page', $size)->assertJsonPath('total', 13)->assertJsonCount(13, 'data');
    }
    $first = $this->getJson('/api/v1/bantuan/applications?perPage=7&page=1')->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('last_page', 2)->json('data');
    $second = $this->getJson('/api/v1/bantuan/applications?perPage=7&page=2')->assertOk()->assertJsonCount(6, 'data')->json('data');
    expect(array_intersect(array_column($first, 'id'), array_column($second, 'id')))->toBe([]);
    foreach (['0', '501', '-1', '1.5', 'abc'] as $size) {
        $this->getJson('/api/v1/bantuan/applications?perPage='.$size)->assertUnprocessable();
    }
    $this->actingAs($this->verifier, 'sanctum')->getJson('/api/v1/bantuan/applications?perPage=500')->assertOk()->assertJsonCount(0, 'data');
});


it('lets stage-one decision makers correct and reconsider a rejected intake with an audit trail', function (string $role) {
    $actor = bantuanUser($role);
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version'=>1])->assertOk();
    $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_reject', ['version'=>2,'reason'=>'Informasi awal belum sesuai.'])->assertOk();
    $doc = bantuanDoc($id, 'supporting');
    $input = bantuanInput(); $input['applicant']['problem'] = 'Kebutuhan biaya pengobatan telah diperiksa kembali.';
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input,'version'=>3])->assertOk()->assertJsonPath('data.status','rejected_t1');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>4])->assertUnprocessable();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>4,'reason'=>'Data sudah dikoreksi dan perlu ditinjau ulang.'])->assertOk()->assertJsonPath('data.status','review1');
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input,'version'=>4])->assertConflict();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...$input,'version'=>5])->assertOk();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version'=>6])->assertOk()->assertJsonPath('data.status','survey_assignment');
    expect(Application::findOrFail($id)->applicant['problem'])->toBe($input['applicant']['problem']);
    expect(DB::table('bantuan_documents')->where('id',$doc)->exists())->toBeTrue();
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','reopen')->exists())->toBeTrue();
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','review1_reject')->exists())->toBeTrue();
})->with(['approver','chair','survey_approver']);

it('restricts rejected stage-one correction and reconsideration to independent authorized decision makers', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>'rejected_t1']);
    foreach (['observer','verifier','requester','treasurer','fund_requester'] as $role) {
        $response = $this->actingAs(bantuanUser($role), 'sanctum')->putJson('/api/v1/bantuan/applications/'.$id, [...bantuanInput(),'version'=>1]);
        expect($response->status())->toBeIn([403,404]);
        $response = $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka kembali.']);
        expect($response->status())->toBeIn([403,404]);
    }
    $actor = bantuanUser('survey_approver');
    Application::whereKey($id)->update(['created_by'=>$actor->id]);
    $this->actingAs($actor, 'sanctum')->putJson('/api/v1/bantuan/applications/'.$id, [...bantuanInput(),'version'=>1])->assertForbidden();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka milik sendiri.'])->assertForbidden();
    Application::whereKey($id)->update(['created_by'=>$this->cc->id,'status'=>'rejected_t2']);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka tahap dua.'])->assertForbidden();
    $this->putJson('/api/v1/bantuan/applications/'.$id, [...bantuanInput(),'version'=>1])->assertForbidden();
    expect(Application::findOrFail($id)->version)->toBe(1);
});


it('lets Call Center upload delete and replace intake documents while correcting an active intake', function (string $status, string $kind) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => $status])->save();
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF";
    $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('pendukung.pdf', $pdf),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertOk()->assertContent($pdf);
    $path = DB::table('bantuan_documents')->where('id', $doc)->value('path');
    $this->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    $this->get('/api/v1/bantuan/documents/'.$doc)->assertNotFound();
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('deleted_at'))->not->toBeNull();
    expect(Storage::disk('local')->exists($path))->toBeTrue();
    $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('pengganti.pdf', $pdf),
    ], ['Accept' => 'application/json'])->assertCreated();
    expect(DB::table('bantuan_events')->where('application_id', $id)->where('action', 'remove_document')->exists())->toBeTrue();
    expect(Application::findOrFail($id)->status)->toBe($status);
})->with(['draft', 'needs_data', 'screening', 'review1', 'survey_assignment', 'survey_assigned', 'survey_cc_review', 'bypass_review', 'rejected_t1'])->with(['face', 'ktp', 'kk', 'supporting']);


it('keeps supporting PDF uploads restricted outside Call Center intake corrections', function (string $status, string $role) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => $status])->save();
    $actor = $role === 'call_center' ? $this->cc : bantuanUser($role);
    $this->actingAs($actor, 'sanctum')->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind' => 'supporting', 'file' => UploadedFile::fake()->createWithContent('pendukung.pdf', "%PDF-1.4\n%%EOF"),
    ], ['Accept' => 'application/json'])->assertForbidden();
    expect(DB::table('bantuan_documents')->where('application_id', $id)->count())->toBe(0);
})->with([
    ['completed', 'call_center'], ['cancelled', 'call_center'], ['returned', 'call_center'],
    ['review1', 'observer'], ['review1', 'approver'],
]);


it('lets another authorized stage-one decision maker reconsider a cancelled or rejected intake', function (string $state, string $role) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version'=>1])->assertOk();
    $previous = bantuanUser('survey_approver');
    $action = $state === 'cancelled' ? 'review1_approve' : 'review1_reject';
    $this->actingAs($previous, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/'.$action, ['version'=>2,'reason'=>'Keputusan pemeriksa sebelumnya.'])->assertOk();
    $version = 3;
    if ($state === 'cancelled') {
        $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/cancel', ['version'=>$version,'reason'=>'Pemohon belum dapat melanjutkan.'])->assertOk();
        $version++;
    }
    $replacement = bantuanUser($role);
    $this->actingAs($replacement, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>$version,'reason'=>'Pemohon melanjutkan dan data siap diperiksa.'])->assertOk()->assertJsonPath('data.status','review1');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version'=>$version+1])->assertOk()->assertJsonPath('data.status','survey_assignment');
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','reopen')->value('actor_id'))->toBe($replacement->id);
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('actor_id',$previous->id)->exists())->toBeTrue();
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/assign_survey', ['version'=>$version+2,'verifierId'=>$this->verifier->id,'surveyAddress'=>'Jalan Pengujian Nomor 10, Bandung'])->assertOk()->assertJsonPath('data.status','survey_assigned');
})->with(['cancelled','rejected_t1'])->with(['approver','chair','survey_approver']);

it('does not grant cancelled stage-one reconsideration to non-decision roles', function (string $role) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>'cancelled']);
    $response = $this->actingAs(bantuanUser($role), 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka kembali.']);
    expect($response->status())->toBeIn([403,404]);
    expect(Application::findOrFail($id)->status)->toBe('cancelled');
})->with(['call_center','observer','requester','verifier','treasurer','fund_requester']);


it('returns legacy cancelled walk-in intake to stage-one review for an authorized replacement', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>'cancelled','source'=>'walk_in','intake_role'=>null]);
    $this->actingAs(bantuanUser('survey_approver'), 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Pengajuan perlu diperiksa kembali.'])->assertOk()->assertJsonPath('data.status','review1');
});

it('keeps self reconsideration and non-stage-one reopening restricted', function () {
    $actor = bantuanUser('survey_approver');
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>'cancelled','created_by'=>$actor->id]);
    $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka pengajuan sendiri.'])->assertForbidden();
    Application::whereKey($id)->update(['created_by'=>$this->cc->id,'source'=>'bypass']);
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/reopen', ['version'=>1,'reason'=>'Mencoba membuka jalur khusus.'])->assertForbidden();
    expect(Application::findOrFail($id)->status)->toBe('cancelled');
});


it('keeps used intake evidence and unauthorized deletion protected during correction', function (bool $used) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>$used ? 'review1' : 'draft']);
    $doc = $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind'=>'supporting', 'file'=>UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF"),
    ], ['Accept'=>'application/json'])->assertCreated()->json('data.id');
    if ($used) DB::table('bantuan_documents')->where('id',$doc)->update(['used_at'=>now()]);
    else $this->actingAs(bantuanUser('observer'), 'sanctum');
    $response = $this->deleteJson('/api/v1/bantuan/documents/'.$doc);
    expect($response->status())->toBe($used ? 409 : 403);
    expect(DB::table('bantuan_documents')->where('id',$doc)->value('deleted_at'))->toBeNull();
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','remove_document')->count())->toBe(0);
})->with([true,false]);


it('allows Call Center and intake creator to delete and replace a document uploaded by someone else', function (string $role, string $state) {
    $creator = bantuanUser('requester');
    if ($role === 'verifier') bantuanRoles($creator, ['requester','verifier']);
    $id = $this->actingAs($creator, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::whereKey($id)->update(['status'=>$state]);
    $pdf = "%PDF-1.4\n%%EOF";
    $doc = $this->actingAs($this->cc, 'sanctum')->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind'=>'ktp', 'file'=>UploadedFile::fake()->createWithContent('ktp.pdf', $pdf),
    ], ['Accept'=>'application/json'])->assertCreated()->json('data.id');
    $actor = $role === 'call_center' ? bantuanUser('call_center') : $creator;
    $this->actingAs($actor, 'sanctum')->deleteJson('/api/v1/bantuan/documents/'.$doc)->assertOk();
    $this->post('/api/v1/bantuan/applications/'.$id.'/documents', [
        'kind'=>'ktp', 'file'=>UploadedFile::fake()->createWithContent('ktp-baru.pdf', $pdf),
    ], ['Accept'=>'application/json'])->assertCreated();
    expect(DB::table('bantuan_documents')->where('id',$doc)->value('deleted_at'))->not->toBeNull();
    expect(DB::table('bantuan_events')->where('application_id',$id)->where('action','remove_document')->value('actor_id'))->toBe($actor->id);
})->with([
    ['call_center','review1'], ['call_center','rejected_t1'],
    ['requester','draft'], ['requester','needs_data'],
    ['verifier','review1'], ['verifier','survey_assignment'],
]);


it('reconsiders accepted stage one decisions without erasing evidence and can then reject', function (string $role) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_assigned', 'verifier_id' => $this->verifier->id])->save();
    $doc = bantuanDoc($id, 'ktp');
    $actor = $role === 'call_center' ? $this->cc : bantuanUser($role === 'superadmin' ? 'admin' : $role);
    if ($role === 'superadmin') $actor->forceFill(['is_superadmin' => true])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/';
    $this->actingAs($actor, 'sanctum')->postJson($url.'review1_reconsider', ['version' => 1, 'reason' => 'Perlu meninjau ulang kelayakan awal'])->assertOk()
        ->assertJsonPath('data.status', 'review1')->assertJsonPath('data.verifierId', null)->assertJsonPath('data.version', 2);
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('deleted_at'))->toBeNull();
    $event = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'review1_reconsider')->first();
    expect($event->from_status)->toBe('survey_assigned')->and($event->to_status)->toBe('review1');
    $details = json_decode(Crypt::decryptString($event->details), true);
    expect($details['previousVerifierId'])->toBe($this->verifier->id)->and($details['reason'])->toBe('Perlu meninjau ulang kelayakan awal');
    expect(DB::table('bantuan_notifications')->where('application_id', $id)->where('user_id', $this->verifier->id)->exists())->toBeTrue();
    $this->actingAs($this->approver, 'sanctum')->postJson($url.'review1_reject', ['version' => 2, 'reason' => 'Tidak memenuhi persyaratan bantuan'])->assertOk()->assertJsonPath('data.status', 'rejected_t1');
})->with(['call_center', 'approver', 'chair', 'survey_approver', 'admin', 'superadmin']);

it('guards reconsideration by version reason role and existing survey progress', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status' => 'survey_assignment'])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/review1_reconsider';
    $this->postJson($url, ['version' => 1])->assertUnprocessable();
    $this->postJson($url, ['version' => 2, 'reason' => 'Alasan revisi keputusan'])->assertConflict();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url, ['version' => 1, 'reason' => 'Alasan revisi keputusan'])->assertNotFound();
    $this->actingAs($this->cc, 'sanctum');
    foreach (['survey_cc_review', 'survey_submitted', 'review2', 'approved', 'fund_ready', 'fund_submitted', 'fund_approved', 'disbursed', 'completed'] as $status) {
        $row->forceFill(['status' => $status])->save();
        $this->postJson($url, ['version' => 1, 'reason' => 'Alasan revisi keputusan'])->assertConflict();
        expect($row->refresh()->status)->toBe($status);
    }
    $row->forceFill(['status' => 'survey_assigned', 'survey' => ['currentCondition' => 'Survei sudah dikerjakan']])->save();
    $this->postJson($url, ['version' => 1, 'reason' => 'Alasan revisi keputusan'])->assertConflict();
    expect($row->refresh()->survey['currentCondition'])->toBe('Survei sudah dikerjakan');
    $row->forceFill(['status' => 'survey_assignment', 'survey' => null])->save();
    $this->postJson($url, ['version' => 1, 'reason' => 'Alasan revisi keputusan'])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->actingAs($this->approver, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'survey_assignment');
});


it('allows authorized staff to correct completed aid amounts without rewriting transfer records or removing evidence', function (string $role) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);
    $row->forceFill(['status' => 'completed', 'amount' => 250, 'disbursed_at' => now()->subDays(2), 'completed_at' => now()->subDay(),
        'handover' => ['amount' => 2500000, 'date' => now()->subDay()->toDateString(), 'method' => 'tunai', 'notes' => 'Sudah diterima'],
        'manual_process' => ['transferRecipient' => ['transferAmount' => 2500000, 'bank' => 'BSI']]])->save();
    $doc = bantuanDoc($id, 'handover');
    $actor = $role === 'call_center' ? $this->cc : bantuanUser('admin');
    if ($role === 'superadmin') $actor->forceFill(['is_superadmin' => true])->save();
    $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/correct_amount', [
        'version' => 1, 'amount' => 2500000, 'handoverAmount' => 2500000, 'reason' => 'Salah input nominal card, sesuai bukti Rp 2.500.000', 'confirmation' => $row->number,
    ])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.amount', 2500000)->assertJsonPath('data.version', 2);
    $row->refresh();
    expect($row->handover['amount'])->toBe(2500000)->and($row->handover['notes'])->toBe('Sudah diterima')
        ->and($row->manual_process['transferRecipient']['transferAmount'])->toBe(2500000);
    expect(DB::table('bantuan_documents')->where('id', $doc)->value('deleted_at'))->toBeNull();
    $event = DB::table('bantuan_events')->where('application_id', $id)->where('action', 'correct_amount')->first();
    $details = json_decode(Crypt::decryptString($event->details), true);
    expect($details['previousAmount'])->toBe(250)->and($details['amount'])->toBe(2500000)->and($details['previousHandover']['amount'])->toBe(2500000);
})->with(['call_center', 'admin', 'superadmin']);

it('guards amount correction by role version confirmation and valid rupiah input', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);$row->forceFill(['status' => 'disbursed', 'amount' => 1000000])->save();
    $url = '/api/v1/bantuan/applications/'.$id.'/actions/correct_amount';
    $input = ['version' => 1, 'amount' => 2500000, 'reason' => 'Koreksi sesuai bukti asli', 'confirmation' => $row->number];
    $this->actingAs($this->approver, 'sanctum')->postJson($url, $input)->assertForbidden();
    $this->actingAs($this->cc, 'sanctum');
    $this->postJson($url, [...$input, 'version' => 99])->assertConflict();
    $this->postJson($url, [...$input, 'confirmation' => 'salah'])->assertUnprocessable();
    $this->postJson($url, [...$input, 'reason' => ''])->assertUnprocessable();
    $this->postJson($url, [...$input, 'amount' => 2.5])->assertUnprocessable();
    $this->postJson($url, [...$input, 'amount' => 0])->assertUnprocessable();
    $this->postJson($url, [...$input, 'handoverAmount' => 2500000])->assertConflict();
    expect($row->refresh()->amount)->toBe(1000000);
    $this->postJson($url, $input)->assertOk()->assertJsonPath('data.amount', 2500000)->assertJsonPath('data.status', 'disbursed');
});

it('does not overwrite actual handover differences when correcting the card alone', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);$row->forceFill(['status' => 'completed', 'amount' => 1000000, 'handover' => ['amount' => 900000, 'differenceReason' => 'Selisih dikembalikan']])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/correct_amount', ['version' => 1, 'amount' => 1100000, 'reason' => 'Koreksi nominal card sesuai bukti', 'confirmation' => $row->number])->assertOk();
    expect($row->refresh()->handover)->toBe(['amount' => 900000, 'differenceReason' => 'Selisih dikembalikan']);
});

it('does not permit amount correction while an active funding request holds its snapshot', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    $row = Application::findOrFail($id);$row->forceFill(['status' => 'fund_ready', 'amount' => 1000000])->save();
    $this->actingAs($this->fund, 'sanctum')->postJson('/api/v1/bantuan/funding-requests', ['items' => [['id' => $id, 'version' => 1]], 'title' => 'Uji nominal'])->assertCreated();
    $row->refresh();
    $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications/'.$id.'/actions/correct_amount', ['version' => $row->version, 'amount' => 2500000, 'reason' => 'Koreksi nominal card sesuai bukti', 'confirmation' => $row->number])->assertConflict();
    expect($row->refresh()->amount)->toBe(1000000);
});


it('exports the current persisted workflow stage even before a final aid outcome exists', function (string $status) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => $status])->save();
    $this->getJson('/api/v1/bantuan/reports/full?status='.$status)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', $status);
})->with(['draft', 'review1', 'survey_assigned', 'survey_cc_review', 'survey_submitted', 'fund_ready', 'fund_approved', 'disbursed', 'completed', 'rejected_t1', 'delivery_failed', 'returned', 'cancelled']);


it('requires proposal stage-one review before approver rejection or amount approval', function (string $creatorRole, string $decision) {
    $creator = $creatorRole === 'call_center' ? $this->cc : bantuanUser('requester');
    $row = $this->actingAs($creator, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $url = '/api/v1/bantuan/applications/'.$row['id'].'/actions/';
    $this->postJson($url.'submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'screening');
    $this->actingAs($this->approver, 'sanctum')->postJson($url.'approve', ['version' => 2, 'amount' => 2000000])->assertConflict();
    $this->actingAs($this->verifier, 'sanctum')->postJson($url.'screen_pass', ['version' => 2])->assertNotFound();
    $this->actingAs($this->cc, 'sanctum')->postJson($url.'screen_pass', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'review2');
    $message = DB::table('bantuan_notifications')->where('application_id', $row['id'])->where('user_id', $this->approver->id)->orderByDesc('created_at')->pluck('message')->implode(' ');
    expect($message)->toContain('Proposal lolos tahap 1');
    $this->postJson($url.'assign_survey', ['version' => 3, 'verifierId' => $this->verifier->id, 'surveyAddress' => 'Alamat contoh kegiatan proposal'])->assertConflict();
    $this->actingAs($this->approver, 'sanctum');
    if ($decision === 'reject') {
        $this->postJson($url.'review_reject', ['version' => 3, 'reason' => 'Kebutuhan proposal belum dapat diprioritaskan'])->assertOk()->assertJsonPath('data.status', 'rejected_t2');
    } else {
        $this->postJson($url.'approve', ['version' => 3])->assertUnprocessable();
        $this->postJson($url.'approve', ['version' => 3, 'amount' => 2000000])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.amount', 2000000);
    }
    expect(Application::findOrFail($row['id'])->verifier_id)->toBeNull();
})->with([['call_center', 'approve'], ['requester', 'approve'], ['call_center', 'reject'], ['requester', 'reject']]);


it('shares proposal stage-one approval rejection and data requests with authorized reviewers only', function (string $role, string $decision) {
    $row = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $url = '/api/v1/bantuan/applications/'.$row['id'].'/actions/';
    $this->postJson($url.'submit', ['version' => 1])->assertOk();
    Application::findOrFail($row['id'])->forceFill(['created_at' => now()->subDays(40)])->save();
    $reviewer = bantuanUser($role);
    $this->actingAs($reviewer, 'sanctum')->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.proposal_review.screening', 1);
    $this->getJson('/api/v1/bantuan/applications?task=proposal_review&states=screening')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $row['id']);
    $this->postJson($url.$decision, ['version' => 2, 'reason' => 'Dokumen dan kebutuhan proposal diperiksa petugas'])->assertOk()->assertJsonPath('data.status', ['screen_pass' => 'review2', 'screen_reject' => 'rejected_screening', 'request_data' => 'needs_data'][$decision]);
    $this->getJson('/api/v1/bantuan/applications?task=proposal_review&states=screening')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonMissingPath('data.taskCounts.proposal_review.screening');
    expect(DB::table('bantuan_events')->where('application_id', $row['id'])->where('action', $decision)->value('actor_role'))->toBe($role);
    if ($role === 'survey_approver' && $decision === 'screen_pass') $this->postJson($url.'approve', ['version' => 3, 'amount' => 2000000])->assertForbidden();
})->with(['survey_approver', 'approver', 'chair'])->with(['screen_pass', 'screen_reject', 'request_data']);

it('includes authorized own proposals while preventing wider ordinary intake permissions', function () {
    $creator = bantuanUser('requester');
    $row = $this->actingAs($creator, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $url = '/api/v1/bantuan/applications/'.$row['id'].'/actions/';
    $this->postJson($url.'submit', ['version' => 1])->assertOk();
    bantuanRoles($creator, ['requester', 'survey_approver']);
    $this->getJson('/api/v1/bantuan/applications?task=proposal_review')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson($url.'screen_pass', ['version' => 2])->assertOk();
    $ordinary = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($ordinary)->forceFill(['status' => 'screening'])->save();
    $this->actingAs(bantuanUser('survey_approver'), 'sanctum')->getJson('/api/v1/bantuan/applications?task=proposal_review')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/bantuan/applications/'.$ordinary.'/actions/screen_pass', ['version' => 1])->assertForbidden();
    $this->actingAs($this->treasurer, 'sanctum')->getJson('/api/v1/bantuan/applications?task=proposal_review')->assertForbidden();
});

it('notifies eligible stage-one reviewers about proposal work', function () {
    $reviewer = bantuanUser('survey_approver');
    $row = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $this->postJson('/api/v1/bantuan/applications/'.$row['id'].'/actions/submit', ['version' => 1])->assertOk();
    expect(DB::table('bantuan_notifications')->where('application_id', $row['id'])->where('user_id', $reviewer->id)->where('message', 'like', '%review tahap 1%')->exists())->toBeTrue();
    $task = \App\Modules\Bantuan\Services\Whatsapp::taskFor(Application::findOrFail($row['id']));
    expect($task[0])->toContain('call_center', 'approver', 'chair', 'survey_approver');
});

it('lists the latest verifier submission time without confusing it with drafts or Call Center corrections', function () {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'survey_cc_review', 'verifier_id' => $this->verifier->id])->save();
    foreach ([['survey_submit', '2026-12-08 01:00:00'], ['survey_submit', '2026-12-09 02:30:00'], ['survey_review_save', '2026-12-10 08:00:00'], ['survey_save', '2026-12-10 09:00:00']] as [$action, $at]) {
        DB::table('bantuan_events')->insert(['id' => (string) Str::uuid(), 'application_id' => $id, 'actor_id' => $this->verifier->id, 'actor_role' => 'verifier', 'action' => $action, 'from_status' => 'survey_assigned', 'to_status' => 'survey_cc_review', 'details' => Crypt::encryptString('{}'), 'created_at' => $at]);
    }
    $rows = $this->getJson('/api/v1/bantuan/applications?states=survey_cc_review')->assertOk()->json('data');
    expect(collect($rows)->firstWhere('id', $id)['surveySubmittedAt'])->toBe('2026-12-09T02:30:00+00:00');
    DB::table('bantuan_events')->where('application_id', $id)->where('action', 'survey_submit')->delete();
    $rows = $this->getJson('/api/v1/bantuan/applications?states=survey_cc_review')->assertOk()->json('data');
    expect(collect($rows)->firstWhere('id', $id)['surveySubmittedAt'])->toBeNull();
    Application::findOrFail($id)->forceFill(['status' => 'survey_submitted'])->save();
    $rows = $this->getJson('/api/v1/bantuan/applications?states=survey_submitted')->assertOk()->json('data');
    expect(collect($rows)->firstWhere('id', $id)['surveySubmittedAt'])->toBeNull();
});


it('allows own stage-one approval from every intake source without permitting later self approval', function (string $role, string $source) {
    $actor = bantuanUser($role);
    if ($role !== 'call_center') bantuanRoles($actor, [$role, 'requester']);
    $input = bantuanInput();
    $input['source'] = $source;
    $input['applicant']['phone'] = 'Tidak punya no HP';
    $id = $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/applications', $input)->assertCreated()->json('data.id');
    bantuanDoc($id, 'face');
    bantuanDoc($id, 'ktp');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'review1');
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.stage_one_review.review1', 1);
    $this->getJson('/api/v1/bantuan/applications?task=stage_one_review&states=review1')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'survey_assignment');
    Application::findOrFail($id)->forceFill(['status' => 'survey_submitted'])->save();
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/approve', ['version' => 3, 'amount' => 100000])->assertForbidden();
})->with(['call_center', 'survey_approver', 'approver', 'chair'])->with(['online', 'walk_in']);

it('limits Call Center stage-one approval to their own applications without a self survey', function (string $source, bool $own, bool $survey) {
    $id = $this->actingAs($this->cc, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanInput())->assertCreated()->json('data.id');
    Application::findOrFail($id)->forceFill(['status' => 'review1', 'source' => $source,
        'created_by' => $own ? $this->cc->id : $this->approver->id,
        'verifier_id' => $survey ? $this->cc->id : null])->save();
    $this->getJson('/api/v1/bantuan/applications?task=stage_one_review&states=review1')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/bantuan/applications/'.$id.'/actions/review1_approve', ['version' => 1])->assertForbidden();
})->with([['online', false, false], ['walk_in', false, false], ['online', true, true], ['walk_in', true, true]]);


it('allows each authorized creator to approve their own proposal at stage one only', function (string $role) {
    $actor = bantuanUser($role);
    bantuanRoles($actor, [$role, 'requester']);
    $row = $this->actingAs($actor, 'sanctum')->postJson('/api/v1/bantuan/applications', bantuanOtherInput())->assertCreated()->json('data');
    $url = '/api/v1/bantuan/applications/'.$row['id'].'/actions/';
    $this->postJson($url.'submit', ['version' => 1])->assertOk()->assertJsonPath('data.status', 'screening');
    $this->getJson('/api/v1/bantuan/applications?task=proposal_review')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/bantuan/dashboard')->assertOk()->assertJsonPath('data.taskCounts.proposal_review.screening', 1);
    $this->postJson($url.'screen_pass', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'review2');
    $this->postJson($url.'approve', ['version' => 3, 'amount' => 100000])->assertForbidden();
})->with(['call_center', 'survey_approver', 'approver', 'chair']);
