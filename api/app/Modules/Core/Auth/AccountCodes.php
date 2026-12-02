<?php

namespace App\Modules\Core\Auth;

use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Core owns the login namespace; optional modules only supply their existing codes. */
class AccountCodes
{
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public static function valid(string $code): bool
    {
        return (bool) preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $code);
    }

    public static function next(string $kind = 'member'): string
    {
        return DB::transaction(function () use ($kind) {
            $key = match ($kind) {
                'admin' => 'core-admin-login', 'lazsip-contributor' => 'core-lazsip-contributor-login', default => 'core-login'
            };
            DB::table('participant_sequences')->insertOrIgnore(['module_slug' => $key, 'last_number' => 0]);
            $counter = DB::table('participant_sequences')->where('module_slug', $key)->lockForUpdate()->first();
            $number = $counter->last_number;
            do {
                $prefix = match ($kind) {
                    'admin' => 'AMSIP','lazsip-contributor' => 'KZ',default => 'SIP-'
                };
                $padding = match ($kind) {
                    'admin' => 4,'lazsip-contributor' => 3,default => 6
                };
                $code = $prefix.str_pad((string) ++$number, $padding, '0', STR_PAD_LEFT);
            } while (DB::table('user_login_codes')->where('code', $code)->exists());
            DB::table('participant_sequences')->where('module_slug', $key)->update(['last_number' => $number]);

            return $code;
        }, 3);
    }

    /** Caller holds the bantuan module lock through user creation. */
    public static function nextBantuan(): string
    {
        for ($number = 1; $number <= 999; $number++) {
            $code = 'SIP'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            if (! DB::table('user_login_codes')->where('code', $code)->exists()
                && ! User::where('code', $code)->exists()) {
                return $code;
            }
        }
        throw ValidationException::withMessages(['code' => 'Seluruh kode SIP001–SIP999 sudah digunakan.']);
    }

    public static function releaseBantuan(User $user): void
    {
        if (! preg_match('/^SIP[0-9]{3}$/D', $user->code)) {
            return;
        }
        $user->code = 'ARCH-'.strtoupper(substr(hash('sha256', $user->id), 0, 24));
        $user->save();
    }

    public static function register(string $userId, string $code): void
    {
        $code = self::normalize($code);
        if (! self::valid($code)) {
            throw ValidationException::withMessages(['code' => 'Kode akun harus terdiri dari 3–32 huruf, angka, tanda hubung, atau garis bawah.']);
        }
        if (str_starts_with($code, 'SASIP') && ($code !== 'SASIP01' || ! User::whereKey($userId)->where('is_superadmin', true)->exists())) {
            throw ValidationException::withMessages(['code' => 'Kode SASIP01 hanya untuk satu akun superadmin.']);
        }
        DB::table('user_login_codes')->insertOrIgnore(['code' => $code, 'user_id' => $userId]);
        if (DB::table('user_login_codes')->where('code', $code)->value('user_id') !== $userId) {
            throw ValidationException::withMessages(['code' => 'Kode akun sudah digunakan akun lain.']);
        }
    }

    public static function find(string $code): ?User
    {
        $code = self::normalize($code);
        if (! self::valid($code)) {
            return null;
        }
        $id = DB::table('user_login_codes')->where('code', $code)->value('user_id');

        return $id ? User::find($id) : null;
    }

    public static function ensureAdmin(User $user): void
    {
        if ($user->is_superadmin || preg_match('/^AMSIP\d{4,}$/D', $user->code)) {
            return;
        }
        $user->code = self::next('admin');
        $user->save();
    }
}
