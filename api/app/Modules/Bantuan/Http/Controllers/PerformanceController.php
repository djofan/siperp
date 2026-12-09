<?php

namespace App\Modules\Bantuan\Http\Controllers;

use App\Modules\Bantuan\Services\Access;
use App\Modules\Bantuan\Services\Performance;
use Illuminate\Http\Request;

class PerformanceController
{
    public function __invoke(Request $request, Access $access, Performance $performance)
    {
        $access->allow($request, ['call_center', 'observer']);
        $input = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'account' => 'nullable|string|max:191',
            'kind' => 'nullable|in:created,handled,submitted,handovers',
            'taskPage' => 'nullable|integer|min:1|max:1000000',
            'casesPage' => 'nullable|integer|min:1|max:1000000',
            'page' => 'nullable|integer|min:1|max:1000000',
        ]);

        return response()->json(['data' => $performance->report($input)])
            ->header('Cache-Control', 'private, no-store');
    }
}
