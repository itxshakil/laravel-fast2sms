<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Shakil\Fast2sms\Exceptions\AuthenticationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * A log that can't be written must not change what the caller hears about the message.
 */
class LogFailureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['fast2sms.api_key' => 'test-api-key', 'fast2sms.database_logging' => true, 'fast2sms.whatsapp.phone_number_id' => '123']);
        Schema::dropIfExists('fast2sms_logs');
        Exceptions::fake();
    }

    public function test_a_sent_sms_is_not_reported_as_failed(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'sent-1'])]);

        $response = Fast2sms::quick('9876543210', 'Your code is 482913');

        $this->assertTrue($response->isSuccess());
        Http::assertSentCount(1);
    }

    public function test_the_reason_a_send_failed_is_not_hidden(): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'message' => 'Invalid key'], 401)]);

        $this->expectException(AuthenticationException::class);

        Fast2sms::quick('9876543210', 'Hello');
    }

    public function test_the_problem_is_reported_without_the_number_or_the_message(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'sent-1'])]);

        Fast2sms::quick('9876543210', 'Your code is 482913');

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(static fn (RuntimeException $exception): bool => $exception->getPrevious() === null
            && str_contains($exception->getMessage(), 'no such table: fast2sms_logs')
            && ! str_contains($exception->getMessage(), '9876543210')
            && ! str_contains($exception->getMessage(), '482913'));
    }

    public function test_a_sent_whatsapp_message_is_not_reported_as_failed(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        Fast2sms::viaWhatsApp('919876543210')->sendText('Hello');

        Http::assertSentCount(1);
        Exceptions::assertReportedCount(1);
    }
}
