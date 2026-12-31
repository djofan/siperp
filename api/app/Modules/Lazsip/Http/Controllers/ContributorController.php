<?php

namespace App\Modules\Lazsip\Http\Controllers;

use App\Modules\Lazsip\Models\Contributor;
use App\Modules\Lazsip\Services\ContributorAccountService;
use App\Modules\Lazsip\Services\ContributorReferralService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContributorController
{
    private function authorize(Request $request): void
    {
        abort_unless($request->user()?->is_superadmin || $request->attributes->get('module_role') === 'admin', 403, 'Hanya superadmin atau admin LAZSIP yang dapat mengelola kontributor.');
    }

    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:191', 'email' => 'nullable|email|max:191',
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/D'], 'isActive' => 'required|boolean',
            'commissionPercent' => 'sometimes|numeric|min:0|max:100|decimal:0,2',
            'zakatCommissionPercent' => 'sometimes|numeric|min:0|max:100|decimal:0,2',
            'campaignCommissionPercent' => 'sometimes|numeric|min:0|max:100|decimal:0,2',
            'loginPassword' => $this->passwordRules(),
            'profile' => 'sometimes|array:nik,birthPlace,birthDate,address,occupation,bankName,accountNumber,accountName,skNumber,skDate,notes',
            'profile.nik' => ['nullable', 'string', 'regex:/^[0-9]{16}$/D'],
            'profile.birthDate' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'profile.skDate' => 'nullable|date_format:Y-m-d',
            'profile.birthPlace' => 'nullable|string|max:191', 'profile.address' => 'nullable|string|max:2000',
            'profile.occupation' => 'nullable|string|max:191', 'profile.bankName' => 'nullable|string|max:100',
            'profile.accountNumber' => 'nullable|string|max:100', 'profile.accountName' => 'nullable|string|max:191',
            'profile.skNumber' => 'nullable|string|max:191', 'profile.notes' => 'nullable|string|max:5000',
        ]);
        $legacy = (float) ($data['commissionPercent'] ?? 0);
        $data['zakatCommissionPercent'] ??= $legacy;
        $data['campaignCommissionPercent'] ??= $legacy;
        return $data;
    }

    private function passwordRules(bool $required = false): array
    {
        return [$required ? 'required' : 'sometimes', 'nullable', 'string', 'min:10', 'max:72', 'confirmed', function ($attribute, $value, $fail): void {
            if (is_string($value) && strlen($value) > 72) {
                $fail('Password maksimal 72 byte. Kurangi panjang atau karakter multibyte pada password.');
            }
        }];
    }

    private function ledger(string $id)
    {
        return DB::table('lazsip_contributor_referrals as r')->join('payment_transactions as t', 't.id', '=', 'r.transaction_id')
            ->where('r.contributor_id', $id)->where('t.module_source', 'lazsip')->whereIn('t.source_type', ['zakat', 'campaign']);
    }

    private function eligible(string $id)
    {
        return $this->ledger($id)->where('t.status', 'paid')->whereNotIn('t.gateway', ['simulation', 'ipaymu_sandbox']);
    }

    private function representation(Contributor $row, bool $detail = false): array
    {
        $eligible = $this->eligible($row->id);
        $result = ['id' => $row->id, 'name' => $row->name, 'email' => $row->email, 'phone' => $row->phone, 'isActive' => $row->is_active,
            'hasLogin' => (bool) $row->user_id, 'loginCode' => $row->login_code, 'loginManaged' => app(ContributorAccountService::class)->canManage($row),
            'commissionPercent' => $row->zakat_commission_rate / 100, 'zakatCommissionPercent' => $row->zakat_commission_rate / 100, 'campaignCommissionPercent' => $row->campaign_commission_rate / 100, 'referralCode' => $row->referral_code,
            'referralPath' => '/lazsip/r/'.$row->referral_code, 'createdAt' => $row->created_at->toISOString(),
            'paidTransactionCount' => (clone $eligible)->count(), 'paidZakatAmount' => (int) (clone $eligible)->sum('t.amount'),
            'commissionDue' => (int) (clone $eligible)->whereNull('r.payout_id')->sum('r.commission_amount'),
            'commissionPaid' => (int) DB::table('lazsip_contributor_payouts')->where('contributor_id', $row->id)->sum('amount')];
        if ($detail) {
            $result['profile'] = $row->profile ?? (object) [];
            $result['documents'] = DB::table('lazsip_contributor_documents')->where('contributor_id', $row->id)->whereNull('deleted_at')->orderByDesc('created_at')->get(['id', 'kind', 'name', 'size', 'created_at as createdAt']);
            $result['payouts'] = DB::table('lazsip_contributor_payouts')->where('contributor_id', $row->id)->orderByDesc('created_at')->get(['id', 'amount', 'paid_at as paidAt', 'note', 'created_at as createdAt']);
        }

        return $result;
    }

    public function index(Request $request)
    {
        $this->authorize($request);
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1']);
        $page = Contributor::with('user')->orderByDesc('created_at')->orderBy('id')->paginate($request->integer('per_page', 100));
        $page->through(fn ($row) => $this->representation($row));

        return response()->json($page)->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $id)
    {
        $this->authorize($request);

        return response()->json(['data' => $this->representation(Contributor::findOrFail($id), true)])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $this->authorize($request);
        $data = $this->input($request);
        $request->validate(['loginPassword' => $this->passwordRules(true)]);
        try {
            $row = DB::transaction(function () use ($data, $request): Contributor {
                $row = new Contributor;
                $row->forceFill(['name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'], 'is_active' => $data['isActive'],
                    'commission_rate' => (int) round((float) $data['zakatCommissionPercent'] * 100), 'zakat_commission_rate' => (int) round((float) $data['zakatCommissionPercent'] * 100), 'campaign_commission_rate' => (int) round((float) $data['campaignCommissionPercent'] * 100), 'profile' => $data['profile'] ?? [], 'created_by' => $request->user()->id]);
                app(ContributorAccountService::class)->save($row, $data);
                $row->save();

                return $row;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah digunakan akun lain. Gunakan email yang berbeda.']);
        }
        Log::notice('LAZSIP contributor created.', ['contributor_id' => $row->id, 'actor_id' => $request->user()->id]);

        return response()->json(['data' => $this->representation($row, true)], 201)->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, string $id)
    {
        $this->authorize($request);
        $data = $this->input($request);
        try {
            DB::transaction(function () use ($id, $data): void {
                $row = Contributor::whereKey($id)->lockForUpdate()->firstOrFail();
                $row->forceFill(['name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'], 'is_active' => $data['isActive'],
                    'commission_rate' => (int) round((float) $data['zakatCommissionPercent'] * 100), 'zakat_commission_rate' => (int) round((float) $data['zakatCommissionPercent'] * 100), 'campaign_commission_rate' => (int) round((float) $data['campaignCommissionPercent'] * 100), ...(array_key_exists('profile', $data) ? ['profile' => $data['profile']] : [])]);
                app(ContributorAccountService::class)->save($row, $data);
                $row->save();
                if (! $row->is_active && $row->user) {
                    $row->user->tokens()->where('name', 'lazsip-contributor')->delete();
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah digunakan akun lain. Gunakan email yang berbeda.']);
        }
        Log::notice('LAZSIP contributor updated.', ['contributor_id' => $id, 'actor_id' => $request->user()->id]);

        return response()->json(['ok' => true]);
    }

    public function transactions(Request $request, string $id)
    {
        $this->authorize($request);
        Contributor::findOrFail($id);
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1']);

        return response()->json($this->ledger($id)->orderByDesc('t.created_at')->orderBy('t.id')->paginate($request->integer('per_page', 100), [
            't.id', 't.tracking_code as trackingCode', 't.amount', 't.status', 't.gateway', 't.paid_at as paidAt', 't.created_at as createdAt',
            'r.commission_rate as commissionRate', 'r.commission_amount as commissionAmount', 'r.payout_id as payoutId', 'r.source',
        ]))->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, string $id)
    {
        $this->authorize($request);
        $permanent = $request->boolean('permanent');
        $row = DB::transaction(function () use ($id, $permanent, $request): Contributor {
            $contributor = Contributor::with('user')->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($permanent) {
                abort_unless(! $contributor->is_active, 422, 'Nonaktifkan akun terlebih dahulu sebelum menghapus permanen.');
                abort_unless($request->input('confirmation') === $contributor->name, 422, 'Konfirmasi nama akun tidak sesuai.');
                $hasHistory = DB::table('lazsip_contributor_referrals')->where('contributor_id', $id)->exists()
                    || DB::table('lazsip_contributor_payouts')->where('contributor_id', $id)->exists()
                    || DB::table('lazsip_contributor_documents')->where('contributor_id', $id)->exists();
                abort_unless(! $hasHistory, 422, 'Akun ini memiliki riwayat. Gunakan Arsipkan akun agar audit tetap utuh.');
            }
            if ($contributor->user) {
                $contributor->user->tokens()->where('name', 'lazsip-contributor')->delete();
            }
            $permanent ? $contributor->forceDelete() : $contributor->delete();
            return $contributor;
        }, 3);

        Log::notice($permanent ? 'LAZSIP contributor permanently deleted by administrator.' : 'LAZSIP contributor archived by administrator.', [
            'contributor_id' => $row->id,
            'actor_id' => $request->user()->id,
        ]);

        return response()->json(['ok' => true]);
    }

    public function payout(Request $request, string $id)
    {
        $this->authorize($request);
        $data = $request->validate(['transactionIds' => 'required|array|min:1|max:100', 'transactionIds.*' => 'required|string|max:191|distinct',
            'paidAt' => 'required|date_format:Y-m-d|before_or_equal:today', 'note' => 'nullable|string|max:2000', 'confirmed' => 'required|accepted']);
        $payoutId = DB::transaction(function () use ($request, $id, $data): string {
            Contributor::whereKey($id)->lockForUpdate()->firstOrFail();
            $rows = $this->eligible($id)->whereIn('t.id', $data['transactionIds'])->whereNull('r.payout_id')->lockForUpdate()->get(['r.transaction_id', 'r.commission_amount']);
            abort_unless($rows->count() === count($data['transactionIds']), 409, 'Ada transaksi yang belum lunas, merupakan simulasi, atau bagiannya sudah dibayar. Muat ulang daftar transaksi.');
            $amount = (int) $rows->sum('commission_amount');
            abort_unless($amount > 0, 422, 'Jumlah bagian yang dipilih harus lebih dari nol.');
            $payoutId = (string) Str::uuid();
            DB::table('lazsip_contributor_payouts')->insert(['id' => $payoutId, 'contributor_id' => $id, 'amount' => $amount, 'paid_at' => $data['paidAt'],
                'note' => $data['note'] ?? null, 'recorded_by' => $request->user()->id, 'created_at' => now()]);
            DB::table('lazsip_contributor_referrals')->whereIn('transaction_id', $rows->pluck('transaction_id'))->update(['payout_id' => $payoutId]);

            return $payoutId;
        }, 5);
        Log::notice('LAZSIP contributor commission marked paid.', ['payout_id' => $payoutId, 'actor_id' => $request->user()->id]);

        return response()->json(['ok' => true, 'id' => $payoutId], 201);
    }

    public function referral(string $code, ContributorReferralService $referrals)
    {
        $row = $referrals->active($code);

        return response()->json(['data' => ['referralCode' => $row->referral_code, 'referralToken' => $referrals->token($row)]])->header('Cache-Control', 'no-store, private');
    }

    public function upload(Request $request, string $id)
    {
        $this->authorize($request);
        Contributor::findOrFail($id);
        $data = $request->validate(['kind' => 'required|in:ktp,sk,supporting,payout', 'file' => 'required|file|max:10240']);
        $file = $request->file('file');
        $documentId = (string) Str::uuid();
        $path = 'lazsip/contributors/'.$id.'/'.$documentId.'.enc';
        abort_unless(Storage::disk('local')->put($path, Crypt::encryptString(file_get_contents($file->getRealPath()))), 503, 'Berkas belum dapat disimpan. Coba lagi.');
        try {
            DB::table('lazsip_contributor_documents')->insert(['id' => $documentId, 'contributor_id' => $id, 'kind' => $data['kind'],
                'name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 250, ''), 'path' => $path, 'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id, 'created_at' => now()]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return response()->json(['ok' => true, 'id' => $documentId], 201);
    }

    public function document(Request $request, string $id, string $documentId)
    {
        $this->authorize($request);
        $row = DB::table('lazsip_contributor_documents')->where('id', $documentId)->where('contributor_id', $id)->whereNull('deleted_at')->first();
        abort_unless($row, 404);
        if ($request->isMethod('delete')) {
            DB::table('lazsip_contributor_documents')->where('id', $documentId)->update(['deleted_at' => now()]);
            Log::notice('LAZSIP contributor document removed.', ['document_id' => $documentId, 'actor_id' => $request->user()->id]);

            return response()->json(['ok' => true]);
        }
        abort_unless(Storage::disk('local')->exists($row->path), 404);
        $bytes = Crypt::decryptString(Storage::disk('local')->get($row->path));

        return response()->streamDownload(fn () => print ($bytes), $row->name, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }
}
