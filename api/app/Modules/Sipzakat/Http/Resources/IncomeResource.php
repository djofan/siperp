<?php

namespace App\Modules\Sipzakat\Http\Resources;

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
            'version' => $this->version, 'legacyId' => $this->legacy_id];
    }
}
