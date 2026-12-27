<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Closure;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Events\WhatsAppFailed;
use Shakil\Fast2sms\Responses\WhatsAppResponse;
use Throwable;

trait ManagesWhatsAppAccount
{
    /**
     * Get WhatsApp Business Account details.
     *
     * @throws Throwable
     */
    public function getWabaDetails(string $type = 'number'): WhatsAppResponse
    {
        $payload = ['type' => $type];

        return $this->fetch($payload, fn (): ResponseInterface => $this->client()->get('/dlt_manager/whatsapp', $payload));
    }

    /**
     * Get the business profile for a specific phone number.
     *
     * @throws Throwable
     */
    public function getBusinessProfile(): WhatsAppResponse
    {
        return $this->fetch([], fn (): ResponseInterface => $this->client()->get("/whatsapp/{$this->version}/{$this->senderPhoneNumberId()}/whatsapp_business_profile"));
    }

    /**
     * Update the business profile for a specific phone number.
     *
     * @param array<string, mixed> $profile
     *
     * @throws Throwable
     */
    public function updateBusinessProfile(array $profile): WhatsAppResponse
    {
        $profile = ['messaging_product' => 'whatsapp', ...$profile];

        return $this->fetch($profile, fn (): ResponseInterface => $this->client()->post("/whatsapp/{$this->version}/{$this->senderPhoneNumberId()}/whatsapp_business_profile", $profile));
    }

    /**
     * Get the phone numbers associated with the WABA.
     *
     * @throws Throwable
     */
    public function getPhoneNumbers(): WhatsAppResponse
    {
        return $this->fetch([], fn (): ResponseInterface => $this->client()->get("/whatsapp/{$this->version}/{$this->defaultWabaId}/phone_numbers"));
    }

    /**
     * Get details for a specific phone number.
     *
     * @throws Throwable
     */
    public function getPhoneNumberDetails(?string $phoneNumberId = null): WhatsAppResponse
    {
        $phoneNumberId = $this->requirePhoneNumberId($phoneNumberId ?? $this->defaultPhoneNumberId);
        $payload = ['phone_number_id' => $phoneNumberId];

        return $this->fetch($payload, fn (): ResponseInterface => $this->client()->get("/whatsapp/{$this->version}/{$phoneNumberId}"));
    }

    /**
     * Get the health status of the WABA.
     *
     * @throws Throwable
     */
    public function getWabaHealthStatus(?string $wabaId = null): WhatsAppResponse
    {
        $wabaId ??= $this->defaultWabaId;
        $payload = ['waba_id' => $wabaId];

        return $this->fetch($payload, fn (): ResponseInterface => $this->client()->get("/whatsapp/{$this->version}/{$wabaId}"));
    }

    /**
     * Make an account request. Only a failure is reported as an event, since no message was sent.
     *
     * @param array<string, mixed>        $payload What the failure event reports.
     * @param Closure():ResponseInterface $request
     *
     * @throws Throwable
     */
    private function fetch(array $payload, Closure $request): WhatsAppResponse
    {
        try {
            return new WhatsAppResponse($request()->getRawData());
        } catch (Throwable $e) {
            $this->fireEvent(static fn (): WhatsAppFailed => new WhatsAppFailed($payload, $e));

            throw $e;
        } finally {
            $this->forgetLookupSender();
        }
    }
}
