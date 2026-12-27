<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Tests\Feature;

use Illuminate\Http\Request as HttpRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Shakil\Fast2sms\Contracts\SmartOtpInterface;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Exceptions\AuthenticationException;
use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Exceptions\InsufficientBalanceException;
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;
use Shakil\Fast2sms\Exceptions\ValidationException;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Fast2sms as Fast2smsService;
use Shakil\Fast2sms\Responses\SmsResponse;
use Shakil\Fast2sms\Rules\Fast2smsOtp;
use Shakil\Fast2sms\Tests\TestCase;

/**
 * Checked against https://docs.fast2sms.com/reference/send-otp, verify-otp and resend-otp.
 */
final class SmartOtpTest extends TestCase
{
    private const array SENT = ['return' => true, 'status_code' => 200, 'request_id' => 'O1', 'message' => 'OTP sent successfully'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['fast2sms.otp.id' => 'otp_template']);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function rejectedCodes(): iterable
    {
        yield 'wrong or expired' => [400, 'Invalid OTP'];
        yield 'already used' => [404, 'OTP not found or already verified'];
    }

    #[Test]
    public function it_sends_an_otp_that_fast2sms_generates(): void
    {
        Http::fake(['*' => Http::response(self::SENT)]);

        $response = $this->sms()->sendOtp('9876543210');

        $this->assertInstanceOf(SmsResponse::class, $response);
        $this->assertTrue($response->isSuccess());
        $this->assertSame('O1', $response->getRequestId());
        $request = Http::recorded()[0][0];
        $this->assertSame('https://www.fast2sms.com/dev/otp/send', $request->url());
        $this->assertSame(['mobile' => '9876543210', 'otp_id' => 'otp_template', 'otp_expiry' => 15, 'otp_length' => 6], $request->data());
        $this->assertNotSame('', $request->header('X-F2S-Duplicate-Key')[0]);
    }

    #[Test]
    public function every_option_can_be_set_per_send(): void
    {
        Http::fake(['*' => Http::response(self::SENT)]);

        $this->sms()->sendOtp('9876543210', otpId: 'other', otp: '4821', expiry: 5, variables: ['Rahul', '{otp}']);

        $this->assertSame([
            'mobile' => '9876543210',
            'otp_id' => 'other',
            'otp_expiry' => 5,
            'otp' => '4821',
            'variables_values' => 'Rahul|{otp}',
        ], Http::recorded()[0][0]->data());
    }

    #[Test]
    public function it_verifies_and_resends(): void
    {
        Http::fake(['*' => Http::response(self::SENT)]);

        $this->assertTrue($this->sms()->verifyOtp('9876543210', '123456')->isSuccess());
        $this->assertTrue($this->sms()->resendOtp('9876543210')->isSuccess());

        $this->assertSame('https://www.fast2sms.com/dev/otp/verify', Http::recorded()[0][0]->url());
        $this->assertSame(['mobile' => '9876543210', 'otp' => '123456'], Http::recorded()[0][0]->data());
        $this->assertSame('https://www.fast2sms.com/dev/otp/resend', Http::recorded()[1][0]->url());
        $this->assertSame(['mobile' => '9876543210'], Http::recorded()[1][0]->data());
    }

    #[Test]
    #[DataProvider('rejectedCodes')]
    public function a_wrong_code_is_a_result_not_an_exception(int $status, string $message): void
    {
        Http::fake(['*' => Http::response(['return' => false, 'status_code' => $status, 'message' => $message], $status)]);

        $response = $this->sms()->verifyOtp('9876543210', '000000');

        $this->assertFalse($response->isSuccess());
        $this->assertSame($message, $response->getMessage());
    }

    #[Test]
    public function an_account_problem_is_not_mistaken_for_a_wrong_code(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['return' => false, 'status_code' => 412, 'message' => 'Invalid Authentication'], 401)
            ->push(['return' => false, 'status_code' => 415, 'message' => 'Account Disabled'], 400)]);

        try {
            $this->sms()->verifyOtp('9876543210', '123456');
            $this->fail('A bad key should throw.');
        } catch (AuthenticationException) {
        }

        $this->expectExceptionMessage('Account Disabled');
        $this->sms()->verifyOtp('9876543210', '123456');
    }

    #[Test]
    public function verification_is_never_repeated_automatically(): void
    {
        Http::fake(['*' => Http::response('Bad gateway', 502)]);

        try {
            $this->sms()->verifyOtp('9876543210', '123456');
        } catch (\Shakil\Fast2sms\Exceptions\ServerException) {
        }

        Http::assertSentCount(1);
    }

    #[Test]
    public function only_a_single_valid_number_is_accepted(): void
    {
        Http::fake();

        foreach (['9876543210,9876543211', '123', '919876543210'] as $mobile) {
            foreach (['sendOtp' => [$mobile], 'resendOtp' => [$mobile], 'verifyOtp' => [$mobile, '1234']] as $method => $arguments) {
                try {
                    $this->sms()->{$method}(...$arguments);
                    $this->fail("{$method}({$mobile}) should be rejected.");
                } catch (ValidationException) {
                }
            }
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function a_missing_template_id_names_the_setting(): void
    {
        config(['fast2sms.otp.id' => null]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('FAST2SMS_OTP_ID');

        $this->sms()->sendOtp('9876543210');
    }

    #[Test]
    public function one_number_cannot_be_flooded(): void
    {
        config(['fast2sms.otp.limits.per_mobile' => 2]);
        Http::fake(['*' => Http::response(self::SENT)]);

        $this->sms()->sendOtp('9876543210');
        $this->sms()->resendOtp('9876543210');

        try {
            $this->sms()->sendOtp('9876543210');
            $this->fail('The third OTP should be blocked.');
        } catch (ThrottleExceededException $e) {
            $this->assertGreaterThan(0, $e->retryAfter);
        }

        $this->sms()->sendOtp('9123456789');
        Http::assertSentCount(3);

        $this->travel(601)->seconds();
        $this->sms()->sendOtp('9876543210');
        Http::assertSentCount(4);
    }

    #[Test]
    public function one_visitor_cannot_text_many_numbers(): void
    {
        config(['fast2sms.otp.limits.per_ip' => 2]);
        Http::fake(['*' => Http::response(self::SENT)]);
        $this->visitFrom('203.0.113.5');

        $this->sms()->sendOtp('9876543210');
        $this->sms()->sendOtp('9876543211');

        try {
            $this->sms()->sendOtp('9876543212');
            $this->fail('The third number should be blocked.');
        } catch (ThrottleExceededException) {
        }

        $this->visitFrom('203.0.113.6');
        $this->sms()->sendOtp('9876543212');
        Http::assertSentCount(3);
    }

    #[Test]
    public function a_blocked_visitor_cannot_use_up_other_peoples_limits(): void
    {
        config(['fast2sms.otp.limits.per_ip' => 1, 'fast2sms.otp.limits.per_mobile' => 1]);
        Http::fake(['*' => Http::response(self::SENT)]);
        $this->visitFrom('203.0.113.5');
        $this->sms()->sendOtp('9876543210');

        try {
            $this->sms()->sendOtp('9123456789');
            $this->fail('The visitor should be blocked.');
        } catch (ThrottleExceededException) {
        }

        $this->visitFrom('203.0.113.6');
        $this->assertTrue($this->sms()->sendOtp('9123456789')->isSuccess());
    }

    #[Test]
    public function the_limits_can_be_turned_off(): void
    {
        config(['fast2sms.otp.limits.per_mobile' => 0, 'fast2sms.otp.limits.per_ip' => 0]);
        Http::fake(['*' => Http::response(self::SENT)]);

        for ($i = 0; $i < 40; $i++) {
            $this->sms()->sendOtp('9876543210');
        }

        Http::assertSentCount(40);
    }

    #[Test]
    public function the_rule_checks_the_code_against_the_phone_field(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['return' => true, 'status_code' => 200, 'message' => 'OTP verified successfully'])
            ->push(['return' => false, 'status_code' => 400, 'message' => 'Invalid OTP'], 400)]);
        $validate = static fn () => Validator::make(['phone' => '9876543210', 'code' => '123456'], ['code' => [new Fast2smsOtp('phone')]]);

        $this->assertTrue($validate()->passes());
        $this->assertSame(['The code is invalid or has expired.'], $validate()->errors()->get('code'));
        $this->assertSame('9876543210', Http::recorded()[0][0]['mobile']);
    }

    #[Test]
    public function the_rule_does_not_call_fast2sms_for_input_that_cannot_match(): void
    {
        Http::fake();

        foreach ([['phone' => null, 'code' => '1234'], ['phone' => '9876543210', 'code' => ['x']], ['phone' => '9876543210', 'code' => 'ab cd'], ['phone' => '1,2', 'code' => '1234']] as $data) {
            $this->assertTrue(Validator::make($data, ['code' => [new Fast2smsOtp('phone')]])->fails());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_rule_rejects_a_missing_code_even_without_required(): void
    {
        Http::fake();

        foreach ([[], ['code' => ''], ['code' => null]] as $input) {
            $this->assertTrue(Validator::make(['phone' => '9876543210', ...$input], ['code' => [new Fast2smsOtp('phone')]])->fails());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function an_otp_stopped_by_another_guard_does_not_use_up_the_limit(): void
    {
        config(['fast2sms.otp.limits.per_mobile' => 1, 'fast2sms.balance_gate.enabled' => true]);
        Http::fake(['*/wallet' => Http::sequence()->push(['return' => true, 'wallet' => '1'])->push(['return' => true, 'wallet' => '500']), '*' => Http::response(self::SENT)]);

        try {
            $this->sms()->sendOtp('9876543210');
            $this->fail('The balance gate should stop this.');
        } catch (InsufficientBalanceException) {
        }

        $this->assertTrue($this->sms()->sendOtp('9876543210')->isSuccess());
    }

    #[Test]
    public function the_rule_asks_to_try_again_when_fast2sms_is_down(): void
    {
        Http::fake(static fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        Log::shouldReceive('error')->once();

        $errors = Validator::make(['phone' => '9876543210', 'code' => '123456'], ['code' => [new Fast2smsOtp('phone')]])->errors();

        $this->assertSame(['The code could not be checked. Please try again.'], $errors->get('code'));
    }

    #[Test]
    public function the_fake_records_otps_and_can_reject_codes(): void
    {
        $fake = Fast2sms::fake();

        $this->sms()->sendOtp('9876543210');
        $this->assertTrue($this->sms()->verifyOtp('9876543210', '999999')->isSuccess());

        $fake->acceptOtp('123456');
        $this->assertFalse($this->sms()->verifyOtp('9876543210', '999999')->isSuccess());
        $this->assertTrue($this->sms()->verifyOtp('9876543210', '123456')->isSuccess());

        Fast2sms::assertOtpSentTo('9876543210');
        Fast2sms::assertSmsNotSent();

        $this->expectException(AssertionFailedError::class);
        Fast2sms::assertOtpSentTo('9123456789');
    }

    #[Test]
    public function the_contract_is_injectable(): void
    {
        $this->assertSame($this->sms(), $this->app->make(SmartOtpInterface::class));
    }

    #[Test]
    public function the_retired_route_warns_but_still_sends_the_same_request(): void
    {
        Http::fake(['*' => Http::response(self::SENT)]);
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $this->sms()->otp('9876543210', '123456');
            $this->sms()->to('9876543210')->route(SmsRoute::OTP)->message('123456')->send();
        } finally {
            restore_error_handler();
        }

        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('sendOtp()', $warnings[0]);
        $this->assertSame(['route' => 'otp', 'numbers' => '9876543210', 'flash' => 0, 'variables_values' => '123456'], Http::recorded()[0][0]->data());
    }

    private function sms(): Fast2smsService
    {
        return $this->app->make('fast2sms');
    }

    private function visitFrom(string $ip): void
    {
        $request = HttpRequest::create('/otp', 'POST', server: ['REMOTE_ADDR' => $ip]);
        $request->setRouteResolver(static fn (): Route => new Route('POST', '/otp', static fn (): null => null));
        $this->app->instance('request', $request);
    }
}
