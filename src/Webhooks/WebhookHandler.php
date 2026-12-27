<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Webhooks;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

use function is_array;

use Shakil\Fast2sms\Contracts\BatchWebhookHandlerInterface;
use Shakil\Fast2sms\Contracts\WebhookHandlerInterface;
use Shakil\Fast2sms\Enums\DeliveryStatus;
use Shakil\Fast2sms\Events\MessageDelivered;
use Shakil\Fast2sms\Events\MessageFailed;
use Shakil\Fast2sms\Responses\DeliveryStatusResponse;

/**
 * Default handler for inbound Fast2sms delivery-status (DLR) webhooks.
 *
 * Supports the Standard (custom) payload, and the CleverTap and META DIRECT
 * templates, which can carry several statuses in one request.
 */
class WebhookHandler implements BatchWebhookHandlerInterface, WebhookHandlerInterface
{
    /**
     * Dispatches an event for every status and returns the first one.
     */
    public function handle(Request $request): DeliveryStatusResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->all();

        $responses = $this->parseAll($payload);

        foreach ($responses as $response) {
            $this->dispatch($response);
        }

        return $responses[0];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function parse(array $payload): DeliveryStatusResponse
    {
        return $this->parseAll($payload)[0];
    }

    /**
     * {@inheritdoc}
     */
    public function parseAll(array $payload): array
    {
        $statuses = $this->normalise($payload);

        return array_map(DeliveryStatusResponse::fromPayload(...), $statuses === [] ? [$payload] : $statuses);
    }

    /**
     * Flatten the CleverTap and META DIRECT envelopes onto the Standard payload shape.
     *
     * @param  array<string, mixed>       $payload
     * @return list<array<string, mixed>>
     */
    private function normalise(array $payload): array
    {
        $statuses = [
            ...Arr::wrap($payload['statuses'] ?? []),
            ...Arr::collapse(Arr::wrap(data_get($payload, 'entry.*.changes.*.value.statuses'))),
        ];

        return array_map(static fn (array $status): array => array_filter([
            'request_id' => $status['msgId'] ?? $status['id'] ?? null,
            'status' => $status['status'] ?? null,
            'status_description' => $status['description'] ?? data_get($status, 'errors.0.title'),
            'delivery_timestamp' => $status['timestamp'] ?? null,
            'mobile' => $status['recipient_id'] ?? null,
        ], static fn (mixed $value): bool => $value !== null) + $status + $payload, array_values(array_filter($statuses, is_array(...))));
    }

    private function dispatch(DeliveryStatusResponse $response): void
    {
        if (! config('fast2sms.events.enabled', true)) {
            return;
        }

        match ($response->status) {
            DeliveryStatus::Delivered => event(new MessageDelivered($response)),
            DeliveryStatus::Failed => event(new MessageFailed($response)),
            DeliveryStatus::Pending => null,
        };
    }
}
