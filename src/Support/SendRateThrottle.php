<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;

/**
 * Fixed-window per-minute send-rate throttle backed by Laravel's RateLimiter.
 */
class SendRateThrottle
{
    private const string THROTTLE_KEY = 'fast2sms:throttle';

    /**
     * Atomically increment the per-minute counter and throw if the limit is exceeded.
     *
     * @throws ThrottleExceededException
     */
    public function check(): void
    {
        $max = (int) config('fast2sms.throttle.max_per_minute', 60);

        if ($max <= 0) {
            return;
        }

        $limiter = $this->limiter();

        // Count first, then compare, so workers that check together cannot all pass.
        $count = (int) $limiter->hit(self::THROTTLE_KEY, 60);

        if ($count > $max) {
            $exception = ThrottleExceededException::limitReached($max, $max, $limiter->availableIn(self::THROTTLE_KEY));
            $exception->backlogDelay = $exception->retryAfter + 60 * intdiv($count - $max - 1, $max);

            throw $exception;
        }
    }

    /**
     * The app's rate limiter, or one on the configured throttle store.
     */
    private function limiter(): RateLimiter
    {
        $store = config('fast2sms.throttle.store');

        return $store ? new RateLimiter(Cache::store($store)) : app(RateLimiter::class);
    }
}
