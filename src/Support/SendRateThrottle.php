<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;

/**
 * Sliding-window per-minute send-rate throttle backed by Laravel's RateLimiter.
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

        $limiter = $this->limiter();

        // Count first, then compare, so workers that check together cannot all pass.
        if ($limiter->hit(self::THROTTLE_KEY, 60) > $max) {
            throw ThrottleExceededException::limitReached($max, $max, $limiter->availableIn(self::THROTTLE_KEY));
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
