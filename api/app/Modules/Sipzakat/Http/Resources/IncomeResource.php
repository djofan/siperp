<?php

namespace App\Modules\Sipzakat\Http\Resources;

use App\Modules\Sipzakat\Services\SignatureTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IncomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'muzakkiId' => $this->muzakki_id,
            'muzakkiName' => $this->muzakki?->name, 'fundTypeId' => $this->fund_type_id,
            'programId' => $this->program_id, 'amount' => (string) $this->amount, 'date' => $this->date,
            'status' => $this->status, 'notes' => $this->payload['notes'] ?? null,
            'receivingOfficerName' => $this->payload['receivingOfficerName'] ?? null,
            'signatureAvailable' => app(SignatureTemplate::class)->availableFor($this->resource),
            'version' => $this->version, 'legacyId' => $this->legacy_id];
    }
}
