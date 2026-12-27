<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Illuminate\Support\Arr;

use function in_array;

use SensitiveParameter;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\Responses\SmsResponse;
use Shakil\Fast2sms\Rules\Fast2smsPhone;
use Shakil\Fast2sms\Support\OtpLimiter;
use Throwable;

/**
 * Smart OTP: Fast2SMS creates, sends and checks the code.
 *
 * No events are fired, so codes and phone numbers stay out of fast2sms_logs.
 */
trait ManagesSmartOtp
{
    /**
     * {@inheritdoc}
     */
    public function sendOtp(
        string $mobile,
        ?string $otpId = null,
        #[SensitiveParameter]
        ?string $otp = null,
        ?int $expiry = null,
        ?int $length = null,
        #[SensitiveParameter]
        array|string|null $variables = null,
    ): ResponseInterface {
        $this->ensureSingleMobile($mobile);

        $otpId ??= config('fast2sms.otp.id');

        if (! $otpId) {
            throw ConfigurationException::missingOtpId();
        }

        return $this->postOtp('/otp/send', Arr::whereNotNull([
            'mobile' => $mobile,
            'otp_id' => (string) $otpId,
            'otp_expiry' => $expiry ?? (int) config('fast2sms.otp.expiry', 15),
            'otp_length' => $otp === null ? $length ?? (int) config('fast2sms.otp.length', 6) : null,
            'otp' => $otp,
            'variables_values' => $variables === null ? null : implode('|', (array) $variables),
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function resendOtp(string $mobile): ResponseInterface
    {
        $this->ensureSingleMobile($mobile);

        return $this->postOtp('/otp/resend', ['mobile' => $mobile]);
    }

    /**
     * {@inheritdoc}
     */
    public function verifyOtp(string $mobile, #[SensitiveParameter] string $otp): ResponseInterface
    {
        $this->ensureSingleMobile($mobile);

        try {
            return $this->client()->post('/otp/verify', ['mobile' => $mobile, 'otp' => $otp]);
        } catch (ApiException $e) {
            // Fast2SMS answers a wrong code with 400 and an unknown one with 404.
            // Account problems also use HTTP 400, but with their own status code.
            $status = $e->responseBody['status_code'] ?? $e->statusCode;

            if (! isset($e->responseBody['return']) || ! in_array($status, [400, 404], true)) {
                throw $e;
            }

            return new SmsResponse($e->responseBody);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postOtp(string $path, #[SensitiveParameter] array $payload): ResponseInterface
    {
        $this->ensureApiKeyConfigured();

        // The OTP limits come first, so a blocked visitor cannot use up the
        // app-wide throttle or trigger balance lookups.
        $limiter = new OtpLimiter();
        $limiter->hit($payload['mobile']);

        try {
            $this->checkLimits();
        } catch (Throwable $e) {
            $limiter->giveBack($payload['mobile']);

            throw $e;
        }

        return $this->sendingClient($path, $payload)->post($path, $payload);
    }

    /**
     * @throws ValidationException
     */
    private function ensureSingleMobile(string $mobile): void
    {
        if (! Fast2smsPhone::isValid($mobile)) {
            throw ValidationException::invalidMobile();
        }
    }
}
