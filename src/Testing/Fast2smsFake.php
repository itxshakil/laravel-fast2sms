<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Testing;

use Closure;

use function count;

use DateTimeImmutable;
use Illuminate\Support\Collection;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

use function in_array;
use function is_array;
use function is_string;

use PHPUnit\Framework\Assert;
use Shakil\Fast2sms\Contracts\WebhookHandlerInterface;
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;
use Shakil\Fast2sms\Enums\SmsLanguage;
use Shakil\Fast2sms\Enums\SmsRoute;

use Shakil\Fast2sms\Enums\WhatsAppType;
use Shakil\Fast2sms\Responses\DeliveryStatusResponse;
use Shakil\Fast2sms\Webhooks\WebhookHandler;

/**
 * Fake implementation for Fast2sms, analogous to Laravel's MailFake.
 *
 * Holds all assertion state and logic independently of the real service class.
 */
class Fast2smsFake
{
    /**
     * The collection of "sent" messages captured during faking (raw payloads, for backward compat).
     *
     * @var Collection<int, array<string, mixed>>
     */
    private readonly Collection $sentMessages;

    /**
     * Typed recorded SMS sends.
     *
     * @var list<RecordedSmsSend>
     */
    private array $recordedSms = [];

    /**
     * Typed recorded WhatsApp sends.
     *
     * @var list<RecordedWhatsAppSend>
     */
    private array $recordedWhatsApp = [];

    /**
     * Inbound delivery-status webhooks handled while faking.
     *
     * @var list<RecordedWebhook>
     */
    private array $recordedWebhooks = [];

    /**
     * Numbers an OTP was sent or resent to.
     *
     * @var list<string>
     */
    private array $otpNumbers = [];

    /**
     * The only code verifyOtp() accepts. Null accepts any.
     */
    private ?string $acceptedOtp = null;

    public function __construct()
    {
        $this->sentMessages = collect();
    }

    /**
     * Activate the fake by registering an Http::fake() handler that captures payloads.
     */
    public function activate(): void
    {
        $fake = $this;

        app()->instance(self::class, $this);
        app()->instance(
            WebhookHandlerInterface::class,
            new RecordingWebhookHandler(app()->make(WebhookHandler::class), $this),
        );

        Http::fake([
            config('fast2sms.base_url') . '*' => function ($request) use ($fake) {
                $payload = [];
                $contentType = $request->header('content-type')[0] ?? '';

                if (str_contains($contentType, 'application/json')) {
                    $payload = json_decode((string) $request->body(), true, 512, JSON_THROW_ON_ERROR);
                } elseif (str_contains($contentType, 'multipart/form-data')) {
                    foreach ($request->data() as $part) {
                        $payload[$part['name']] = $part['contents'];
                    }
                } else {
                    $payload = $request->data();
                    if (! is_array($payload)) {
                        parse_str((string) $request->body(), $payload);
                    }
                    foreach ($payload as $key => $value) {
                        if (is_array($value) && isset($value['name'], $value['contents'])) {
                            $payload[$value['name']] = $value['contents'];
                            unset($payload[$key]);
                        }
                    }
                }

                // Normalise payload keys to avoid issues with different API formats
                if (isset($payload['to']) && ! isset($payload['numbers'])) {
                    $payload['numbers'] = $payload['to'];
                }
                if (($payload['route'] ?? null) === SmsRoute::DLT->value && ! isset($payload['template_id'])) {
                    $payload['template_id'] = $payload['message'] ?? null;
                }
                // A META-format request names its sender in the path.
                if (preg_match('~/([^/]+)/messages$~D', (string) parse_url((string) $request->url(), PHP_URL_PATH), $match) === 1) {
                    $payload['phone_number_id'] ??= $match[1];
                }
                if (isset($payload['phone_number_id']) && ! isset($payload['sender_id'])) {
                    $payload['sender_id'] = $payload['phone_number_id'];
                }

                $path = parse_url((string) $request->url(), PHP_URL_PATH) ?? '';

                // Lookups are not messages. The balance gate makes one before every send.
                if (preg_match('~/(wallet|otp/verify|dlr/[^/]+|sms_logs|sms_summary)$~D', $path) !== 1) {
                    $fake->recordMessage($payload, $path);
                }

                return Http::response($fake->replyFor($path, $payload));
            },
        ]);
    }

    /**
     * Record a captured message payload (called from the Http::fake() closure).
     *
     * @param array<string, mixed> $payload
     */
    public function recordMessage(array $payload, string $path = ''): void
    {
        $this->sentMessages->push($payload);

        $now = new DateTimeImmutable();

        if ($this->isWhatsAppSend($path)) {
            $this->recordedWhatsApp[] = new RecordedWhatsAppSend($this->whatsAppParameters($payload), $now);
        } elseif (str_contains($path, '/otp/')) {
            $this->otpNumbers[] = (string) ($payload['mobile'] ?? '');
        } elseif ($path === '' || str_ends_with($path, '/bulkV2')) {
            $this->recordedSms[] = new RecordedSmsSend($this->smsParameters($payload), $now);
        }
    }

    /**
     * Reset all recorded sends.
     */
    public function reset(): void
    {
        $this->sentMessages->forget($this->sentMessages->keys()->all());
        $this->recordedSms = [];
        $this->recordedWhatsApp = [];
        $this->recordedWebhooks = [];
        $this->otpNumbers = [];
        $this->acceptedOtp = null;
    }

    /**
     * Make verifyOtp() reject every code except this one.
     */
    public function acceptOtp(string $otp): self
    {
        $this->acceptedOtp = $otp;

        return $this;
    }

    /**
     * Assert that a Smart OTP was sent to the given number.
     */
    public function assertOtpSentTo(string $mobile): void
    {
        Assert::assertContains($mobile, $this->otpNumbers, "No OTP was sent to number: $mobile.");
    }

    /** @return list<RecordedSmsSend> */
    public function sentSms(): array
    {
        return $this->recordedSms;
    }

    /** @return list<RecordedWhatsAppSend> */
    public function sentWhatsApp(): array
    {
        return $this->recordedWhatsApp;
    }

    /**
     * Assert that at least one SMS was sent, optionally matching a closure.
     *
     * @param (Closure(SmsParameters): bool)|null $callback
     */
    public function assertSmsSent(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertNotEmpty(
                $this->recordedSms,
                'No SMS was sent.',
            );

            return;
        }

        $matched = array_filter(
            $this->recordedSms,
            static fn (RecordedSmsSend $r) => $callback($r->parameters),
        );

        Assert::assertNotEmpty($matched, 'No SMS matching the given criteria was sent.');
    }

    /**
     * Assert that no SMS was sent, optionally matching a closure.
     *
     * @param (Closure(SmsParameters): bool)|null $callback
     */
    public function assertSmsNotSent(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertEmpty(
                $this->recordedSms,
                'An SMS was sent when none was expected.',
            );

            return;
        }

        $matched = array_filter(
            $this->recordedSms,
            static fn (RecordedSmsSend $r) => $callback($r->parameters),
        );

        Assert::assertEmpty($matched, 'An SMS matching the given criteria was sent when none was expected.');
    }

    /**
     * Assert that exactly $count SMS messages were sent.
     */
    public function assertSmsSentCount(int $count): void
    {
        Assert::assertCount(
            $count,
            $this->recordedSms,
            "Expected $count SMS message(s) to be sent, but " . count($this->recordedSms) . ' were sent.',
        );
    }

    /**
     * Assert that an SMS was sent to the given number.
     */
    public function assertSmsSentTo(string $number): void
    {
        $matched = array_filter(
            $this->recordedSms,
            static fn (RecordedSmsSend $r): bool => in_array($number, $r->parameters->numbers, true),
        );

        Assert::assertNotEmpty($matched, "No SMS was sent to number: $number.");
    }

    /**
     * Assert that an SMS was sent whose message contains the given text.
     */
    public function assertSmsSentWithMessage(string $message): void
    {
        $matched = array_filter(
            $this->recordedSms,
            static fn (RecordedSmsSend $r): bool => str_contains((string) $r->parameters->message, $message),
        );

        Assert::assertNotEmpty($matched, "No SMS was sent with message: \"$message\".");
    }

    /**
     * Assert that an SMS was sent using the given route.
     */
    public function assertSmsSentWithRoute(SmsRoute $route): void
    {
        $matched = array_filter(
            $this->recordedSms,
            static fn (RecordedSmsSend $r): bool => $r->parameters->route === $route,
        );

        Assert::assertNotEmpty($matched, "No SMS was sent with route: $route->value.");
    }

    // -------------------------------------------------------------------------
    // WhatsApp assertions
    // -------------------------------------------------------------------------

    /**
     * Assert that at least one WhatsApp message was sent, optionally matching a closure.
     *
     * @param (Closure(WhatsAppParameters): bool)|null $callback
     */
    public function assertWhatsAppSent(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertNotEmpty(
                $this->recordedWhatsApp,
                'No WhatsApp message was sent.',
            );

            return;
        }

        $matched = array_filter(
            $this->recordedWhatsApp,
            static fn (RecordedWhatsAppSend $r) => $callback($r->parameters),
        );

        Assert::assertNotEmpty($matched, 'No WhatsApp message matching the given criteria was sent.');
    }

    /**
     * Assert that no WhatsApp message was sent, optionally matching a closure.
     *
     * @param (Closure(WhatsAppParameters): bool)|null $callback
     */
    public function assertWhatsAppNotSent(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertEmpty(
                $this->recordedWhatsApp,
                'A WhatsApp message was sent when none was expected.',
            );

            return;
        }

        $matched = array_filter(
            $this->recordedWhatsApp,
            static fn (RecordedWhatsAppSend $r) => $callback($r->parameters),
        );

        Assert::assertEmpty($matched, 'A WhatsApp message matching the given criteria was sent when none was expected.');
    }

    /**
     * Assert that exactly $count WhatsApp messages were sent.
     */
    public function assertWhatsAppSentCount(int $count): void
    {
        Assert::assertCount(
            $count,
            $this->recordedWhatsApp,
            "Expected $count WhatsApp message(s) to be sent, but " . count($this->recordedWhatsApp) . ' were sent.',
        );
    }

    /**
     * Assert that a WhatsApp message was sent to the given number.
     */
    public function assertWhatsAppSentTo(string $number): void
    {
        $matched = array_filter(
            $this->recordedWhatsApp,
            static function (RecordedWhatsAppSend $r) use ($number): bool {
                $to = $r->parameters->to;

                return in_array($number, is_array($to) ? $to : explode(',', $to), true);
            },
        );

        Assert::assertNotEmpty($matched, "No WhatsApp message was sent to number: $number.");
    }

    /**
     * Assert that a WhatsApp message was sent with the given type.
     */
    public function assertWhatsAppSentWithType(WhatsAppType $type): void
    {
        $matched = array_filter(
            $this->recordedWhatsApp,
            static fn (RecordedWhatsAppSend $r): bool => $r->parameters->type === $type,
        );

        Assert::assertNotEmpty($matched, "No WhatsApp message was sent with type: $type->value.");
    }

    /**
     * Record an inbound delivery-status webhook (called by RecordingWebhookHandler).
     */
    public function recordWebhook(DeliveryStatusResponse $response): void
    {
        $this->recordedWebhooks[] = new RecordedWebhook(
            response: $response,
            receivedAt: new DateTimeImmutable(),
        );
    }

    /** @return list<RecordedWebhook> */
    public function handledWebhooks(): array
    {
        return $this->recordedWebhooks;
    }

    /**
     * Assert that at least one delivery-status webhook was handled, optionally matching a closure.
     *
     * @param (Closure(DeliveryStatusResponse): bool)|null $callback
     */
    public function assertWebhookHandled(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertNotEmpty(
                $this->recordedWebhooks,
                'No delivery-status webhook was handled.',
            );

            return;
        }

        Assert::assertNotEmpty(
            $this->filterWebhooks($callback),
            'No delivery-status webhook matching the given criteria was handled.',
        );
    }

    /**
     * Assert that no delivery-status webhook was handled, optionally matching a closure.
     *
     * @param (Closure(DeliveryStatusResponse): bool)|null $callback
     */
    public function assertWebhookNotHandled(?Closure $callback = null): void
    {
        if (! $callback instanceof Closure) {
            Assert::assertEmpty(
                $this->recordedWebhooks,
                'A delivery-status webhook was handled when none was expected.',
            );

            return;
        }

        Assert::assertEmpty(
            $this->filterWebhooks($callback),
            'A delivery-status webhook matching the given criteria was handled when none was expected.',
        );
    }

    /**
     * Assert that exactly $count delivery-status webhooks were handled.
     */
    public function assertWebhookHandledCount(int $count): void
    {
        Assert::assertCount(
            $count,
            $this->recordedWebhooks,
            "Expected $count delivery-status webhook(s) to be handled, but " . count($this->recordedWebhooks) . ' were handled.',
        );
    }

    /**
     * Assert that a webhook reported a delivered message, optionally for a specific request ID.
     */
    public function assertMessageDelivered(?string $requestId = null): void
    {
        Assert::assertNotEmpty(
            $this->filterWebhooks(
                static fn (DeliveryStatusResponse $r): bool => $r->status->isDelivered()
                    && ($requestId === null || $r->requestId === $requestId),
            ),
            $requestId === null
                ? 'No webhook reported a delivered message.'
                : "No webhook reported message [$requestId] as delivered.",
        );
    }

    /**
     * Assert that a webhook reported a failed message, optionally for a specific request ID.
     */
    public function assertMessageFailed(?string $requestId = null): void
    {
        Assert::assertNotEmpty(
            $this->filterWebhooks(
                static fn (DeliveryStatusResponse $r): bool => $r->status->isFailed()
                    && ($requestId === null || $r->requestId === $requestId),
            ),
            $requestId === null
                ? 'No webhook reported a failed message.'
                : "No webhook reported message [$requestId] as failed.",
        );
    }

    /**
     * Assert that nothing was sent (no SMS, WhatsApp message or OTP).
     */
    public function assertNothingSent(): void
    {
        Assert::assertEmpty(
            $this->recordedSms,
            'An SMS was sent when nothing was expected.',
        );

        Assert::assertEmpty(
            $this->recordedWhatsApp,
            'A WhatsApp message was sent when nothing was expected.',
        );

        Assert::assertEmpty(
            $this->otpNumbers,
            'An OTP was sent when nothing was expected.',
        );
    }

    /**
     * Assert that the total number of sends (SMS + WhatsApp) equals $expected.
     */
    public function assertSentCount(int $expected): void
    {
        $total = count($this->recordedSms) + count($this->recordedWhatsApp);

        Assert::assertEquals(
            $expected,
            $total,
            "Expected $expected total send(s), but $total were recorded.",
        );
    }

    /**
     * Assert that a message was sent matching the given criteria.
     *
     * @param array<string, mixed>|Closure|null $callback
     */
    public function assertSent(array|Closure|null $callback = null): void
    {
        if ($callback === null) {
            Assert::assertGreaterThan(
                0,
                $this->sentMessages->count(),
                'No message was sent.',
            );

            return;
        }

        Assert::assertTrue(
            $this->sentMessages->contains(function (array $message) use ($callback) {
                if (is_array($callback)) {
                    foreach ($callback as $key => $value) {
                        if (! isset($message[$key]) || $message[$key] !== $value) {
                            return false;
                        }
                    }

                    return true;
                }

                return $callback($message);
            }),
            'A message with the given criteria was not sent.',
        );
    }

    /**
     * Assert that no message was sent matching the given criteria.
     *
     * @param array<string, mixed>|Closure|null $callback
     */
    public function assertNotSent(array|Closure|null $callback = null): void
    {
        if ($callback === null) {
            Assert::assertEquals(
                0,
                $this->sentMessages->count(),
                'A message was sent when it should not have been.',
            );

            return;
        }

        Assert::assertFalse(
            $this->sentMessages->contains(function (array $message) use ($callback) {
                if (is_array($callback)) {
                    foreach ($callback as $key => $value) {
                        if (! isset($message[$key]) || $message[$key] !== $value) {
                            return false;
                        }
                    }

                    return true;
                }

                return $callback($message);
            }),
            'A message with the given criteria was sent when it should not have been.',
        );
    }

    /**
     * Assert that exactly the given number of messages were sent.
     */
    public function assertSentTimes(int $count): void
    {
        Assert::assertEquals(
            $count,
            $this->sentMessages->count(),
            "Expected $count message(s) to be sent, but " . $this->sentMessages->count() . ' were sent.',
        );
    }

    /**
     * Get all captured sent messages (raw payloads).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sentMessages(): Collection
    {
        return $this->sentMessages;
    }

    /**
     * The reply Fast2SMS documents for an endpoint.
     *
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function replyFor(string $path, array $payload): array
    {
        $message = 'Message sent successfully (faked).';
        $requestId = 'fake-' . Str::random(12);

        return match (true) {
            str_ends_with($path, '/bulkV2') => ['return' => true, 'request_id' => $requestId, 'message' => [$message]],
            str_ends_with($path, '/wallet') => ['return' => true, 'wallet' => '1000.00', 'sms_count' => 4000],
            str_ends_with($path, '/dlt_manager/whatsapp') => ['success' => true, 'data' => [['id' => 'mock_id']]],
            str_ends_with($path, '/dlt_manager') => ['success' => true, 'data' => []],
            str_ends_with($path, '/messages') => [
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => $payload['to'] ?? '', 'wa_id' => $payload['to'] ?? '']],
                'messages' => [['id' => 'wamid.' . $requestId]],
                'request_id' => $requestId,
            ],
            str_ends_with($path, '/whatsapp') => ['status' => true, 'message' => $message, 'request_id' => $requestId],
            str_ends_with($path, '/otp/verify') => $this->acceptedOtp === null || $this->acceptedOtp === ($payload['otp'] ?? null)
                ? ['return' => true, 'status_code' => 200, 'message' => 'OTP verified successfully']
                : ['return' => false, 'status_code' => 400, 'message' => 'Invalid OTP'],
            str_contains($path, '/otp/') => ['return' => true, 'status_code' => 200, 'request_id' => $requestId, 'message' => 'OTP sent successfully'],
            str_ends_with($path, '/media') => ['id' => 'MEDIA_ID'],
            default => ['success' => true, 'message' => $message, 'data' => []],
        };
    }

    /**
     * @param  Closure(DeliveryStatusResponse): bool $callback
     * @return list<RecordedWebhook>
     */
    private function filterWebhooks(Closure $callback): array
    {
        return array_values(array_filter(
            $this->recordedWebhooks,
            static fn (RecordedWebhook $w): bool => $callback($w->response),
        ));
    }

    /**
     * Whether the path sends a WhatsApp message, as opposed to reading or managing the account.
     */
    private function isWhatsAppSend(string $path): bool
    {
        return preg_match('~/(whatsapp|whatsapp-session|whatsapp/send|messages)$~D', $path) === 1
            && ! str_ends_with($path, '/dlt_manager/whatsapp');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function smsParameters(array $payload): SmsParameters
    {
        $numbers = $payload['numbers'] ?? $payload['to'] ?? [];

        return new SmsParameters(
            numbers: is_array($numbers) ? $numbers : explode(',', (string) $numbers),
            message: $payload['message'] ?? '',
            route: SmsRoute::tryFrom($payload['route'] ?? '') ?? SmsRoute::QUICK,
            language: isset($payload['language']) ? SmsLanguage::tryFrom((string) $payload['language']) : null,
            senderId: isset($payload['sender_id']) ? (string) $payload['sender_id'] : null,
            entityId: isset($payload['entity_id']) ? (string) $payload['entity_id'] : null,
            templateId: isset($payload['template_id']) ? (string) $payload['template_id'] : null,
            variablesValues: $payload['variables_values'] ?? null,
            flash: (bool) ($payload['flash'] ?? false),
            scheduleTime: isset($payload['schedule_time']) ? (string) $payload['schedule_time'] : null,
            udf: array_values(array_intersect_key($payload, array_flip(['udf1', 'udf2', 'udf3']))),
            details: ($payload['sms_details'] ?? null) === '1',
        );
    }

    /**
     * Read either a template send or a META-format message, which nests its content under the type.
     *
     * @param array<string, mixed> $payload
     */
    private function whatsAppParameters(array $payload): WhatsAppParameters
    {
        $numbers = $payload['numbers'] ?? $payload['to'] ?? '';
        $type = WhatsAppType::tryFrom((string) ($payload['type'] ?? ''));
        $content = $type instanceof WhatsAppType && is_array($payload[$type->value] ?? null) ? $payload[$type->value] : [];
        $templateId = $payload['message_id'] ?? $payload['template_id'] ?? $payload['template']['name'] ?? null;
        $variables = $payload['variables_values'] ?? null;
        $body = $payload['body'] ?? $payload['message'] ?? $content['body'] ?? $content['caption'] ?? null;

        return new WhatsAppParameters(
            to: is_array($numbers) ? $numbers : (string) $numbers,
            phoneNumberId: isset($payload['phone_number_id']) ? (string) $payload['phone_number_id'] : null,
            type: $type,
            body: is_string($body) ? $body : null,
            templateId: $templateId === null ? null : (string) $templateId,
            variables: $variables === null ? null : explode('|', (string) $variables),
            mediaUrl: $payload['media_url'] ?? $content['link'] ?? null,
            documentFilename: $payload['document_filename'] ?? $content['filename'] ?? null,
            messageId: $content['message_id'] ?? null,
            emoji: $content['emoji'] ?? null,
            components: $payload['template']['components'] ?? null,
            location: $type === WhatsAppType::LOCATION ? $content : null,
            interactive: $type === WhatsAppType::INTERACTIVE ? $content : null,
        );
    }
}
