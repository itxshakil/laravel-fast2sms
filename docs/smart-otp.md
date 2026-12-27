# Smart OTP

With Smart OTP, Fast2SMS creates, sends and checks the code.
You do not generate, store or expire codes yourself.

It replaces the old OTP SMS API behind `Fast2sms::otp()`, which Fast2SMS has [discontinued](https://www.fast2sms.com/help/otp-sms-kyc/).

---

## Setup

1. In the Fast2SMS panel, open **Smart OTP > OTP Template List** and create a template from an approved DLT or WhatsApp template.
2. Add its OTP ID to `.env`:

```env
FAST2SMS_OTP_ID=your_otp_id
```

---

## Send, Verify, Resend

```php
use Shakil\Fast2sms\Facades\Fast2sms;

Fast2sms::sendOtp('9876543210');

$result = Fast2sms::verifyOtp('9876543210', '123456');

if ($result->isSuccess()) {
    // The number is confirmed.
} else {
    echo $result->getMessage(); // "Invalid OTP"
}

Fast2sms::resendOtp('9876543210');
```

- Each method takes exactly one 10-digit number and throws `ValidationException` for anything else.
- A wrong, expired or already used code gives an unsuccessful response.
- Problems with your account, the network or Fast2SMS itself still throw. See [Error Handling](error-handling.md).
- Fast2SMS allows a resend within 10 minutes, up to 5 times.

### Options

```php
Fast2sms::sendOtp(
    mobile: '9876543210',
    otpId: 'another_template',
    otp: '482913',                  // your own code; generated when omitted
    expiry: 5,                      // minutes
    variables: ['Rahul', '{otp}'],  // {otp} stands for the code
);
```

Use `length` to set how many digits a generated code has.

---

## A Login Form

A code works once, so check it only after the other fields have passed:

```php
use Illuminate\Http\Request;
use Shakil\Fast2sms\Facades\Fast2sms;
use Shakil\Fast2sms\Rules\Fast2smsOtp;
use Shakil\Fast2sms\Rules\Fast2smsPhone;

class OtpLoginController
{
    public function send(Request $request)
    {
        $request->validate(['phone' => ['required', Fast2smsPhone::single()]]);

        Fast2sms::sendOtp($request->input('phone'));

        return back()->with('status', 'Code sent.');
    }

    public function verify(Request $request)
    {
        $request->validate(['phone' => ['required', Fast2smsPhone::single()]]);
        $request->validate(['code' => ['required', new Fast2smsOtp('phone')]]);

        // The visitor owns this number: log them in.
    }
}
```

A missing or empty code fails too, even without `required`.
`Fast2smsOtp` takes the name of the field that holds the phone number.
If Fast2SMS cannot be reached, the error is reported and the visitor is asked to try again.

---

## Limits

A public form that sends texts can be abused to flood a number or empty your wallet.
`sendOtp()` and `resendOtp()` therefore share two limits, which are on by default:

| Key | Env | Default | Description |
|-----|-----|---------|-------------|
| `otp.limits.per_mobile` | `FAST2SMS_OTP_LIMIT_PER_MOBILE` | `5` | OTPs per phone number |
| `otp.limits.per_ip` | `FAST2SMS_OTP_LIMIT_PER_IP` | `30` | OTPs per visitor IP, for web requests |
| `otp.limits.minutes` | `FAST2SMS_OTP_LIMIT_MINUTES` | `10` | The period both limits cover |

Set a limit to `0` to turn it off.
Above a limit, `ThrottleExceededException` is thrown before anything is sent, and its `retryAfter` property holds the seconds to wait:

```php
use Shakil\Fast2sms\Exceptions\ThrottleExceededException;

try {
    Fast2sms::sendOtp('9876543210');
} catch (ThrottleExceededException $e) {
    return back()->withErrors(['phone' => "Try again in {$e->retryAfter} seconds."]);
}
```

Many mobile users can share one IP address, so keep `per_ip` well above `per_mobile`.
Behind a load balancer or CDN, configure Laravel's trusted proxies, or every visitor will appear to have the same IP.

The [throttle and balance gate](cost-saving-features.md) also apply when they are on.
OTPs are always sent right away, even when queuing is on.
No events are fired and nothing is written to `fast2sms_logs`, so codes and phone numbers stay out of that table.

---

## Local Development

With `FAST2SMS_DRIVER=log` no OTP is sent and every code is rejected.
The request, including the phone number and code, is written to your Laravel log.
Set a fixed code to log in with:

```env
FAST2SMS_OTP_TEST_CODE=424242
```

Only the `log` driver accepts it, so never use that driver on a server others can reach.

---

## Testing

```php
use Shakil\Fast2sms\Facades\Fast2sms;

$fake = Fast2sms::fake();

Fast2sms::sendOtp('9876543210');
Fast2sms::assertOtpSentTo('9876543210');

// Every code is accepted until you name the valid one.
$fake->acceptOtp('123456');
Fast2sms::verifyOtp('9876543210', '999999')->isSuccess(); // false
```

---

## See Also

- [SMS Guide](sms-guide.md)
- [Configuration](configuration.md)
- [Testing](testing.md)
