<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;
use Shakil\Fast2sms\Responses\WhatsAppResponse;

/**
 * Sends a WhatsApp message in the current process, even when queued sending is enabled.
 */
interface ImmediateWhatsAppSenderInterface
{
    /**
     * Send the message built so far without queueing it.
     */
    public function sendNow(): WhatsAppResponse;

    /**
     * Send a complete message without touching the one being built.
     *
     * @param string|null $sendId Pass the same ID when retrying, so nothing is sent or billed twice.
     */
    public function sendParameters(WhatsAppParameters $parameters, ?string $sendId = null): WhatsAppResponse;
}
