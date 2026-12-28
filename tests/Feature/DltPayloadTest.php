<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Channels\SmsChannel;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * Checked against https://docs.fast2sms.com/reference/dlt-sms and
 * https://docs.fast2sms.com/reference/dlt-manual.
 */
final class DltPayloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);
    }

    #[Test]
    public function dlt_sends_the_message_id_in_the_message_field(): void
    {
        Fast2sms::dlt('9876543210', '111111', ['Rahul', '6695'], 'MYSHOP');

        $this->assertSame([
            'route' => 'dlt',
            'numbers' => '9876543210',
            'flash' => 0,
            'sender_id' => 'MYSHOP',
            'message' => '111111',
            'variables_values' => 'Rahul|6695',
        ], $this->sentPayload());
    }

    #[Test]
    public function a_message_id_already_passed_as_the_message_is_kept(): void
    {
        Fast2sms::to('9876543210')->route(SmsRoute::DLT)->message('111111')->templateId('1107000000001')->variables(['Rahul'])->send();

        $this->assertSame('111111', $this->sentPayload()['message']);
    }

    #[Test]
    public function dlt_manual_sends_the_full_text_and_needs_no_ids(): void
    {
        Fast2sms::to('9876543210')->route(SmsRoute::DLT_MANUAL)->senderId('MYSHOP')->message('Your OTP is 5566 for Login.')->send();

        $this->assertSame([
            'route' => 'dlt_manual',
            'numbers' => '9876543210',
            'flash' => 0,
            'sender_id' => 'MYSHOP',
            'message' => 'Your OTP is 5566 for Login.',
        ], $this->sentPayload());
    }

    #[Test]
    public function dlt_manual_passes_the_optional_ids_through(): void
    {
        Fast2sms::to('9876543210')->route(SmsRoute::DLT_MANUAL)->message('Approved text')->templateId('1107')->entityId('1201')->send();

        $this->assertSame('1107', $this->sentPayload()['template_id']);
        $this->assertSame('1201', $this->sentPayload()['entity_id']);
    }

    #[Test]
    public function dlt_manual_without_text_is_rejected_before_sending(): void
    {
        $this->expectException(Fast2smsException::class);
        $this->expectExceptionMessage('approved message text');

        Fast2sms::to('9876543210')->route(SmsRoute::DLT_MANUAL)->templateId('1107')->entityId('1201')->variables(['x'])->send();
    }

    #[Test]
    public function a_dlt_manual_notification_keeps_its_text_and_template_id(): void
    {
        $message = SmsMessage::create('Approved text')->withRoute(SmsRoute::DLT_MANUAL)->template('1107')->entityId('1201');

        $this->notify($message);
        $viaChannel = $this->sentPayload();
        $message->withNumbers('9876543210')->send();

        $this->assertSame('Approved text', $viaChannel['message']);
        $this->assertSame('1107', $viaChannel['template_id']);
        $this->assertSame($viaChannel['message'], Http::recorded()->last()[0]['message']);
    }

    #[Test]
    public function an_empty_notification_message_is_a_validation_error(): void
    {
        $this->expectException(ValidationException::class);

        $this->notify(new SmsMessage());
    }

    public function test_zero_is_a_value_for_a_dlt_variable(): void
    {
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'zero'])]);

        Fast2sms::to('9876543210')->route(SmsRoute::DLT)->senderId('ABCDEF')->templateId('123456')->variables(['0'])->send();

        Http::assertSent(static fn (Request $request): bool => $request['variables_values'] === '0');
    }

    private function notify(SmsMessage $message): void
    {
        $notifiable = new class()
        {
            public function routeNotificationFor(): string
            {
                return '9876543210';
            }
        };

        (new SmsChannel())->send($notifiable, new class($message) extends Notification
        {
            public function __construct(private readonly SmsMessage $message) {}

            public function toSms(): SmsMessage
            {
                return $this->message;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function sentPayload(): array
    {
        return Http::recorded()->first()[0]->data();
    }
}
