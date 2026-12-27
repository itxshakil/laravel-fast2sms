<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Closure;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Str;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Exceptions\NetworkException;
use Shakil\Fast2sms\Exceptions\RateLimitException;
use Shakil\Fast2sms\Exceptions\ServerException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Exceptions\UnreadableResponseException;
use Throwable;

/**
 * Decides what a queued send does when it cannot be delivered.
 */
trait HandlesSendJob
{
    /**
     * Amazon SQS rejects a longer delay. A job that wakes too early waits again.
     */
    private const int MAX_DELAY = 900;

    /**
     * Attempts before the job fails. Null leaves it to the worker's --tries.
     */
    public ?int $tries = null;

    /**
     * Seconds between attempts.
     */
    public int $backoff = 10;

    /**
     * Stays the same across retries, so Fast2SMS sends and bills once.
     */
    public ?string $sendId = null;

    /**
     * @param Closure(string):ResponseInterface $send Receives the send ID.
     *
     * @throws Throwable
     */
    protected function attemptSend(Closure $send): void
    {
        // Jobs queued before v2.4.0 carry no send ID; their queue UUID is as stable.
        $this->sendId ??= $this->job?->uuid() ?? (string) Str::uuid();

        try {
            $response = $send($this->sendId);

            if (! $response->isSuccess()) {
                throw ApiException::fromRefusal($response);
            }
        } catch (ThrottleExceededException $e) {
            if ($this->job === null || $this->job instanceof SyncJob) {
                throw $e;
            }

            $this->postpone($e->backlogDelay);
        } catch (Throwable $e) {
            if (! $this->isWorthRetrying($e)) {
                $this->fail($e);
            }

            throw $e;
        }
    }

    /**
     * Queue a copy for later. Releasing this job instead would use up an
     * attempt each time, and a long backlog would end in failed_jobs.
     */
    private function postpone(int $seconds): void
    {
        $copy = clone $this;
        $copy->job = null;
        $copy->delay(min($seconds, self::MAX_DELAY));

        dispatch($copy);

        // The copy now carries the rest of the chain.
        $this->chained = [];
    }

    /**
     * A request that Fast2SMS or this package refused would only be refused again.
     */
    private function isWorthRetrying(Throwable $e): bool
    {
        return ! $e instanceof Fast2smsException
            || $e instanceof NetworkException
            || $e instanceof ServerException
            || $e instanceof RateLimitException
            || $e instanceof UnreadableResponseException;
    }
}
