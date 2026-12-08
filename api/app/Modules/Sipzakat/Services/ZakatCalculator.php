<?php

namespace App\Modules\Sipzakat\Services;

final class ZakatCalculator
{
    /** Stateless estimate in whole rupiah. Does not create a receipt or retain assets. */
    public function calculate(array $input): array
    {
        $type = $input['type'];
        $period = $type === 'income' ? $input['period'] : 'yearly';
        if ($type === 'fitrah') {
            return ['type' => $type, 'period' => null, 'baseAmount' => (string) $input['fitrahPerPerson'],
                'nisabAnnual' => null, 'nisabPeriod' => null, 'ratePercent' => null,
                'amount' => (string) ((int) $input['fitrahPerPerson'] * $input['people']),
                'eligible' => true, 'reason' => 'ready'];
        }

        $base = $type === 'maal'
            ? max(0, (int) $input['wealth'] - (int) ($input['dueDebt'] ?? '0'))
            : (int) $input['income'] + (int) ($input['additionalIncome'] ?? '0');
        $annualNisab = (int) $input['goldPricePerGram'] * 85;
        // Compare without rounding down the monthly nisab or using floating point.
        $meetsNisab = $base > 0 && $base * ($period === 'monthly' ? 12 : 1) >= $annualNisab;
        $haulReady = $type !== 'maal' || $input['haulCompleted'];
        $eligible = $meetsNisab && $haulReady;

        return ['type' => $type, 'period' => $period, 'baseAmount' => (string) $base,
            'nisabAnnual' => (string) $annualNisab,
            'nisabPeriod' => (string) ($period === 'monthly' ? intdiv($annualNisab + 11, 12) : $annualNisab),
            'ratePercent' => '2.5', 'amount' => $eligible ? (string) intdiv($base + 39, 40) : '0',
            'eligible' => $eligible, 'reason' => ! $meetsNisab ? 'below_nisab' : (! $haulReady ? 'haul_pending' : 'ready')];
    }
}
