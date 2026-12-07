<?php

namespace App\Modules\Sipzakat\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Workflow
{
    public function writer(Request $request, bool $adminOnly = false): void
    {
        $roles = $adminOnly ? ['admin', 'superadmin'] : ['admin', 'superadmin', 'operator'];
        abort_unless(in_array($request->attributes->get('module_role'), $roles, true), 403);
    }

    public function run(Request $request, string $operation, array $data, callable $write): string
    {
        $this->writer($request);

        return DB::transaction(function () use ($request, $operation, $data, $write) {
            // Serialize writes and imports in this module, including receipt creation and retries.
            DB::table('modules')->where('slug', 'sipzakat')->lockForUpdate()->first();
            $fingerprint = hash('sha256', $operation.json_encode($data, JSON_THROW_ON_ERROR));
            $event = DB::table('sipzakat_events')->where('actor_id', $request->user()->id)->where('request_id', $data['requestId'])->first();
            if ($event) {
                abort_unless(hash_equals($event->fingerprint, $fingerprint), 409, 'Permintaan yang sama memiliki isi berbeda.');

                return $event->resource_id;
            }
            [$id, $before, $after] = $write();
            DB::table('sipzakat_events')->insert(['actor_id' => $request->user()->id, 'request_id' => $data['requestId'], 'operation' => $operation, 'resource_id' => $id, 'fingerprint' => $fingerprint,
                'payload' => Crypt::encryptString(json_encode(['before' => $before, 'after' => $after, 'reason' => $data['reason'] ?? null], JSON_THROW_ON_ERROR)), 'created_at' => now()]);

            return $id;
        });
    }

    public function reference(?string $id, string $kind): void
    {
        if ($id !== null && ! DB::table('sipzakat_references')->where('kind', $kind)->where('reference_id', $id)->exists()) {
            throw ValidationException::withMessages([$kind => 'Pilihan tidak tersedia. Muat ulang daftar pilihan.']);
        }
    }
}
