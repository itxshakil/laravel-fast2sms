<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Support;

use function checkdate;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Shakil\Fast2sms\Exceptions\ValidationException;

/**
 * Converts a schedule time to a format Fast2SMS documents: DD-MM-YYYY-HH-MM
 * or a Unix timestamp.
 */
final class ScheduleTime
{
    /**
     * @throws ValidationException
     */
    public static function format(string|DateTimeInterface $time): string
    {
        // A timestamp keeps the exact moment whatever timezone the date is in.
        if ($time instanceof DateTimeInterface) {
            return (string) $time->getTimestamp();
        }

        if (preg_match('/^\d{9,11}$/D', $time) === 1) {
            return $time;
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})-(\d{2}-\d{2})$/D', $time, $m) === 1 && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return $time;
        }

        // The order this package asked for before v2.4.0.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})-(\d{2}-\d{2})$/D', $time, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "{$m[3]}-{$m[2]}-{$m[1]}-{$m[4]}";
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ]\d{2}:\d{2}/', $time, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $date = date_create_immutable($time, new DateTimeZone((string) config('app.timezone', 'UTC')));

            if ($date instanceof DateTimeImmutable) {
                return (string) $date->getTimestamp();
            }
        }

        throw new ValidationException('Invalid schedule time. Use DD-MM-YYYY-HH-MM, a Unix timestamp, an ISO 8601 date or a DateTime object.');
    }
}
