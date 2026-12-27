<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Events\SmsSent;
use Shakil\Fast2sms\Events\WhatsAppSent;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\DuplicateSendException;
use Shakil\Fast2sms\Exceptions\ServerException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\Fast2sms;
use Shakil\Fast2sms\Tests\TestCase;
use Shakil\Fast2sms\WhatsApp;
use Throwable;

final class SendGuardsTest extends TestCase
{
    private const array SMS_OK = ['return' => true, 'request_id' => 'req_1', 'message' => ['Sent']];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['fast2sms.deduplication.enabled' => true]);
    }

    #[Test]
    public function messages_that_differ_in_any_field_are_not_duplicates(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->sms()->dlt('9876543210', '111111', ['1001'], 'MYSHOP');
        $this->sms()->dlt('9876543210', '111111', ['1002'], 'MYSHOP');
        $this->sms()->dlt('9876543210', '222222', ['1002'], 'MYSHOP');
        $this->sms()->dlt('9876543210', '222222', ['1002'], 'OTHERS');

        Http::assertSentCount(4);

        $this->expectException(DuplicateSendException::class);
        $this->sms()->dlt('9876543210', '222222', ['1002'], 'OTHERS');
    }

    #[Test]
    public function a_failed_send_can_be_repeated(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['message' => 'Invalid Numbers'], 400)
            ->push(['return' => false, 'message' => 'Low balance'])
            ->push(self::SMS_OK)]);

        $this->assertSame(ApiException::class, $this->thrownBy(fn () => $this->sms()->quick('9876543210', 'Hi')));
        $this->assertFalse($this->sms()->quick('9876543210', 'Hi')->isSuccess());
        $this->assertTrue($this->sms()->quick('9876543210', 'Hi')->isSuccess());
    }

    #[Test]
    public function a_send_whose_listener_failed_still_counts_as_sent(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);
        Event::listen(SmsSent::class, static fn () => throw new RuntimeException('listener broke'));

        $this->assertSame(RuntimeException::class, $this->thrownBy(fn () => $this->sms()->quick('9876543210', 'Hi')));
        $this->assertSame(DuplicateSendException::class, $this->thrownBy(fn () => $this->sms()->quick('9876543210', 'Hi')));
        Http::assertSentCount(1);
    }

    #[Test]
    public function repeating_a_half_sent_batch_only_sends_the_rest(): void
    {
        config(['fast2sms.recipients.batch_size' => 1]);
        Http::fake(['*' => Http::sequence()->push(self::SMS_OK)->push('x', 503)->push('x', 503)->push('x', 503)->push(self::SMS_OK)]);
        $send = fn () => $this->sms()->quick(['9876543210', '9123456789'], 'Hi');

        $this->assertSame(ServerException::class, $this->thrownBy($send));
        $this->assertTrue($send()->isSuccess());

        $numbers = Http::recorded()->map(static fn (array $pair): string => $pair[0]['numbers'])->all();
        $this->assertSame(['9876543210' => 1, '9123456789' => 4], array_count_values($numbers));
    }

    #[Test]
    public function the_same_batch_can_be_sent_again_after_the_window(): void
    {
        config(['fast2sms.recipients.batch_size' => 1, 'fast2sms.deduplication.ttl' => 60]);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->sms()->quick(['9876543210', '9123456789'], 'Hi');
        $this->travel(61)->seconds();
        $this->sms()->quick(['9876543210', '9123456789'], 'Hi');

        Http::assertSentCount(4);
    }

    #[Test]
    public function a_refused_batch_neither_stops_nor_is_hidden_by_the_next_one(): void
    {
        config(['fast2sms.recipients.batch_size' => 1]);
        Http::fake(['*' => Http::sequence()->push(['return' => false, 'message' => 'Blocked'])->push(self::SMS_OK)]);

        $response = $this->sms()->quick(['9876543210', '9123456789'], 'Hi');

        $this->assertFalse($response->isSuccess());
        $this->assertSame('Blocked', $response->getMessage());
        Http::assertSentCount(2);
    }

    #[Test]
    public function an_interrupted_job_is_not_blocked_by_its_own_reservation(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);
        $message = new SmsParameters(['9876543210'], 'Hi', SmsRoute::QUICK);
        $this->sms()->sendParameters($message, 'job-1');

        // The worker died after reserving, before it could record the send.
        Cache::forget($this->sentKey('job-1'));
        $this->assertTrue($this->sms()->sendParameters($message, 'job-1')->isSuccess());

        $this->assertSame(DuplicateSendException::class, $this->thrownBy(fn () => $this->sms()->sendParameters($message, 'job-2')));
    }

    #[Test]
    public function whatsapp_templates_obey_every_guard(): void
    {
        config(['fast2sms.throttle.enabled' => true, 'fast2sms.throttle.max_per_minute' => 2]);
        Http::fake(['*' => Http::response(['status' => true, 'message' => 'ok', 'request_id' => 'W1'])]);
        $send = fn (string $variable) => $this->whatsApp()->sendTemplateMessage('919876543210', 9, [$variable]);

        $send('one');
        $this->assertSame(DuplicateSendException::class, $this->thrownBy(static fn () => $send('one')));
        $send('two');
        $this->assertSame(ThrottleExceededException::class, $this->thrownBy(static fn () => $send('three')));
        Http::assertSentCount(2);
    }

    #[Test]
    public function the_throttle_uses_its_configured_store(): void
    {
        config([
            'cache.stores.throttle' => ['driver' => 'array'],
            'fast2sms.throttle.enabled' => true,
            'fast2sms.throttle.store' => 'throttle',
        ]);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->sms()->quick('9876543210', 'Hi');

        $this->assertSame(1, (int) Cache::store('throttle')->get('fast2sms:throttle'));
        $this->assertSame(0, (int) RateLimiter::attempts('fast2sms:throttle'));
    }

    #[Test]
    public function the_api_key_stays_out_of_urls_and_events(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);
        $payload = null;
        Event::listen(WhatsAppSent::class, static function (WhatsAppSent $event) use (&$payload): void {
            $payload = $event->payload;
        });

        $this->whatsApp()->to('919876543210')->template('9')->send();
        $this->whatsApp()->getWabaDetails('number');

        $this->assertIsArray($payload);
        $this->assertArrayNotHasKey('authorization', $payload);
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('test_api_key', $request->url());
            $this->assertSame('test_api_key', $request->header('Authorization')[0]);
        }
    }

    #[Test]
    public function a_rejected_queue_call_does_not_leak_into_the_next_message(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->thrownBy(fn () => $this->sms()->to('9876543210')->flash()->message('')->queue());
        $this->sms()->quick('9123456789', 'Hi');

        $this->assertSame(0, Http::recorded()->first()[0]['flash']);
        $this->assertSame(ValidationException::class, $this->thrownBy(fn () => $this->sms()->message('Hi')->send()));
    }

    private function sms(): Fast2sms
    {
        return $this->app->make('fast2sms');
    }

    private function whatsApp(): WhatsApp
    {
        return $this->app->make('fast2sms.whatsapp');
    }

    /**
     * @param callable(): mixed $call
     */
    private function thrownBy(callable $call): ?string
    {
        try {
            $call();
        } catch (Throwable $e) {
            return $e::class;
        }

        return null;
    }

    private function sentKey(string $sendId): string
    {
        return 'fast2sms:sent:' . hash('sha256', $sendId . '|' . json_encode(Http::recorded()->first()[0]->data()));
    }
}
