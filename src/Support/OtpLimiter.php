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

        // Count first, then compare: requests that arrive together would all
        // pass a check made before counting.
        foreach ($this->limits($mobile) as $key => $max) {
            if ($limiter->hit($key, $this->seconds()) > $max) {
                throw ThrottleExceededException::tooManyOtps($limiter->availableIn($key));
            }
        }
    }

    /**
     * Undo hit() for an OTP that was not sent.
     */
    public function giveBack(string $mobile): void
    {
        foreach (array_keys($this->limits($mobile)) as $key) {
            app(RateLimiter::class)->decrement($key, $this->seconds());
        }
    }

    /**
     * The visitor comes first: one who is blocked must not be able to use up the
     * limits of other people's numbers.
     *
     * @return array<string, int>
     */
    private function limits(string $mobile): array
    {
        $ip = $this->visitorIp();

        return array_filter([
            $this->key('ip|' . $ip) => $ip === null ? 0 : (int) config('fast2sms.otp.limits.per_ip', 30),
            $this->key('mobile|' . $mobile) => (int) config('fast2sms.otp.limits.per_mobile', 5),
        ], static fn (int $max): bool => $max > 0);
    }

    private function seconds(): int
    {
        return 60 * max(1, (int) config('fast2sms.otp.limits.minutes', 10));
    }

    private function key(string $subject): string
    {
        return 'fast2sms:otp:' . hash('sha256', $subject);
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
