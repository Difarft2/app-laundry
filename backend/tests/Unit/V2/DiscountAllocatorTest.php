<?php

namespace Tests\Unit\V2;

use App\Services\V2\Shared\DiscountAllocator;
use PHPUnit\Framework\TestCase;

class DiscountAllocatorTest extends TestCase
{
    public function test_it_allocates_proportionally_with_exact_total(): void
    {
        $result = (new DiscountAllocator())->allocate(100000, 15000, [
            1 => 30000,
            2 => 70000,
        ]);

        $this->assertSame(4500.0, $result[1]);
        $this->assertSame(10500.0, $result[2]);
        $this->assertSame(15000.0, array_sum($result));
    }

    public function test_it_distributes_remainder_deterministically(): void
    {
        $result = (new DiscountAllocator())->allocate(3, 1, [
            1 => 1,
            2 => 1,
            3 => 1,
        ]);

        $this->assertSame(0.34, $result[1]);
        $this->assertSame(0.33, $result[2]);
        $this->assertSame(0.33, $result[3]);
        $this->assertSame(1.0, array_sum($result));
    }

    public function test_it_returns_zero_allocation_for_zero_subtotal(): void
    {
        $result = (new DiscountAllocator())->allocate(0, 10000, [1 => 0, 2 => 0]);

        $this->assertSame([1 => 0.0, 2 => 0.0], $result);
    }

    public function test_it_never_allocates_more_than_discount(): void
    {
        $result = (new DiscountAllocator())->allocate(100.01, 33.33, [
            1 => 33.33,
            2 => 33.34,
            3 => 33.34,
        ]);

        $this->assertSame(33.33, round(array_sum($result), 2));
    }
}
