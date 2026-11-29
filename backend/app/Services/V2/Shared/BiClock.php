<?php

namespace App\Services\V2\Shared;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class BiClock
{
    public const TIMEZONE = 'Asia/Jakarta';

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public function nowForDatabase(): string
    {
        return $this->now()
            ->setTimezone((string) config('app.timezone'))
            ->format('Y-m-d H:i:s');
    }

    public function toDatabase(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)
            ->setTimezone((string) config('app.timezone'))
            ->format('Y-m-d H:i:s');
    }

    public function oneHourFrom(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->addHour();
    }
}
