<?php

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\UserService;
use App\Modules\Keuangan\Services\FinanceTransfer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function financeTransferFixture(): array
{
    $dir = sys_get_temp_dir().'/finance-transfer-'.bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    $rows = array_fill_keys(array_keys(FinanceTransfer::COLUMNS), []);
    $date = '2026-01-01 10:00:00';
    foreach (FinanceTransfer::ROLE_CODES as $code => $role) {
        $id = 'transfer-'.strtolower($code);
        $rows['users'][] = ['id' => $id, 'name' => 'Synthetic '.$role, 'code' => $code, 'email' => $id.'@accounts.sip.invalid', 'password_hash' => Hash::make('synthetic-test-password'), 'is_active' => 1, 'is_superadmin' => 0, 'created_at' => $date];
        $rows['keuangan_rule_approvers'][] = ['rule_id' => 'qa-rule', 'user_id' => $id];
        $rows['keuangan_approvals'][] = ['id' => 'qa-'.$code, 'expense_id' => 'qa-expense', 'assigned_user_id' => $id, 'decision' => 'waiting', 'note' => null, 'rule_snapshot' => null, 'version' => 1, 'legacy_updated_at' => $date, 'created_at' => $date, 'updated_at' => $date, 'revision' => 1, 'cancelled_at' => $date, 'cancel_reason' => 'legacy_import'];
        $rows['keuangan_approval_events'][] = ['id' => 'qa-event-'.$code, 'approval_id' => 'qa-'.$code, 'actor_id' => null, 'action' => 'imported_baseline', 'origin' => 'legacy', 'changes' => '{"decision":"waiting"}', 'reason' => 'Synthetic baseline', 'recorded_at' => $date];
    }
    foreach (['keuangan_sources', 'keuangan_categories'] as $table) {
        $rows[$table][] = ['id' => 'qa-'.$table, 'name' => 'Synthetic master', 'archived_at' => null, 'created_at' => $date, 'updated_at' => $date];
    }
    $rows['keuangan_approval_rules'][] = ['id' => 'qa-rule', 'min_amount' => '0', 'max_amount' => '9000000000000000', 'active' => 0, 'version' => 1, 'created_at' => $date, 'updated_at' => $date];
    $rows['keuangan_expenses'][] = ['id' => 'qa-expense', 'source_id' => 'qa-keuangan_sources', 'category_id' => 'qa-keuangan_categories', 'recipient' => 'Synthetic recipient', 'amount' => '9000000000000000', 'description' => 'Test only', 'created_by' => null, 'origin' => 'legacy', 'version' => 1, 'archived_at' => null, 'created_at' => $date, 'updated_at' => $date, 'revision' => 1];
    $rows['keuangan_import_batches'][] = ['id' => 'qa-batch', 'origin' => 'qa-origin', 'snapshot_hash' => str_repeat('a', 64), 'dump_hash' => str_repeat('b', 64), 'mapping_hash' => str_repeat('c', 64), 'timezone' => 'Asia/Jakarta', 'summary' => '{"counts":{"added":1}}', 'completed_at' => $date];
    $rows['keuangan_legacy_links'][] = ['id' => str_repeat('d', 64), 'origin' => 'qa-origin', 'legacy_table' => 'expenses', 'legacy_id' => '1', 'target_id' => 'qa-expense', 'source_hash' => str_repeat('e', 64), 'target_hash' => str_repeat('f', 64), 'batch_id' => 'qa-batch'];
    financeTransferWrite($dir, $rows);
    $backup = $dir.'/backup.sql.gz';
    file_put_contents($backup, gzencode('-- synthetic backup, no user data'));

    return [$dir, $rows, $backup];
}

function financeTransferWrite(string $dir, array $rows): void
{
    $manifest = ['format' => 'keuangan-transfer-v1', 'tables' => []];
    foreach (FinanceTransfer::COLUMNS as $table => $columns) {
        $body = '';
        foreach ($rows[$table] as $row) {
            $body .= json_encode($row, JSON_THROW_ON_ERROR)."\n";
        }
        file_put_contents($dir.'/'.$table.'.jsonl', $body);
        $manifest['tables'][$table] = ['count' => count($rows[$table]), 'sha256' => hash('sha256', $body)];
    }
    file_put_contents($dir.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
}

beforeEach(function () {
    // These legacy fixtures require an empty target. Never clear a real database.
    $connection = DB::connection();
    if (! app()->environment('testing') || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
        throw new LogicException('Finance transfer fixtures require SQLite :memory:.');
    }
    $this->initialMasters = [];
    foreach (['keuangan_sources', 'keuangan_categories'] as $table) {
        $this->initialMasters[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        DB::table($table)->delete();
    }
    // Simulate the original v1 role policy only inside this disposable database.
    $this->retiredRoleMigration = (array) DB::table('migrations')->where('migration', '2026_11_19_000002_retire_keuangan_chair_access')->first();
    DB::table('migrations')->where('migration', '2026_11_19_000002_retire_keuangan_chair_access')->delete();
    DB::table('modules')->where('slug', 'keuangan')->update(['is_active' => true]);
    [$this->dir, $this->rows, $this->backup] = financeTransferFixture();
    $this->transfer = app(FinanceTransfer::class);
});

afterEach(function () {
    foreach (glob($this->dir.'/*') as $file) {
        unlink($file);
    }
    rmdir($this->dir);
});

it('transfers only finance and three Core accounts without modifying existing accounts or posting money', function () {
    $native = app(UserService::class)->create(['name' => 'Native administrator', 'password' => 'native-test-password']);
    $original = (array) DB::table('users')->where('id', $native->id)->first();
    $plan = $this->transfer->plan($this->dir, ':memory:');
    expect($plan['state'])->toBe('fresh')->and($plan['conflicts'])->toBe([])->and(User::count())->toBe(1);
    $result = $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup));
    expect($result['applied'])->toBeTrue()->and($result['verified'])->toBeTrue()
        ->and((array) DB::table('users')->where('id', $native->id)->first())->toBe($original)
        ->and(DB::table('core_expenses')->count())->toBe(0)
        ->and(DB::table('keuangan_approvals')->whereNull('cancelled_at')->count())->toBe(0);
    foreach (FinanceTransfer::ROLE_CODES as $code => $role) {
        $user = AccountCodes::find($code);
        expect($user->is_superadmin)->toBeFalse()->and($user->is_active)->toBeTrue()
            ->and(Hash::check('synthetic-test-password', $user->password_hash))->toBeTrue()
            ->and(DB::table('module_access')->where('user_id', $user->id)->value('role'))->toBe($role);
    }
    $again = $this->transfer->plan($this->dir, ':memory:');
    expect($again['state'])->toBe('complete');
    $logs = DB::table('access_logs')->count();
    expect($this->transfer->apply($this->dir, ':memory:', $again['reviewToken'], $this->backup, hash_file('sha256', $this->backup))['applied'])->toBeFalse()
        ->and(DB::table('access_logs')->count())->toBe($logs)->and(User::count())->toBe(4);
});

it('refuses code collisions and stale review tokens without taking over accounts', function () {
    $plan = $this->transfer->plan($this->dir, ':memory:');
    (new User)->forceFill(['id' => 'other-owner', 'code' => 'SIP-1', 'name' => 'Another owner', 'email' => 'other@example.test', 'password_hash' => Hash::make('another-test-password'), 'is_active' => true, 'is_superadmin' => false])->save();
    expect($this->transfer->plan($this->dir, ':memory:')['conflicts'])->toContain('account_collision:SIP-1');
    try {
        $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup));
    } finally {
        expect(User::count())->toBe(1)->and(DB::table('keuangan_expenses')->count())->toBe(0);
    }
})->throws(RuntimeException::class, 'Preflight berubah');

it('refuses existing finance rows rather than overwriting or merging them', function () {
    DB::table('keuangan_sources')->insert(['id' => 'native-source', 'name' => 'Native source']);
    expect($this->transfer->plan($this->dir, ':memory:')['conflicts'])->toContain('target_finance_not_empty_or_differs');
    expect(DB::table('keuangan_sources')->where('id', 'native-source')->value('name'))->toBe('Native source');
});

it('preserves the current migration seeded catalogs and explains why legacy transfer is blocked', function () {
    foreach ($this->initialMasters as $table => $rows) {
        DB::table($table)->insert($rows);
    }
    $plan = $this->transfer->plan($this->dir, ':memory:');
    expect($plan['conflicts'])->toContain('target_finance_not_empty_or_differs')
        ->and($plan['targetRequirement'])->toBe('empty_or_exact_same_legacy_package')
        ->and($plan['conflictHints'])->not->toBeEmpty();
    expect(fn () => $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup)))
        ->toThrow(RuntimeException::class, 'target Keuangan sudah terisi');
    foreach ($this->initialMasters as $table => $rows) {
        expect(DB::table($table)->get()->map(fn ($row) => (array) $row)->all())->toBe($rows);
    }
    expect(User::count())->toBe(0)->and(DB::table('keuangan_expenses')->count())->toBe(0);
});

it('refuses existing programs outside the old transfer allowlist and preserves them', function () {
    DB::table('keuangan_programs')->insert(['id' => 'native-program', 'name' => 'Native program']);
    $plan = $this->transfer->plan($this->dir, ':memory:');
    expect($plan['existingFinanceRows']['keuangan_programs'])->toBe(1)
        ->and($plan['conflicts'])->toContain('target_finance_not_empty_or_differs');
    expect(fn () => $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup)))
        ->toThrow(RuntimeException::class, 'target Keuangan sudah terisi');
    expect(DB::table('keuangan_programs')->where('id', 'native-program')->value('name'))->toBe('Native program')
        ->and(User::count())->toBe(0);
});

it('refuses to recreate the retired chair access even on an otherwise empty target', function () {
    DB::table('migrations')->insert($this->retiredRoleMigration);
    $plan = $this->transfer->plan($this->dir, ':memory:');
    expect($plan['conflicts'])->toContain('legacy_role_mapping_retired');
    expect(fn () => $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup)))
        ->toThrow(RuntimeException::class, 'mapping role Ketua legacy sudah dipensiunkan');
    expect(fn () => $this->transfer->verify($this->dir, ':memory:'))
        ->toThrow(RuntimeException::class, 'Mapping role Ketua');
    expect(User::count())->toBe(0)->and(DB::table('module_access')->count())->toBe(0);
});

it('rejects changed package bytes before any write', function () {
    file_put_contents($this->dir.'/users.jsonl', "\n", FILE_APPEND);
    $this->transfer->plan($this->dir, ':memory:');
})->throws(RuntimeException::class, 'Checksum paket');

it('blocks extra fields, superadmin accounts and active historical rules', function (string $case) {
    if ($case === 'extra') {
        $this->rows['users'][0]['unexpected'] = 'not allowed';
    }
    if ($case === 'superadmin') {
        $this->rows['users'][0]['is_superadmin'] = 1;
    }
    if ($case === 'active') {
        $this->rows['keuangan_approval_rules'][0]['active'] = 1;
    }
    financeTransferWrite($this->dir, $this->rows);
    $this->transfer->plan($this->dir, ':memory:');
})->with(['extra', 'superadmin', 'active'])->throws(RuntimeException::class);

it('requires a verified backup before applying', function () {
    $plan = $this->transfer->plan($this->dir, ':memory:');
    $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, str_repeat('0', 64));
})->throws(RuntimeException::class, 'Backup belum');

it('rolls back created accounts grants and business data on late foreign key failure', function () {
    $this->rows['keuangan_legacy_links'][0]['batch_id'] = 'missing-batch';
    financeTransferWrite($this->dir, $this->rows);
    $plan = $this->transfer->plan($this->dir, ':memory:');
    try {
        $this->transfer->apply($this->dir, ':memory:', $plan['reviewToken'], $this->backup, hash_file('sha256', $this->backup));
    } finally {
        expect(User::count())->toBe(0)->and(DB::table('module_access')->count())->toBe(0)
            ->and(DB::table('user_login_codes')->count())->toBe(0)->and(DB::table('keuangan_expenses')->count())->toBe(0);
    }
})->throws(QueryException::class);

it('does not accept a different database identity', function () {
    $this->transfer->guard('another_database');
})->throws(RuntimeException::class, 'Tujuan harus');
