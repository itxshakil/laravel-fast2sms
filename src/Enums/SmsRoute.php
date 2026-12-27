<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Enums;

enum SmsRoute: string
{
    case DLT = 'dlt';

    /**
     * @deprecated Fast2SMS has discontinued this API. Use sendOtp() or an approved DLT template. Will be removed in v3.0.0.
     */
    case OTP = 'otp';

    case QUICK = 'q';

    case DLT_MANUAL = 'dlt_manual';
}
