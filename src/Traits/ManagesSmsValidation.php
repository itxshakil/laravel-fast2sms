<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Illuminate\Support\Facades\Log;

use function is_string;

use Shakil\Fast2sms\Contracts\PayloadBuilderInterface;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\PayloadBuilders\DltManualPayloadBuilder;
use Shakil\Fast2sms\PayloadBuilders\DltPayloadBuilder;
use Shakil\Fast2sms\PayloadBuilders\OtpPayloadBuilder;
use Shakil\Fast2sms\PayloadBuilders\QuickPayloadBuilder;
use Shakil\Fast2sms\Rules\Fast2smsPhone;

trait ManagesSmsValidation
{
    /**
     * Validate parameters required for the selected route.
     *
     * @throws ValidationException
     */
    protected function validateForRoute(): void
    {
        $this->ensureApiKeyConfigured();
        $this->assertNotEmpty($this->numbers, 'Recipient number(s) are required. Use ->to().');

        match ($this->route) {
            SmsRoute::QUICK => $this->assertNotEmpty($this->message, 'Message content is required for Quick SMS.'),
            SmsRoute::DLT => $this->validateDltParameters(),
            SmsRoute::DLT_MANUAL => $this->validateDltManualParameters(),
            SmsRoute::OTP => $this->validateRetiredOtpRoute(),
        };
    }

    /**
     * Build the API payload based on the selected route.
     *
     * @return array<string, mixed>
     */
    protected function buildPayloadForRoute(): array
    {
        $base = [
            'route' => $this->route->value,
            'numbers' => implode(',', $this->numbers),
            'flash' => $this->flash ? 1 : 0,
        ];

        return array_merge(
            $base,
            $this->resolveBuilder()->build($this),
            $this->scheduleTime ? ['schedule_time' => $this->scheduleTime] : [],
            $this->trackingPayload(),
        );
    }

    /**
     * Give every number its own entry, so de-duplication, batching and
     * validation also work on "9876543210,9123456789".
     *
     * @param  array<int|string, string|int> $numbers
     * @return array<int, string|int>
     */
    protected function splitRecipients(array $numbers): array
    {
        $split = [];

        foreach ($numbers as $number) {
            if (! is_string($number)) {
                $split[] = $number;

                continue;
            }

            foreach (explode(',', $number) as $part) {
                $part = mb_trim($part);

                if ($part !== '') {
                    $split[] = $part;
                }
            }
        }

        return $split;
    }

    /**
     * Remove duplicate numbers from the recipient list.
     *
     * @param  array<int, string|int> $numbers
     * @return array<int, string|int>
     */
    protected function deduplicateRecipients(array $numbers): array
    {
        return array_values(array_unique($numbers));
    }

    /**
     * Split a recipient list into chunks of the configured batch size.
     *
     * @param  array<int, string|int>             $numbers
     * @return array<int, array<int, string|int>>
     */
    protected function chunkRecipients(array $numbers): array
    {
        $size = (int) config('fast2sms.recipients.batch_size', 0);

        if ($size <= 0) {
            return [$numbers];
        }

        return array_chunk($numbers, $size);
    }

    /**
     * Strip invalid Indian mobile numbers from the list, logging a warning for each removed number.
     * Throws ValidationException if all numbers are invalid.
     *
     * @param  array<int, string|int> $numbers
     * @return array<int, string|int>
     *
     * @throws ValidationException
     */
    protected function filterValidRecipients(array $numbers): array
    {
        $valid = [];

        foreach ($numbers as $number) {
            if (! Fast2smsPhone::isValid((string) $number)) {
                Log::warning('[Fast2SMS] Stripped invalid recipient number.', ['number' => $number]);
            } else {
                $valid[] = $number;
            }
        }

        if ($valid === []) {
            throw ValidationException::allRecipientsInvalid();
        }

        return $valid;
    }

    private function resolveBuilder(): PayloadBuilderInterface
    {
        return match ($this->route) {
            SmsRoute::QUICK => new QuickPayloadBuilder(),
            SmsRoute::DLT => new DltPayloadBuilder(),
            SmsRoute::DLT_MANUAL => new DltManualPayloadBuilder(),
            SmsRoute::OTP => new OtpPayloadBuilder(),
        };
    }

    /**
     * @throws ValidationException
     */
    private function validateRetiredOtpRoute(): void
    {
        trigger_error(
            '[Fast2SMS] Fast2SMS has discontinued the API behind otp() and the "otp" route; use sendOtp() or an approved DLT template instead. Will be removed in v3.0.0.',
            E_USER_DEPRECATED,
        );

        $this->assertNotEmpty($this->message, 'OTP value is required for OTP SMS.');
    }

    /**
     * Assert that a value is not empty.
     *
     * @throws ValidationException
     */
    private function assertNotEmpty(mixed $value, string $message): void
    {
        // Not empty(): "0" is a value, such as a balance or a count in a template.
        if (in_array($value, [null, '', []], true)) {
            throw new ValidationException($message);
        }
    }

    /**
     * Validate parameters for a DLT route message.
     *
     * @throws ValidationException
     */
    private function validateDltParameters(): void
    {
        $this->assertNotEmpty($this->templateId, 'Template ID is required for DLT.');
        $this->assertNotEmpty($this->variablesValues, 'Variables values are required for DLT.');
        $this->assertNotEmpty($this->senderId, 'Sender ID is required for DLT.');
    }

    /**
     * Validate parameters for a DLT Manual message.
     *
     * The template and entity IDs are optional: Fast2SMS fills them in when the
     * template is in DLT Manager, and this package cannot know whether it is.
     *
     * @throws ValidationException
     */
    private function validateDltManualParameters(): void
    {
        $this->assertNotEmpty($this->message, 'The full approved message text is required for DLT Manual. Use ->message().');

        if (str_contains((string) $this->message, '{#')) {
            throw new ValidationException('DLT Manual does not fill in variables. Replace each {#var#} in the message with its value.');
        }

        $this->assertNotEmpty($this->senderId, 'Sender ID is required for DLT.');
    }
}
