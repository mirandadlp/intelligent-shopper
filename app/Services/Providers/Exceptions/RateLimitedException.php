<?php

namespace App\Services\Providers\Exceptions;

class RateLimitedException extends ProviderException
{
    public function __construct(string $message, public int $retryAfterSeconds = 60)
    {
        parent::__construct($message, true, 429);
    }
}
