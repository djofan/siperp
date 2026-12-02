<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Auth\SessionScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_active, 401, 'Account is inactive.');
        if (SessionScope::contributorOnly($request->user())) {
            abort_unless($request->is('api/v1/auth/me', 'api/v1/auth/logout', 'api/v1/lazsip/contributor/me', 'api/v1/lazsip/contributor/me/*'),
                403, 'Akun kontributor hanya dapat mengakses dashboard kontributor LAZSIP.');
        }

        return $next($request);
    }
}
