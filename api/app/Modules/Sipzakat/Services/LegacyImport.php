<?php

namespace App\Modules\Sipzakat\Services;

use App\Modules\Sipzakat\Models\Income;
use App\Modules\Sipzakat\Models\Muzakki;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LegacyImport
{
    public const REFERENCES = ['fund_types' => 'name', 'programs' => 'program_name', 'zakat_types' => 'type', 'institution_types' => 'institution_name', 'jobs' => 'job_name', 'countries' => 'country_name', 'provinces' => 'province_name', 'regencies' => 'regency_name', 'districts' => 'district_name', 'phone_codes' => 'code'];

    public const MUZAKKI_MAP = ['phone' => 'no_wa', 'email' => 'email', 'address' => 'address', 'gender' => 'gender', 'nik' => 'nik', 'npwp' => 'npwp', 'npwz' => 'npwz', 'birthPlace' => 'birth_place', 'birthDate' => 'birth_date', 'jobId' => 'job_id', 'institutionId' => 'institution_type_id', 'provinceId' => 'province_id', 'regencyId' => 'regency_id', 'districtId' => 'district_id', 'haulDate' => 'haul_date', 'notes' => 'note'];

    public function read(string $file): array
    {
        if (! is_file($file) || filesize($file) > 100 * 1024 * 1024) {
            throw new RuntimeException('Invalid import file.');
        }
        $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (($data['format'] ?? null) !== 'siperp-sipzakat-v1' || ! preg_match('/^[a-f0-9]{64}$/', $data['sourceSha256'] ?? '') || ! is_array($data['tables'] ?? null)) {
            throw new RuntimeException('Invalid import format.');
        }
        $allowed = [...array_keys(self::REFERENCES), 'muzakkis', 'incomes', 'balances'];
        foreach ($data['tables'] as $table => $rows) {
            if (! in_array($table, $allowed, true) || ! is_array($rows) || count($rows) > 200000) {
                throw new RuntimeException('Unexpected import table.');
            }
            $ids = [];
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['id']) || ! is_scalar($row['id']) || strlen((string) $row['id']) > 100 || isset($ids[(string) $row['id']])) {
                    throw new RuntimeException('Invalid or duplicate source identifier.');
                }
                $ids[(string) $row['id']] = true;
                foreach ($row as $value) {
                    if (! is_null($value) && ! is_string($value)) {
                        throw new RuntimeException('Source values must be strings or null.');
                    }
                }
            }
        }
        foreach (['muzakkis', 'incomes', 'fund_types', 'programs', 'zakat_types'] as $table) {
            if (! isset($data['tables'][$table])) {
                throw new RuntimeException('Missing required import table.');
            }
        }
        $tables = $data['tables'];
        $donors = array_column($tables['muzakkis'], null, 'id');
        $funds = array_column($tables['fund_types'], null, 'id');
        $programs = array_column($tables['programs'], null, 'id');
        foreach ($tables['incomes'] as $row) {
            if (! isset($donors[$row['muzakki_id'] ?? '']) || ! isset($funds[$row['fund_type_id'] ?? '']) || ($row['program_id'] !== null && ! isset($programs[$row['program_id']]))) {
                throw new RuntimeException('Unresolved income reference.');
            }
            if (! preg_match('/^(?:0|[1-9][0-9]{0,12})$/', $row['nominal'] ?? '') || (int) $row['nominal'] > 9000000000000 || ! in_array($row['payment_status'], ['Paid', 'Waiting', 'Cancel', 'Invalid'], true)) {
                throw new RuntimeException('Unsupported legacy amount or status.');
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['date'] ?? '');
            if (! $date || $date->format('Y-m-d') !== $row['date']) {
                throw new RuntimeException('Missing or invalid income date.');
            }
            if (! empty($row['attachment'])) {
                throw new RuntimeException('Legacy attachments need a reviewed private file import.');
            }
        }

        return $data;
    }

    public function apply(array $data): array
    {
        return DB::transaction(function () use ($data) {
            if (! DB::table('modules')->where('slug', 'sipzakat')->lockForUpdate()->first()) {
                throw new RuntimeException('SIP Zakat migration is not installed.');
            }
            $created = 0;
            $skipped = 0;
            $tables = $data['tables'];
            foreach ($tables as $table => $rows) {
                $known = DB::table('sipzakat_legacy_rows')->where('source_table', $table)->pluck('source_hash', 'source_id')->all();
                foreach ($rows as $row) {
                    $hash = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
                    if (isset($known[$row['id']])) {
                        if (! hash_equals($known[$row['id']], $hash)) {
                            throw new RuntimeException('Source differs from an existing import; no rows were overwritten.');
                        }
                        $skipped++;

                        continue;
                    }
                    DB::table('sipzakat_legacy_rows')->insert(['source_table' => $table, 'source_id' => $row['id'], 'source_hash' => $hash, 'payload' => Crypt::encryptString(json_encode($row, JSON_THROW_ON_ERROR))]);
                    if (isset(self::REFERENCES[$table])) {
                        $parent = $row['province_id'] ?? $row['regency_id'] ?? $row['country_id'] ?? null;
                        DB::table('sipzakat_references')->insert(['kind' => $table, 'reference_id' => $row['id'], 'name' => $row[self::REFERENCES[$table]] ?? $row['id'], 'parent_id' => $parent, 'payload' => '{}']);
                    }
                    $created++;
                }
            }
            foreach ($tables['muzakkis'] as $row) {
                $id = 'legacy-'.$row['id'];
                if (Muzakki::where('legacy_id', $row['id'])->exists()) {
                    continue;
                }
                $payload = [];
                foreach (self::MUZAKKI_MAP as $key => $source) {
                    $payload[$key] = $row[$source] ?? null;
                }
                Muzakki::create(['id' => $id, 'legacy_id' => $row['id'], 'name' => $row['muzakki_name'] ?: 'Muzakki lama #'.$row['id'], 'type_id' => $row['zakat_type_id'], 'payload' => $payload,
                    'created_at' => $row['created_at'], 'updated_at' => $row['updated_at'], 'version' => 1]);
            }
            foreach ($tables['incomes'] as $row) {
                if (Income::where('legacy_id', $row['id'])->exists()) {
                    continue;
                }
                Income::create(['id' => 'legacy-'.$row['id'], 'legacy_id' => $row['id'], 'code' => $row['income_code'] ?? 'LAMA-'.$row['id'],
                    'muzakki_id' => 'legacy-'.$row['muzakki_id'], 'fund_type_id' => $row['fund_type_id'], 'program_id' => $row['program_id'], 'amount' => $row['nominal'], 'date' => $row['date'],
                    'status' => ['Paid' => 'paid', 'Waiting' => 'waiting', 'Cancel' => 'cancelled', 'Invalid' => 'invalid'][$row['payment_status']],
                    'payload' => ['notes' => $row['notes']], 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at'], 'version' => 1]);
            }

            return ['created' => $created, 'skipped' => $skipped, 'muzakkis' => count($tables['muzakkis']), 'incomes' => count($tables['incomes'])];
        });
    }
}
