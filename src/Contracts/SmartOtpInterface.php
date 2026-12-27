<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

/**
 * Sends and checks one-time passwords with Fast2SMS Smart OTP.
 *
 * @see https://docs.fast2sms.com/reference/send-otp
 */
interface SmartOtpInterface
{
    /**
     * Send an OTP to one number.
     *
     * @param string                         $mobile    A 10-digit Indian mobile number.
     * @param string|null                    $otpId     The Smart OTP template. Defaults to fast2sms.otp.id.
     * @param string|null                    $otp       Your own code. Fast2SMS generates one when omitted.
     * @param int|null                       $expiry    Minutes until the code expires.
     * @param int|null                       $length    Digits in a generated code.
     * @param array<int, string>|string|null $variables Template values. "{otp}" stands for the code.
     */
    public function sendOtp(string $mobile, ?string $otpId = null, ?string $otp = null, ?int $expiry = null, ?int $length = null, array|string|null $variables = null): ResponseInterface;

    /**
     * Check a code. A wrong or expired one gives an unsuccessful response, not an exception.
     */
    public function verifyOtp(string $mobile, string $otp): ResponseInterface;

    /**
     * Send the last code again.
     */
    public function resendOtp(string $mobile): ResponseInterface;
}
