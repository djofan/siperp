<?php

namespace App\Modules\Sipzakat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalculateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $money = ['string', 'regex:/^(?:0|[1-9][0-9]{0,12})$/', function ($key, $value, $fail) {
            if ((int) $value > 9000000000000) {
                $fail('Nominal melebihi batas kalkulator.');
            }
        }];
        $nonzero = ['not_in:0'];
        $maal = $this->input('type') === 'maal';
        $income = $this->input('type') === 'income';
        $fitrah = $this->input('type') === 'fitrah';

        return [
            'type' => ['required', Rule::in(['maal', 'income', 'fitrah'])],
            'wealth' => [Rule::excludeIf(! $maal), 'required', ...$money],
            'dueDebt' => [Rule::excludeIf(! $maal), 'sometimes', ...$money],
            'haulCompleted' => [Rule::excludeIf(! $maal), 'required', 'boolean'],
            'income' => [Rule::excludeIf(! $income), 'required', ...$money],
            'additionalIncome' => [Rule::excludeIf(! $income), 'sometimes', ...$money],
            'period' => [Rule::excludeIf(! $income), 'required', Rule::in(['monthly', 'yearly'])],
            'goldPricePerGram' => [Rule::excludeIf($fitrah), 'required', ...$money, ...$nonzero],
            'people' => [Rule::excludeIf(! $fitrah), 'required', 'integer', 'min:1', 'max:10000'],
            'fitrahPerPerson' => [Rule::excludeIf(! $fitrah), 'required', 'string', 'regex:/^[1-9][0-9]{0,7}$/'],
        ];
    }
}
