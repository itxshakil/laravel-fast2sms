<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\PayloadBuilders;

use Shakil\Fast2sms\Contracts\PayloadBuilderInterface;

/**
 * Builds a "dlt_manual" request: the full approved text goes in "message".
 *
 * @see https://docs.fast2sms.com/reference/dlt-manual
 */
class DltManualPayloadBuilder implements PayloadBuilderInterface
{
    /**
     * {@inheritdoc}
     *
     * @return array<string, mixed>
     */
    public function build(object $sms): array
    {
        return array_filter([
            'sender_id' => $sms->getSenderId(),
            'message' => $sms->getMessage(),
            'template_id' => $sms->getTemplateId(),
            'entity_id' => $sms->getEntityId(),
        ], static fn (?string $value): bool => $value !== null);
    }
}
