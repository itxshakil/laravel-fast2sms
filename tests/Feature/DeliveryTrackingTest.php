<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\DeliveryStatus;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Jobs\SendSmsJob;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * Checked against the SMS Delivery Report and SMS Analytics pages on https://docs.fast2sms.com.
 */
final class DeliveryTrackingTest extends TestCase
{
    #[Test]
    public function a_delivery_report_lists_every_recipient_and_the_cost(): void
    {
        Http::fake(['*' => Http::response($this->report())]);

        $report = Fast2sms::deliveryReport('MDTh7CADEPKSJFH');

        $this->assertSame('GET', Http::recorded()[0][0]->method());
        $this->assertSame('https://www.fast2sms.com/dev/dlr/MDTh7CADEPKSJFH', Http::recorded()[0][0]->url());
        [$delivered, $failed] = $report->statuses();
        $this->assertSame(DeliveryStatus::Delivered, $delivered->status);
        $this->assertSame('8888888888', $delivered->mobile);
        $this->assertSame('MDTh7CADEPKSJFH', $delivered->requestId);
        $this->assertSame(1762973829, $delivered->deliveryTimestamp);
        $this->assertTrue($failed->status->isFailed());
        $this->assertSame(0.5, $report->totalDebited());
    }

    #[Test]
    public function a_request_id_cannot_change_the_endpoint(): void
    {
        Http::fake(['*' => Http::response($this->report())]);

        Fast2sms::deliveryReport('../wallet?x=1');

        $this->assertSame('https://www.fast2sms.com/dev/dlr/..%2Fwallet%3Fx%3D1', Http::recorded()[0][0]->url());
    }

    #[Test]
    public function logs_and_summary_accept_dates(): void
    {
        Http::fake([
            '*/sms_logs*' => Http::response($this->report()),
            '*/sms_summary*' => Http::response(['success' => 'true', 'message' => 'ok', 'data' => ['sent' => 10, 'delivered' => 9]]),
        ]);

        $logs = Fast2sms::smsLogs(new DateTimeImmutable('2026-12-01'), '2026-12-03', page: 2, limit: 50);
        $summary = Fast2sms::smsSummary('2026-12-01', '2026-12-30');

        $this->assertCount(2, $logs->statuses());
        $this->assertSame(['sent' => 10, 'delivered' => 9], $summary->getRawData()['data']);
        $this->assertSame('https://www.fast2sms.com/dev/sms_logs?from=2026-12-01&to=2026-12-03&limit=50&page=2', Http::recorded()[0][0]->url());
        $this->assertSame('https://www.fast2sms.com/dev/sms_summary?from=2026-12-01&to=2026-12-30', Http::recorded()[1][0]->url());
    }

    #[Test]
    public function an_sms_can_carry_your_own_ids_and_ask_for_its_cost(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);

        Fast2sms::to('9876543210')->udf('order-1042', 'shop-7')->withDetails()->quick('9876543210', 'Hi');
        Fast2sms::quick('9876543210', 'Hi');

        $first = Http::recorded()[0][0]->data();
        $this->assertSame(['order-1042', 'shop-7', '1'], [$first['udf1'], $first['udf2'], $first['sms_details']]);
        $this->assertArrayNotHasKey('udf3', $first);
        $this->assertSame([], array_intersect(['udf1', 'udf2', 'udf3', 'sms_details'], array_keys(Http::recorded()[1][0]->data())));
    }

    #[Test]
    public function your_ids_survive_the_queue(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);

        Fast2sms::to('9876543210')->message('Hi')->udf('order-1042')->withDetails()->queue();

        Queue::assertPushed(SendSmsJob::class, function (SendSmsJob $job): bool {
            $this->app->call([unserialize(serialize($job)), 'handle']);

            return true;
        });
        $this->assertSame('order-1042', Http::recorded()[0][0]['udf1']);
        $this->assertSame('1', Http::recorded()[0][0]['sms_details']);
    }

    #[Test]
    public function a_job_queued_by_an_older_version_still_runs(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);
        $serialized = serialize(new SendSmsJob(new SmsParameters(['9876543210'], 'Hi', SmsRoute::QUICK, scheduleTime: '2030-12-31-10-30')));

        // v2.3 payloads have none of the properties added since.
        $old = preg_replace(['/s:3:"udf";a:0:\{\}/', '/s:7:"details";b:0;/', '/(Parameters":)12:/'], ['', '', '${1}10:'], $serialized);
        $this->assertIsString($old);
        $this->assertNotSame($serialized, $old);
        $this->app->call([unserialize($old), 'handle']);

        $this->assertSame('31-12-2030-10-30', Http::recorded()[0][0]['schedule_time']);
    }

    #[Test]
    public function more_than_three_ids_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Fast2sms::to('9876543210')->udf('1', '2', '3', '4');
    }

    #[Test]
    public function a_webhook_returns_your_ids(): void
    {
        $status = Fast2sms::webhook()->handle(Request::create('/', 'POST', ['request_id' => 'R', 'status' => 'delivered', 'udf1' => 'order-1042', 'udf2' => '']));

        $this->assertSame('order-1042', $status->udf(1));
        $this->assertNull($status->udf(2));
    }

    #[Test]
    public function the_fake_answers_report_calls(): void
    {
        Fast2sms::fake();

        $this->assertSame([], Fast2sms::deliveryReport('R')->statuses());
        Fast2sms::assertNothingSent();
    }

    /**
     * The sample reply from the Fast2SMS docs, with a second recipient.
     *
     * @return array<string, mixed>
     */
    private function report(): array
    {
        $status = [
            'sender_id' => 'FSTSMS', 'mobile' => 8888888888, 'status' => 'Delivered', 'status_description' => 'Delivered successfully',
            'dlr_attempt' => 3, 'sms_language' => 'english', 'character_count' => 47, 'sms_count' => 1, 'amount_debited' => '0.2500',
            'sent_timestamp' => 1762973827, 'delivery_timestamp' => 1762973829,
        ];

        return ['success' => true, 'message' => 'DLR found successfully.', 'data' => [[
            'request_id' => 'MDTh7CADEPKSJFH',
            'route' => 'dlt',
            'delivery_status' => [$status, ['mobile' => 9999999999, 'status' => 'Failed'] + $status],
        ]]];
    }
}
