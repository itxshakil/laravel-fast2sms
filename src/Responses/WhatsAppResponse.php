<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Responses;

use InvalidArgumentException;

use function is_string;

/**
 * @property-read string|null $requestId
 */
class WhatsAppResponse extends Fast2smsResponse
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    public function __construct(protected array $data)
    {
        if ($this->data === []) {
            throw new InvalidArgumentException('Response data cannot be empty.');
        }

        $this->success = $this->resolveSuccess();
        $this->message = $this->extractWhatsAppMessage();
    }

    /**
     * The reply for a message handed to the queue. Listen for WhatsAppSent to
     * get the final reply.
     */
    public static function queued(): self
    {
        return new self(['success' => true, 'queued' => true, 'message' => 'Queued for sending.']);
    }

    /**
     * The reply for a retry whose message had already gone out.
     */
    public static function alreadySent(): self
    {
        return new self(['success' => true, 'duplicate_request' => true, 'message' => 'Already sent.']);
    }

    /**
     * Meta-format replies may only name the message, not the request.
     */
    protected function resolveRequestId(): ?string
    {
        return parent::resolveRequestId() ?? $this->data['messages'][0]['id'] ?? null;
    }

    /**
     * Meta-format replies carry no success flag. Without one, the reply must hold
     * what was asked for: a sent message, an ID, data or a block list.
     */
    private function resolveSuccess(): bool
    {
        $flag = $this->data['success'] ?? $this->data['status'] ?? $this->data['return'] ?? null;

        if ($flag === null) {
            return ! isset($this->data['error'])
                && array_intersect_key($this->data, array_flip(['messages', 'id', 'data', 'block_users'])) !== [];
        }

        return self::toBool($flag) ?? (bool) $flag;
    }

    private function extractWhatsAppMessage(): string
    {
        if (isset($this->data['message']) && is_string($this->data['message'])) {
            return $this->data['message'];
        }

        return $this->data['error']['message'] ?? 'No message provided';
    }
}
