<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature\Console;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Tests\TestCase;

final class DoctorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['fast2sms.default_route' => 'dlt', 'fast2sms.default_sender_id' => 'MYSHOP']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string, string}>
     */
    public static function problems(): iterable
    {
        yield 'no key' => [['api_key' => ''], 'API key', 'fail', 'FAST2SMS_API_KEY'];
        yield 'log driver' => [['driver' => 'log'], 'Driver', 'warn', 'not sent'];
        yield 'retired route' => [['default_route' => 'otp'], 'Default route', 'fail', 'discontinued'];
        yield 'unknown route' => [['default_route' => 'nope'], 'Default route', 'fail', 'nope'];
        yield 'unapproved sender' => [['default_sender_id' => 'FSTSMS'], 'Sender ID', 'warn', 'Available: MYSHOP'];
        yield 'sender on the quick route' => [['default_sender_id' => 'FSTSMS', 'default_route' => 'q'], 'Sender ID', 'info', 'FSTSMS'];
        yield 'sync queue' => [['queue.enabled' => true, 'queue.connection' => 'sync'], 'Queue', 'warn', 'sync'];
        yield 'unknown queue' => [['queue.enabled' => true, 'queue.connection' => 'nope'], 'Queue', 'fail', 'nope'];
        yield 'named queue' => [['queue.enabled' => true, 'queue.connection' => 'redis', 'queue.name' => 'sms'], 'Queue', 'ok', 'queue:work redis --queue=sms'];
        yield 'webhook without secret' => [['webhook.enabled' => true], 'Webhook', 'fail', 'FAST2SMS_WEBHOOK_SECRET'];
        yield 'webhook with a short secret' => [['webhook.enabled' => true, 'webhook.secret' => 'abc'], 'Webhook', 'warn', 'short'];
        yield 'missing log table' => [['database_logging' => true], 'Database log', 'fail', ''];
    }

    #[Test]
    public function a_working_setup_passes_and_sends_nothing(): void
    {
        $this->fakeAccount();

        [$code, $checks] = $this->diagnose();

        $this->assertSame(0, $code);
        $this->assertSame('ok', $checks['API key']['status']);
        $this->assertSame('₹250.50', $checks['Wallet']['detail']);
        $this->assertSame(['ok', 'MYSHOP'], [$checks['Sender ID']['status'], $checks['Sender ID']['detail']]);
        $this->assertSame('1 in DLT Manager.', $checks['DLT templates']['detail']);
        Http::assertNotSent(static fn (Request $request): bool => ! str_contains($request->url(), '/wallet') && ! str_contains($request->url(), '/dlt_manager'));
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[Test]
    #[DataProvider('problems')]
    public function it_names_the_problem(array $settings, string $check, string $status, string $detail): void
    {
        $this->fakeAccount();
        foreach ($settings as $key => $value) {
            config(["fast2sms.{$key}" => $value]);
        }

        [$code, $checks] = $this->diagnose();

        $this->assertSame($status, $checks[$check]['status']);
        $this->assertStringContainsString($detail, $checks[$check]['detail']);
        $this->assertSame($status === 'fail' ? 1 : 0, $code);
    }

    #[Test]
    public function a_rejected_key_is_explained_once(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'status_code' => 431, 'message' => 'API key has expired'], 401)]);

        [$code, $checks] = $this->diagnose();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('API key has expired', $checks['Wallet']['detail']);
        Http::assertSentCount(1);
    }

    #[Test]
    public function offline_mode_makes_no_requests(): void
    {
        Http::fake();

        [$code, $checks] = $this->diagnose(['--offline' => true]);

        $this->assertSame(0, $code);
        $this->assertArrayNotHasKey('Wallet', $checks);
        Http::assertNothingSent();
    }

    #[Test]
    public function the_readable_output_never_shows_the_key(): void
    {
        $this->fakeAccount();

        Artisan::call('fast2sms:doctor');
        $output = Artisan::output();

        $this->assertStringContainsString('Nothing here stops you from sending.', $output);
        $this->assertStringNotContainsString('test_api_key', $output);
    }

    private function fakeAccount(): void
    {
        Http::fake([
            '*/wallet' => Http::response(['return' => true, 'wallet' => '250.50']),
            '*/dlt_manager?type=sender' => Http::response(['success' => true, 'data' => [['sender_id' => 'MYSHOP', 'entity_id' => '1', 'entity_name' => 'Shop']]]),
            '*/dlt_manager?type=template' => Http::response(['success' => true, 'data' => [['templates' => [['message_id' => '111111']]]]]),
        ]);
    }

    /**
     * @param  array<string, mixed>                                                            $options
     * @return array{int, array<string, array{check: string, status: string, detail: string}>}
     */
    private function diagnose(array $options = []): array
    {
        $code = Artisan::call('fast2sms:doctor', ['--json' => true, ...$options]);

        return [$code, array_column(json_decode(Artisan::output(), true)['checks'], null, 'check')];
    }
}
