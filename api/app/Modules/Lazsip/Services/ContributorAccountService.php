<?php

namespace App\Modules\Lazsip\Services;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\Contributor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ContributorAccountService
{
    public function canManage(Contributor $row): bool
    {
        return $row->login_managed && $row->user && ! $row->user->is_superadmin
            && ! DB::table('module_access')->where('user_id', $row->user_id)->exists();
    }

    // Called in the contributor write transaction. No public enrollment or role grants.
    public function save(Contributor $row, array $input): void
    {
        $password = $input['loginPassword'] ?? null;
        if ($row->user_id) {
            $user = User::whereKey($row->user_id)->lockForUpdate()->firstOrFail();
            $row->setRelation('user', $user);
            if (! $this->canManage($row)) {
                if ($password) {
                    throw ValidationException::withMessages(['loginPassword' => 'Akun ini terhubung ke akun Core yang sudah ada. Password harus dikelola melalui pengelolaan akun Core.']);
                }

                return;
            }
        } elseif (! $password) {
            return;
        } else {
            $user = new User;
            $user->is_active = true;
            $user->is_superadmin = false;
            $user->code = AccountCodes::next('lazsip-contributor');
        }
        $email = strtolower(trim($input['email'] ?? ''));
        if ($email && User::whereRaw('LOWER(email) = ?', [$email])->when($user->id, fn ($q) => $q->where('id', '!=', $user->id))->exists()) {
            throw ValidationException::withMessages(['email' => 'Email sudah dipakai akun lain. Gunakan email khusus kontributor yang belum terdaftar.']);
        }
        $user->name = $input['name'];
        if ($email) {
            $user->email = $email;
        }
        if ($password) {
            $user->password_hash = Hash::make($password);
        }
        $invalidate = $user->exists && ($user->isDirty('email') || $user->isDirty('password_hash'));
        $user->save();
        if ($invalidate) {
            $user->tokens()->delete();
        }
        $row->user_id = $user->id;
        if (! $row->login_code) {
            $row->login_code = $user->code;
        }
        $row->login_managed = true;
        $row->setRelation('user', $user);
    }
}
