<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Shakil\Fast2sms\Events\SmsFailed;
use Shakil\Fast2sms\Events\SmsSent;
use Shakil\Fast2sms\Events\WhatsAppFailed;
use Shakil\Fast2sms\Events\WhatsAppSent;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\NetworkException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Fast2sms as Fast2smsService;
use Shakil\Fast2sms\Responses\SmsResponse;
use Shakil\Fast2sms\Responses\WalletBalanceResponse;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * A request that Fast2SMS accepted must never be posted again: each repeat is billed.
 */
final class HttpRetrySafetyTest extends TestCase
{
    private const array SMS_OK = ['return' => true, 'request_id' => 'req_1', 'message' => ['Sent']];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[Test]
    public function a_template_send_with_the_documented_reply_is_posted_once(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message' => 'Message sent successfully', 'request_id' => '6a3b2c1d'])]);

        $response = Fast2sms::viaWhatsApp('919876543210')->template('9')->send();

        $this->assertTrue($response->isSuccess());
        Http::assertSentCount(1);
    }

    #[Test]
    public function a_meta_send_with_the_documented_reply_is_posted_once(): void
    {
        Http::fake(['*' => Http::response([
            'messaging_product' => 'whatsapp',
            'contacts' => [['input' => '919876543210', 'wa_id' => '919876543210']],
            'messages' => [['id' => 'wamid.X']],
        ])]);

        $response = Fast2sms::viaWhatsApp('919876543210')->sendLocation(12.9, 77.5);

        $this->assertTrue($response->isSuccess());
        Http::assertSentCount(1);
    }

    #[Test]
    public function a_throwing_listener_does_not_repeat_the_send(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);
        Event::listen(SmsSent::class, static fn () => throw new RuntimeException('listener broke'));

        try {
            $this->sms()->quick('9876543210', 'Hi');
            $this->fail('The listener exception should reach the caller.');
        } catch (RuntimeException $e) {
            $this->assertSame('listener broke', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    #[Test]
    public function an_unreadable_success_reply_is_not_repeated(): void
    {
        Http::fake(['*' => Http::response('<html>ok</html>')]);

        try {
            $this->sms()->quick('9876543210', 'Hi');
            $this->fail('An unreadable reply should throw.');
        } catch (ApiException $e) {
            $this->assertSame(200, $e->statusCode);
        }

        Http::assertSentCount(1);
    }

    #[Test]
    public function http_retries_share_one_duplicate_key(): void
    {
        Http::fake(['*' => Http::sequence()->push('Bad gateway', 502)->push(self::SMS_OK)]);

        $this->assertTrue($this->sms()->quick('9876543210', 'Hi')->isSuccess());

        $keys = $this->duplicateKeys();
        $this->assertCount(2, $keys);
        $this->assertNotSame('', $keys[0]);
        $this->assertSame($keys[0], $keys[1]);
    }

    #[Test]
    public function separate_identical_sends_use_different_duplicate_keys(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $this->sms()->quick('9876543210', 'Hi');
        $this->sms()->quick('9876543210', 'Hi');

        $this->assertCount(2, array_unique($this->duplicateKeys()));
    }

    #[Test]
    public function whatsapp_sends_carry_a_duplicate_key(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        Fast2sms::viaWhatsApp('919876543210')->sendText('Hi');
        Fast2sms::viaWhatsApp('919876543210')->template('9')->send();

        $this->assertCount(2, array_filter(array_unique($this->duplicateKeys())));
    }

    #[Test]
    public function a_reply_still_being_processed_is_asked_for_again(): void
    {
        Http::fake(['*' => Http::sequence()->push(['status' => 'processing'])->push(self::SMS_OK)]);

        $response = $this->sms()->quick('9876543210', 'Hi');

        $this->assertInstanceOf(SmsResponse::class, $response);
        $this->assertSame('req_1', $response->getRequestId());
        $this->assertCount(1, array_unique($this->duplicateKeys()));
    }

    #[Test]
    public function a_reply_that_never_finishes_processing_is_not_reported_as_sent(): void
    {
        Event::fake([SmsSent::class]);
        Http::fake(['*' => Http::response(['status' => 'processing'])]);

        try {
            $this->sms()->quick('9876543210', 'Hi');
            $this->fail('An unfinished request should throw.');
        } catch (NetworkException) {
            Event::assertNotDispatched(SmsSent::class);
        }
    }

    #[Test]
    public function a_connection_error_still_becomes_a_network_exception(): void
    {
        Http::fake(static fn () => throw new ConnectionException('timed out'));

        $this->expectException(NetworkException::class);

        $this->sms()->quick('9876543210', 'Hi');
    }

    #[Test]
    public function a_refusal_returned_with_http_200_is_reported_as_failed(): void
    {
        Event::fake([SmsSent::class, SmsFailed::class]);
        Http::fake(['*' => Http::response(['return' => false, 'status_code' => 416, 'message' => 'Low balance'])]);

        $this->assertFalse($this->sms()->quick('9876543210', 'Hi')->isSuccess());

        Event::assertNotDispatched(SmsSent::class);
        Event::assertDispatched(SmsFailed::class, static fn (SmsFailed $event): bool => $event->exception->getMessage() === 'Low balance'
            && $event->response === ['return' => false, 'status_code' => 416, 'message' => 'Low balance']);
    }

    #[Test]
    public function a_whatsapp_refusal_returned_with_http_200_is_reported_as_failed(): void
    {
        Event::fake([WhatsAppSent::class, WhatsAppFailed::class]);
        Http::fake(['*' => Http::response(['status' => false, 'message' => 'Invalid template'])]);

        $this->assertFalse(Fast2sms::viaWhatsApp('919876543210')->template('9')->send()->isSuccess());

        Event::assertNotDispatched(WhatsAppSent::class);
        Event::assertDispatched(WhatsAppFailed::class);
    }

    #[Test]
    public function one_whatsapp_send_fires_one_event(): void
    {
        Event::fake([SmsSent::class, WhatsAppSent::class]);
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'W1', 'message' => 'Sent'])]);

        Fast2sms::viaWhatsApp('919876543210')->sendText('Hi');

        Event::assertNotDispatched(SmsSent::class);
        Event::assertDispatchedTimes(WhatsAppSent::class, 1);
    }

    #[Test]
    public function string_booleans_from_the_documented_schema_are_understood(): void
    {
        Http::fake(['*' => Http::response(['return' => 'true', 'wallet' => '5566.0100', 'sms_count' => 27830])]);

        $response = $this->sms()->checkBalance();

        $this->assertInstanceOf(WalletBalanceResponse::class, $response);
        $this->assertTrue($response->isSuccess());
        $this->assertSame(5566.01, $response->balance);
    }

    private function sms(): Fast2smsService
    {
        return $this->app->make('fast2sms');
    }

    /**
     * @return list<string>
     */
    private function duplicateKeys(): array
    {
        return Http::recorded()
            ->map(static fn (array $pair): string => $pair[0] instanceof Request ? ($pair[0]->header('X-F2S-Duplicate-Key')[0] ?? '') : '')
            ->values()
            ->all();
    }
}
