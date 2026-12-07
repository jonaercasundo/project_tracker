<?php

namespace App\Services;

use App\Models\PplFactoryCostLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;

class PplFactoryCostService
{
    public function amountInPhp(PplFactoryCostLine $line): ?string
    {
        if ($line->quantity === null || $line->unit_cost === null || $line->exchange_rate_php === null) {
            return null;
        }

        return (string) BigDecimal::of((string) $line->quantity)
            ->multipliedBy((string) $line->unit_cost)
            ->multipliedBy((string) $line->exchange_rate_php)
            ->toScale(2, RoundingMode::HALF_UP);
    }

    /** @param Collection<int, PplFactoryCostLine> $lines
     * @return array{quote_php: ?string, actual_php: ?string, quote_incomplete: int, actual_incomplete: int, quote_count: int, actual_count: int}
     */
    public function totals(Collection $lines): array
    {
        $totals = ['quote' => BigDecimal::zero(), 'actual' => BigDecimal::zero()];
        $incomplete = ['quote' => 0, 'actual' => 0];
        $counts = ['quote' => 0, 'actual' => 0];

        foreach ($lines as $line) {
            $counts[$line->cost_type]++;
            $amountPhp = $this->amountInPhp($line);
            if ($amountPhp === null) {
                $incomplete[$line->cost_type]++;

                continue;
            }

            $totals[$line->cost_type] = $totals[$line->cost_type]->plus($amountPhp);
        }

        return [
            'quote_php' => $counts['quote'] > $incomplete['quote'] ? (string) $totals['quote']->toScale(2, RoundingMode::HALF_UP) : null,
            'actual_php' => $counts['actual'] > $incomplete['actual'] ? (string) $totals['actual']->toScale(2, RoundingMode::HALF_UP) : null,
            'quote_incomplete' => $incomplete['quote'],
            'actual_incomplete' => $incomplete['actual'],
            'quote_count' => $counts['quote'],
            'actual_count' => $counts['actual'],
        ];
    }
}
