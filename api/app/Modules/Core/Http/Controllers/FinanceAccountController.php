<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Services\FinanceAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceAccountController
{
    public function index(Request $request, FinanceAccounts $accounts): JsonResponse
    {
        $input = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return response()->json(['data' => $accounts->page($request->user(), trim($input['search'] ?? ''), (int) ($input['page'] ?? 1))])
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, string $id, FinanceAccounts $accounts): JsonResponse
    {
        abort_if(array_diff(array_keys($request->all()), ['version', 'code', 'password', 'password_confirmation']), 422, 'Field tidak dikenal.');
        if (is_string($request->input('code'))) {
            $request->merge(['code' => AccountCodes::normalize($request->input('code'))]);
        }
        $input = $request->validate([
            'version' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/D'],
            'code' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]{2,31}$/D'],
            'password' => ['bail', 'sometimes', 'required', 'string', 'min:12', 'max:72', 'confirmed', function ($key, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('Password baru terlalu panjang. Gunakan maksimal 72 byte.');
                }
            }],
            'password_confirmation' => ['required_with:password', 'string'],
        ]);

        return response()->json(['data' => $accounts->update($request->user(), $id, $input)])
            ->header('Cache-Control', 'no-store, private');
    }
}
