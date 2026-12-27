<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Contracts\BatchWebhookHandlerInterface;
use Shakil\Fast2sms\Contracts\ClientInterface;
use Shakil\Fast2sms\Contracts\ImmediateSmsSenderInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Events\LowBalanceDetected;
use Shakil\Fast2sms\Events\SmsSent;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Jobs\SendSmsJob;
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;
use Shakil\Fast2sms\Responses\ResponseFactory;
use Shakil\Fast2sms\Responses\WhatsAppResponse;
use Shakil\Fast2sms\Support\OtpLimiter;
use Shakil\Fast2sms\Support\SendRateThrottle;
use Shakil\Fast2sms\Tests\TestCase;

final class ReviewRegressionTest extends TestCase
{
    private const array SMS_OK = ['return' => true, 'request_id' => 'r', 'message' => ['ok']];

    #[Test]
    public function the_log_driver_never_confirms_an_unknown_code(): void
    {
        config(['fast2sms.driver' => 'log']);

        $this->assertFalse(Fast2sms::verifyOtp('9876543210', '000000')->isSuccess());

        config(['fast2sms.otp.test_code' => '424242']);
        $this->assertFalse(Fast2sms::verifyOtp('9876543210', '000000')->isSuccess());
        $this->assertTrue(Fast2sms::verifyOtp('9876543210', '424242')->isSuccess());
    }

    #[Test]
    public function limits_hold_when_requests_arrive_together(): void
    {
        // A request that read the counter before the others raised it.
        $this->app->instance(RateLimiter::class, new class(Cache::store()) extends RateLimiter
        {
            public function tooManyAttempts($key, $maxAttempts): bool
            {
                return false;
            }
        });
        config(['fast2sms.otp.limits.per_mobile' => 2, 'fast2sms.throttle.max_per_minute' => 2]);

        $this->assertSame(2, $this->allowed(static fn () => (new OtpLimiter())->hit('9876543210')));
        $this->assertSame(2, $this->allowed(static fn () => (new SendRateThrottle())->check()));
    }

    #[Test]
    public function a_meta_reply_without_a_request_id_uses_the_message_id(): void
    {
        Http::fake(['*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.X']]])]);

        $this->assertSame('wamid.X', Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')->requestId);
    }

    #[Test]
    public function dlt_manual_as_the_default_route_keeps_the_text(): void
    {
        config(['fast2sms.default_route' => 'dlt_manual']);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        SmsMessage::create('Approved text')->template('1107')->withNumbers('9876543210')->send();

        $this->assertSame('Approved text', Http::recorded()[0][0]['message']);
    }

    #[Test]
    public function a_batched_report_keeps_its_own_details(): void
    {
        $handler = Fast2sms::webhook();

        $outer = $handler->parse(['mobile' => '9876543210', 'statuses' => [['msgId' => 'R1', 'status' => 'failed']]]);
        $inner = $handler->parse(['statuses' => [['msgId' => 'R1', 'status' => 'failed', 'mobile' => '9123456789', 'udf1' => 'order-1', 'failure_reason' => 'DND']]]);

        $this->assertSame('9876543210', $outer->mobile);
        $this->assertSame(['9123456789', 'order-1', 'DND'], [$inner->mobile, $inner->udf(1), $inner->failureReason]);
    }

    #[Test]
    public function a_lookup_keeps_the_message_being_built(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);
        $file = (string) tempnam(sys_get_temp_dir(), 'f2s');
        $whatsApp = Fast2sms::whatsapp()->to('919876543210')->from('PHONE2');

        $whatsApp->uploadMedia($file, 'image/png');
        $whatsApp->getPhoneNumbers();
        $whatsApp->sendImage('https://example.com/a.png');
        unlink($file);

        $sent = Http::recorded()[2][0];
        $this->assertSame('919876543210', $sent['to']);
        $this->assertStringContainsString('/PHONE2/messages', $sent->url());
    }

    #[Test]
    public function parse_all_works_under_the_fake(): void
    {
        Fast2sms::fake();

        $handler = Fast2sms::webhook();

        $this->assertInstanceOf(BatchWebhookHandlerInterface::class, $handler);
        $this->assertCount(2, $handler->parseAll(['statuses' => [['msgId' => 'A'], ['msgId' => 'B']]]));
    }

    #[Test]
    public function the_dlt_template_id_wins_over_ordinary_text(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Fast2sms::to('9876543210')->route(SmsRoute::DLT)->message('Your order shipped')->templateId('111111')->variables(['Rahul'])->send();

        $this->assertSame('111111', Http::recorded()[0][0]['message']);
    }

    #[Test]
    public function a_retry_with_nothing_left_to_send_is_not_judged_by_the_guards(): void
    {
        Http::fake(['*/bulkV2' => Http::response(self::SMS_OK), '*/wallet' => Http::response(['return' => true, 'wallet' => '1'])]);
        $message = new SmsParameters(['9876543210'], 'Hi', SmsRoute::QUICK);
        $service = $this->app->make('fast2sms');

        $service->sendParameters($message, 'job-1');
        config(['fast2sms.balance_gate.enabled' => true]);

        $this->assertTrue($service->sendParameters($message, 'job-1')->isSuccess());
        Http::assertSentCount(1);
    }

    #[Test]
    public function the_doctor_accepts_your_own_webhook_route(): void
    {
        config(['fast2sms.webhook.enabled' => true, 'fast2sms.webhook.auto_route' => false]);

        $this->assertSame(0, Artisan::call('fast2sms:doctor', ['--offline' => true]));
        $this->assertStringContainsString('your own route', Artisan::output());
    }

    #[Test]
    public function a_refused_balance_lookup_is_not_reported_as_an_empty_wallet(): void
    {
        config(['fast2sms.balance_gate.enabled' => true]);
        Event::fake([LowBalanceDetected::class]);
        Http::fake(['*/wallet' => Http::response(['return' => false, 'message' => 'Key has no wallet permission']), '*' => Http::response(self::SMS_OK)]);

        try {
            $this->app->make('fast2sms')->quick('9876543210', 'Hi');
            $this->fail('The gate cannot be passed without a balance.');
        } catch (ApiException $e) {
            $this->assertSame('Key has no wallet permission', $e->getMessage());
        }

        config(['fast2sms.balance_gate.abort' => false]);
        $this->assertTrue(Fast2sms::quick('9876543210', 'Hi')->isSuccess());
        Event::assertNotDispatched(LowBalanceDetected::class);
    }

    #[Test]
    public function only_an_unreadable_reply_is_worth_retrying_not_a_refusal(): void
    {
        $retries = function (mixed $body, int $status): bool {
            $this->app->forgetInstance(Factory::class);
            Http::clearResolvedInstances();
            Http::fake(['*' => Http::response($body, $status)]);
            $queued = $this->createStub(Job::class);
            $queued->method('uuid')->willReturn('job-' . $status);
            $failed = false;
            $queued->method('fail')->willReturnCallback(static function () use (&$failed): void {
                $failed = true;
            });
            $job = new SendSmsJob(new SmsParameters(['9876543210'], 'Hi', SmsRoute::QUICK));
            $job->setJob($queued);

            try {
                $job->handle($this->app->make(ImmediateSmsSenderInterface::class));
            } catch (ApiException) {
            }

            return ! $failed;
        };

        $this->assertTrue($retries('<html>', 200));
        $this->assertTrue($retries('<html>', 202));
        $this->assertFalse($retries(['return' => false, 'status_code' => 200, 'message' => 'Blocked'], 200));
    }

    #[Test]
    public function a_throttled_backlog_is_spread_over_the_next_minutes(): void
    {
        config(['fast2sms.throttle.max_per_minute' => 2]);
        $this->freezeTime();
        $delays = [];

        for ($i = 0; $i < 7; $i++) {
            try {
                (new SendRateThrottle())->check();
            } catch (ThrottleExceededException $e) {
                $delays[] = [$e->retryAfter, $e->backlogDelay];
            }
        }

        $this->assertSame([[60, 60], [60, 60], [60, 120], [60, 120], [60, 180]], $delays);
    }

    #[Test]
    public function a_long_backlog_stays_within_the_longest_delay_sqs_allows(): void
    {
        Queue::fake();
        $service = $this->createStub(ImmediateSmsSenderInterface::class);
        $exception = ThrottleExceededException::limitReached(60, 60);
        $exception->backlogDelay = 5000;
        $service->method('sendParameters')->willThrowException($exception);
        $job = new SendSmsJob(new SmsParameters(['9876543210'], 'Hi', SmsRoute::QUICK));
        $job->setJob($this->createStub(Job::class));

        $job->handle($service);

        Queue::assertPushed(SendSmsJob::class, static fn (SendSmsJob $copy): bool => $copy->delay === 900);
    }

    #[Test]
    public function a_custom_client_using_the_factory_fires_one_event(): void
    {
        Event::fake([SmsSent::class]);
        $client = $this->createStub(ClientInterface::class);
        $client->method('post')->willReturnCallback(static fn (string $path, array $payload): ResponseInterface => ResponseFactory::make($payload, self::SMS_OK));
        $this->app->instance(ClientInterface::class, $client);

        Fast2sms::quick('9876543210', 'Hi');

        Event::assertDispatchedTimes(SmsSent::class, 1);
    }

    #[Test]
    public function dlt_manual_never_sends_an_unfilled_placeholder(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);
        $send = static fn (string $text) => Fast2sms::to('9876543210')->route(SmsRoute::DLT_MANUAL)->senderId('MYSHOP')->message($text)->variables(['Rahul'])->send();

        $this->assertTrue($send('Dear Rahul, order shipped')->isSuccess());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('{#var#}');
        $send('Dear {#var#}, order shipped');
    }

    #[Test]
    public function a_whatsapp_reply_without_proof_of_acceptance_is_a_failure(): void
    {
        $succeeds = static fn (array $reply): bool => (new WhatsAppResponse($reply))->isSuccess();

        $this->assertFalse($succeeds(['status_code' => 411, 'message' => 'Invalid numbers']));
        $this->assertFalse($succeeds(['error' => ['message' => 'Bad token'], 'data' => []]));
        $this->assertTrue($succeeds(['messages' => [['id' => 'wamid.X']]]));
        $this->assertTrue($succeeds(['id' => 'MEDIA_ID']));
        $this->assertTrue($succeeds(['data' => []]));
        $this->assertTrue($succeeds(['messaging_product' => 'whatsapp', 'block_users' => ['added_users' => [['input' => '919876543210']]]]));
    }

    #[Test]
    public function a_throttle_of_zero_means_no_limit(): void
    {
        config(['fast2sms.throttle.max_per_minute' => 0]);

        $this->assertSame(5, $this->allowed(static fn () => (new SendRateThrottle())->check()));
    }

    #[Test]
    public function the_dedup_guard_lets_sends_through_when_the_cache_stores_nothing(): void
    {
        config(['cache.stores.null' => ['driver' => 'null'], 'fast2sms.deduplication.enabled' => true, 'fast2sms.deduplication.store' => 'null']);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->assertTrue(Fast2sms::quick('9876543210', 'Hi')->isSuccess());
    }

    /**
     * @param Closure(): mixed $attempt
     */
    private function allowed(Closure $attempt): int
    {
        $allowed = 0;

        for ($i = 0; $i < 5; $i++) {
            try {
                $attempt();
                $allowed++;
            } catch (ThrottleExceededException) {
            }
        }

        return $allowed;
    }
}
