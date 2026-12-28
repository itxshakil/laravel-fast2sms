<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Listeners;

use Shakil\Fast2sms\Events\SmsSent;
use Shakil\Fast2sms\Traits\WritesSendLog;

class LogSmsSent
{
    use WritesSendLog;

    public function handle(SmsSent $event): void
    {
        if (! config('fast2sms.database_logging')) {
            return;
        }

        $this->writeSendLog([
            'request_id' => $event->response->requestId,
            'payload' => $event->payload,
            'response' => $event->response->json(),
            'is_success' => true,
        ]);
    }
}
