<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Rules\Fast2smsPhone;
use Shakil\Fast2sms\Tests\TestCase;

final class ScheduleAndRecipientsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'r', 'message' => ['ok']])]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function scheduleTimes(): iterable
    {
        yield 'documented format' => ['31-12-2030-10-30', '31-12-2030-10-30'];
        yield 'format this package used to ask for' => ['2030-12-31-10-30', '31-12-2030-10-30'];
        yield 'timestamp' => ['1924943400', '1924943400'];
        yield 'ISO 8601 with offset' => ['2030-12-31T10:30:00+05:30', '1924923600'];
        yield 'ISO 8601 in the app timezone' => ['2030-12-31 10:30', '1924943400'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidScheduleTimes(): iterable
    {
        yield 'words' => ['tomorrow'];
        yield 'empty' => [''];
        yield 'impossible date' => ['31-02-2030-10-30'];
        yield 'impossible legacy date' => ['2030-02-31-10-30'];
        yield 'impossible ISO date' => ['2030-02-31T10:30'];
    }

    #[Test]
    #[DataProvider('scheduleTimes')]
    public function a_schedule_time_is_sent_in_a_documented_format(string $time, string $expected): void
    {
        config(['app.timezone' => 'UTC']);

        Fast2sms::to('9876543210')->message('Hi')->schedule($time)->send();

        $this->assertSame($expected, $this->payload()['schedule_time']);
    }

    #[Test]
    public function a_date_object_keeps_its_exact_moment(): void
    {
        $time = new DateTimeImmutable('2030-12-31 10:30', new DateTimeZone('America/New_York'));

        Fast2sms::to('9876543210')->message('Hi')->schedule($time)->send();

        $this->assertSame((string) $time->getTimestamp(), $this->payload()['schedule_time']);
    }

    #[Test]
    #[DataProvider('invalidScheduleTimes')]
    public function an_unusable_schedule_time_is_rejected(string $time): void
    {
        $this->expectException(Fast2smsException::class);
        $this->expectExceptionMessage('Invalid schedule time');

        Fast2sms::to('9876543210')->message('Hi')->schedule($time);
    }

    #[Test]
    public function a_comma_separated_string_is_treated_as_a_list(): void
    {
        config(['fast2sms.recipients.batch_size' => 1]);

        Fast2sms::quick('9876543210, 9876543210,9123456789,', 'Hi');

        $this->assertSame(['9876543210', '9123456789'], Http::recorded()->map(static fn (array $pair): string => $pair[0]['numbers'])->all());
    }

    #[Test]
    public function one_bad_number_in_a_string_does_not_drop_the_good_ones(): void
    {
        config(['fast2sms.validation.strip_invalid_recipients' => true]);

        Fast2sms::quick('9876543210,123', 'Hi');

        $this->assertSame('9876543210', $this->payload()['numbers']);
    }

    #[Test]
    public function blank_recipients_are_rejected_before_sending(): void
    {
        $this->expectException(Fast2smsException::class);
        $this->expectExceptionMessage('Recipient number(s) are required');

        Fast2sms::quick(' , ', 'Hi');
    }

    #[Test]
    public function single_mode_accepts_exactly_one_number(): void
    {
        $passes = static fn (mixed $value, Fast2smsPhone $rule): bool => Validator::make(['phone' => $value], ['phone' => [$rule]])->passes();

        $this->assertTrue($passes('9876543210', Fast2smsPhone::single()));
        $this->assertTrue($passes(9876543210, Fast2smsPhone::single()));

        foreach (['9876543210,9876543211', '9876543210,', "9876543210\n", ' 9876543210', '1234567890', ['9876543210']] as $value) {
            $this->assertFalse($passes($value, Fast2smsPhone::single()), json_encode($value) . ' should fail.');
        }

        $this->assertTrue($passes('9876543210,9876543211', new Fast2smsPhone()), 'Lists stay valid by default.');
    }

    #[Test]
    public function an_array_fails_validation_instead_of_crashing(): void
    {
        $this->assertTrue(Validator::make(['phone' => ['x']], ['phone' => [new Fast2smsPhone()]])->fails());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return Http::recorded()->first()[0]->data();
    }
}
