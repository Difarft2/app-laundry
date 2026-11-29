<?php

namespace App\Services\V2\Order;

use RuntimeException;

/**
 * Domain error raised by the V2 order service. Controllers translate this to
 * the standard V2 error response using status().
 */
final class OrderException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
