<?php

declare(strict_types=1);

namespace Shakil\Fast2sms;

use Closure;

use function is_array;

use Override;
use Shakil\Fast2sms\Contracts\ClientInterface;
use Shakil\Fast2sms\Contracts\ImmediateWhatsAppSenderInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Contracts\WhatsAppInterface;
use Shakil\Fast2sms\DataTransferObjects\Fast2smsConfig;
use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;
use Shakil\Fast2sms\Enums\WhatsAppType;
use Shakil\Fast2sms\Events\WhatsAppFailed;
use Shakil\Fast2sms\Events\WhatsAppSent;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Exceptions\DuplicateSendException;
use Shakil\Fast2sms\Exceptions\InsufficientBalanceException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Responses\WhatsAppResponse;
use Shakil\Fast2sms\Traits\AppliesSendGuards;
use Shakil\Fast2sms\Traits\ManagesWhatsAppAccount;
use Shakil\Fast2sms\Traits\ManagesWhatsAppActions;
use Shakil\Fast2sms\Traits\ManagesWhatsAppParameters;
use Shakil\Fast2sms\Traits\ManagesWhatsAppTemplates;
use Throwable;

/**
 * Service class for interacting with the Fast2sms WhatsApp API.
 */
class WhatsApp extends BaseFast2smsService implements ImmediateWhatsAppSenderInterface, WhatsAppInterface
{
    use AppliesSendGuards;
    use ManagesWhatsAppAccount;
    use ManagesWhatsAppActions;
    use ManagesWhatsAppParameters;
    use ManagesWhatsAppTemplates;

    protected string $defaultPhoneNumberId;

    protected string $defaultWabaId;

    protected string $version;

    /**
     * Create a new WhatsApp instance.
     *
     * @param ClientInterface $client The API client.
     * @param Fast2smsConfig  $config The typed package configuration.
     */
    public function __construct(ClientInterface $client, Fast2smsConfig $config)
    {
        parent::__construct($client, $config);

        $this->defaultPhoneNumberId = $config->whatsappPhoneNumberId;
        $this->defaultWabaId = $config->whatsappWabaId;
        $this->version = $config->whatsappVersion;
    }

    /**
     * Send a simplified session message.
     *
     * The simple format has flat fields (`'text' => 'Hi'`). A body in META format
     * (`'text' => ['body' => 'Hi']`) is sent with sendMetaMessage() instead,
     * because only that endpoint documents the nested shape.
     *
     * Always sent right away, even when queued sending is enabled.
     *
     * @param array<array<string, mixed>, mixed> $messageBody
     *
     * @throws DuplicateSendException
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     * @throws Throwable
     */
    public function sendSessionMessage(string $to, array $messageBody, ?string $phoneNumberId = null): WhatsAppResponse
    {
        if (is_array($messageBody[$messageBody['type'] ?? ''] ?? null)) {
            return $this->sendMetaMessage($to, $messageBody, $phoneNumberId);
        }

        $phoneNumberId = $this->requirePhoneNumberId($phoneNumberId ?? $this->defaultPhoneNumberId);
        $payload = array_merge(['to' => $to, 'phone_number_id' => $phoneNumberId], $messageBody);

        return $this->sendOnce('post', '/whatsapp-session', $payload);
    }

    /**
     * Send a session message using META format.
     *
     * Always sent right away, even when queued sending is enabled.
     *
     * @param array<array<string, mixed>, mixed> $payload
     *
     * @throws DuplicateSendException
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     * @throws Throwable
     */
    public function sendMetaMessage(string $to, array $payload, ?string $phoneNumberId = null, ?string $version = null): WhatsAppResponse
    {
        $phoneNumberId = $this->requirePhoneNumberId($phoneNumberId ?? $this->defaultPhoneNumberId);
        $version ??= $this->version;
        $fullPayload = array_merge(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to], $payload);

        return $this->sendOnce('post', "/whatsapp/{$version}/{$phoneNumberId}/messages", $fullPayload);
    }

    /**
     * Send a text message.
     *
     * @throws Throwable
     */
    public function sendText(string $message): WhatsAppResponse
    {
        return $this->startMessage(WhatsAppType::TEXT)->body($message)->send();
    }

    /**
     * Send an image message.
     *
     * @throws Throwable
     */
    public function sendImage(string $url, ?string $caption = null): WhatsAppResponse
    {
        return $this->startMessage(WhatsAppType::IMAGE)->media($url)->body($caption ?? '')->send();
    }

    /**
     * Send a document message.
     *
     * @throws Throwable
     */
    public function sendDocument(string $url, ?string $filename = null, ?string $caption = null): WhatsAppResponse
    {
        return $this->startMessage(WhatsAppType::DOCUMENT)
            ->media($url)
            ->documentFilename($filename ?? '')
            ->body($caption ?? '')
            ->send();
    }

    /**
     * Send the WhatsApp message, in the background when queued sending is enabled.
     *
     * @throws DuplicateSendException
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     * @throws Throwable
     */
    public function send(): WhatsAppResponse
    {
        if (! $this->shouldQueue()) {
            return $this->sendNow();
        }

        $this->queue();

        return WhatsAppResponse::queued();
    }

    /**
     * {@inheritdoc}
     *
     * @throws Throwable
     */
    public function sendNow(): WhatsAppResponse
    {
        try {
            $this->ensureHasContent();

            if ($this->getTemplateId() === null || $this->getTemplateId() === '') {
                return $this->sendTypedMessage($this->getType() ?? WhatsAppType::TEXT);
            }

            if ($this->getComponents()) {
                return $this->sendMetaMessage($this->getTo() ?? '', [
                    'type' => 'template',
                    'template' => [
                        'name' => $this->getTemplateId(),
                        'language' => ['code' => config('fast2sms.whatsapp.language', 'en_US')],
                        'components' => $this->getComponents(),
                    ],
                ], $this->getFromPhoneNumberId());
            }

            return $this->sendTemplateMessage(
                $this->getTo() ?? '',
                $this->getTemplateId(),
                $this->getVariables(),
                $this->getMediaUrl(),
                $this->getFromPhoneNumberId(),
                $this->getDocumentFilename(),
            );
        } finally {
            $this->afterApiCall();
        }
    }

    /**
     * {@inheritdoc}
     *
     * @throws Throwable
     */
    public function sendParameters(WhatsAppParameters $parameters, ?string $sendId = null): WhatsAppResponse
    {
        $sender = clone $this;
        $sender->resetWhatsAppParameters();
        $sender->sendId = $sendId;
        $sender->fillParameters($parameters);

        return $sender->sendNow();
    }

    /**
     * @throws Throwable
     */
    protected function sendTypedMessage(WhatsAppType $type): WhatsAppResponse
    {
        $content = match ($type) {
            WhatsAppType::TEXT => ['body' => $this->getBody()],
            WhatsAppType::REACTION => ['message_id' => $this->getMessageId() ?? '', 'emoji' => $this->getEmoji() ?? ''],
            WhatsAppType::INTERACTIVE => $this->getInteractive() ?? [],
            WhatsAppType::LOCATION => array_filter([
                'latitude' => (float) ($this->getLocation()['latitude'] ?? 0),
                'longitude' => (float) ($this->getLocation()['longitude'] ?? 0),
                'name' => $this->getLocation()['name'] ?? null,
                'address' => $this->getLocation()['address'] ?? null,
            ], static fn (float|string|null $value): bool => $value !== null && $value !== ''),
            default => array_filter([
                'link' => $this->getMediaUrl(),
                'filename' => $type === WhatsAppType::DOCUMENT ? $this->getDocumentFilename() : null,
                'caption' => $this->getBody(),
            ]),
        };

        return $this->sendMetaMessage(
            $this->getTo() ?? '',
            ['type' => $type->value, $type->value => $content],
            $this->getFromPhoneNumberId(),
        );
    }

    /**
     * The sender chosen with from(), or the default one.
     */
    protected function senderPhoneNumberId(): string
    {
        return $this->requirePhoneNumberId($this->getFromPhoneNumberId() ?: $this->defaultPhoneNumberId);
    }

    /**
     * Without an ID the request would go to a broken URL. The fake and the log
     * driver send nothing, so they do not need one.
     *
     * @throws ConfigurationException
     */
    protected function requirePhoneNumberId(string $phoneNumberId): string
    {
        if ($phoneNumberId === '' && ! self::isFaking() && config('fast2sms.driver') !== 'log') {
            throw ConfigurationException::missingWhatsAppPhoneNumberId();
        }

        return $phoneNumberId;
    }

    /**
     * Drop a sender that from() set only for a lookup or upload. When a message
     * is being built, the sender belongs to it and stays.
     */
    protected function forgetLookupSender(): void
    {
        if ($this->getTo() === null) {
            $this->fromPhoneNumberId = null;
        }
    }

    /**
     * Reset the builder once a message has been sent or queued, or the block list changed.
     */
    #[Override]
    protected function afterApiCall(): void
    {
        $this->resetWhatsAppParameters();
    }

    /**
     * Send a message once: guarded, safe to retry, and reported as an event.
     *
     * @param 'get'|'post'         $method
     * @param array<string, mixed> $payload
     *
     * @throws DuplicateSendException
     * @throws InsufficientBalanceException
     * @throws ThrottleExceededException
     * @throws Throwable
     */
    protected function sendOnce(string $method, string $path, array $payload): WhatsAppResponse
    {
        if ($this->wasSent($payload, $this->sendId)) {
            return WhatsAppResponse::alreadySent();
        }

        $release = $this->applySendGuards($path . '|' . json_encode($payload));
        $delivered = false;

        try {
            return $this->deliver(
                $payload,
                fn (): ResponseInterface => $this->sendingClient($path, $payload)->{$method}($path, $payload),
                function () use ($payload, &$delivered): void {
                    $delivered = true;
                    $this->markSent($payload, $this->sendId);
                },
            );
        } finally {
            if (! $delivered) {
                $release();
            }
        }
    }

    /**
     * @param array<string, mixed>        $payload   What the events report.
     * @param Closure():ResponseInterface $request
     * @param (Closure():void)|null       $onSuccess
     *
     * @throws Throwable
     */
    protected function deliver(array $payload, Closure $request, ?Closure $onSuccess = null): WhatsAppResponse
    {
        return $this->requestAndReport(
            static fn (): WhatsAppResponse => new WhatsAppResponse($request()->getRawData()),
            $onSuccess ?? static function (): void {},
            static fn (WhatsAppResponse $response): WhatsAppSent => new WhatsAppSent($payload, $response),
            static fn (Throwable $e, ?array $response): WhatsAppFailed => new WhatsAppFailed($payload, $e, $response),
        );
    }
}
