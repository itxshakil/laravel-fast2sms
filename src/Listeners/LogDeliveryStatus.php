<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Listeners;

use Shakil\Fast2sms\Events\MessageDelivered;
use Shakil\Fast2sms\Events\MessageFailed;
use Shakil\Fast2sms\Models\Fast2smsLog;
use Shakil\Fast2sms\Responses\DeliveryStatusResponse;

/**
 * Reconciles a Fast2smsLog row with the delivery state reported by a webhook.
 *
 * Matches the original send by request_id and applies the terminal status,
 * failure reason and debited amount. Idempotent: a stale or duplicate webhook
 * (lower post_attempt or older delivery timestamp) is ignored.
 */
class LogDeliveryStatus
{
    public function handle(MessageDelivered|MessageFailed $event): void
    {
        if (! config('fast2sms.database_logging') || ! config('fast2sms.webhook.update_logs', true)) {
            return;
        }

        $response = $event->response;

        if ($response->requestId === null) {
            return;
        }

        $log = $this->findLog($response);

        if (! $log instanceof Fast2smsLog) {
            Fast2smsLog::query()->create([
                'payload' => $response->mobile === null ? null : ['numbers' => $response->mobile],
                ...$this->attributes($response),
            ]);

            return;
        }

        if ($this->isStale($log, $response)) {
            return;
        }

        $log->fill($this->attributes($response))->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(DeliveryStatusResponse $response): array
    {
        return [
            'request_id' => $response->requestId,
            'status' => $response->status->value,
            'is_success' => ! $response->status->isFailed(),
            'failure_reason' => $response->status->isFailed() ? $response->getMessage() : null,
            'amount_debited' => $response->amountDebited,
            'delivery_timestamp' => $response->deliveryTimestamp,
            'post_attempt' => $response->postAttempt,
        ];
    }

    /**
     * Find the row this report belongs to.
     *
     * A bulk send has one request ID and one report per number, so its reports
     * get a row each instead of overwriting one another.
     */
    private function findLog(DeliveryStatusResponse $response): ?Fast2smsLog
    {
        $query = Fast2smsLog::query()->where('request_id', $response->requestId)->oldest('id');

        if ($response->mobile === null) {
            return $query->first();
        }

        $own = $query->clone()->where('payload->numbers', $response->mobile)->first();

        if ($own instanceof Fast2smsLog) {
            return $own;
        }

        // The row for the send itself: this report's own if it had one recipient.
        $sent = $query->first();
        $payload = $sent?->getAttribute('payload') ?? [];
        $numbers = (string) ($payload['numbers'] ?? $payload['to'] ?? '');

        return $numbers === '' || $this->localNumber($numbers) === $this->localNumber($response->mobile) && ! str_contains($numbers, ',')
            ? $sent
            : null;
    }

    /**
     * Compare without the country code, which only WhatsApp payloads include.
     */
    private function localNumber(string $number): string
    {
        return mb_substr(mb_trim($number), -10);
    }

    /**
     * Determine whether an incoming webhook is older than what is already stored.
     *
     * The timestamp decides when both reports have one. The attempt number only
     * counts deliveries of the same report, so it cannot order different ones.
     */
    private function isStale(Fast2smsLog $log, DeliveryStatusResponse $response): bool
    {
        $storedTimestamp = $log->getAttribute('delivery_timestamp');

        if ($storedTimestamp !== null && $response->deliveryTimestamp !== null && $response->deliveryTimestamp !== (int) $storedTimestamp) {
            return $response->deliveryTimestamp < (int) $storedTimestamp;
        }

        $storedAttempt = $log->getAttribute('post_attempt');

        return $storedAttempt !== null && $response->postAttempt < (int) $storedAttempt;
    }
}
