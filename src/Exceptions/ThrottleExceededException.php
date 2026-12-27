<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Exceptions;

/**
 * Thrown when the send rate limit or an OTP limit is exceeded.
 */
class ThrottleExceededException extends Fast2smsException
{
    /**
     * Seconds until another send is allowed.
     */
    public int $retryAfter = 60;

    /**
     * Seconds a queued job should wait. It grows with the number of waiting
     * jobs, so a backlog does not all wake up at once.
     */
    public int $backlogDelay = 60;

    public static function limitReached(int $count, int $max, int $retryAfter = 60): self
    {
        $exception = new self("Send rate limit exceeded: $count sends in the current minute (max: $max).");
        $exception->retryAfter = max(1, $retryAfter);

        return $exception;
    }

    public static function tooManyOtps(int $retryAfter): self
    {
        $exception = new self('Too many OTPs were requested. Try again later.');
        $exception->retryAfter = max(1, $retryAfter);

        return $exception;
    }
}
