<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

use function in_array;

use Shakil\Fast2sms\Events\LowBalanceDetected;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\DuplicateSendException;
use Shakil\Fast2sms\Exceptions\InsufficientBalanceException;
use Shakil\Fast2sms\Exceptions\NetworkException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Responses\WalletBalanceResponse;
use Shakil\Fast2sms\Support\SendRateThrottle;
use Throwable;

/**
 * Provides shared send-guard logic: deduplication, rate throttle, and balance gate.
 */
trait AppliesSendGuards
{
    /**
     * How long Fast2SMS itself remembers a duplicate key.
     */
    private const int SEND_ID_TTL = 48 * 60 * 60;

    /**
     * Check all send guards.
     *
     * The message is reserved before it is sent, so two workers cannot both
     * pass the duplicate check. The caller MUST invoke the returned closure if
     * the send fails, so that a legitimate retry is not blocked.
     *
     * @return Closure(): void Gives up the reservation (no-op when dedup is disabled).
     *
     * @throws DuplicateSendException
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     */
    protected function applySendGuards(string $dedupKey): Closure
    {
        $release = $this->reserveSend($dedupKey);

        try {
            $this->checkLimits();
        } catch (Throwable $e) {
            $release();

            throw $e;
        }

        return $release;
    }

    /**
     * Check the guards that depend on the account instead of the message.
     *
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     */
    protected function checkLimits(): void
    {
        if (config('fast2sms.throttle.enabled', false)) {
            (new SendRateThrottle())->check();
        }

        if (config('fast2sms.balance_gate.enabled', false)) {
            $this->checkBalanceGate();
        }
    }

    /**
     * Whether an earlier attempt at this same send already delivered the payload.
     *
     * @param array<string, mixed> $payload
     */
    protected function wasSent(array $payload, ?string $attemptId): bool
    {
        return $attemptId !== null && $this->guardCache()->has($this->sentKey($payload, $attemptId));
    }

    /**
     * Remember that the payload was delivered, so a retry skips it.
     *
     * @param array<string, mixed> $payload
     */
    protected function markSent(array $payload, ?string $attemptId): void
    {
        if ($attemptId !== null) {
            $ttl = $this->sendId === null ? $this->dedupTtl() : self::SEND_ID_TTL;

            $this->guardCache()->put($this->sentKey($payload, $attemptId), true, $ttl);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function forgetSent(array $payload, string $attemptId): void
    {
        $this->guardCache()->forget($this->sentKey($payload, $attemptId));
    }

    protected function dedupTtl(): int
    {
        return config('fast2sms.deduplication.enabled', false)
            ? max(0, (int) config('fast2sms.deduplication.ttl', 60))
            : 0;
    }

    /**
     * @return Closure(): void
     *
     * @throws DuplicateSendException
     */
    private function reserveSend(string $dedupKey): Closure
    {
        $ttl = $this->dedupTtl();

        if ($ttl === 0) {
            return static function (): void {};
        }

        $cache = $this->guardCache();
        $hash = hash('sha256', $dedupKey);
        $key = 'fast2sms:dedup:' . $hash;
        $owner = $this->sendId ?? (string) Str::uuid();

        // A job that was interrupted finds its own reservation and carries on. No
        // owner means it just expired, or the cache store keeps nothing.
        if (! $cache->add($key, $owner, $ttl) && ! in_array($cache->get($key), [null, $owner], true)) {
            throw DuplicateSendException::detected($hash);
        }

        return static function () use ($cache, $key): void {
            $cache->forget($key);
        };
    }

    /**
     * @throws ApiException|NetworkException when the balance can't be read and `abort` is on
     * @throws InsufficientBalanceException
     */
    private function checkBalanceGate(): void
    {
        $abort = (bool) config('fast2sms.balance_gate.abort', true);

        try {
            /** @var WalletBalanceResponse $balanceResponse */
            $balanceResponse = $this->executeApiCall([], '/wallet');
        } catch (ApiException|NetworkException $exception) {
            if ($abort) {
                throw $exception;
            }

            // Told to send whatever the balance is, so not knowing it is no reason to stop.
            report($exception);

            return;
        }

        $balance = $balanceResponse->balance;

        if ($balance === null) {
            // Fast2SMS refused the lookup, which says nothing about the balance.
            if ($abort) {
                throw ApiException::fromRefusal($balanceResponse);
            }

            return;
        }

        $threshold = (float) config('fast2sms.balance_gate.threshold', 10.0);

        if ($balance > $threshold) {
            return;
        }

        $this->fireEvent(static fn (): LowBalanceDetected => new LowBalanceDetected($balance, $threshold));

        if ($abort) {
            throw InsufficientBalanceException::belowThreshold($balance, $threshold);
        }
    }

    private function guardCache(): Repository
    {
        return Cache::store(config('fast2sms.deduplication.store') ?: null);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sentKey(array $payload, string $attemptId): string
    {
        return 'fast2sms:sent:' . hash('sha256', $attemptId . '|' . json_encode($payload));
    }
}
