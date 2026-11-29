<?php

namespace App\Http\Resources\Api\V2\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

trait FormatsUtcTimestamp
{
    /**
     * Serialize any stored timestamp as explicit ISO 8601 UTC (…Z).
     */
    protected function utcTimestamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            $moment = $value instanceof CarbonInterface
                ? CarbonImmutable::instance($value)
                : CarbonImmutable::parse((string) $value, (string) config('app.timezone'));

            return $moment->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable) {
            return null;
        }
    }
}
