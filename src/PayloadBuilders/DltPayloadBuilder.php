<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\PayloadBuilders;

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
            'message' => $sms->getMessage() ?: $sms->getTemplateId(),
            'variables_values' => $sms->getVariablesValues(),
        ];
    }
}
