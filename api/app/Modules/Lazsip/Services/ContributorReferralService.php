<?php

namespace App\Modules\Lazsip\Services;

use App\Modules\Lazsip\Models\Contributor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContributorReferralService
{
    public function normalize(?string $code): string
    {
        return strtoupper(trim($code ?? ''));
    }

    public function active(string $code): Contributor
    {
        $row = Contributor::whereRaw('UPPER(referral_code) = ?', [$this->normalize($code)])->where('is_active', true)->first();
        if (! $row) {
            throw ValidationException::withMessages(['referralCode' => 'Kode referral tidak ditemukan atau kontributor sudah tidak aktif. Periksa kembali kode Anda.']);
        }

        return $row;
    }

    public function token(Contributor $row): string
    {
        return Crypt::encryptString(json_encode(['code' => $row->referral_code, 'expires' => now()->addDays(7)->timestamp], JSON_THROW_ON_ERROR));
    }

    public function resolve(array $input): ?Contributor
    {
        $code = $this->normalize($input['referralCode'] ?? null);
        $token = $input['referralToken'] ?? null;
        if ($token) {
            try {
                $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
                if (($payload['expires'] ?? 0) < now()->timestamp || $this->normalize($payload['code'] ?? '') !== $code) {
                    throw new \RuntimeException;
                }
            } catch (\Throwable) {
                throw ValidationException::withMessages(['referralCode' => 'Link referral tidak valid atau sudah kedaluwarsa. Buka kembali link dari kontributor.']);
            }
        }
        if (! $code) {
            return null;
        }
        if (($input['moduleSource'] ?? '') !== 'lazsip' || ($input['sourceType'] ?? '') !== 'zakat') {
            throw ValidationException::withMessages(['referralCode' => 'Kode kontributor hanya dapat dipakai untuk pembayaran zakat LAZSIP.']);
        }

        return $this->active($code);
    }

    public function record(string $transactionId, Contributor $row, bool $fromLink, int $amount): void
    {
        DB::table('lazsip_contributor_referrals')->insertOrIgnore([
            'transaction_id' => $transactionId, 'contributor_id' => $row->id, 'referral_code' => $row->referral_code,
            'source' => $fromLink ? 'link' : 'code', 'created_at' => now(),
            'commission_rate' => $row->commission_rate,
            'commission_amount' => intdiv($amount * (int) $row->commission_rate, 10000),
        ]);
    }
}
