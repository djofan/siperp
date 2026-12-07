<?php

namespace App\Modules\Sipzakat\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrivateAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->attributes->get('module_role'), ['superadmin', 'admin', 'operator', 'viewer'], true), 403);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
