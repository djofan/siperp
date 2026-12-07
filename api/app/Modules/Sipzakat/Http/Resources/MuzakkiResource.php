<?php

namespace App\Modules\Sipzakat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MuzakkiResource extends JsonResource
{
    public const FIELDS = ['phone', 'email', 'address', 'gender', 'nik', 'npwp', 'npwz', 'birthPlace', 'birthDate', 'jobId', 'institutionId', 'provinceId', 'regencyId', 'districtId', 'haulDate', 'notes'];

    public function toArray(Request $request): array
    {
        $data = ['id' => $this->id, 'name' => $this->name, 'typeId' => $this->type_id, 'version' => $this->version, 'legacyId' => $this->legacy_id, 'archived' => $this->archived_at !== null];
        foreach (self::FIELDS as $key) {
            $data[$key] = $this->payload[$key] ?? null;
        }

        return $data;
    }
}
