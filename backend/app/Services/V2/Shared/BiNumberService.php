<?php

namespace App\Services\V2\Shared;

final class BiNumberService
{
    public function money(mixed $value): float
    {
        return round((float) $value, 2);
    }

    public function cents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }

    public function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }

    public function rate(float $numerator, float $denominator): ?float
    {
        if ($denominator == 0.0) {
            return null;
        }

        return round($numerator / $denominator, 6);
    }
}
