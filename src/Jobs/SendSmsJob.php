<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Shakil\Fast2sms\Contracts\ImmediateSmsSenderInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Traits\HandlesSendJob;
use Throwable;

/**
 * Job for handling asynchronous SMS sending through Fast2sms.
 */
class SendSmsJob implements ShouldQueue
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
        public readonly SmsParameters $parameters,
    ) {}

    /**
     * Execute the job.
     *
     * @throws Throwable
     */
    public function handle(ImmediateSmsSenderInterface $fast2sms): void
    {
        $this->attemptSend(fn (string $sendId): ResponseInterface => $fast2sms->sendParameters($this->parameters, $sendId));
    }
}
