<?php

namespace App\Modules\Bantuan\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $label = match ($attribute) {
            'applicant.phone' => 'Nomor HP pemohon',
            'applicant.reporterPhone' => 'Nomor HP pelapor',
            default => 'Nomor telepon',
        };
        if (! is_string($value)) {
            $fail($label.' harus berupa teks berisi 8–15 angka.');

            return;
        }
        $value = trim(preg_replace('/[\x{00A0}\x{202F}]/u', ' ', preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}]/u', '', $value)));
        $digits = preg_replace('/\D/', '', $value);
        $withoutGroups = preg_replace('/\([0-9]+\)/', '', $value);
        if (! preg_match('/^\+?[0-9 ()-]+$/D', $value) || preg_match('/[()]/', $withoutGroups)
            || strlen($digits) < 8 || strlen($digits) > 15
            || (str_starts_with($value, '+') && str_starts_with($digits, '0'))) {
            $fail($label.' harus berisi 8–15 angka. Gunakan 08…, 021…, atau +62…; spasi, tanda hubung, dan kurung kode area diperbolehkan.');
        }
    }
}
