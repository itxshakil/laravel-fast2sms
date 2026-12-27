<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Closure;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Enums\WhatsAppType;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Tests\TestCase;

final class WhatsAppMissingPhoneNumberIdTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['fast2sms.whatsapp.default_phone_number_id' => '']);
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);
    }

    /**
     * @return array<string, array{Closure(): mixed}>
     */
    public static function calls(): array
    {
        return [
            'text' => [fn () => Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')],
            'template' => [fn () => Fast2sms::viaWhatsApp('919876543210')->template('123')->send()],
            'session message' => [fn () => Fast2sms::whatsapp()->sendSessionMessage('919876543210', ['type' => 'text', 'text' => 'Hi'])],
            'block' => [fn () => Fast2sms::whatsapp()->block('919876543210')],
            'blocked users' => [fn () => Fast2sms::whatsapp()->getBlockedUsers()],
            'number details' => [fn () => Fast2sms::whatsapp()->getPhoneNumberDetails()],
        ];
    }

    #[Test]
    #[DataProvider('calls')]
    public function it_says_what_to_configure_and_sends_nothing(Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected a ConfigurationException.');
        } catch (ConfigurationException $e) {
            $this->assertStringContainsString('FAST2SMS_WHATSAPP_PHONE_NUMBER_ID', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function queuing_fails_right_away_instead_of_in_the_worker(): void
    {
        Queue::fake();

        try {
            Fast2sms::viaWhatsApp('919876543210')->type(WhatsAppType::TEXT)->body('Hi')->queue();
            $this->fail('Expected a ConfigurationException.');
        } catch (ConfigurationException) {
            Queue::assertNothingPushed();
        }
    }

    #[Test]
    public function a_number_chosen_with_from_is_enough(): void
    {
        Fast2sms::viaWhatsApp('919876543210')->from('PHONE2')->sendText('Hi');

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/PHONE2/messages'));
    }

    #[Test]
    public function the_fake_does_not_need_one(): void
    {
        Fast2sms::fake();

        $this->assertTrue(Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')->isSuccess());
    }

    #[Test]
    public function the_log_driver_does_not_need_one(): void
    {
        config(['fast2sms.driver' => 'log']);

        $this->assertTrue(Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')->isSuccess());
        Http::assertNothingSent();
    }
}
