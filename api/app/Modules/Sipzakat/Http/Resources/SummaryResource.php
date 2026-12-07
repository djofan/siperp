<?php

namespace App\Modules\Sipzakat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Only explicitly assembled controller DTOs, never Eloquent models or raw imported rows. */
class SummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
