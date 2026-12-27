<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Contracts\BatchWebhookHandlerInterface;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;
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
