<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\SmsLanguage;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Enums\WhatsAppType;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Jobs\SendSmsJob;
use Shakil\Fast2sms\Responses\SmsResponse;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * Runs the real queue:work command against the database queue. Queue::fake() never
 * calls handle(), which is how jobs that always crashed went unnoticed.
 */
final class QueueWorkerTest extends TestCase
{
    private const array SMS_OK = ['return' => true, 'request_id' => 'req_1', 'message' => ['Sent']];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        Http::preventStrayRequests();
    }

    /**
     * @return iterable<string, array{Closure}>
     */
    public static function whatsAppMessages(): iterable
    {
        $to = static fn () => Fast2sms::viaWhatsApp('919876543210')->from('PHONE2');

        yield 'text' => [static fn () => $to()->type(WhatsAppType::TEXT)->body('Hi')];
        yield 'image' => [static fn () => $to()->type(WhatsAppType::IMAGE)->media('https://example.com/a.png')->body('Caption')];
        yield 'document' => [static fn () => $to()->type(WhatsAppType::DOCUMENT)->media('https://example.com/a.pdf')->documentFilename('a.pdf')];
        yield 'template' => [static fn () => $to()->template('9')->variables(['Rahul'])->media('https://example.com/a.png')];
        yield 'components' => [static fn () => $to()->template('order')->components([['type' => 'body']])];
        yield 'location' => [static fn () => $to()->type(WhatsAppType::LOCATION)->location(12.9, 77.5, 'Office')];
        yield 'reaction' => [static fn () => $to()->type(WhatsAppType::REACTION)->messageId('wamid.X')->emoji('👍')];
        yield 'interactive' => [static fn () => $to()->type(WhatsAppType::INTERACTIVE)->interactive(['type' => 'button'])];
    }

    #[Test]
    public function quick_queue_sends_from_the_worker(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Fast2sms::quickQueue(['9876543210', '9123456789'], 'Hello', SmsLanguage::UNICODE);
        Http::assertNothingSent();
        $this->work();

        $this->assertNothingFailed();
        $this->assertSame([
            'route' => 'q',
            'numbers' => '9876543210,9123456789',
            'flash' => 0,
            'message' => 'Hello',
            'language' => 'unicode',
        ], $this->payloads()[0]);
    }

    #[Test]
    public function dlt_queue_sends_from_the_worker(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Fast2sms::dltQueue('9876543210', '111111', ['Rahul', '6695'], 'MYSHOP');
        $this->work();

        $this->assertNothingFailed();
        $this->assertSame('111111', $this->payloads()[0]['message']);
        $this->assertSame('Rahul|6695', $this->payloads()[0]['variables_values']);
        $this->assertSame('MYSHOP', $this->payloads()[0]['sender_id']);
    }

    #[Test]
    public function every_sms_parameter_survives_the_queue(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);
        $build = static fn () => Fast2sms::to('9876543210')->route(SmsRoute::DLT_MANUAL)->message('Approved')
            ->senderId('MYSHOP')->templateId('1107')->entityId('1201')->flash()->schedule('31-12-2030-10-30');

        $build()->send();
        $build()->queue();
        $this->work();

        $this->assertNothingFailed();
        $this->assertSame($this->payloads()[0], $this->payloads()[1]);
    }

    #[Test]
    #[DataProvider('whatsAppMessages')]
    public function a_queued_whatsapp_message_matches_a_direct_one(Closure $build): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        $build()->send();
        $build()->queue();
        $this->work();

        $this->assertNothingFailed();
        [$direct, $queued] = [Http::recorded()[0][0], Http::recorded()[1][0]];
        $this->assertSame($direct->url(), $queued->url());
        $this->assertSame($direct->data(), $queued->data());
        $this->assertStringContainsString('PHONE2', $direct->url() . $direct->body());
    }

    #[Test]
    public function enabling_the_queue_sends_in_the_background(): void
    {
        config(['fast2sms.queue.enabled' => true]);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        $sms = Fast2sms::quick('9876543210', 'Hello');
        $whatsApp = Fast2sms::viaWhatsApp('919876543210')->sendText('Hi');

        Http::assertNothingSent();
        $this->assertInstanceOf(SmsResponse::class, $sms);
        $this->assertTrue($sms->isQueued());
        $this->assertTrue($sms->isSuccess());
        $this->assertNull($sms->requestId);
        $this->assertTrue($whatsApp->isQueued());

        $this->work(4);

        $this->assertNothingFailed();
        Http::assertSentCount(2);
        $this->assertSame(0, DB::table('jobs')->count(), 'A job must not queue itself again.');
    }

    #[Test]
    public function whatsapp_shortcuts_keep_their_content_when_queued(): void
    {
        config(['fast2sms.queue.enabled' => true]);
        Http::fake(['*' => Http::response(['success' => true])]);
        $to = static fn () => Fast2sms::viaWhatsApp('919876543210');

        $to()->sendImage('https://example.com/a.png', 'Caption');
        $to()->sendDocument('https://example.com/a.pdf', 'a.pdf', 'Invoice');
        $to()->sendLocation(12.9, 77.5, 'Office', 'Street');
        $to()->sendReaction('wamid.X', '👍');
        $to()->sendInteractive(['type' => 'button']);
        $this->work(5);

        $this->assertNothingFailed();
        $this->assertSame(['link' => 'https://example.com/a.png', 'caption' => 'Caption'], $this->payloads()[0]['image']);
        $this->assertSame(['link' => 'https://example.com/a.pdf', 'filename' => 'a.pdf', 'caption' => 'Invoice'], $this->payloads()[1]['document']);
        $this->assertSame(['latitude' => 12.9, 'longitude' => 77.5, 'name' => 'Office', 'address' => 'Street'], $this->payloads()[2]['location']);
        $this->assertSame(['message_id' => 'wamid.X', 'emoji' => '👍'], $this->payloads()[3]['reaction']);
        $this->assertSame(['type' => 'button'], $this->payloads()[4]['interactive']);
    }

    #[Test]
    public function the_fake_stays_synchronous_when_the_queue_is_enabled(): void
    {
        config(['fast2sms.queue.enabled' => true]);
        Fast2sms::fake();

        Fast2sms::quick('9876543210', 'Hello');

        Fast2sms::assertSmsSentTo('9876543210');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    #[Test]
    public function queue_name_connection_and_tries_come_from_the_config(): void
    {
        config([
            'queue.connections.sms' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'connection' => 'testbench'],
            'fast2sms.queue.connection' => 'sms',
            'fast2sms.queue.name' => 'texts',
            'fast2sms.queue.tries' => '5',
        ]);

        Fast2sms::quickQueue('9876543210', 'Hello');
        Fast2sms::viaWhatsApp('919876543210')->type(WhatsAppType::TEXT)->body('Hi')->queue();

        foreach (DB::table('jobs')->get() as $row) {
            $payload = json_decode($row->payload, true);
            $this->assertSame('texts', $row->queue);
            $this->assertSame(5, $payload['maxTries']);
            $this->assertSame('sms', unserialize($payload['data']['command'])->connection);
        }
        $this->assertSame(2, DB::table('jobs')->count());
    }

    #[Test]
    public function a_per_send_queue_beats_the_config(): void
    {
        config(['fast2sms.queue.enabled' => true, 'fast2sms.queue.name' => 'texts']);

        Fast2sms::onQueue('urgent')->quick('9876543210', 'Hello');

        $this->assertSame('urgent', DB::table('jobs')->value('queue'));
    }

    #[Test]
    public function the_shipped_queue_name_keeps_the_connections_own_queue(): void
    {
        config(['queue.connections.database.queue' => 'emails', 'fast2sms.queue.name' => 'default']);

        Fast2sms::quickQueue('9876543210', 'Hello');

        $this->assertSame('emails', DB::table('jobs')->value('queue'));
    }

    #[Test]
    public function a_server_error_is_retried_with_the_same_duplicate_key(): void
    {
        Http::fake(['*' => Http::sequence()->push('x', 503)->push('x', 503)->push('x', 503)->push(self::SMS_OK)]);

        Fast2sms::quickQueue('9876543210', 'Hello');
        $this->work(2);

        $this->assertNothingFailed();
        Http::assertSentCount(4);
        $this->assertCount(1, array_unique($this->duplicateKeys()));
    }

    #[Test]
    public function a_refused_request_fails_without_a_retry(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'status_code' => 411, 'message' => 'Invalid Numbers'], 400)]);

        Fast2sms::quickQueue('9876543210', 'Hello');
        $this->work(3);

        Http::assertSentCount(1);
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertStringContainsString('Invalid Numbers', DB::table('failed_jobs')->value('exception'));
    }

    #[Test]
    public function a_refusal_returned_with_http_200_fails_the_job(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'message' => 'Low balance'])]);

        Fast2sms::quickQueue('9876543210', 'Hello');
        $this->work(3);

        Http::assertSentCount(1);
        $this->assertStringContainsString('Low balance', DB::table('failed_jobs')->value('exception'));
    }

    #[Test]
    public function a_retry_skips_the_batches_that_were_already_sent(): void
    {
        config(['fast2sms.recipients.batch_size' => 1]);
        Http::fake(['*' => Http::sequence()->push(self::SMS_OK)->push('x', 503)->push('x', 503)->push('x', 503)->push(self::SMS_OK)]);

        Fast2sms::quickQueue(['9876543210', '9123456789'], 'Hello');
        $this->work(2);

        $this->assertNothingFailed();
        $numbers = array_column($this->payloads(), 'numbers');
        $this->assertSame(['9876543210' => 1, '9123456789' => 4], array_count_values($numbers));
    }

    #[Test]
    public function a_throttled_job_waits_instead_of_failing(): void
    {
        config(['fast2sms.throttle.enabled' => true, 'fast2sms.throttle.max_per_minute' => 1]);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Fast2sms::quickQueue('9876543210', 'One');
        Fast2sms::quickQueue('9876543210', 'Two');
        $this->work(4);

        Http::assertSentCount(1);
        $this->assertNothingFailed();
        $this->assertGreaterThan(time(), DB::table('jobs')->value('available_at'));

        $this->travel(61)->seconds();
        $this->work();
        Http::assertSentCount(2);
    }

    #[Test]
    public function a_queued_notification_is_not_queued_twice(): void
    {
        config(['fast2sms.queue.enabled' => true]);
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Notifications::route('fast2sms', '9876543210')->route('whatsapp', '919876543210')->notify(new QueuedOrderNotification());
        $this->assertSame(2, DB::table('jobs')->count());
        $this->work(2);

        $this->assertNothingFailed();
        Http::assertSentCount(2);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    #[Test]
    public function an_unfinished_message_does_not_leak_into_a_job(): void
    {
        Http::fake(['*' => Http::response(self::SMS_OK)]);

        Fast2sms::quickQueue('9876543210', 'Hello');
        Fast2sms::to('9000000000')->flash();
        $this->app->call([new SendSmsJob(new SmsParameters(['9876543210'], 'Hello', SmsRoute::QUICK)), 'handle']);

        $this->assertSame(0, $this->payloads()[0]['flash']);
        $this->assertSame(['9000000000'], $this->app->make('fast2sms')->getNumbers());
    }

    #[Test]
    public function a_job_run_outside_a_worker_reports_its_error(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'message' => 'Invalid Numbers'], 400)]);

        $this->expectException(ApiException::class);

        dispatch_sync(new SendSmsJob(new SmsParameters(['9876543210'], 'Hello', SmsRoute::QUICK)));
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('fast2sms.whatsapp.default_phone_number_id', 'PHONE1');
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('queue.default', 'database');
        $app['config']->set('queue.connections.database', ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90, 'connection' => null]);
        $app['config']->set('queue.failed', ['driver' => 'database-uuids', 'database' => 'testbench', 'table' => 'failed_jobs']);
    }

    /**
     * Let the worker pop up to $times jobs, ignoring the back-off delay.
     */
    private function work(int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            if (! config('fast2sms.throttle.enabled')) {
                DB::table('jobs')->update(['available_at' => 0]);
            }

            Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--queue' => 'default,emails']);
        }
    }

    private function assertNothingFailed(): void
    {
        $this->assertSame([], DB::table('failed_jobs')->pluck('exception')->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function payloads(): array
    {
        return Http::recorded()->map(static fn (array $pair): array => $pair[0]->data())->values()->all();
    }

    /**
     * @return list<string>
     */
    private function duplicateKeys(): array
    {
        return Http::recorded()->map(static fn (array $pair): string => $pair[0]->header('X-F2S-Duplicate-Key')[0] ?? '')->values()->all();
    }
}

final class QueuedOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(): array
    {
        return ['fast2sms', 'whatsapp'];
    }

    public function toSms(): string
    {
        return 'Shipped';
    }

    public function toWhatsApp(): string
    {
        return 'Shipped';
    }
}
