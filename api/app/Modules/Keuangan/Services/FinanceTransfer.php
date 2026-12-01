<?php

namespace App\Modules\Keuangan\Services;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\UserService;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/** CLI-only transfer of an audited local copy. No HTTP route, overwrite or maintenance mode. */
class FinanceTransfer
{
    public const COLUMNS = [
        'users' => 'id,name,code,email,password_hash,is_active,is_superadmin,created_at',
        'keuangan_sources' => 'id,name,archived_at,created_at,updated_at',
        'keuangan_categories' => 'id,name,archived_at,created_at,updated_at',
        'keuangan_approval_rules' => 'id,min_amount,max_amount,active,version,created_at,updated_at',
        'keuangan_rule_approvers' => 'rule_id,user_id',
        'keuangan_expenses' => 'id,source_id,category_id,recipient,amount,description,created_by,origin,version,archived_at,created_at,updated_at,revision',
        'keuangan_approvals' => 'id,expense_id,assigned_user_id,decision,note,rule_snapshot,version,legacy_updated_at,created_at,updated_at,revision,cancelled_at,cancel_reason',
        'keuangan_approval_events' => 'id,approval_id,actor_id,action,origin,changes,reason,recorded_at',
        'keuangan_import_batches' => 'id,origin,snapshot_hash,dump_hash,mapping_hash,timezone,summary,completed_at',
        'keuangan_legacy_links' => 'id,origin,legacy_table,legacy_id,target_id,source_hash,target_hash,batch_id',
    ];

    public const ROLE_CODES = ['SIP-1' => 'finance_admin', 'SIP-2' => 'treasurer', 'SIP-3' => 'approver'];

    private const RETIRED_ROLE_MIGRATION = '2026_11_19_000002_retire_keuangan_chair_access';

    public function guard(string $expectedDatabase): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException('Transfer hanya melalui CLI.');
        }
        $c = DB::connection();
        if (app()->environment('testing') && $c->getDriverName() === 'sqlite' && $c->getDatabaseName() === ':memory:' && $expectedDatabase === ':memory:') {
            return;
        }
        if (! app()->environment('production') || ! in_array($c->getDriverName(), ['mysql', 'mariadb'], true) || $expectedDatabase !== 'siperp' || $c->getDatabaseName() !== $expectedDatabase || ! in_array($c->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException('Tujuan harus database siperp di MySQL localhost production; tidak ada override konfigurasi.');
        }
    }

    private function fail(bool $bad, string $message): void
    {
        if ($bad) {
            throw new RuntimeException($message);
        }
    }

    private function rows(string $dir, string $table): Generator
    {
        $file = fopen($dir.'/'.$table.'.jsonl', 'rb');
        if (! $file) {
            throw new RuntimeException('Berkas paket tidak tersedia.');
        }
        try {
            while (($line = fgets($file, 1048577)) !== false) {
                $this->fail(! str_ends_with($line, "\n"), 'Baris paket terpotong/terlalu besar.');
                $row = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
                $this->fail(! is_array($row) || array_keys($row) !== explode(',', self::COLUMNS[$table]), 'Kolom paket tidak sesuai allowlist.');
                foreach ($row as $value) {
                    $this->fail(! is_null($value) && ! is_scalar($value), 'Nilai paket harus literal, bukan ekspresi.');
                }
                yield $row;
            }
        } finally {
            fclose($file);
        }
    }

    private function package(string $dir): array
    {
        $manifest = json_decode(file_get_contents($dir.'/manifest.json'), true, 32, JSON_THROW_ON_ERROR);
        $this->fail(($manifest['format'] ?? null) !== 'keuangan-transfer-v1' || array_keys($manifest['tables'] ?? []) !== array_keys(self::COLUMNS), 'Manifest transfer tidak sesuai.');
        foreach (self::COLUMNS as $table => $columns) {
            $m = $manifest['tables'][$table];
            $path = $dir.'/'.$table.'.jsonl';
            $this->fail(! is_int($m['count'] ?? null) || $m['count'] < 0 || ! is_file($path) || ! hash_equals($m['sha256'] ?? '', hash_file('sha256', $path)), 'Checksum paket tidak cocok: '.$table);
            $this->fail(! Schema::hasTable($table) || array_diff(explode(',', $columns), Schema::getColumnListing($table)), 'Schema target belum sesuai: '.$table);
            $count = 0;
            foreach ($this->rows($dir, $table) as $row) {
                $count++;
                if ($table === 'users') {
                    $this->fail(! isset(self::ROLE_CODES[$row['code']]) || (string) $row['is_active'] !== '1' || (string) $row['is_superadmin'] !== '0' || ! preg_match('/^\$2[aby]\$[0-9]{2}\$[.\/A-Za-z0-9]{53}$/D', $row['password_hash']), 'Paket akun harus tiga akun Core Keuangan non-superadmin dengan hash bcrypt.');
                }
                if ($table === 'keuangan_approval_rules') {
                    $this->fail((string) $row['active'] !== '0', 'Aturan historis harus nonaktif.');
                }
                if ($table === 'keuangan_approvals') {
                    $this->fail(! $row['cancelled_at'] || $row['cancel_reason'] !== 'legacy_import' || ! in_array($row['decision'], ['waiting', 'approved', 'rejected'], true), 'Assignment historis harus tetap ditutup.');
                }
                if ($table === 'keuangan_expenses') {
                    $this->fail($row['origin'] !== 'legacy' || $row['created_by'] !== null || ! preg_match('/^[0-9]+$/D', (string) $row['amount']), 'Pengeluaran harus mempertahankan provenance legacy.');
                }
                if ($table === 'keuangan_approval_events') {
                    $this->fail($row['action'] !== 'imported_baseline' || $row['origin'] !== 'legacy' || $row['actor_id'] !== null, 'Event harus baseline impor historis.');
                }
            }
            $this->fail($count !== $m['count'], 'Jumlah baris paket tidak cocok: '.$table);
        }
        $accounts = iterator_to_array($this->rows($dir, 'users'), false);
        $this->fail(count($accounts) !== 3 || count(array_unique(array_column($accounts, 'code'))) !== 3 || count(array_unique(array_column($accounts, 'id'))) !== 3, 'Paket wajib memiliki tepat tiga identitas berbeda.');

        return [$manifest, $accounts];
    }

    private function keyQuery(string $table, array $row)
    {
        $query = DB::table($table);
        foreach ($table === 'keuangan_rule_approvers' ? ['rule_id', 'user_id'] : ['id'] as $key) {
            $query->where($key, $row[$key]);
        }

        return $query;
    }

    private function canonical(array $row): array
    {
        foreach ($row as $key => &$value) {
            if ($value === null) {
                continue;
            }
            if (in_array($key, ['summary', 'changes', 'rule_snapshot'], true)) {
                $value = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
            } elseif (str_ends_with($key, '_at')) {
                $value = CarbonImmutable::parse($value, 'UTC')->format('Y-m-d H:i:s.u');
            } else {
                $value = (string) $value;
            }
        }
        unset($value);

        return $row;
    }

    private function financeTables(): array
    {
        return array_values(array_filter(
            Schema::getTableListing(null, false),
            static fn (string $table): bool => str_starts_with($table, 'keuangan_'),
        ));
    }

    private function legacyRoleRetired(): bool
    {
        return Schema::hasTable('migrations') && DB::table('migrations')->where('migration', self::RETIRED_ROLE_MIGRATION)->exists();
    }

    public function verify(string $dir, string $expectedDatabase): array
    {
        $this->guard($expectedDatabase);
        [$manifest, $accounts] = $this->package($dir);
        $this->fail($this->legacyRoleRetired(), 'Mapping role Ketua pada paket legacy sudah dipensiunkan; gunakan rekonsiliasi dengan mapping akun saat ini.');
        $module = DB::table('modules')->where('slug', 'keuangan')->first();
        $this->fail(! $module || ! $module->is_active, 'Modul Keuangan harus sudah aktif.');
        foreach ($this->financeTables() as $table) {
            $this->fail(DB::table($table)->count() !== ($manifest['tables'][$table]['count'] ?? 0), 'Jumlah hasil transfer tidak cocok: '.$table);
        }
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($this->rows($dir, $table) as $row) {
                $actual = $this->keyQuery($table, $row)->first(explode(',', $columns));
                $this->fail(! $actual || $this->canonical((array) $actual) != $this->canonical($row), 'Isi hasil transfer berbeda: '.$table);
            }
        }
        foreach ($accounts as $account) {
            $grants = DB::table('module_access')->where('user_id', $account['id'])->get();
            $this->fail($grants->count() !== 1 || $grants[0]->module_id !== $module->id || $grants[0]->role !== self::ROLE_CODES[$account['code']] || AccountCodes::find($account['code'])?->id !== $account['id'], 'Scope akses/kode akun berbeda.');
        }

        return ['verified' => true, 'counts' => array_map(fn ($m) => $m['count'], $manifest['tables']), 'accounts' => array_map(fn ($a) => ['code' => $a['code'], 'role' => self::ROLE_CODES[$a['code']]], $accounts)];
    }

    public function plan(string $dir, string $expectedDatabase): array
    {
        $this->guard($expectedDatabase);
        [$manifest, $accounts] = $this->package($dir);
        $module = DB::table('modules')->where('slug', 'keuangan')->first();
        $errors = [];
        if (! $module || ! $module->is_active) {
            $errors[] = 'module_not_active';
        }
        if ($this->legacyRoleRetired()) {
            $errors[] = 'legacy_role_mapping_retired';
        }
        $present = [];
        foreach ($this->financeTables() as $table) {
            $present[$table] = DB::table($table)->count();
        }
        $state = 'fresh';
        if (array_sum($present) > 0) {
            try {
                $this->verify($dir, $expectedDatabase);
                $state = 'complete';
            } catch (RuntimeException $error) {
                $errors[] = 'target_finance_not_empty_or_differs';
            }
        }
        if ($state !== 'complete') {
            foreach ($accounts as $a) {
                if (DB::table('users')->where('id', $a['id'])->orWhere('code', $a['code'])->orWhere('email', $a['email'])->exists() || DB::table('user_login_codes')->where('code', $a['code'])->exists()) {
                    $errors[] = 'account_collision:'.$a['code'];
                }
            }
        }
        $plan = ['format' => 'keuangan-transfer-plan-v1', 'manifestSha256' => hash_file('sha256', $dir.'/manifest.json'), 'database' => $expectedDatabase, 'moduleId' => $module?->id, 'state' => $state, 'existingFinanceRows' => $present, 'counts' => array_map(fn ($m) => $m['count'], $manifest['tables']), 'conflicts' => $errors];
        $plan['targetRequirement'] = 'empty_or_exact_same_legacy_package';
        $plan['conflictHints'] = in_array('target_finance_not_empty_or_differs', $errors, true)
            ? ['Katalog bawaan, program, transaksi atau hasil transfer yang berubah sudah ada. Tool legacy tidak menghapus atau menggabungkannya; gunakan rekonsiliasi terpisah.']
            : [];
        if (in_array('legacy_role_mapping_retired', $errors, true)) {
            $plan['conflictHints'][] = 'Paket v1 masih memuat role Ketua historis. Role tersebut tidak boleh diaktifkan kembali; gunakan mapping akun saat ini.';
        }
        $plan['reviewToken'] = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));

        return $plan;
    }

    public function apply(string $dir, string $expectedDatabase, string $reviewToken, string $backup, string $backupSha256): array
    {
        $this->guard($expectedDatabase);
        $this->fail(! is_file($backup) || filesize($backup) < 20 || ! hash_equals($backupSha256, hash_file('sha256', $backup)), 'Backup belum tersedia/checksum berubah.');

        return DB::transaction(function () use ($dir, $expectedDatabase, $reviewToken) {
            DB::table('modules')->where('slug', 'keuangan')->lockForUpdate()->firstOrFail();
            $plan = $this->plan($dir, $expectedDatabase);
            $this->fail(in_array('target_finance_not_empty_or_differs', $plan['conflicts'], true), 'Preflight berkonflik: target Keuangan sudah terisi atau berbeda. Tidak ada data yang dihapus, ditimpa, atau digabung oleh tool legacy.');
            $this->fail(in_array('legacy_role_mapping_retired', $plan['conflicts'], true), 'Preflight berkonflik: mapping role Ketua legacy sudah dipensiunkan. Tidak ada akun atau akses yang dibuat.');
            $this->fail($plan['conflicts'] || ! hash_equals($plan['reviewToken'], $reviewToken), 'Preflight berubah/berkonflik; tidak ada data yang ditimpa.');
            if ($plan['state'] === 'complete') {
                return ['applied' => false, ...$this->verify($dir, $expectedDatabase)];
            }
            foreach ($this->rows($dir, 'users') as $row) {
                $user = new User;
                $user->forceFill($row)->save();
                DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => $plan['moduleId'], 'role' => self::ROLE_CODES[$row['code']]]);
            }
            foreach (array_keys(self::COLUMNS) as $table) {
                if ($table === 'users') {
                    continue;
                }
                $chunk = [];
                foreach ($this->rows($dir, $table) as $row) {
                    $chunk[] = $row;
                    if (count($chunk) === 200) {
                        DB::table($table)->insert($chunk);
                        $chunk = [];
                    }
                }
                if ($chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
            $verified = $this->verify($dir, $expectedDatabase);
            app(UserService::class)->log('Transfer salinan lokal Keuangan selesai; manifest '.$plan['manifestSha256'].'; tiga akun khusus Keuangan; tanpa perubahan modul lain.');

            return ['applied' => true, ...$verified];
        }, 1);
    }
}
