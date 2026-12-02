<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Auth\SessionData;
use App\Modules\Core\Auth\TokenIssuer;
use App\Modules\Core\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LoginController
{
    public function __invoke(LoginRequest $request, TokenIssuer $issuer, SessionData $sessions): JsonResponse
    {
        $user = AccountCodes::find($request->validated('code'));
        abort_unless($user && $user->is_active && Hash::check($request->validated('password'), $user->password_hash), 401, 'Kode akun atau password salah.');
        $pwa = $request->boolean('pwa');
        $contributorLogin = str_starts_with(AccountCodes::normalize($request->validated('code')), 'KZ');
        abort_if($contributorLogin, 403, 'Akun KZ hanya dapat masuk melalui Masuk Kontributor di footer website LAZSIP.');
        if ($pwa) {
            $module = DB::table('modules')->where('slug', 'bantuan')->first();
            abort_unless($module && ($user->is_superadmin || $module->is_active && DB::table('module_access')->where('module_id', $module->id)->where('user_id', $user->id)->exists()), 403, 'Akses Bantuan diperlukan untuk masuk ke aplikasi.');
        }
        $remember = $pwa || $request->boolean('remember');
        $minutes = $pwa ? config('frontend.pwa_session_minutes') : ($remember ? config('frontend.remembered_session_minutes') : config('frontend.browser_session_token_minutes'));
        $token = $pwa ? $user->createToken('next-server', ['*', 'bantuan-pwa-persistent'], now()->addMinutes($minutes)) : $issuer->issue($user, 'next-server', now()->addMinutes($minutes));
        $user->withAccessToken($token->accessToken);

        return response()->json(['ok' => true, 'data' => $sessions->forUser($user)])
            ->withCookie(cookie('sip_session', $token->plainTextToken, $remember ? $minutes : 0, '/', null, config('frontend.secure_cookie'), true, false, 'lax'));
    }
}
