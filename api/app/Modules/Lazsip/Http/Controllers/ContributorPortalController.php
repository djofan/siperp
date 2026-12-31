<?php

namespace App\Modules\Lazsip\Http\Controllers;

use App\Modules\Core\Auth\AccountCodes;
use App\Modules\Core\Auth\TokenIssuer;
use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\Contributor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ContributorPortalController
{
    private function own(Request $request): Contributor
    {
        $row = Contributor::with('user')->where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_unless($row && $row->user?->is_active, 403, 'Akses kontributor tidak tersedia atau sedang dinonaktifkan. Hubungi admin LAZSIP.');

        return $row;
    }

    private function ledger(Contributor $row)
    {
        return DB::table('lazsip_contributor_referrals as r')->join('payment_transactions as t', 't.id', '=', 'r.transaction_id')
            ->where('r.contributor_id', $row->id)->where('t.module_source', 'lazsip')->whereIn('t.source_type', ['zakat', 'campaign']);
    }

    public function access(Request $request)
    {
        $row = $this->own($request);

        return response()->json(['data' => ['name' => $row->name, 'loginCode' => $row->login_code]])->header('Cache-Control', 'no-store, private');
    }

    public function login(Request $request, TokenIssuer $issuer)
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => AccountCodes::normalize($request->input('code'))]);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:32', 'regex:/^KZ[0-9]{3,}$/D'], 'password' => 'required|string|max:72', 'remember' => 'sometimes|boolean']);
        abort_if(strlen($data['password']) > 72, 401, 'Kode akun atau password salah.');
        $user = AccountCodes::find($data['code']);
        abort_unless($user && $user->is_active, 401, 'Kode akun atau password salah.');
        $remember = $request->boolean('remember');
        $minutes = $remember ? config('frontend.remembered_session_minutes') : config('frontend.browser_session_token_minutes');
        $token = DB::transaction(function () use ($user, $data, $issuer, $minutes) {
            $row = Contributor::where('user_id', $user->id)->where('login_code', $data['code'])->lockForUpdate()->first();
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($row && $row->is_active && $locked->is_active
                && Hash::check($data['password'], $locked->password_hash), 401, 'Kode akun atau password salah.');

            return $issuer->issue($locked, 'lazsip-contributor', now()->addMinutes($minutes))->plainTextToken;
        }, 3);

        return response()->json(['ok' => true, 'redirectTo' => '/lazsip/kontributor'])->header('Cache-Control', 'no-store, private')
            ->withCookie(cookie('sip_session', $token, $remember ? $minutes : 0, '/', null, config('frontend.secure_cookie'), true, false, 'lax'));
    }

    public function show(Request $request)
    {
        $row = $this->own($request);
        $ledger = $this->ledger($row)->whereNotIn('t.gateway', ['simulation', 'ipaymu_sandbox']);
        $paid = (clone $ledger)->where('t.status', 'paid');
        $profile = $row->profile ?? [];
        $months = [];
        $start = CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->subMonths(11);
        for ($i = 0; $i < 12; $i++) {
            $month = $start->addMonths($i);
            $months[$month->format('Y-m')] = ['month' => $month->format('Y-m'), 'amount' => 0, 'transactionCount' => 0, 'commission' => 0];
        }
        $since = $start->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $rows = (clone $paid)->whereRaw('COALESCE(t.paid_at,t.created_at) >= ?', [$since])->get(['t.amount', 't.paid_at', 't.created_at', 'r.commission_amount']);
        foreach ($rows as $payment) {
            $month = CarbonImmutable::parse($payment->paid_at ?? $payment->created_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('Y-m');
            if (isset($months[$month])) {
                $months[$month]['amount'] += (int) $payment->amount;
                $months[$month]['commission'] += (int) $payment->commission_amount;
                $months[$month]['transactionCount']++;
            }
        }
        $result = ['name' => $row->name, 'email' => $row->email, 'loginCode' => $row->login_code, 'phone' => $row->phone, 'joinedAt' => $row->created_at->toISOString(),
            'referralCode' => $row->referral_code, 'referralPath' => '/lazsip/r/'.$row->referral_code, 'commissionPercent' => $row->commission_rate / 100,
            'paidTransactionCount' => (clone $paid)->count(), 'paidZakatAmount' => (int) (clone $paid)->sum('t.amount'),
            'pendingTransactionCount' => (clone $ledger)->where('t.status', 'pending')->count(), 'failedTransactionCount' => (clone $ledger)->where('t.status', 'failed')->count(),
            'commissionDue' => (int) (clone $paid)->whereNull('r.payout_id')->sum('r.commission_amount'),
            'commissionPaid' => (int) DB::table('lazsip_contributor_payouts')->where('contributor_id', $row->id)->sum('amount'),
            'monthlyPerformance' => array_values($months),
            'bank' => ['bankName' => $profile['bankName'] ?? null, 'accountNumber' => $profile['accountNumber'] ?? null, 'accountName' => $profile['accountName'] ?? null],
        ];

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function transactions(Request $request)
    {
        $row = $this->own($request);
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1', 'status' => 'sometimes|nullable|in:paid,pending,failed']);
        $query = $this->ledger($row);
        if ($request->filled('status')) {
            $query->where('t.status', $request->input('status'));
        }
        $page = $query->orderByDesc('t.created_at')->orderBy('t.id')->paginate($request->integer('per_page', 20), [
            't.tracking_code as trackingCode', 't.amount', 't.status', 't.gateway', 't.paid_at as paidAt', 't.created_at as createdAt',
            'r.commission_rate as commissionRate', 'r.commission_amount as commissionAmount', 'r.payout_id', 'r.source', 't.source_type as sourceType', 't.source_id as sourceId',
        ]);
        $page->through(function ($payment): array {
            $simulation = in_array($payment->gateway, ['simulation', 'ipaymu_sandbox'], true);

            return ['trackingCode' => $payment->trackingCode, 'amount' => (int) $payment->amount, 'status' => $payment->status,
                'isSimulation' => $simulation, 'paidAt' => $payment->paidAt, 'createdAt' => $payment->createdAt,
                'commissionPercent' => $payment->commissionRate / 100, 'commissionAmount' => (int) $payment->commissionAmount,
                'commissionStatus' => $payment->payout_id ? 'paid' : ($payment->status === 'paid' && ! $simulation ? 'unpaid' : 'ineligible'), 'source' => $payment->source,
                'sourceType' => $payment->sourceType, 'sourceId' => $payment->sourceId];
        });

        return response()->json($page)->header('Cache-Control', 'no-store, private');
    }

    public function payouts(Request $request)
    {
        $row = $this->own($request);
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1']);

        return response()->json(DB::table('lazsip_contributor_payouts')->where('contributor_id', $row->id)->orderByDesc('created_at')->orderBy('id')
            ->paginate($request->integer('per_page', 20), ['id', 'amount', 'paid_at as paidAt', 'note', 'created_at as createdAt']))->header('Cache-Control', 'no-store, private');
    }

    public function proofs(Request $request)
    {
        $row = $this->own($request);
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1']);

        return response()->json(DB::table('lazsip_contributor_documents')->where('contributor_id', $row->id)->where('kind', 'payout')->whereNull('deleted_at')
            ->orderByDesc('created_at')->orderBy('id')->paginate($request->integer('per_page', 20), ['id', 'name', 'created_at as createdAt']))->header('Cache-Control', 'no-store, private');
    }

    public function document(Request $request, string $documentId)
    {
        $row = $this->own($request);
        $doc = DB::table('lazsip_contributor_documents')->where('id', $documentId)->where('contributor_id', $row->id)->where('kind', 'payout')->whereNull('deleted_at')->first();
        abort_unless($doc && Storage::disk('local')->exists($doc->path), 404);
        $bytes = Crypt::decryptString(Storage::disk('local')->get($doc->path));

        return response()->streamDownload(fn () => print ($bytes),$doc->name,['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }
}
