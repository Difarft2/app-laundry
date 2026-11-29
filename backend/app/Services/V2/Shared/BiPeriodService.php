<?php

namespace App\Services\V2\Shared;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

final class BiPeriodService
{
    private const SUPPORTED = ['daily', 'weekly', 'monthly', 'yearly', 'custom'];

    public function __construct(private readonly BiClock $clock)
    {
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolve(array $input): array
    {
        $period = (string) ($input['period'] ?? 'monthly');

        if (! in_array($period, self::SUPPORTED, true)) {
            throw new InvalidArgumentException("Periode {$period} tidak didukung.");
        }

        $now = $this->clock->now();

        if ($period === 'custom') {
            $from = $this->parse((string) ($input['from'] ?? ''), $now);
            $to = $this->parse((string) ($input['to'] ?? ''), $now);

            if ($from->gt($to)) {
                throw new InvalidArgumentException('Tanggal awal tidak boleh setelah tanggal akhir.');
            }

            $start = $from->startOfDay();
            $end = $to->endOfDay();
            $length = (int) $start->diffInDays($end->copy()->startOfDay()) + 1;
            $previousEnd = $start->subDay()->endOfDay();
            $previousStart = $previousEnd->copy()->subDays($length - 1)->startOfDay();
        } else {
            [$start, $end, $previousStart, $previousEnd] = match ($period) {
                'daily' => [
                    $now->startOfDay(),
                    $now->endOfDay(),
                    $now->subDay()->startOfDay(),
                    $now->subDay()->endOfDay(),
                ],
                'weekly' => [
                    $now->startOfWeek(CarbonImmutable::MONDAY),
                    $now->startOfWeek(CarbonImmutable::MONDAY)->addDays(6)->endOfDay(),
                    $now->subWeek()->startOfWeek(CarbonInterface::MONDAY),
                    $now->subWeek()->startOfWeek(CarbonInterface::MONDAY)->addDays(6)->endOfDay(),
                ],
                'monthly' => [
                    $now->startOfMonth(),
                    $now->endOfMonth(),
                    $now->subMonth()->startOfMonth(),
                    $now->subMonth()->endOfMonth(),
                ],
                'yearly' => [
                    $now->startOfYear(),
                    $now->endOfYear(),
                    $now->subYear()->startOfYear(),
                    $now->subYear()->endOfYear(),
                ],
            };
        }

        $cohortObservationComplete = $now->startOfMonth()
            ->gte($end->copy()->startOfMonth()->addMonths(2));

        return [
            'period' => $period,
            'timezone' => BiClock::TIMEZONE,
            'inclusive' => true,
            'start' => $start,
            'end' => $end,
            'previous_start' => $previousStart,
            'previous_end' => $previousEnd,
            'start_db' => $this->toDatabase($start),
            'end_db' => $this->toDatabase($end),
            'previous_start_db' => $this->toDatabase($previousStart),
            'previous_end_db' => $this->toDatabase($previousEnd),
            'cohort_observation_complete' => $cohortObservationComplete,
        ];
    }

    public function toDatabase(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)
            ->setTimezone((string) config('app.timezone'))
            ->format('Y-m-d H:i:s');
    }

    private function parse(string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException('Periode custom memerlukan from dan to.');
        }

        return CarbonImmutable::parse($value, BiClock::TIMEZONE);
    }
}
