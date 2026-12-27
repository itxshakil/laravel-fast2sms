<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;
use Shakil\Fast2sms\Enums\DltManagerType;
use Shakil\Fast2sms\Events\LowBalanceDetected;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Responses\DltManagerResponse;
use Shakil\Fast2sms\Responses\WalletBalanceResponse;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * The fake must answer like Fast2SMS, or it hides bugs the real API would show.
 */
final class FakeFidelityTest extends TestCase
{
    #[Test]
    public function it_replies_in_the_documented_shape(): void
    {
        Fast2sms::fake();

        $sms = Fast2sms::quick('9876543210', 'Hi')->getRawData();
        $template = Fast2sms::viaWhatsApp('919876543210')->template('9')->send()->getRawData();
        $meta = Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')->getRawData();

        $this->assertSame(['return', 'request_id', 'message'], array_keys($sms));
        $this->assertSame(['status', 'message', 'request_id'], array_keys($template));
        $this->assertSame(['messaging_product', 'contacts', 'messages', 'request_id'], array_keys($meta));
    }

    #[Test]
    public function account_lookups_work_and_are_not_counted_as_messages(): void
    {
        Fast2sms::fake();
        config(['fast2sms.balance_gate.enabled' => true]);

        $this->assertInstanceOf(WalletBalanceResponse::class, Fast2sms::checkBalance());
        $this->assertInstanceOf(DltManagerResponse::class, Fast2sms::dltManager(DltManagerType::SENDER));
        Fast2sms::whatsapp()->getPhoneNumbers();
        Fast2sms::assertNothingSent();

        Fast2sms::quick('9876543210', 'Hi');
        Fast2sms::assertSmsSentCount(1);
        Fast2sms::assertSentCount(1);
    }

    #[Test]
    public function each_recipient_of_a_bulk_send_can_be_asserted(): void
    {
        Fast2sms::fake();

        Fast2sms::quick(['9876543210', '9123456789'], 'Hi');
        Fast2sms::viaWhatsApp(['919876543210', '919123456789'])->template('9')->send();

        Fast2sms::assertSmsSentTo('9876543210');
        Fast2sms::assertSmsSentTo('9123456789');
        Fast2sms::assertWhatsAppSentTo('919123456789');
    }

    #[Test]
    public function whatsapp_records_carry_the_message_content(): void
    {
        Fast2sms::fake();

        Fast2sms::viaWhatsApp('919876543210')->from('PHONE2')->sendText('Hello');
        Fast2sms::viaWhatsApp('919876543210')->sendImage('https://example.com/a.png', 'Caption');
        Fast2sms::viaWhatsApp('919876543210')->template('9')->variables(['Rahul', '42'])->send();

        Fast2sms::assertWhatsAppSent(static fn (WhatsAppParameters $p): bool => $p->body === 'Hello' && $p->phoneNumberId === 'PHONE2');
        Fast2sms::assertWhatsAppSent(static fn (WhatsAppParameters $p): bool => $p->mediaUrl === 'https://example.com/a.png' && $p->body === 'Caption');
        Fast2sms::assertWhatsAppSent(static fn (WhatsAppParameters $p): bool => $p->templateId === '9' && $p->variables === ['Rahul', '42']);
    }

    #[Test]
    public function an_unknown_balance_is_an_error_not_an_empty_wallet(): void
    {
        Event::fake([LowBalanceDetected::class]);
        Http::fake(['*' => Http::response(['return' => false, 'message' => 'Key has no wallet permission'])]);

        Fast2sms::checkBalance(100.0);
        $this->assertSame(1, Artisan::call('fast2sms:balance'));

        $this->assertStringContainsString('Key has no wallet permission', Artisan::output());
        Event::assertNotDispatched(LowBalanceDetected::class);
    }

    #[Test]
    public function every_setting_the_package_reads_is_in_the_config_file(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/src/{*,*/*,*/*/*}.php', GLOB_BRACE) ?: [];
        preg_match_all("/config\\('fast2sms\\.([a-z_.]+)'/", implode('', array_map(file_get_contents(...), $files)), $matches);
        $config = require dirname(__DIR__, 2) . '/config/fast2sms.php';

        $missing = array_filter(array_unique($matches[1]), static fn (string $key): bool => ! \Illuminate\Support\Arr::has($config, $key));

        $this->assertSame([], array_values($missing));
    }
}
