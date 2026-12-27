<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\PayloadBuilders;

use function ctype_digit;

use Shakil\Fast2sms\Contracts\PayloadBuilderInterface;

/**
 * Builds a "dlt" request: "message" holds the Message ID from DLT Manager.
 *
 * @see https://docs.fast2sms.com/reference/dlt-sms
 */
class DltPayloadBuilder implements PayloadBuilderInterface
{
    /**
     * {@inheritdoc}
     *
     * @return array<string, mixed>
     */
    public function build(object $sms): array
    {
        return [
            'sender_id' => $sms->getSenderId(),
            'message' => $this->messageId((string) $sms->getMessage(), $sms->getTemplateId()),
            'variables_values' => $sms->getVariablesValues(),
        ];
    }

    /**
     * The template ID is the Message ID, unless a numeric one was passed as the
     * message, which used to be the only way to make this route work.
     */
    private function messageId(string $message, ?string $templateId): string
    {
        return ctype_digit($message) || ! $templateId ? $message : $templateId;
    }
}
