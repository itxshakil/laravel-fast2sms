<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;

/**
 * Limits OTPs per phone number and per visitor, so a public form cannot be used
 * to flood someone or to spend the wallet balance.
 */
final class OtpLimiter
{
    /**
     * @throws ThrottleExceededException
     */
    public function hit(string $mobile): void
    {
        $limiter = app(RateLimiter::class);
        $limits = [];
        $ip = $this->visitorIp();

        // The visitor comes first: one who is blocked must not be able to use up
        // the limits of other people's numbers.
        if ($ip !== null) {
            $limits['ip|' . $ip] = (int) config('fast2sms.otp.limits.per_ip', 30);
        }

        $limits['mobile|' . $mobile] = (int) config('fast2sms.otp.limits.per_mobile', 5);

        $seconds = 60 * max(1, (int) config('fast2sms.otp.limits.minutes', 10));

        // Count first, then compare: requests that arrive together would all
        // pass a check made before counting.
        foreach ($limits as $subject => $max) {
            $key = 'fast2sms:otp:' . hash('sha256', $subject);

            if ($max > 0 && $limiter->hit($key, $seconds) > $max) {
                throw ThrottleExceededException::tooManyOtps($limiter->availableIn($key));
            }
        }
    }

    /**
     * Null outside a web request: jobs and commands all share one placeholder address.
     */
    private function visitorIp(): ?string
    {
        $request = app('request');

        return $request instanceof Request && $request->route() !== null ? $request->ip() : null;
    }
}
