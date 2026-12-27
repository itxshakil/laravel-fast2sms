<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Contracts\AccountManagerInterface;
use Shakil\Fast2sms\Contracts\Fast2smsInterface;
use Shakil\Fast2sms\Contracts\SmsSenderInterface;
use Shakil\Fast2sms\Contracts\WebhookManagerInterface;
use Shakil\Fast2sms\Contracts\WhatsAppAccountInterface;
use Shakil\Fast2sms\Contracts\WhatsAppInterface;
use Shakil\Fast2sms\Contracts\WhatsAppTemplateInterface;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Fast2sms as Fast2smsService;
use Shakil\Fast2sms\Fast2smsServiceProvider;
use Shakil\Fast2sms\Support\ConfigValidator;
use Shakil\Fast2sms\Tests\TestCase;
use Shakil\Fast2sms\WhatsApp;

final class ContainerTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function contracts(): iterable
    {
        yield 'Fast2sms' => [Fast2smsService::class, 'fast2sms'];
        yield 'Fast2smsInterface' => [Fast2smsInterface::class, 'fast2sms'];
        yield 'SmsSenderInterface' => [SmsSenderInterface::class, 'fast2sms'];
        yield 'AccountManagerInterface' => [AccountManagerInterface::class, 'fast2sms'];
        yield 'WebhookManagerInterface' => [WebhookManagerInterface::class, 'fast2sms'];
        yield 'WhatsApp' => [WhatsApp::class, 'fast2sms.whatsapp'];
        yield 'WhatsAppInterface' => [WhatsAppInterface::class, 'fast2sms.whatsapp'];
        yield 'WhatsAppAccountInterface' => [WhatsAppAccountInterface::class, 'fast2sms.whatsapp'];
        yield 'WhatsAppTemplateInterface' => [WhatsAppTemplateInterface::class, 'fast2sms.whatsapp'];
    }

    /**
     * @param class-string $contract
     */
    #[Test]
    #[DataProvider('contracts')]
    public function every_service_contract_resolves_to_the_shared_service(string $contract, string $service): void
    {
        $this->assertSame($this->app->make($service), $this->app->make($contract));
    }

    #[Test]
    public function an_unfinished_message_does_not_reach_the_next_job_or_octane_request(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);
        Fast2sms::to('9876543210')->senderId('LEAKED')->flash();

        // What the queue worker and Octane do between jobs and requests.
        $this->app->forgetScopedInstances();
        Fast2sms::clearResolvedInstances();

        Fast2sms::quick('9123456789', 'Hi');

        Http::assertSent(static fn ($request): bool => $request['flash'] === 0 && $request['numbers'] === '9123456789');
    }

    #[Test]
    public function the_app_boots_without_an_api_key(): void
    {
        config(['fast2sms.api_key' => '', 'fast2sms.driver' => 'api']);

        ConfigValidator::validateForBoot(config('fast2sms'));

        $this->expectException(ConfigurationException::class);
        ConfigValidator::validate(config('fast2sms'));
    }

    #[Test]
    public function sending_without_an_api_key_names_the_missing_setting(): void
    {
        Http::fake();
        config(['fast2sms.api_key' => '']);

        foreach ([
            fn () => Fast2sms::quick('9876543210', 'Hi'),
            fn () => Fast2sms::checkBalance(),
            fn () => Fast2sms::viaWhatsApp('919876543210')->sendText('Hi'),
            fn () => Fast2sms::whatsapp()->getPhoneNumbers(),
        ] as $call) {
            try {
                $call();
                $this->fail('A missing API key should throw.');
            } catch (ConfigurationException $e) {
                $this->assertStringContainsString('FAST2SMS_API_KEY', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_log_driver_and_the_fake_work_without_an_api_key(): void
    {
        config(['fast2sms.api_key' => '', 'fast2sms.driver' => 'log']);
        $this->assertTrue(Fast2sms::quick('9876543210', 'Hi')->isSuccess());

        $this->refreshApplication();
        config(['fast2sms.api_key' => '']);
        Fast2sms::fake();
        $this->assertTrue(Fast2sms::quick('9876543210', 'Hi')->isSuccess());
        $this->assertTrue(Fast2sms::viaWhatsApp('919876543210')->sendText('Hi')->isSuccess());
    }

    #[Test]
    public function the_waba_command_lists_numbers_from_the_documented_reply(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => [
            ['waba_id' => 1, 'phone_number_id' => 576, 'number' => '15551234567', 'verified_name' => 'Shop', 'connection_status' => 'CONNECTED'],
        ]])]);

        $this->assertSame(0, Artisan::call('fast2sms:waba'));
        $this->assertStringContainsString('15551234567', Artisan::output());
    }

    #[Test]
    public function the_waba_command_lists_templates_from_the_documented_reply(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => [
            ['waba_id' => 1, 'number' => '15551234567', 'templates' => [
                ['message_id' => 8340, 'template_id' => '20999', 'template_name' => 'order_shipped', 'status' => 'Approved', 'category' => 'UTILITY'],
            ]],
        ]])]);

        $this->assertSame(0, Artisan::call('fast2sms:waba', ['type' => 'template']));
        $output = Artisan::output();
        $this->assertStringContainsString('order_shipped', $output);
        $this->assertStringContainsString('8340', $output);
        $this->assertStringContainsString('20999', $output);
    }

    #[Test]
    public function the_provider_lists_the_contracts_it_provides(): void
    {
        $this->assertContains(SmsSenderInterface::class, (new Fast2smsServiceProvider($this->app))->provides());
    }
}
