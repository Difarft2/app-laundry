<?php

namespace Tests\Unit\V2;

use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiPeriodService;
use Carbon\Carbon;
use Tests\TestCase;

class BiPeriodServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_monthly_period_uses_jakarta_boundaries_and_inclusive_end(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Jakarta'));

        $period = (new BiPeriodService(new BiClock()))->resolve(['period' => 'monthly']);

        $this->assertSame('2026-11-01 00:00:00', $period['start']->toDateTimeString());
        $this->assertSame('2026-11-30 23:59:59', $period['end']->toDateTimeString());
        $this->assertSame('2026-10-01 00:00:00', $period['previous_start']->toDateTimeString());
        $this->assertSame('2026-10-31 23:59:59', $period['previous_end']->toDateTimeString());
        $this->assertSame('Asia/Jakarta', $period['timezone']);
        $this->assertTrue($period['inclusive']);
    }

    public function test_weekly_period_starts_on_monday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Jakarta'));

        $period = (new BiPeriodService(new BiClock()))->resolve(['period' => 'weekly']);

        $this->assertSame('2026-11-23 00:00:00', $period['start']->toDateTimeString());
        $this->assertSame('2026-11-29 23:59:59', $period['end']->toDateTimeString());
    }

    public function test_custom_period_builds_equivalent_previous_range(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Jakarta'));

        $period = (new BiPeriodService(new BiClock()))->resolve([
            'period' => 'custom',
            'from' => '2026-11-10',
            'to' => '2026-11-12',
        ]);

        $this->assertSame('2026-11-10 00:00:00', $period['start']->toDateTimeString());
        $this->assertSame('2026-11-12 23:59:59', $period['end']->toDateTimeString());
        $this->assertSame('2026-11-07 00:00:00', $period['previous_start']->toDateTimeString());
        $this->assertSame('2026-11-09 23:59:59', $period['previous_end']->toDateTimeString());
    }
}
