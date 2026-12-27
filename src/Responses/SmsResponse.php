<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Responses;

use function is_array;

/**
 * @property-read string|null $requestId
 */
class SmsResponse extends Fast2smsResponse
{
    /**
     * The reply for a message handed to the queue. It has no request ID yet;
     * listen for SmsSent to get it.
     */
    public static function queued(): self
    {
        return new self(['return' => true, 'queued' => true, 'message' => 'Queued for sending.']);
    }

    /**
     * The reply for a retry whose message had already gone out.
     */
    public static function alreadySent(): self
    {
        return new self(['return' => true, 'duplicate_request' => true, 'message' => 'Already sent.']);
    }

    public function getRequestId(): ?string
    {
        return $this->data['request_id'] ?? null;
    }

    /**
     * @return array<int, mixed>
     */
    public function getMessages(): array
    {
        return is_array($this->data['message'] ?? null)
            ? $this->data['message']
            : [];
    }
}
