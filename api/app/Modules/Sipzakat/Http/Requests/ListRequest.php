<?php

namespace App\Modules\Sipzakat\Http\Requests;

use App\Http\Requests\CollectionRequest;
use Illuminate\Validation\Rule;

class ListRequest extends CollectionRequest
{
    protected function allowedFilters(): array
    {
        return ['status', 'fundTypeId', 'muzakkiId', 'from', 'to'];
    }

    protected function allowedSorts(): array
    {
        return ['name', '-date', 'date'];
    }

    public function rules(): array
    {
        return [...parent::rules(),
            'filter.status' => ['sometimes', Rule::in(['paid', 'waiting', 'cancelled', 'invalid'])],
            'filter.fundTypeId' => ['sometimes', 'string', 'max:100'],
            'filter.muzakkiId' => ['sometimes', 'string', 'max:100'],
            'filter.from' => ['sometimes', 'date_format:Y-m-d'],
            'filter.to' => ['sometimes', 'date_format:Y-m-d', Rule::when($this->filled('filter.from'), 'after_or_equal:filter.from')]];
    }
}
