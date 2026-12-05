<?php

namespace App\Services\Payroll;

use App\Models\TaxBracket;
use Illuminate\Support\Collection;

/**
 * Progressive income tax from the editable yearly brackets: the monthly taxable
 * income is annualized, taxed bracket by bracket, and divided back by 12.
 */
class TaxCalculator
{
    /** @var Collection<int, TaxBracket>|null */
    private ?Collection $brackets = null;

    public function monthlyTax(float $monthlyTaxableIncome): float
    {
        $yearly = max(0, $monthlyTaxableIncome) * 12;
        $tax = 0.0;

        foreach ($this->brackets() as $bracket) {
            $from = (float) $bracket->from_amount;
            $to = $bracket->to_amount !== null ? (float) $bracket->to_amount : PHP_FLOAT_MAX;

            if ($yearly <= $from) {
                break;
            }

            $tax += (min($yearly, $to) - $from) * ((float) $bracket->rate / 100);
        }

        return round($tax / 12, 2);
    }

    /**
     * @return Collection<int, TaxBracket>
     */
    private function brackets(): Collection
    {
        return $this->brackets ??= TaxBracket::query()->orderBy('from_amount')->get();
    }
}
