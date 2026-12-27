<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

use Shakil\Fast2sms\Contracts\ImmediateWhatsAppSenderInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;
use Shakil\Fast2sms\Traits\HandlesSendJob;
use Throwable;

/**
 * Job for handling asynchronous WhatsApp sending through Fast2sms.
 */
class SendWhatsAppJob implements ShouldQueue
{
    use Dispatchable;
    use HandlesSendJob;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly WhatsAppParameters $parameters,
    ) {}

    /**
     * Execute the job.
     *
     * @throws Throwable
     */
    public function handle(ImmediateWhatsAppSenderInterface $whatsapp): void
    {
        $this->attemptSend(fn (string $sendId): ResponseInterface => $whatsapp->sendParameters($this->parameters, $sendId));
    }
}
