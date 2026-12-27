<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

/**
 * Ties an SMS to your own records.
 */
interface SmsTrackingInterface
{
    /**
     * Attach up to three values that Fast2SMS returns in the delivery webhook.
     */
    public function udf(string ...$values): self;

    /**
     * Ask Fast2SMS to include details such as the cost in its reply. Read them with getRawData().
     */
    public function withDetails(bool $details = true): self;

    /** @return list<string> */
    public function getUdf(): array;

    public function wantsDetails(): bool;
}
