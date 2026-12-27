<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Exceptions;

/**
 * Thrown when the Fast2sms package configuration is missing or invalid.
 */
class ConfigurationException extends Fast2smsException
{
    public static function missingApiKey(): self
    {
        return new self('Fast2sms API Key is not configured. Please set FAST2SMS_API_KEY in your .env file.');
    }

    public static function invalidRoute(string $route): self
    {
        return new self("\"{$route}\" is not an SMS route. Set FAST2SMS_DEFAULT_ROUTE to dlt, dlt_manual or q.");
    }

    public static function missingOtpId(): self
    {
        return new self('No Smart OTP template is configured. Set FAST2SMS_OTP_ID in your .env file to the OTP ID from Smart OTP > OTP Template List.');
    }

    public static function missingWhatsAppPhoneNumberId(): self
    {
        return new self('No WhatsApp phone number is configured. Set FAST2SMS_WHATSAPP_PHONE_NUMBER_ID in your .env file, or choose one with from(). Run "php artisan fast2sms:waba" to find its ID.');
    }

    public static function queuingNotEnabled(): self
    {
        return new self('Queuing is not enabled. Set fast2sms.queue.enabled = true in your config before calling onQueue() or onConnection().');
    }
}
