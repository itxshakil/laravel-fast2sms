<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

use Shakil\Fast2sms\DataTransferObjects\SmsParameters;

/**
 * Sends an SMS in the current process, even when queued sending is enabled.
 */
interface ImmediateSmsSenderInterface
{
    /**
     * Send the message built so far without queueing it.
     */
    public function sendNow(): ResponseInterface;

    /**
     * Send a complete message without touching the one being built.
     *
     * @param string|null $sendId Pass the same ID when retrying, so nothing is sent or billed twice.
     */
    public function sendParameters(SmsParameters $parameters, ?string $sendId = null): ResponseInterface;
}
