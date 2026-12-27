<?php

declare(strict_types=1);

namespace Shakil\Fast2sms;

use Closure;
use Illuminate\Support\Str;
use Shakil\Fast2sms\Contracts\ClientInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Contracts\SupportsDuplicateKeyInterface;
use Shakil\Fast2sms\DataTransferObjects\Fast2smsConfig;
use Shakil\Fast2sms\Events\LowBalanceDetected;
use Shakil\Fast2sms\Events\MessageDelivered;
use Shakil\Fast2sms\Events\MessageFailed;
use Shakil\Fast2sms\Events\SmsFailed;
use Shakil\Fast2sms\Events\SmsSent;
use Shakil\Fast2sms\Events\WhatsAppFailed;
use Shakil\Fast2sms\Events\WhatsAppSent;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Traits\HandlesFaking;
use Throwable;

/**
 * Base class for Fast2sms service, handling core functionality.
 */
abstract class BaseFast2smsService
{
    use HandlesFaking;

    /**
     * Identifies one logical send across job retries. Null means "a new send".
     */
    protected ?string $sendId = null;

    /**
     * @param ClientInterface $client The API client.
     * @param Fast2smsConfig  $config The typed package configuration.
     */
    public function __construct(
        protected ClientInterface $client,
        protected Fast2smsConfig $config,
    ) {}

    /**
     * Return a map of all package events to their descriptions.
     *
     * @return array<class-string, string>
     */
    public static function events(): array
    {
        return [
            SmsSent::class => 'Fired after a successful SMS send.',
            SmsFailed::class => 'Fired when an SMS send fails.',
            WhatsAppSent::class => 'Fired after a successful WhatsApp send.',
            WhatsAppFailed::class => 'Fired when a WhatsApp send fails.',
            LowBalanceDetected::class => 'Fired when wallet balance drops below the configured threshold.',
            MessageDelivered::class => 'Fired when a delivery-status webhook reports a delivered message.',
            MessageFailed::class => 'Fired when a delivery-status webhook reports a failed message.',
        ];
    }

    /**
     * Executes the API call to Fast2sms and returns the mapped response.
     *
     * @param array<string, mixed> $payload The request payload.
     * @param string               $path    The API endpoint path (default: /bulkV2).
     */
    protected function executeApiCall(array $payload = [], string $path = '/bulkV2'): ResponseInterface
    {
        return $this->client()->post($path, $payload);
    }

    /**
     * The API client, once the settings it needs are known to be present.
     *
     * @throws ConfigurationException
     */
    protected function client(): ClientInterface
    {
        $this->ensureApiKeyConfigured();

        return $this->client;
    }

    /**
     * Checked on use rather than at boot, so a fresh install can still run
     * Composer and Artisan before the key is set.
     *
     * @throws ConfigurationException
     */
    protected function ensureApiKeyConfigured(): void
    {
        if ($this->config->apiKey === '' && $this->config->driver === 'api' && ! self::isFaking()) {
            throw ConfigurationException::missingApiKey();
        }
    }

    /**
     * Dispatch an event unless events are turned off.
     *
     * @param Closure():object $event
     */
    protected function fireEvent(Closure $event): void
    {
        if (config('fast2sms.events.enabled', true)) {
            event($event());
        }
    }

    /**
     * Perform a request and report its outcome as an event.
     *
     * $onSuccess runs before any listener. A listener that throws would otherwise
     * leave a delivered message looking unsent, and a retry would bill it again.
     *
     * @template TResponse of ResponseInterface
     *
     * @param  Closure():TResponse                                  $request
     * @param  Closure():void                                       $onSuccess
     * @param  Closure(TResponse):object                            $sentEvent
     * @param  Closure(Throwable, array<string, mixed>|null):object $failedEvent
     * @return TResponse
     *
     * @throws Throwable
     */
    protected function requestAndReport(Closure $request, Closure $onSuccess, Closure $sentEvent, Closure $failedEvent): ResponseInterface
    {
        try {
            $response = $request();
        } catch (Throwable $e) {
            $this->fireEvent(static fn (): object => $failedEvent($e, null));

            throw $e;
        }

        if (! $response->isSuccess()) {
            $this->fireEvent(static fn (): object => $failedEvent(ApiException::fromRefusal($response), $response->getRawData()));

            return $response;
        }

        $onSuccess();
        $this->fireEvent(static fn (): object => $sentEvent($response));

        return $response;
    }

    /**
     * The client to use for a request that sends a message.
     *
     * The key covers the path and payload, so every retry of the same message
     * repeats it while each batch of a larger send gets its own.
     *
     * @param array<string, mixed> $payload
     */
    protected function sendingClient(string $path, array $payload): ClientInterface
    {
        $client = $this->client();

        if (! $client instanceof SupportsDuplicateKeyInterface) {
            return $client;
        }

        $sendId = $this->sendId ?? (string) Str::uuid();

        return $client->withDuplicateKey(hash('sha256', $sendId . '|' . $path . '|' . json_encode($payload)));
    }

    /**
     * Reset the builder once a message has been sent or queued.
     */
    protected function afterApiCall(): void {}
}
