<?php

namespace App\Modules\Core\Auth;

use App\Modules\Core\Models\User;
use Carbon\CarbonInterface;
use Laravel\Sanctum\NewAccessToken;

class TokenIssuer
{
    public function issue(User $user, string $name = 'next-server', ?CarbonInterface $expiresAt = null): NewAccessToken
    {
        $contributor = $name === 'lazsip-contributor' || preg_match('/^KZ[0-9]{3,}$/D', (string) $user->code);

        return $user->createToken($contributor ? 'lazsip-contributor' : $name, $contributor ? ['lazsip-contributor'] : ($name === 'bantuan-mobile' ? ['bantuan-mobile'] : ['*']), $expiresAt ?? now()->addDays(7));
    }
}
