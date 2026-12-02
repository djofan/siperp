<?php

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\Contributor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('modules')->insert(['id' => 'portal-lazsip', 'slug' => 'lazsip', 'name' => 'LAZSIP', 'is_active' => true]);
    $this->admin = new User;
    $this->admin->forceFill(['name' => 'Admin portal', 'password_hash' => bcrypt('admin-portal-password'), 'is_active' => true, 'is_superadmin' => false])->save();
    DB::table('module_access')->insert(['id' => Str::uuid(), 'user_id' => $this->admin->id, 'module_id' => 'portal-lazsip', 'role' => 'admin']);
    $this->input = ['name' => 'Kontributor Satu', 'email' => null, 'phone' => '081234567890', 'isActive' => true, 'commissionPercent' => 2,
        'loginPassword' => 'contributor-test-password', 'loginPassword_confirmation' => 'contributor-test-password', 'profile' => ['nik' => '3271000000000001', 'notes' => 'Catatan internal', 'bankName' => 'BSI']];
});

function portalCreate($test, array $extra = []): Contributor
{
    $id = $test->actingAs($test->admin, 'sanctum')->postJson('/api/v1/lazsip/contributors', [...$test->input, ...$extra])->assertCreated()->json('data.id');

    return Contributor::with('user')->findOrFail($id);
}

it('creates code based Core accounts only through administrators without granting module access', function () {
    $one = portalCreate($this);
    $two = portalCreate($this, ['name' => 'Kontributor Dua']);
    expect($one->login_code)->toBe('KZ001')->and($two->login_code)->toBe('KZ002')
        ->and(AccountCodes::find(' kz001 ')->id)->toBe($one->user_id)->and($one->user->is_superadmin)->toBeFalse()
        ->and($one->user->code)->toBe('KZ001')->and(Hash::check($this->input['loginPassword'], $one->user->password_hash))->toBeTrue();
    expect(DB::table('module_access')->where('user_id', $one->user_id)->exists())->toBeFalse();
    $this->getJson('/api/v1/lazsip/contributors/'.$one->id)->assertJsonMissingPath('data.loginPassword')->assertJsonMissingPath('data.password_hash')->assertJsonPath('data.loginCode', 'KZ001');
    $this->postJson('/api/v1/lazsip/contributors', [...$this->input, 'loginPassword' => null])->assertUnprocessable();
    $this->postJson('/api/v1/lazsip/contributors', [...$this->input, 'loginPassword' => str_repeat('é', 40), 'loginPassword_confirmation' => str_repeat('é', 40)])->assertUnprocessable();
    $this->postJson('/api/v1/lazsip/contributor/registrations', $this->input)->assertNotFound();
    $this->actingAs($one->user, 'sanctum')->postJson('/api/v1/lazsip/contributors', $this->input)->assertForbidden();
});

it('authenticates only provisioned active contributor codes with HttpOnly cookies and rate limits', function () {
    $one = portalCreate($this);
    $response = $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => ' kz001 ', 'password' => $this->input['loginPassword'], 'remember' => true])
        ->assertOk()->assertJsonPath('redirectTo', '/lazsip/kontributor')->assertJsonMissingPath('token')->assertCookie('sip_session');
    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'sip_session');
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax');
    expect($one->user->tokens()->where('name', 'lazsip-contributor')->count())->toBe(1);
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['email' => 'unused@example.test', 'password' => $this->input['loginPassword']])->assertUnprocessable();
    $one->forceFill(['is_active' => false])->save();
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => 'KZ001', 'password' => $this->input['loginPassword']])->assertUnauthorized();
    $one->forceFill(['is_active' => true])->save();
    $one->user->forceFill(['is_active' => false])->save();
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => 'KZ001', 'password' => $this->input['loginPassword']])->assertUnauthorized();
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => 'KZ999', 'password' => 'wrong-password'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => 'KZ999', 'password' => 'wrong-password'])->assertStatus(429);
    expect($one->user->tokens()->count())->toBe(1);
});

it('scopes performance transactions and payout proofs to the logged in contributor without donor or internal data', function () {
    Storage::fake('local');
    $one = portalCreate($this);
    $two = portalCreate($this, ['name' => 'Kontributor Dua']);
    DB::table('payment_donors')->insert(['id' => 'portal-donor', 'name' => 'Rahasia Donatur', 'email' => 'private@example.test']);
    DB::table('payment_destination_accounts')->insert(['id' => 'portal-account', 'module_source' => 'lazsip', 'fund_type' => 'zakat', 'bank_name' => 'Bank', 'account_number' => '123', 'account_name' => 'LAZSIP']);
    foreach ([['one', $one->id, 'paid', 'ipaymu', 100000000], ['two', $two->id, 'paid', 'ipaymu', 50000000], ['pending', $one->id, 'pending', 'ipaymu', 1000000], ['sandbox', $one->id, 'paid', 'ipaymu_sandbox', 2000000]] as [$id,$owner,$status,$gateway,$amount]) {
        DB::table('payment_transactions')->insert(['id' => $id, 'tracking_code' => 'LZS-'.$id, 'module_source' => 'lazsip', 'source_type' => 'zakat', 'source_id' => 'detail-'.$id, 'fund_type' => 'zakat', 'donor_id' => 'portal-donor', 'amount' => $amount, 'admin_fee' => 0, 'payment_method' => 'Test', 'destination_account_id' => 'portal-account', 'status' => $status, 'gateway' => $gateway, 'gateway_state' => 'settled', 'created_at' => now(), 'paid_at' => $status === 'paid' ? now() : null]);
        DB::table('lazsip_contributor_referrals')->insert(['transaction_id' => $id, 'contributor_id' => $owner, 'referral_code' => 'TEST', 'source' => 'link', 'commission_rate' => 200, 'commission_amount' => intdiv($amount * 2, 100), 'created_at' => now()]);
    }
    $url = '/api/v1/lazsip/contributors/';
    $doc = function ($owner, $kind) use ($url) {
        return $this->actingAs($this->admin, 'sanctum')->post($url.$owner.'/documents', ['kind' => $kind, 'file' => UploadedFile::fake()->create($kind.'.pdf', 2)], ['Accept' => 'application/json'])->assertCreated()->json('id');
    };
    $proof = $doc($one->id, 'payout');
    $ktp = $doc($one->id, 'ktp');
    $other = $doc($two->id, 'payout');
    $this->actingAs($one->user, 'sanctum');
    $data = $this->getJson('/api/v1/lazsip/contributor/me?userId='.$two->user_id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.name', 'Kontributor Satu')->assertJsonPath('data.paidZakatAmount', 100000000)->assertJsonPath('data.paidTransactionCount', 1)
        ->assertJsonPath('data.commissionDue', 2000000)->assertJsonPath('data.pendingTransactionCount', 1)->assertJsonMissingPath('data.profile')->assertJsonMissingPath('data.nik')->assertJsonMissingPath('data.documents')->json('data');
    expect(array_sum(array_column($data['monthlyPerformance'], 'amount')))->toBe(100000000);
    $this->getJson('/api/v1/lazsip/contributor/me/transactions?contributorId='.$two->id)->assertOk()->assertJsonCount(3, 'data')->assertJsonMissingPath('data.0.id')->assertJsonMissingPath('data.0.donorName')->assertDontSee('private@example.test');
    $this->getJson('/api/v1/lazsip/contributor/me/transactions?status=paid')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/lazsip/contributor/me/proofs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $proof);
    $this->get('/api/v1/lazsip/contributor/me/proofs/'.$proof)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
    $this->get('/api/v1/lazsip/contributor/me/proofs/'.$ktp)->assertNotFound();
    $this->get('/api/v1/lazsip/contributor/me/proofs/'.$other)->assertNotFound();
    $this->getJson($url.$two->id)->assertForbidden();
    $this->putJson($url.$one->id, $this->input)->assertForbidden();
    $this->postJson($url.$one->id.'/payouts', ['confirmed' => true, 'transactionIds' => ['one'], 'paidAt' => now()->toDateString()])->assertForbidden();
    $one->forceFill(['is_active' => false])->save();
    $this->getJson('/api/v1/lazsip/contributor/me')->assertForbidden();
});

it('lets admins add login to existing profiles and reset managed credentials without modifying shared Core accounts', function () {
    $one = portalCreate($this);
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => $one->login_code, 'password' => $this->input['loginPassword']])->assertOk();
    $this->actingAs($this->admin, 'sanctum')->putJson('/api/v1/lazsip/contributors/'.$one->id, [...$this->input, 'loginPassword' => 'new-contributor-password', 'loginPassword_confirmation' => 'new-contributor-password'])->assertOk();
    expect($one->user->tokens()->count())->toBe(0)->and(Hash::check('new-contributor-password', $one->user->refresh()->password_hash))->toBeTrue();
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => $one->login_code, 'password' => $this->input['loginPassword']])->assertUnauthorized();
    $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => $one->login_code, 'password' => 'new-contributor-password'])->assertOk();
    $legacy = new Contributor;
    $legacy->forceFill(['name' => 'Tanpa akun', 'phone' => '081234567899', 'commission_rate' => 200, 'is_active' => true])->save();
    $this->putJson('/api/v1/lazsip/contributors/'.$legacy->id, $this->input)->assertOk();
    expect($legacy->refresh()->login_code)->toBe('KZ002')->and($legacy->user_id)->not->toBeNull();
    DB::table('module_access')->insert(['id' => Str::uuid(), 'user_id' => $one->user_id, 'module_id' => 'portal-lazsip', 'role' => 'admin']);
    $before = $one->user->password_hash;
    $this->putJson('/api/v1/lazsip/contributors/'.$one->id,$this->input)->assertUnprocessable();
    expect($one->user->refresh()->password_hash)->toBe($before);
});


it('restricts KZ accounts to their own portal including old tokens and accidental module grants', function () {
    $one = portalCreate($this);
    DB::table('module_access')->insert(['id' => Str::uuid(), 'user_id' => $one->user_id, 'module_id' => 'portal-lazsip', 'role' => 'admin']);
    $this->actingAs($one->user, 'sanctum')->getJson('/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.panelRedirect', '/lazsip/kontributor')->assertJsonPath('data.isSuperadmin', false)->assertJsonCount(0, 'data.moduleSlugs');
    $this->getJson('/api/v1/lazsip/contributor/me')->assertOk();
    $this->getJson('/api/v1/lazsip/contributors')->assertForbidden();
    $this->getJson('/api/v1/core/module-accounts')->assertForbidden();
    $this->getJson('/api/v1/super/erp/overview')->assertForbidden();
    $this->putJson('/api/v1/auth/password', [])->assertForbidden();
    $this->postJson('/api/v1/auth/login', ['code' => $one->login_code, 'password' => $this->input['loginPassword']])->assertForbidden()->assertCookieMissing('sip_session');
    $response = $this->postJson('/api/v1/lazsip/contributor/sessions', ['code' => $one->login_code, 'password' => $this->input['loginPassword']])->assertOk();
    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'sip_session');
    $stored = \Laravel\Sanctum\PersonalAccessToken::findToken($cookie->getValue());
    expect($stored->abilities)->toBe(['lazsip-contributor']);
    $this->postJson('/api/v1/auth/login', ['code' => $one->login_code, 'password' => $this->input['loginPassword'], 'pwa' => true])->assertForbidden();
    $legacyToken = $one->user->createToken('next-server', ['*']);
    $request = \Illuminate\Http\Request::create('/api/v1/core/module-accounts');
    $request->setUserResolver(fn () => $one->user->withAccessToken($legacyToken->accessToken));
    expect(fn () => app(\App\Modules\Core\Http\Middleware\RequireActiveUser::class)->handle($request, fn () => response()->json(['ok' => true])))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('restricts a contributor session of an existing Core account without taking away its separate staff login', function () {
    $admin = $this->admin;
    $token = $admin->createToken('lazsip-contributor', ['*']);
    $admin->withAccessToken($token->accessToken);
    $session = app(\App\Modules\Core\Auth\SessionData::class)->forUser($admin);
    expect($session['panelRedirect'])->toBe('/lazsip/kontributor')->and($session['moduleSlugs'])->toBe([]);
    $request = \Illuminate\Http\Request::create('/api/v1/lazsip/contributors');
    $request->setUserResolver(fn () => $admin);
    expect(fn () => app(\App\Modules\Core\Http\Middleware\RequireActiveUser::class)->handle($request, fn () => response()->json(['ok' => true])))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $staffToken = $admin->createToken('next-server', ['*']);
    $admin->withAccessToken($staffToken->accessToken);
    expect(app(\App\Modules\Core\Auth\SessionData::class)->forUser($admin)['moduleSlugs'])->toBe(['lazsip']);
});
