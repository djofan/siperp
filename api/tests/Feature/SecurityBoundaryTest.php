<?php

use App\Http\Middleware\PreventApiIndexing;
use App\Modules\Core\Auth\SessionData;
use App\Modules\Core\Auth\TokenIssuer;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function securityAccount(string $module, string $role, bool $super = false): User
{
    $user = (new User)->forceFill(['name' => 'Security test', 'email' => Str::uuid().'@example.test', 'password_hash' => Hash::make('security-test-password'), 'is_active' => true, 'is_superadmin' => $super]);
    $user->save();
    DB::table('modules')->insertOrIgnore(['id' => 'security-'.$module, 'slug' => $module, 'name' => strtoupper($module), 'is_active' => true]);
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => DB::table('modules')->where('slug', $module)->value('id'), 'role' => $role]);

    return $user;
}

it('denies CMS private content and upload to a non-admin module member', function (string $module, string $path) {
    $this->actingAs(securityAccount($module, 'viewer'), 'sanctum')->getJson('/api/v1/'.$module.'/'.$path)->assertForbidden();
    $this->postJson('/api/v1/'.$module.'/upload', [])->assertForbidden();
})->with([['sip', 'admin/news'], ['sarsip', 'admin/beneficiaries'], ['lazsip', 'admin/beneficiaries']]);

it('does not let a mobile-scoped superadmin token reach Core or another module', function () {
    $user = securityAccount('bantuan', 'admin', true);
    $token = app(TokenIssuer::class)->issue($user, 'bantuan-mobile');
    $this->withToken($token->plainTextToken)->getJson('/api/v1/bantuan/notifications')->assertOk();
    $this->getJson('/api/v1/core/overview')->assertForbidden();
    $this->getJson('/api/v1/lazsip/dashboard')->assertForbidden();
});

it('limits password spraying across different account codes from one IP', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/api/v1/auth/login', ['code' => 'UNKNOWN'.$i, 'password' => 'invalid-password'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/auth/login', ['code' => 'UNKNOWN31', 'password' => 'invalid-password'])->assertStatus(429);
});

it('preserves access for configured CMS editors and administrators', function (string $module, string $role, string $path) {
    $this->actingAs(securityAccount($module, $role), 'sanctum')->getJson('/api/v1/'.$module.'/'.$path)->assertOk();
})->with([['sip', 'editor', 'admin/news'], ['lazsip', 'editor', 'admin/beneficiaries'], ['sarsip', 'admin', 'admin/beneficiaries']]);

it('restricts legacy wildcard mobile tokens and session metadata', function () {
    $user = securityAccount('bantuan', 'admin', true);
    $token = $user->createToken('bantuan-mobile', ['*']);
    $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me')->assertOk();
    $session = app(SessionData::class)->forUser($user->fresh()->withAccessToken($token->accessToken));
    expect($session['isSuperadmin'])->toBeFalse()->and($session['moduleSlugs'])->toBe(['bantuan']);
    $this->getJson('/api/v1/core/overview')->assertForbidden();
});

it('preserves normal Core superadmin sessions', function () {
    $user = securityAccount('bantuan', 'admin', true);
    $token = app(TokenIssuer::class)->issue($user, 'next-server');
    $this->withToken($token->plainTextToken)->getJson('/api/v1/core/overview')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('marks credentialled API responses as non-cacheable', function () {
    $user = securityAccount('bantuan', 'admin');
    $token = app(TokenIssuer::class)->issue($user, 'next-server');
    $response = $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me')->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('retains the tighter login limit for one account', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.78']);
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', ['code' => 'UNKNOWN', 'password' => 'invalid-password'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/auth/login', ['code' => 'UNKNOWN', 'password' => 'invalid-password'])->assertStatus(429);
});

it('protects public API responses behind the HTTPS production proxy', function () {
    config(['app.env' => 'production', 'app.url' => 'https://erp.example.org']);
    $this->getJson('/api/v1/health')->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('does not enable HSTS on local HTTP development', function () {
    config(['app.env' => 'local', 'app.url' => 'http://localhost:8000']);
    $this->getJson('/api/v1/health')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});

it('preserves private download CSP alongside the general API policy', function () {
    $privatePolicy = "sandbox; default-src 'none'";
    $generalPolicy = "frame-ancestors 'none'; base-uri 'none'; object-src 'none'";
    $download = response('private fixture', 200, ['Content-Security-Policy' => $privatePolicy]);
    $response = (new PreventApiIndexing)->handle(
        Request::create('/api/v1/bantuan/documents/private-fixture'),
        fn () => $download,
    );

    expect($response->headers->all('Content-Security-Policy'))->toBe([$privatePolicy, $generalPolicy]);
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    expect($response->headers->get('X-Frame-Options'))->toBe('DENY');
});
