<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

use Shakil\Fast2sms\Responses\DeliveryStatusResponse;

/**
 * A webhook handler that reads every status in a payload, not just the first.
 */
interface BatchWebhookHandlerInterface
{
    /**
     * @param  array<string, mixed>                   $payload The decoded webhook payload.
     * @return non-empty-list<DeliveryStatusResponse>
     */
    public function parseAll(array $payload): array;
}
