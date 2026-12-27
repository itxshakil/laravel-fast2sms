<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Responses;

use function is_array;

/**
 * SMS delivery reports, grouped by Fast2SMS per request and read here per recipient.
 */
class DeliveryReportResponse extends Fast2smsResponse
{
    /**
     * @return list<DeliveryStatusResponse>
     */
    public function statuses(): array
    {
        $statuses = [];

        foreach (array_filter((array) ($this->data['data'] ?? []), is_array(...)) as $request) {
            foreach (array_filter((array) ($request['delivery_status'] ?? []), is_array(...)) as $status) {
                $statuses[] = DeliveryStatusResponse::fromPayload($status + [
                    'request_id' => $request['request_id'] ?? null,
                    'route' => $request['route'] ?? null,
                ]);
            }
        }

        return $statuses;
    }

    /**
     * What the listed messages cost, in rupees.
     */
    public function totalDebited(): float
    {
        return array_sum(array_map(static fn (DeliveryStatusResponse $status): float => (float) $status->amountDebited, $this->statuses()));
    }
}
