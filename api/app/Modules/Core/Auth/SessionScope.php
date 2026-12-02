<?php

namespace App\Modules\Core\Auth;

use App\Modules\Core\Models\User;

class SessionScope
{
    public static function contributorOnly(User $user): bool
    {
        // Restrict existing wildcard portal tokens too, without changing Core staff accounts.
        return preg_match('/^KZ[0-9]{3,}$/D', (string) $user->code) === 1
            || ($user->currentAccessToken()->name ?? null) === 'lazsip-contributor';
    }
}
