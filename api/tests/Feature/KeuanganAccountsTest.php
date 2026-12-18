<?php

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FinanceAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function financeCredentialAccount(string $code, ?string $role = 'treasurer', array $attributes = []): User
{
    $user = (new User)->forceFill(array_replace([
        'code' => $code, 'name' => 'Akun '.$code, 'password_hash' => Hash::make('original-fixture-password'),
        'is_active' => true, 'is_superadmin' => false,
    ], $attributes));
    $user->save();
    if ($role !== null) {
        DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => 'module-keuangan', 'role' => $role]);
    }

    return $user;
}

beforeEach(function () {
    DB::table('modules')->where('slug', 'keuangan')->update(['is_active' => true]);
    $this->owner = financeCredentialAccount('SASIP01', null, ['is_superadmin' => true, 'name' => 'Owner fixture']);
    $this->target = financeCredentialAccount('SIP-2');
    $this->other = financeCredentialAccount('SIP-1', 'finance_admin');
    $rows = app(FinanceAccounts::class)->page($this->owner, '', 1)['items'];
    $target = collect($rows)->firstWhere('id', $this->target->id);
    $this->payload = ['version' => $target['version'], 'code' => 'BEND-001'];
    $this->endpoint = '/api/v1/keuangan/accounts/'.$this->target->id;
});

it('requires authentication before listing or changing Finance credentials', function () {
    $this->getJson('/api/v1/keuangan/accounts')->assertUnauthorized();
    $this->patchJson($this->endpoint, $this->payload)->assertUnauthorized();
    expect($this->target->fresh()->code)->toBe('SIP-2');
});

it('rejects every ordinary Finance role even when the menu URL is known', function (string $role) {
    $actor = financeCredentialAccount('MEMBER-001', $role);
    $this->actingAs($actor, 'sanctum');
    $this->getJson('/api/v1/keuangan/accounts')->assertForbidden();
    $this->patchJson($this->endpoint, $this->payload)->assertForbidden();
    expect($this->target->fresh()->code)->toBe('SIP-2');
})->with(['admin', 'finance_admin', 'treasurer', 'operator']);

it('rejects an inactive superadmin without changing the account', function () {
    $this->owner->forceFill(['is_active' => false])->save();
    $this->actingAs($this->owner, 'sanctum');
    $this->getJson('/api/v1/keuangan/accounts')->assertUnauthorized();
    $this->patchJson($this->endpoint, $this->payload)->assertUnauthorized();
});

it('lists only Finance members with explicit fields and no password or token material', function () {
    $outsider = financeCredentialAccount('OUTSIDE-001', null);
    $this->target->createToken('private-fixture-token');
    $before = DB::table('access_logs')->count();
    $this->actingAs($this->owner, 'sanctum');
    $response = $this->getJson('/api/v1/keuangan/accounts')->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.total', 2)->assertJsonCount(2, 'data.items');
    expect(array_keys($response->json('data.items.0')))->toEqualCanonicalizing([
        'id', 'name', 'code', 'active', 'roles', 'roleLabel', 'canEdit', 'restriction', 'version',
    ]);
    expect($response->getContent())->not->toContain($outsider->id, 'password_hash', $this->target->password_hash, 'original-fixture-password', 'private-fixture-token');
    expect(DB::table('access_logs')->count())->toBe($before);
    expect($this->target->tokens()->count())->toBe(1);
});

it('searches and paginates without returning another module account', function () {
    for ($i = 1; $i <= 26; $i++) {
        financeCredentialAccount('PAGE-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'operator', ['name' => 'Paginated '.$i]);
    }
    $this->actingAs($this->owner, 'sanctum');
    $this->getJson('/api/v1/keuangan/accounts?search=Paginated&page=2')->assertOk()
        ->assertJsonPath('data.total', 26)->assertJsonPath('data.pages', 2)->assertJsonCount(1, 'data.items');
    $this->getJson('/api/v1/keuangan/accounts?search=SIP-2')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $this->target->id);
});

it('changes only the selected credentials and preserves identity grants expenses approvals and other sessions', function () {
    AccountCodes::register($this->target->id, 'OLD-FINANCE');
    $this->target->createToken('first device');
    $this->target->createToken('second device');
    $this->other->createToken('keep other device');
    $this->owner->createToken('keep owner device');
    DB::table('keuangan_expenses')->insert([
        'id' => 'credential-expense', 'source_id' => DB::table('keuangan_sources')->value('id'),
        'category_id' => DB::table('keuangan_categories')->value('id'), 'recipient' => 'Fixture recipient',
        'amount' => '1000000', 'description' => 'Keep financial record', 'created_by' => $this->target->id,
    ]);
    DB::table('keuangan_approvals')->insert(['id' => 'credential-approval', 'expense_id' => 'credential-expense', 'assigned_user_id' => $this->target->id]);
    $expenses = DB::table('keuangan_expenses')->get()->toJson();
    $approvals = DB::table('keuangan_approvals')->get()->toJson();
    $grants = DB::table('module_access')->orderBy('id')->get()->toJson();
    $other = $this->other->fresh()->getAttributes();
    $this->actingAs($this->owner, 'sanctum');
    $input = [...$this->payload, 'code' => ' bend-001 ', 'password' => 'replacement-fixture-2026', 'password_confirmation' => 'replacement-fixture-2026'];
    $response = $this->patchJson($this->endpoint, $input)->assertOk()
        ->assertJsonPath('data.account.id', $this->target->id)->assertJsonPath('data.account.code', 'BEND-001');
    expect(Hash::check($input['password'], $this->target->fresh()->password_hash))->toBeTrue();
    expect($this->target->fresh()->name)->toBe($this->target->name);
    expect($this->target->tokens()->count())->toBe(0)->and($this->other->tokens()->count())->toBe(1)->and($this->owner->tokens()->count())->toBe(1);
    expect($this->other->fresh()->getAttributes())->toBe($other);
    expect(DB::table('keuangan_expenses')->get()->toJson())->toBe($expenses);
    expect(DB::table('keuangan_approvals')->get()->toJson())->toBe($approvals);
    expect(DB::table('module_access')->orderBy('id')->get()->toJson())->toBe($grants);
    expect(AccountCodes::find('SIP-2'))->toBeNull()->and(AccountCodes::find('OLD-FINANCE'))->toBeNull();
    expect(AccountCodes::find('BEND-001')?->id)->toBe($this->target->id);
    expect($response->getContent())->not->toContain($input['password'], 'password_hash');
    $audit = DB::table('access_logs')->pluck('message')->implode(' ');
    expect($audit)->toContain('SIP-2', 'BEND-001')->not->toContain($input['password'], $this->target->fresh()->password_hash);
    $this->postJson('/api/v1/auth/login', ['code' => 'BEND-001', 'password' => $input['password']])->assertOk();
    $this->postJson('/api/v1/auth/login', ['code' => 'SIP-2', 'password' => $input['password']])->assertUnauthorized();
});

it('supports password-only reset without changing login aliases or account activation', function () {
    $this->target->forceFill(['is_active' => false])->save();
    AccountCodes::register($this->target->id, 'KEEP-ALIAS');
    $this->actingAs($this->owner, 'sanctum');
    $this->patchJson($this->endpoint, [...$this->payload, 'code' => 'SIP-2', 'password' => 'new-fixture-password', 'password_confirmation' => 'new-fixture-password'])->assertOk();
    expect($this->target->fresh()->code)->toBe('SIP-2')->and($this->target->fresh()->is_active)->toBeFalse();
    expect(AccountCodes::find('KEEP-ALIAS')?->id)->toBe($this->target->id);
    expect(Hash::check('new-fixture-password', $this->target->fresh()->password_hash))->toBeTrue();
});

it('keeps the password unchanged when editing only the login code', function () {
    $hash = $this->target->password_hash;
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, $this->payload)->assertOk();
    expect($this->target->fresh()->password_hash)->toBe($hash);
});

it('accepts letters-only login IDs and authenticates without case sensitivity', function (string $code) {
    $hash = $this->target->password_hash;
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, 'code' => $code])
        ->assertOk()->assertJsonPath('data.account.code', strtoupper($code));
    expect($this->target->fresh()->password_hash)->toBe($hash);
    foreach ([$code, strtolower($code), strtoupper($code)] as $login) {
        $this->postJson('/api/v1/auth/login', ['code' => $login, 'password' => 'original-fixture-password'])->assertOk();
    }
})->with(['Admin', 'Bendahara']);

it('rejects a code reserved by another primary identity or login alias without changing anything', function (bool $alias) {
    $code = $alias ? 'TAKEN-ALIAS' : $this->other->code;
    if ($alias) {
        AccountCodes::register($this->other->id, $code);
    }
    $hash = $this->target->password_hash;
    $this->target->createToken('keep session');
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, 'code' => strtolower($code)])->assertUnprocessable();
    expect($this->target->fresh()->code)->toBe('SIP-2')->and($this->target->fresh()->password_hash)->toBe($hash);
    expect($this->target->tokens()->count())->toBe(1);
})->with([false, true]);

it('rejects reserved or malformed login codes', function (string $code) {
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, 'code' => $code])->assertUnprocessable();
    expect($this->target->fresh()->code)->toBe('SIP-2');
})->with(['SASIP01', 'AMSIP0001', 'KZ001', 'ARCH-EXAMPLE', 'AB', 'with space', '漢字漢字', 'CODE/INVALID', 'THIS-CODE-IS-LONGER-THAN-THIRTY-TWO-CHARACTERS']);

it('rejects invalid new passwords without changing credentials or target sessions', function (array $input) {
    $hash = $this->target->password_hash;
    $this->target->createToken('keep session');
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, ...$input])->assertUnprocessable();
    expect($this->target->fresh()->code)->toBe('SIP-2')->and($this->target->fresh()->password_hash)->toBe($hash);
    expect($this->target->tokens()->count())->toBe(1);
})->with([
    [['password' => 'short', 'password_confirmation' => 'short']],
    [['password' => 'valid-fixture-password', 'password_confirmation' => 'different-fixture-password']],
    [['password' => 'valid-fixture-password']],
    [['password' => null, 'password_confirmation' => null]],
    [['password' => str_repeat('é', 37), 'password_confirmation' => str_repeat('é', 37)]],
]);

it('rejects stale forms and repeated submissions instead of overwriting a later reset', function () {
    $this->actingAs($this->owner, 'sanctum');
    $this->patchJson($this->endpoint, $this->payload)->assertOk();
    $this->target->createToken('new device');
    $hash = $this->target->fresh()->password_hash;
    $this->patchJson($this->endpoint, [...$this->payload, 'password' => 'stale-fixture-password', 'password_confirmation' => 'stale-fixture-password'])->assertConflict();
    expect($this->target->fresh()->password_hash)->toBe($hash)->and($this->target->tokens()->count())->toBe(1);
});

it('detects a stale version after an external password-only reset', function () {
    $hash = Hash::make('external-reset-fixture');
    $this->target->forceFill(['password_hash' => $hash])->save();
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, $this->payload)->assertConflict();
    expect($this->target->fresh()->password_hash)->toBe($hash);
});

it('blocks protected admin and shared-module accounts even with a previously obtained form version', function (string $kind) {
    if ($kind === 'role') {
        DB::table('module_access')->where('user_id', $this->target->id)->update(['role' => 'admin']);
    }
    if ($kind === 'code') {
        $this->target->forceFill(['code' => 'AMSIP1234'])->save();
    }
    if ($kind === 'shared') {
        DB::table('modules')->insertOrIgnore(['id' => 'finance-other-module', 'slug' => 'ojol', 'name' => 'Other module fixture', 'is_active' => true]);
        $module = DB::table('modules')->where('slug', 'ojol')->value('id');
        DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->target->id, 'module_id' => $module, 'role' => 'guru']);
    }
    $hash = $this->target->password_hash;
    $code = $this->target->fresh()->code;
    $this->actingAs($this->owner, 'sanctum');
    $this->getJson('/api/v1/keuangan/accounts?search='.$code)->assertOk()->assertJsonPath('data.items.0.canEdit', false)->assertJsonPath('data.items.0.version', null);
    $this->patchJson($this->endpoint, $this->payload)->assertForbidden();
    expect($this->target->fresh()->password_hash)->toBe($hash)->and($this->target->fresh()->code)->toBe($code);
})->with(['role', 'code', 'shared']);

it('does not modify the superadmin or an account outside Finance', function () {
    $outside = financeCredentialAccount('OTHER-MODULE', null);
    $this->actingAs($this->owner, 'sanctum');
    $this->patchJson('/api/v1/keuangan/accounts/'.$outside->id, $this->payload)->assertNotFound();
    $this->patchJson('/api/v1/keuangan/accounts/missing-account', $this->payload)->assertNotFound();
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->owner->id, 'module_id' => 'module-keuangan', 'role' => 'admin']);
    $this->patchJson('/api/v1/keuangan/accounts/'.$this->owner->id, $this->payload)->assertForbidden();
    expect($this->owner->fresh()->code)->toBe('SASIP01');
});

it('keeps inactive Finance read-only even for Superadmin', function () {
    DB::table('modules')->where('slug', 'keuangan')->update(['is_active' => false]);
    $this->actingAs($this->owner, 'sanctum');
    $this->getJson('/api/v1/keuangan/accounts')->assertOk()->assertJsonPath('data.readOnly', true)->assertJsonPath('data.items.0.canEdit', false);
    $this->patchJson($this->endpoint, $this->payload)->assertForbidden();
});

it('rejects attempts to modify roles activation names identity or other fields', function (string $field) {
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, $field => 'changed'])->assertUnprocessable();
    expect($this->target->fresh()->code)->toBe('SIP-2');
})->with(['userId', 'id', 'name', 'is_active', 'is_superadmin', 'role', 'moduleIds']);

it('does not revoke sessions for an empty unchanged submission', function () {
    $this->target->createToken('keep session');
    $this->actingAs($this->owner, 'sanctum')->patchJson($this->endpoint, [...$this->payload, 'code' => 'SIP-2'])->assertUnprocessable();
    expect($this->target->tokens()->count())->toBe(1);
});

it('limits credential changes to five attempts per minute', function () {
    $this->actingAs($this->owner, 'sanctum');
    for ($i = 0; $i < 5; $i++) {
        $this->patchJson($this->endpoint, [...$this->payload, 'code' => 'SIP-2'])->assertUnprocessable();
    }
    $this->patchJson($this->endpoint, $this->payload)->assertStatus(429);
    expect($this->target->fresh()->code)->toBe('SIP-2');
});
