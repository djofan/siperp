<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Auth\SessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SessionController
{
    public function profile(Request $request): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:191']]);
        $user = $request->user();
        $user->forceFill(['name' => trim($input['name'])])->save();

        return response()->json(['data' => [
            'userId' => $user->id, 'name' => $user->name, 'code' => $user->code,
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function password(Request $request): JsonResponse
    {
        $input = $request->validate([
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed', 'different:current_password', function ($key, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('Password baru terlalu panjang. Gunakan maksimal 72 byte.');
                }
            }],
        ]);
        $request->user()->forceFill(['password_hash' => Hash::make($input['password'])])->save();
        $current = $request->user()->currentAccessToken();
        $tokens = $request->user()->tokens();
        if ($current) {
            $tokens->where('id', '!=', $current->id);
        }
        $tokens->delete();

        return response()->json(['data' => ['message' => 'Password berhasil diubah. Sesi pada perangkat lain telah diakhiri.']]);
    }

    public function show(Request $request, SessionData $sessions): JsonResponse
    {
        return response()->json(['data' => $sessions->forUser($request->user())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true])->withCookie(cookie()->forget('sip_session'));
    }
}
