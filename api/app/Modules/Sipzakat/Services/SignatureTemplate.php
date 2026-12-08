<?php

namespace App\Modules\Sipzakat\Services;

use App\Modules\Sipzakat\Models\Income;
use Illuminate\Support\Facades\Storage;

final class SignatureTemplate
{
    public const PATH = 'sipzakat/templates/irfandi-signature.png';

    public function availableFor(Income $income): bool
    {
        return $income->status === 'paid'
            && ($income->payload['receivingOfficerName'] ?? null) === 'Muhamad Irfandi'
            && Storage::disk('local')->exists(self::PATH);
    }

    public function contentsFor(Income $income): string
    {
        abort_unless($this->availableFor($income), 404);
        $bytes = Storage::disk('local')->get(self::PATH);
        abort_unless(is_string($bytes) && str_starts_with($bytes, "\x89PNG\r\n\x1a\n"), 404);

        return $bytes;
    }
}
