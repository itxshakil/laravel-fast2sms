<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Listeners;

use Shakil\Fast2sms\Events\WhatsAppFailed;
use Shakil\Fast2sms\Traits\WritesSendLog;

class LogWhatsAppFailed
{
    use WritesSendLog;

    public function handle(WhatsAppFailed $event): void
    {
        if (! config('fast2sms.database_logging')) {
            return;
        }

        $this->writeSendLog([
            'payload' => $event->payload,
            'response' => $event->response,
            'is_success' => false,
            'error_message' => $event->exception->getMessage(),
        ]);
    }
}
