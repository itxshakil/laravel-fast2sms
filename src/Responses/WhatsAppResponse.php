<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Responses;

use InvalidArgumentException;

use function is_string;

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
     * Meta-format replies carry no success flag at all, so a reply without one
     * counts as accepted unless it describes an error.
     */
    private function resolveSuccess(): bool
    {
        $flag = $this->data['success'] ?? $this->data['status'] ?? $this->data['return'] ?? null;

        if ($flag === null) {
            return ! isset($this->data['error']);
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
