<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

use function is_scalar;

use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Facades\Fast2sms;

/**
 * Checks a Smart OTP code with Fast2SMS.
 *
 * A code can be used once, so validate it after every other field has passed.
 */
class Fast2smsOtp implements DataAwareRule, ValidationRule
{
    /**
     * Laravel skips other rules when a field is missing, which would let a
     * visitor in without any code.
     */
    public bool $implicit = true;

    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * @param string $mobileField The field holding the phone number the code was sent to.
     */
    public function __construct(private readonly string $mobileField = 'phone') {}

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Run the validation rule.
     *
     * @param Closure(string, ?string=):PotentiallyTranslatedString $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $mobile = data_get($this->data, $this->mobileField);

        if (! is_scalar($value) || ! is_scalar($mobile) || preg_match('/^[A-Za-z0-9]{1,10}$/D', (string) $value) !== 1 || ! Fast2smsPhone::isValid((string) $mobile)) {
            $fail('The :attribute is invalid or has expired.');

            return;
        }

        try {
            if (! Fast2sms::verifyOtp((string) $mobile, (string) $value)->isSuccess()) {
                $fail('The :attribute is invalid or has expired.');
            }
        } catch (Fast2smsException $e) {
            report($e);
            $fail('The :attribute could not be checked. Please try again.');
        }
    }
}
