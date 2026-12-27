<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use InvalidArgumentException;

use function is_array;

use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Responses\WhatsAppResponse;
use Throwable;

trait ManagesWhatsAppTemplates
{
    /**
     * @throws Throwable
     */
    public function sendTemplateMessage(
        string|array $numbers,
        string|int $templateId,
        ?array $variables = null,
        ?string $mediaUrl = null,
        ?string $phoneNumberId = null,
        ?string $documentFilename = null,
    ): WhatsAppResponse {
        $phoneNumberId = $this->requirePhoneNumberId($phoneNumberId ?? $this->defaultPhoneNumberId);
        $numbersStr = is_array($numbers) ? implode(',', $numbers) : $numbers;

        $query = [
            'message_id' => $templateId,
            'phone_number_id' => $phoneNumberId,
            'numbers' => $numbersStr,
        ];

        if ($variables) {
            $query['variables_values'] = implode('|', $variables);
        }

        if ($mediaUrl) {
            $query['media_url'] = $mediaUrl;
        }

        if ($documentFilename) {
            $query['document_filename'] = $documentFilename;
        }

        return $this->sendOnce('get', '/whatsapp', $query);
    }

    /**
     * Create, update, or delete WhatsApp templates.
     *
     * @param array<string, mixed> $data
     *
     * @throws Throwable
     */
    public function manageTemplates(string $method, ?string $path = null, array $data = []): WhatsAppResponse
    {
        $wabaId = $this->defaultWabaId;
        $version = $this->version;
        $url = "/whatsapp/$version/$wabaId/message_templates";

        if ($path) {
            $url .= '/' . mb_ltrim($path, '/');
        }

        $method = mb_strtolower($method);

        return $this->deliver($data, fn (): ResponseInterface => match ($method) {
            'get' => $this->client()->get($url, $data),
            'post' => $this->client()->post($url, $data),
            // Fast2SMS reads what to delete from the query, not the body.
            'delete' => $this->client()->delete($data === [] ? $url : $url . '?' . http_build_query($data)),
            default => throw new InvalidArgumentException("Unsupported method: {$method}"),
        });
    }
}
