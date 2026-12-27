<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Clients;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

use function is_array;
use function is_scalar;

use Shakil\Fast2sms\Contracts\ClientInterface;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Contracts\SupportsDuplicateKeyInterface;
use Shakil\Fast2sms\Enums\ResponseType;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Exceptions\NetworkException;
use Shakil\Fast2sms\Responses\ResponseFactory;

use Throwable;

use function usleep;

class HttpClient implements ClientInterface, SupportsDuplicateKeyInterface
{
    protected ?string $duplicateKey = null;

    /**
     * @param string $apiKey  The API key for Fast2sms.
     * @param string $baseUrl The base URL for the API.
     * @param int    $timeout The timeout for the requests.
     */
    public function __construct(
        protected string $apiKey,
        protected string $baseUrl,
        protected int $timeout = 30,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function post(string $path, array $payload): ResponseInterface
    {
        return $this->executeRequest(
            $path,
            fn () => $this->http()->post($path, $payload),
            $payload,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $path, array $payload = []): ResponseInterface
    {
        return $this->executeRequest(
            $path,
            fn () => $this->http()->get($path, $payload),
            $payload,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $path, array $payload = []): ResponseInterface
    {
        return $this->executeRequest(
            $path,
            fn () => $this->http()->delete($path, $payload),
            $payload,
        );
    }

    /**
     * {@inheritdoc}
     *
     * @throws Fast2smsException
     */
    public function upload(string $path, string $filePath, array $payload = []): ResponseInterface
    {
        if (! file_exists($filePath)) {
            throw new Fast2smsException("File not found: {$filePath}");
        }

        if (! is_readable($filePath)) {
            throw new Fast2smsException("File is not readable: {$filePath}");
        }

        $contents = file_get_contents($filePath);

        if ($contents === false) {
            throw new Fast2smsException("Failed to read file: {$filePath}");
        }

        return $this->executeRequest(
            $path,
            fn () => $this->http()
                ->attach('file', $contents, basename($filePath))
                ->post($path, $payload),
            $payload,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function withDuplicateKey(string $key): ClientInterface
    {
        $client = clone $this;
        $client->duplicateKey = $key;

        return $client;
    }

    /**
     * Make an HTTP client for Fast2sms.
     */
    protected function http(): PendingRequest
    {
        $headers = ['Authorization' => $this->apiKey];

        if ($this->duplicateKey !== null) {
            $headers['X-F2S-Duplicate-Key'] = $this->duplicateKey;
        }

        return Http::baseUrl($this->baseUrl)
            ->timeout($this->timeout)
            ->withHeaders($headers);
    }

    /**
     * Execute a request and map the reply to a typed response.
     *
     * Only the HTTP call is retried. The reply is parsed afterwards, because a
     * request that Fast2SMS accepted must not be posted again.
     *
     * @param Closure():Response   $call
     * @param array<string, mixed> $payload
     *
     * @throws ApiException
     * @throws NetworkException
     */
    private function executeRequest(string $path, Closure $call, array $payload): ResponseInterface
    {
        // Each check uses up one of the few attempts a code allows.
        $response = $this->sendWithRetry($call, $path === '/otp/verify' ? 1 : 3);
        $data = $response->json();

        try {
            if (! is_array($data)) {
                throw new InvalidArgumentException('The body is not a JSON object.');
            }

            return ResponseFactory::parse($data, ResponseType::fromPath($path));
        } catch (InvalidArgumentException $e) {
            throw new ApiException(
                "Fast2sms returned a reply that could not be read, so the request may have been accepted: {$e->getMessage()}",
                $response->status(),
                is_array($data) ? $data : [],
                $e,
            );
        }
    }

    /**
     * Send the request, retrying connection errors, 5xx replies and requests
     * Fast2SMS is still processing. 4xx replies are thrown immediately.
     *
     * @param Closure():Response $call
     *
     * @throws ApiException
     * @throws NetworkException
     */
    private function sendWithRetry(Closure $call, int $maxAttempts): Response
    {
        $sleepMicroseconds = 100_000;
        $lastException = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $call();
            } catch (ConnectionException $e) {
                $response = null;
                $lastException = new NetworkException("Fast2sms network error: {$e->getMessage()}", $e);
            } catch (Throwable $e) {
                $response = null;
                $lastException = new NetworkException("Fast2sms request failed: {$e->getMessage()}", $e);
            }

            if ($response?->successful()) {
                if (! $this->isStillProcessing($response)) {
                    return $response;
                }

                $lastException = new NetworkException('Fast2sms is still processing this request. Check its delivery report before sending again.');
            } elseif ($response instanceof Response) {
                $lastException = $this->exceptionFor($response);

                if ($response->clientError()) {
                    throw $lastException;
                }
            }

            if ($attempt < $maxAttempts) {
                usleep($sleepMicroseconds);
            }
        }

        /** @var ApiException|NetworkException $lastException */
        throw $lastException;
    }

    /**
     * Fast2SMS answers a repeated key with this while the first request runs.
     */
    private function isStillProcessing(Response $response): bool
    {
        $data = $response->json();

        return is_array($data) && ($data['status'] ?? null) === 'processing';
    }

    private function exceptionFor(Response $response): ApiException
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];
        $message = $body['message'] ?? 'Unknown Fast2sms API error.';

        if (is_array($message)) {
            $message = implode(' ', array_filter($message, is_scalar(...)));
        }

        return ApiException::fromStatus($response->status(), "Fast2sms API Error: {$message}", $body);
    }
}
