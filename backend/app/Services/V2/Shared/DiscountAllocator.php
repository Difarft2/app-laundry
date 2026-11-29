<?php

namespace App\Services\V2\Shared;

/**
 * Distributes an order discount across service lines using full cent
 * precision and a deterministic largest-remainder tie-break by line order.
 */
final class DiscountAllocator
{
    /**
     * @param  array<int|string, float|int|string>  $lineSubtotals  keyed by line id
     * @return array<int|string, float>  keyed by line id
     */
    public function allocate(float|int|string $orderSubtotal, float|int|string $discount, array $lineSubtotals): array
    {
        $money = new BiNumberService();
        $totalCents = $money->cents($orderSubtotal);
        $discountCents = $money->cents($discount);

        $lineIds = array_keys($lineSubtotals);

        if ($totalCents <= 0 || $discountCents <= 0 || $lineIds === []) {
            return array_fill_keys($lineIds, 0.0);
        }

        $shares = [];
        $remainders = [];
        $largeValues = false;

        foreach ($lineIds as $index => $lineId) {
            $lineCents = max(0, $money->cents($lineSubtotals[$lineId]));

            if ($lineCents > 0 && $discountCents > intdiv(PHP_INT_MAX, $lineCents)) {
                $largeValues = true;
            }

            if ($lineCents > 0 && ! $largeValues) {
                $numerator = $discountCents * $lineCents;
                $shares[$lineId] = intdiv($numerator, $totalCents);
                $remainders[$lineId] = $numerator % $totalCents;
            } else {
                $ratio = $totalCents > 0 ? ($lineCents / $totalCents) : 0;
                $exact = $discountCents * $ratio;
                $shares[$lineId] = (int) floor($exact);
                $remainders[$lineId] = (int) round(($exact - floor($exact)) * $totalCents);
            }
        }

        $allocated = array_sum($shares);
        $remaining = $discountCents - $allocated;

        if ($remaining > 0) {
            $ordered = $remainders;
            arsort($ordered, SORT_NUMERIC);

            foreach (array_keys($ordered) as $lineId) {
                if ($remaining <= 0) {
                    break;
                }

                $shares[$lineId]++;
                $remaining--;
            }
        }

        if ($remaining < 0) {
            $ordered = $remainders;
            asort($ordered, SORT_NUMERIC);

            foreach (array_keys($ordered) as $lineId) {
                if ($remaining >= 0) {
                    break;
                }

                if ($shares[$lineId] > 0) {
                    $shares[$lineId]--;
                    $remaining++;
                }
            }
        }

        $result = [];

        foreach ($lineIds as $lineId) {
            $result[$lineId] = $money->fromCents($shares[$lineId] ?? 0);
        }

        return $result;
    }
}
