<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Listeners;

use Shakil\Fast2sms\Events\WhatsAppSent;
use Shakil\Fast2sms\Traits\WritesSendLog;

class LogWhatsAppSent
{
    use WritesSendLog;

    public function handle(WhatsAppSent $event): void
    {
        if (! config('fast2sms.database_logging')) {
            return;
        }

        $this->writeSendLog([
            'request_id' => $event->response->requestId,
            'payload' => $event->payload,
            'response' => $event->response->getRawData(),
            'is_success' => true,
        ]);
    }
}
