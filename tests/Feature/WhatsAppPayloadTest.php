<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Enums\DltManagerType;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * Checked against the WhatsApp and DLT Manager pages on https://docs.fast2sms.com.
 */
final class WhatsAppPayloadTest extends TestCase
{
    private const string BASE = 'https://www.fast2sms.com/dev';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'fast2sms.whatsapp.default_phone_number_id' => 'PHONE1',
            'fast2sms.whatsapp.default_waba_id' => 'WABA1',
        ]);
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);
    }

    #[Test]
    public function text_and_media_use_the_endpoint_that_documents_their_shape(): void
    {
        Fast2sms::viaWhatsApp('919876543210')->sendText('Hi');
        Fast2sms::viaWhatsApp('919876543210')->from('PHONE2')->sendImage('https://example.com/a.png', 'Caption');

        [$text, $image] = $this->requests();
        $this->assertSame(self::BASE . '/whatsapp/v24.0/PHONE1/messages', $text->url());
        $this->assertSame([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '919876543210',
            'type' => 'text',
            'text' => ['body' => 'Hi'],
        ], $text->data());
        $this->assertSame(self::BASE . '/whatsapp/v24.0/PHONE2/messages', $image->url());
        $this->assertSame(['link' => 'https://example.com/a.png', 'caption' => 'Caption'], $image['image']);
    }

    #[Test]
    public function a_session_message_goes_to_the_endpoint_that_matches_its_shape(): void
    {
        Fast2sms::whatsapp()->sendSessionMessage('919876543210', ['type' => 'text', 'text' => 'Hi']);
        Fast2sms::whatsapp()->sendSessionMessage('919876543210', ['type' => 'text', 'text' => ['body' => 'Hi']]);

        [$simple, $meta] = $this->requests();
        $this->assertSame(self::BASE . '/whatsapp-session', $simple->url());
        $this->assertSame(['to' => '919876543210', 'phone_number_id' => 'PHONE1', 'type' => 'text', 'text' => 'Hi'], $simple->data());
        $this->assertSame(self::BASE . '/whatsapp/v24.0/PHONE1/messages', $meta->url());
    }

    #[Test]
    public function dlt_manager_is_read_with_get(): void
    {
        Fast2sms::dltManager(DltManagerType::TEMPLATE);

        $this->assertSame('GET', $this->requests()[0]->method());
        $this->assertSame(self::BASE . '/dlt_manager?type=template', $this->requests()[0]->url());
    }

    #[Test]
    public function deleting_a_template_names_it_in_the_query(): void
    {
        Fast2sms::whatsapp()->manageTemplates('DELETE', null, ['name' => 'order_shipped']);

        $this->assertSame('DELETE', $this->requests()[0]->method());
        $this->assertSame(self::BASE . '/whatsapp/v24.0/WABA1/message_templates?name=order_shipped', $this->requests()[0]->url());
        $this->assertSame([], $this->requests()[0]->data());
    }

    #[Test]
    public function updating_the_profile_includes_the_required_product(): void
    {
        Fast2sms::whatsapp()->updateBusinessProfile(['about' => 'Shop']);

        $this->assertSame(['messaging_product' => 'whatsapp', 'about' => 'Shop'], $this->requests()[0]->data());
    }

    #[Test]
    public function from_applies_to_uploads_and_profiles_and_is_then_forgotten(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'f2s');

        try {
            Fast2sms::whatsapp()->from('PHONE2')->uploadMedia($file, 'image/png');
            Fast2sms::whatsapp()->from('PHONE2')->getBusinessProfile();
            Fast2sms::whatsapp()->getBusinessProfile();
        } finally {
            unlink($file);
        }

        $this->assertSame([
            self::BASE . '/whatsapp/v24.0/PHONE2/media',
            self::BASE . '/whatsapp/v24.0/PHONE2/whatsapp_business_profile',
            self::BASE . '/whatsapp/v24.0/PHONE1/whatsapp_business_profile',
        ], array_map(static fn (Request $request): string => $request->url(), $this->requests()));
    }

    /**
     * @return list<Request>
     */
    private function requests(): array
    {
        return Http::recorded()->map(static fn (array $pair): Request => $pair[0])->values()->all();
    }
}
