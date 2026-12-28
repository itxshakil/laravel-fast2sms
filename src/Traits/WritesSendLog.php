<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Illuminate\Database\QueryException;
use RuntimeException;
use Shakil\Fast2sms\Models\Fast2smsLog;
use Throwable;

/**
 * Writes a send to the log table without letting a failed write reach the caller.
 *
 * By now Fast2SMS has answered. An exception from here would make a sent and
 * billed message look unsent, or replace the real reason a send failed.
 */
trait WritesSendLog
{
    /**
     * @param array<string, mixed> $attributes
     */
    private function writeSendLog(array $attributes): void
    {
        try {
            Fast2smsLog::query()->create($attributes);
        } catch (Throwable $throwable) {
            // A QueryException quotes the values, which hold the number and the message.
            $reason = $throwable instanceof QueryException
                ? ($throwable->getPrevious()?->getMessage() ?? 'the query failed')
                : $throwable::class;

            report(new RuntimeException("Fast2SMS answered, but the send could not be written to the fast2sms_logs table: {$reason}"));
        }
    }
}
