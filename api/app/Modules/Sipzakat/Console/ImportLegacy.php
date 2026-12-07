<?php

namespace App\Modules\Sipzakat\Console;

use App\Modules\Sipzakat\Services\LegacyImport;
use Illuminate\Console\Command;

class ImportLegacy extends Command
{
    protected $signature = 'sipzakat:import {file} {--apply : Persist the reviewed import} {--sha256= : Required file checksum when applying}';

    protected $description = 'Validate a prepared SIP Zakat import; dry-run by default, never executes SQL or creates accounts';

    public function handle(LegacyImport $import): int
    {
        try {
            $file = (string) $this->argument('file');
            $data = $import->read($file);
            $checksum = hash_file('sha256', $file);
            if ($this->option('apply')) {
                if (! is_string($this->option('sha256')) || ! hash_equals($checksum, $this->option('sha256'))) {
                    $this->error('IMPORT_NOT_APPLIED: provide the reviewed file SHA256.');

                    return self::FAILURE;
                }
                $result = $import->apply($data);
                $this->line(json_encode(['status' => 'SIPZAKAT_IMPORT_COMPLETE', ...$result], JSON_THROW_ON_ERROR));
            } else {
                $this->line(json_encode(['status' => 'SIPZAKAT_IMPORT_REVIEW', 'sha256' => $checksum, 'counts' => array_map('count', $data['tables']), 'writes' => false, 'accountsCreated' => 0], JSON_THROW_ON_ERROR));
            }

            return self::SUCCESS;
        } catch (\Throwable $error) {
            // No source rows, credentials, personal information or raw exceptions in logs/output.
            $this->error('SIPZAKAT_IMPORT_FAILED: '.class_basename($error));

            return self::FAILURE;
        }
    }
}
