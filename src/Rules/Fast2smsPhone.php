<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

use function is_scalar;

class Fast2smsPhone implements ValidationRule
{
    private const string MESSAGE = 'The :attribute must be a valid 10-digit Indian mobile number.';

    /**
     * By default a comma-separated list passes, and every number in it is texted
     * and billed. Use single() for any field a visitor can fill in.
     */
    public function __construct(private readonly bool $single = false) {}

    /**
     * Accept exactly one number.
     */
    public static function single(): self
    {
        return new self(single: true);
    }

    /**
     * Whether the value is exactly one 10-digit Indian mobile number.
     */
    public static function isValid(string $number): bool
    {
        return preg_match('/^[6-9]\d{9}$/D', $number) === 1;
    }

    /**
     * Run the validation rule.
     *
     * @param Closure(string, ?string=):PotentiallyTranslatedString $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_scalar($value)) {
            $fail(self::MESSAGE);

            return;
        }

        $numbers = $this->single ? [(string) $value] : array_map(trim(...), explode(',', (string) $value));

        foreach ($numbers as $number) {
            if (! self::isValid($number)) {
                $fail(self::MESSAGE);

                return;
            }
        }
    }
}
