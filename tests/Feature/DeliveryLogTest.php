<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Events\MessageDelivered;
use Shakil\Fast2sms\Events\MessageFailed;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Models\Fast2smsLog;
use Shakil\Fast2sms\Tests\TestCase;

final class DeliveryLogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function batchedReports(): iterable
    {
        yield 'CleverTap' => [['payloadVersion' => '1', 'statuses' => [
            ['msgId' => 'A', 'status' => 'delivered', 'timestamp' => '1718712002', 'description' => 'Delivered successfully'],
            ['msgId' => 'B', 'status' => 'failed', 'timestamp' => '1718712003', 'description' => 'DND'],
        ]]];
        yield 'Meta direct' => [['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [
            ['field' => 'messages', 'value' => ['statuses' => [['id' => 'A', 'status' => 'delivered', 'timestamp' => '1718712002', 'recipient_id' => '9876543210']]]],
            ['field' => 'messages', 'value' => ['statuses' => [['id' => 'B', 'status' => 'failed', 'timestamp' => '1718712003', 'recipient_id' => '9123456789']]]],
        ]]]]];
    }

    #[Test]
    public function a_whatsapp_send_is_logged_once_and_matched_by_its_report(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message' => 'ok', 'request_id' => 'W1'])]);

        Fast2sms::viaWhatsApp('919876543210')->template('9')->send();
        $this->report(['request_id' => 'W1', 'mobile' => '9876543210', 'status' => 'delivered']);

        $this->assertSame([['W1', 'delivered']], $this->rows());
    }

    #[Test]
    public function a_refused_send_is_logged_as_failed(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'message' => 'Low balance'])]);

        Fast2sms::quick('9876543210', 'Hi');

        $log = Fast2smsLog::query()->sole();
        $this->assertFalse($log->getAttribute('is_success'));
        $this->assertSame('Low balance', $log->getAttribute('error_message'));
    }

    #[Test]
    public function reports_for_a_bulk_send_are_kept_per_recipient(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'R1', 'message' => ['ok']])]);
        Fast2sms::quick(['9876543210', '9123456789'], 'Hi');

        $this->report(['request_id' => 'R1', 'mobile' => '9876543210', 'status' => 'failed', 'failure_reason' => 'DND']);
        $this->report(['request_id' => 'R1', 'mobile' => '9123456789', 'status' => 'delivered']);
        $this->report(['request_id' => 'R1', 'mobile' => '9123456789', 'status' => 'delivered', 'post_attempt' => 2]);

        $this->assertSame([['R1', null], ['R1', 'failed'], ['R1', 'delivered']], $this->rows());
        $this->assertSame('DND', Fast2smsLog::query()->where('status', 'failed')->sole()->getAttribute('failure_reason'));
    }

    #[Test]
    public function a_newer_report_wins_even_if_it_arrived_on_its_first_attempt(): void
    {
        $base = ['request_id' => 'R1', 'mobile' => '9876543210'];

        $this->report($base + ['status' => 'failed', 'delivery_timestamp' => 100, 'post_attempt' => 3]);
        $this->report($base + ['status' => 'delivered', 'delivery_timestamp' => 200, 'post_attempt' => 1]);
        $this->assertSame([['R1', 'delivered']], $this->rows());

        $this->report($base + ['status' => 'failed', 'delivery_timestamp' => 100, 'post_attempt' => 4]);
        $this->assertSame([['R1', 'delivered']], $this->rows());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('batchedReports')]
    public function every_status_in_one_webhook_is_handled(array $payload): void
    {
        Fast2sms::fake();

        $this->report($payload);

        $this->assertSame([['A', 'delivered'], ['B', 'failed']], $this->rows());
        Fast2sms::assertWebhookHandledCount(2);
        Fast2sms::assertMessageDelivered('A');
        Fast2sms::assertMessageFailed('B');
    }

    #[Test]
    public function an_incoming_message_is_not_mistaken_for_a_report(): void
    {
        Event::fake([MessageDelivered::class, MessageFailed::class]);

        $this->report(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [['id' => 'X', 'type' => 'text']]]]]]]]);
        $this->report(['webhook_type' => 'incoming_message', 'message_id' => 'X', 'body' => 'Hi']);

        Event::assertNothingDispatched();
        $this->assertSame([], $this->rows());
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('fast2sms.database_logging', true);
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function report(array $payload): void
    {
        Fast2sms::webhook()->handle(Request::create('/', 'POST', $payload));
    }

    /**
     * @return list<array{string|null, string|null}>
     */
    private function rows(): array
    {
        return array_values(Fast2smsLog::query()->orderBy('id')->get()
            ->map(static fn (Fast2smsLog $log): array => [$log->getAttribute('request_id'), $log->getAttribute('status')])->all());
    }
}
