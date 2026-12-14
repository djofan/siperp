<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class FinanceAccounts
{
    public function __construct(private UserService $users) {}

    private function authorize(User $actor): void
    {
        abort_unless($actor->is_active && $actor->is_superadmin, 403, 'Hanya Superadmin yang dapat mengelola akun Keuangan.');
    }

    private function version(User $user): string
    {
        return hash_hmac('sha256', json_encode([$user->id, $user->code, $user->password_hash], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function restriction(User $user, Collection $access, string $moduleId): ?string
    {
        if ($user->is_superadmin || preg_match('/^AMSIP[0-9]+$/D', $user->code) || $access->contains('role', 'admin')) {
            return 'Akun admin Core dikelola melalui pengaturan Core.';
        }
        if ($access->contains(fn ($entry) => $entry->module_id !== $moduleId)) {
            return 'Akun ini dipakai lintas modul. Kelola melalui Core.';
        }
        $roles = array_keys(config('modules.account_management.keuangan.roles', []));
        if ($access->isEmpty() || $access->contains(fn ($entry) => ! in_array($entry->role, $roles, true))) {
            return 'Peran akun ini memerlukan pemeriksaan melalui Core.';
        }

        return null;
    }

    private function row(User $user, Collection $access, string $moduleId, bool $readOnly): array
    {
        $labels = config('modules.account_management.keuangan.roles', []);
        $roles = $access->where('module_id', $moduleId)->pluck('role')->unique()->sort()->values()->all();
        $restriction = $this->restriction($user, $access, $moduleId);
        if ($readOnly) {
            $restriction = 'Modul Keuangan belum aktif.';
        }

        return [
            'id' => $user->id, 'name' => $user->name, 'code' => $user->code, 'active' => $user->is_active,
            'roles' => $roles, 'roleLabel' => implode(', ', array_map(fn ($role) => $labels[$role] ?? ($role === 'admin' ? 'Administrator modul' : 'Peran lama'), $roles)),
            'canEdit' => $restriction === null, 'restriction' => $restriction,
            'version' => $restriction === null ? $this->version($user) : null,
        ];
    }

    public function page(User $actor, string $search, int $requestedPage): array
    {
        $this->authorize($actor);
        $module = DB::table('modules')->where('slug', 'keuangan')->first();
        abort_unless($module, 404);
        $query = User::whereIn('id', DB::table('module_access')->where('module_id', $module->id)->select('user_id'));
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'));
        }
        $total = (clone $query)->count();
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, $requestedPage);
        $users = $query->orderBy('name')->orderBy('id')->skip(($page - 1) * 25)->take(25)
            ->get(['id', 'name', 'code', 'is_active', 'is_superadmin', 'password_hash']);
        $access = DB::table('module_access')->whereIn('user_id', $users->pluck('id'))
            ->get(['user_id', 'module_id', 'role'])->groupBy('user_id');
        $readOnly = ! $module->is_active;

        return [
            'items' => $users->map(fn ($user) => $this->row($user, $access->get($user->id, collect()), $module->id, $readOnly))->all(),
            'page' => $page, 'pages' => $pages, 'total' => $total, 'readOnly' => $readOnly,
        ];
    }

    public function update(User $actor, string $id, array $input): array
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $id, $input) {
            $module = DB::table('modules')->where('slug', 'keuangan')->lockForUpdate()->first();
            abort_unless($module && $module->is_active, 403, 'Aktifkan modul Keuangan sebelum mengubah akun.');
            $target = User::whereKey($id)->lockForUpdate()->first();
            abort_unless($target, 404, 'Akun Keuangan tidak ditemukan.');
            $access = DB::table('module_access')->where('user_id', $id)->lockForUpdate()->get(['user_id', 'module_id', 'role']);
            abort_unless($access->contains('module_id', $module->id), 404, 'Akun Keuangan tidak ditemukan.');
            abort_if($target->id === $actor->id, 403, 'Gunakan Profil untuk mengganti password akun sendiri.');
            $restriction = $this->restriction($target, $access, $module->id);
            abort_if($restriction !== null, 403, $restriction ?? '');
            abort_unless(hash_equals($this->version($target), $input['version']), 409, 'Akun sudah berubah. Muat ulang daftar sebelum menyimpan kembali.');

            $code = AccountCodes::normalize($input['code']);
            $codeChanged = $code !== $target->code;
            $passwordChanged = array_key_exists('password', $input);
            if (! $codeChanged && ! $passwordChanged) {
                throw ValidationException::withMessages(['code' => 'Ubah kode akun atau isi password baru sebelum menyimpan.']);
            }
            if ($codeChanged) {
                if (! AccountCodes::valid($code) || preg_match('/^(SASIP|AMSIP|KZ|ARCH-)/', $code)) {
                    throw ValidationException::withMessages(['code' => 'Gunakan 3–32 huruf, angka, tanda hubung atau garis bawah. Awalan ini tidak boleh memakai kode khusus admin, kontributor, atau arsip.']);
                }
                if (User::where('code', $code)->where('id', '!=', $id)->exists()
                    || DB::table('user_login_codes')->where('code', $code)->where('user_id', '!=', $id)->exists()) {
                    throw ValidationException::withMessages(['code' => 'Kode akun sudah digunakan. Pilih kode lain.']);
                }
            }

            $oldCode = $target->code;
            $target->code = $code;
            if ($passwordChanged) {
                $target->password_hash = Hash::make($input['password']);
            }
            try {
                $target->save();
            } catch (QueryException $error) {
                if (preg_match('/unique|duplicate/i', $error->getMessage())) {
                    throw ValidationException::withMessages(['code' => 'Kode akun sudah digunakan. Pilih kode lain.']);
                }
                throw $error;
            }
            if ($codeChanged) {
                // Every login alias belongs to the same identity. Retire only this target's old aliases.
                DB::table('user_login_codes')->where('user_id', $id)->where('code', '!=', $code)->delete();
            }
            $target->tokens()->delete();
            $this->users->log($actor->name.' memperbarui kredensial akun Keuangan '.$target->name.' (ID '.$id.'): '
                .($codeChanged ? 'kode '.$oldCode.' menjadi '.$code : 'kode tetap').' ; password '.($passwordChanged ? 'direset' : 'tetap').'.');

            return [
                'account' => $this->row($target, $access, $module->id, false),
                'message' => 'Akun berhasil diperbarui. Akun tersebut perlu masuk kembali menggunakan kredensial terbaru.',
            ];
        });
    }
}
