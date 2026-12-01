<?php

namespace App\Services\Providers\Exceptions;

use RuntimeException;

class ProviderException extends RuntimeException
{
    /** Whether retrying later might succeed (timeouts, 5xx, rate limits). */
    public function __construct(string $message, public bool $retryable = false, public ?int $httpStatus = null)
    {
        parent::__construct($message);
    }
}
