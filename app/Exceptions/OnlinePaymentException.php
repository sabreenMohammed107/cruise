<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The guest could not be sent to EasyKash (step 63): $reason is a key of site.payment.errors (nothing_due,
 * unavailable, cancelled). The booking itself is never affected.
 */
class OnlinePaymentException extends RuntimeException
{
    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct("Online payment refused: {$reason}", 0, $previous);
    }
}
