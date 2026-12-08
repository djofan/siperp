<?php

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function selfProfileAccount(array $attributes = []): User
{
    $user = new User;
    $user->forceFill(['name' => 'Petugas Keuangan Uji', 'password_hash' => Hash::make('original-profile-password'), 'is_active' => true, 'is_superadmin' => false, ...$attributes])->save();

    return $user;
}

it('lets every finance role update its own name while keeping the same account and permissions', function (string $role) {
    $user = selfProfileAccount();
    $module = DB::table('modules')->where('slug', 'keuangan')->first();
    DB::table('modules')->where('id', $module->id)->update(['is_active' => true]);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => $module->id, 'role' => $role]);
    $code = $user->code;
    Sanctum::actingAs($user);
    $this->patchJson('/api/v1/auth/profile', ['name' => '  Nama Baru Keuangan  '])->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['data' => ['userId' => $user->id, 'name' => 'Nama Baru Keuangan', 'code' => $code]]);
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.name', 'Nama Baru Keuangan')->assertJsonPath('data.moduleRoles.keuangan', $role);
    $this->getJson('/api/v1/keuangan/overview')->assertOk()->assertJsonPath('data.role', $role);
    expect($user->fresh()->code)->toBe($code)->and(Hash::check('original-profile-password', $user->fresh()->password_hash))->toBeTrue();
})->with(['admin', 'finance_admin', 'treasurer', 'operator']);

it('never changes a different account, credentials, login code or role from profile input', function () {
    $user = selfProfileAccount();
    $target = selfProfileAccount(['name' => 'Akun lain']);
    $code = $user->code;
    $email = $user->email;
    Sanctum::actingAs($user);
    $this->patchJson('/api/v1/auth/profile', ['name' => 'Nama sendiri', 'id' => $target->id, 'userId' => $target->id,
        'code' => 'SASIP01', 'email' => 'example@example.invalid', 'is_superadmin' => true, 'isSuperadmin' => true,
        'is_active' => false, 'role' => 'superadmin', 'password_hash' => 'not-a-hash'])->assertOk()->assertJsonPath('data.userId', $user->id);
    expect($user->fresh()->name)->toBe('Nama sendiri')->and($user->fresh()->code)->toBe($code)
        ->and($user->fresh()->email)->toBe($email)->and($user->fresh()->is_superadmin)->toBeFalse()
        ->and($user->fresh()->is_active)->toBeTrue()->and($target->fresh()->name)->toBe('Akun lain')
        ->and(Hash::check('original-profile-password', $user->fresh()->password_hash))->toBeTrue();
    $this->patchJson('/api/v1/auth/profile/'.$target->id, ['name' => 'Disusupi'])->assertNotFound();
});

it('rejects empty and oversized names without altering the profile', function () {
    $user = selfProfileAccount();
    Sanctum::actingAs($user);
    foreach (['', '   ', str_repeat('a', 192)] as $name) {
        $this->patchJson('/api/v1/auth/profile', ['name' => $name])->assertUnprocessable();
    }
    expect($user->fresh()->name)->toBe('Petugas Keuangan Uji');
});

it('requires an active authenticated account and preserves contributor session restrictions', function () {
    $this->patchJson('/api/v1/auth/profile', ['name' => 'Nama'])->assertUnauthorized();
    Sanctum::actingAs(selfProfileAccount(['is_active' => false]));
    $this->patchJson('/api/v1/auth/profile', ['name' => 'Nama'])->assertUnauthorized();
    Sanctum::actingAs(selfProfileAccount(['code' => 'KZ12345']));
    $this->patchJson('/api/v1/auth/profile', ['name' => 'Nama'])->assertForbidden();
});

it('supports own profile updates using the browser cookie and rejects a foreign origin', function () {
    $user = selfProfileAccount();
    $token = $user->createToken('self-profile-cookie')->plainTextToken;
    config(['frontend.origins' => ['https://erp.lazsip.or.id']]);
    $this->withCredentials()->withUnencryptedCookie('sip_session', $token)->withHeader('Origin', 'https://erp.lazsip.or.id')
        ->patchJson('/api/v1/auth/profile', ['name' => 'Nama dari profil'])->assertOk();
    $this->withHeader('Origin', 'https://foreign.invalid')->patchJson('/api/v1/auth/profile', ['name' => 'Jangan ubah'])->assertForbidden();
    expect($user->fresh()->name)->toBe('Nama dari profil');
});

it('keeps a superadmin name change independent of privileged attributes', function () {
    $user = selfProfileAccount(['is_superadmin' => true]);
    Sanctum::actingAs($user);
    $this->patchJson('/api/v1/auth/profile', ['name' => 'Nama Pengelola'])->assertOk()->assertJsonPath('data.code', 'SASIP01');
    expect($user->fresh()->is_superadmin)->toBeTrue()->and($user->fresh()->code)->toBe('SASIP01');
});
