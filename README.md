<p align="center">
  <img src="https://raw.githubusercontent.com/itxshakil/laravel-fast2sms/main/art/logo.svg" width="400" alt="Laravel Fast2SMS">
</p>

<p align="center">
  <a href="https://packagist.org/packages/itxshakil/laravel-fast2sms">
    <img src="https://img.shields.io/packagist/v/itxshakil/laravel-fast2sms" alt="Latest Version">
  </a>
  <a href="https://packagist.org/packages/itxshakil/laravel-fast2sms">
    <img src="https://img.shields.io/packagist/dt/itxshakil/laravel-fast2sms" alt="Total Downloads">
  </a>
  <a href="https://github.com/itxshakil/laravel-fast2sms/actions">
    <img src="https://github.com/itxshakil/laravel-fast2sms/actions/workflows/ci.yml/badge.svg?branch=main" alt="Tests">
  </a>
  <a href="https://opensource.org/licenses/MIT">
    <img src="https://img.shields.io/badge/License-MIT-yellow.svg" alt="License">
  </a>
</p>

---

**Laravel Fast2SMS** is a first-class Laravel package for sending SMS and WhatsApp messages via the [Fast2SMS](https://www.fast2sms.com) API. It provides a fluent, type-safe API, Laravel Notifications support, queue integration, a powerful fake for testing, and a rich exception hierarchy — so you can build reliable messaging features with confidence.

The most complete Fast2SMS integration for Laravel:
- SMS + Smart OTP + DLT + WhatsApp
- Queue + Notifications
- Prevents wasting SMS money in production

---

## Table of Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [Configuration](#configuration)
- [Cost-Saving Features](#cost-saving-features)
- [Sending SMS](#sending-sms)
- [Smart OTP](#smart-otp)
- [Sending WhatsApp Messages](#sending-whatsapp-messages)
- [Laravel Notifications](#laravel-notifications)
- [Queuing](#queuing)
- [Events & Listeners](#events--listeners)
- [Delivery-Status Webhooks](#delivery-status-webhooks)
- [Testing](#testing)
- [Artisan Commands](#artisan-commands)
- [Phone Validation](#phone-validation)
- [Error Handling](#error-handling)
- [Upgrade Guide](#upgrade-guide)
- [Contributing](#contributing)
- [More Packages](#more-packages)
- [License](#license)

---

## Features

- 📱 **SMS** - Quick, DLT and DLT Manual routes, bulk sends and scheduling
- 🔐 **Smart OTP** - Send, verify and resend codes, with limits per number and per visitor and a validation rule
- 📊 **Delivery and cost** - Read reports on demand and tag messages with your own IDs
- 🩺 **`fast2sms:doctor`** - One command that checks your setup and says what to fix
- 💬 **WhatsApp** — Text, image, document, location, and interactive messages
- 🔔 **Laravel Notifications** — `SmsChannel` and `WhatsAppChannel` out of the box
- 📬 **Delivery-status webhooks** — Opt-in receiver that turns Fast2SMS delivery reports into `MessageDelivered` / `MessageFailed` events and reconciles your logs
- ⚡ **Queue support** — Dispatch sends as background jobs with per-send overrides
- 🧪 **Fake & assert** — `Fast2sms::fake()` with rich assertion helpers for SMS, WhatsApp and delivery webhooks
- 🚨 **Typed exceptions** — `AuthenticationException`, `RateLimitException`, `ApiException`, and more
- 💰 **Cost-saving features** — Recipient deduplication (on by default), dedup guard, throttle, balance gate, batch splitting, invalid-recipient stripping
- 🔍 **PHPStan level 6** — Fully typed, zero suppressions
- 🛠 **Artisan commands** — Balance monitor, WABA details, event discovery, IDE helper
- 🇮🇳 **Indian phone validation** — `Fast2smsPhone` rule class

---

## Requirements

| Requirement | Version |
|-------------|---------|
| PHP | ^8.3 |
| Laravel | ^12.0 \| ^13.0 |
| Fast2SMS account | [Sign up free](https://www.fast2sms.com) |

---

## Installation

Install via Composer:

```bash
composer require itxshakil/laravel-fast2sms
```

The package auto-discovers its service provider. Publish the config file:

```bash
php artisan vendor:publish --tag=fast2sms-config
```

Add your API key to `.env`:

```env
FAST2SMS_API_KEY=your_api_key_here
```

Check that everything is ready to send:

```bash
php artisan fast2sms:doctor
```

> **Full installation guide:** [docs/installation.md](docs/installation.md)

---

## Quick Start

```php
use Shakil\Fast2sms\Facades\Fast2sms;

// Send a quick SMS
$response = Fast2sms::quick(
    numbers: '9876543210',
    message: 'Your order has shipped',
);

if ($response->isSuccess()) {
    echo 'SMS sent! Request ID: ' . $response->requestId;
}
```

---

## Configuration

After publishing, edit `config/fast2sms.php`. All keys can be set via environment variables:

| Key | Env Variable | Default | Description |
|-----|-------------|---------|-------------|
| `api_key` | `FAST2SMS_API_KEY` | — | Your Fast2SMS API key (required) |
| `default_sender_id` | `FAST2SMS_DEFAULT_SENDER_ID` | `FSTSMS` | Default DLT sender ID |
| `default_route` | `FAST2SMS_DEFAULT_ROUTE` | `dlt` | Default SMS route |
| `base_url` | — | `https://www.fast2sms.com/dev` | Fast2SMS API base URL (do not change unless instructed) |
| `timeout` | — | `30` | HTTP request timeout in seconds |
| `driver` | `FAST2SMS_DRIVER` | `api` | `api` for real sends, `log` for local dev |
| `database_logging` | `FAST2SMS_DATABASE_LOGGING` | `false` | Log sends to database — see [docs/db-logging.md](./docs/db-logging.md) |
| `recipients.deduplicate` | `FAST2SMS_DEDUP_RECIPIENTS` | `true` | Remove duplicate numbers before every send |
| `recipients.batch_size` | `FAST2SMS_BATCH_SIZE` | `0` | Split large lists into chunks (`0` = disabled) |
| `validation.strip_invalid_recipients` | `FAST2SMS_STRIP_INVALID` | `false` | Strip invalid numbers before sending |
| `balance_gate.enabled` | `FAST2SMS_BALANCE_GATE` | `false` | Enable balance check before every send |
| `balance_gate.threshold` | `FAST2SMS_BALANCE_THRESHOLD` | `10.0` | Balance alert threshold (₹) |
| `balance_gate.abort` | `FAST2SMS_BALANCE_ABORT` | `true` | Throw `InsufficientBalanceException` when balance is low |
| `deduplication.enabled` | `FAST2SMS_DEDUP_ENABLED` | `false` | Enable idempotency / dedup guard |
| `deduplication.ttl` | `FAST2SMS_DEDUP_TTL` | `60` | Dedup window in seconds |
| `deduplication.store` | `FAST2SMS_DEDUP_STORE` | `null` | Cache store for dedup guard (`null` = default store) |
| `throttle.enabled` | `FAST2SMS_THROTTLE_ENABLED` | `false` | Enable send-rate throttle |
| `throttle.max_per_minute` | `FAST2SMS_THROTTLE_MAX` | `60` | Max sends per minute |
| `throttle.store` | `FAST2SMS_THROTTLE_STORE` | `null` | Cache store for send-rate throttle (`null` = default store) |
| `whatsapp.default_phone_number_id` | `FAST2SMS_WHATSAPP_PHONE_NUMBER_ID` | — | Default WhatsApp phone number ID |
| `whatsapp.default_waba_id` | `FAST2SMS_WHATSAPP_WABA_ID` | — | Default WhatsApp Business Account ID |
| `whatsapp.version` | `FAST2SMS_WHATSAPP_VERSION` | `v24.0` | WhatsApp API version |
| `whatsapp.language` | `FAST2SMS_WHATSAPP_LANGUAGE` | `en_US` | Language of templates sent with `components()` |
| `otp.id` | `FAST2SMS_OTP_ID` | `null` | Smart OTP template, see [docs/smart-otp.md](./docs/smart-otp.md) for the other `otp.*` keys |
| `balance_threshold` | `FAST2SMS_BALANCE_ALERT_THRESHOLD` | `1000` | Balance in ₹ at which `fast2sms:balance` warns |
| `events.enabled` | `FAST2SMS_EVENTS_ENABLED` | `true` | Enable/disable event dispatching |
| `queue.enabled` | `FAST2SMS_QUEUE_ENABLED` | `false` | Send via queue |
| `queue.connection` | `FAST2SMS_QUEUE_CONNECTION` | `null` | Queue connection name |
| `queue.name` | `FAST2SMS_QUEUE_NAME` | `default` | Queue name (`default` = the connection's own default queue) |
| `queue.tries` | `FAST2SMS_QUEUE_TRIES` | `3` | Max job attempts |
| `webhook.enabled` | `FAST2SMS_WEBHOOK_ENABLED` | `false` | Enable the delivery-status webhook receiver |
| `webhook.auto_route` | `FAST2SMS_WEBHOOK_AUTO_ROUTE` | `true` | Register the package route (`POST {path}/{secret}`) |
| `webhook.path` | `FAST2SMS_WEBHOOK_PATH` | `fast2sms/webhook` | URI prefix of the auto-registered route |
| `webhook.secret` | `FAST2SMS_WEBHOOK_SECRET` | `null` | Shared secret in the webhook URL (required; requests are rejected until set) |
| `webhook.allowed_ips` | `FAST2SMS_WEBHOOK_ALLOWED_IPS` | `[]` | Optional comma-separated source IP allow-list |
| `webhook.update_logs` | `FAST2SMS_WEBHOOK_UPDATE_LOGS` | `true` | Reconcile `fast2sms_logs` rows from delivery reports |

Use `FAST2SMS_DRIVER=log` in local/testing environments to log messages instead of making real API calls.

> **Full configuration reference:** [docs/configuration.md](docs/configuration.md)

---

## Cost-Saving Features

Most cost-saving features are **opt-in** and disabled by default — enable only what you need. Recipient deduplication is the exception: it is **enabled by default**.

### Recipient Deduplication

Automatically removes duplicate numbers from the recipient list before every send. This is **enabled by default** — set to `false` to disable:

```env
FAST2SMS_DEDUP_RECIPIENTS=true   # default: true
```

### Invalid Recipient Stripping

Validates each number against the `Fast2smsPhone` rule, logs a warning for each removed number, and throws `ValidationException` if all numbers are invalid:

```env
FAST2SMS_STRIP_INVALID=true
```

### Idempotency / Dedup Guard

Prevents the same message being sent twice within a configurable window (applies to both SMS and WhatsApp).
Messages that differ in any field, such as a DLT variable, are not duplicates:

```env
FAST2SMS_DEDUP_ENABLED=true
FAST2SMS_DEDUP_TTL=60   # seconds
```

Throws `DuplicateSendException` on a repeated identical call within the TTL.

### Send-Rate Throttle

Limits the number of sends per minute using a sliding-window cache counter (applies to both SMS and WhatsApp):

```env
FAST2SMS_THROTTLE_ENABLED=true
FAST2SMS_THROTTLE_MAX=60
```

Throws `ThrottleExceededException` when the limit is reached.

### Balance Gate

Checks your wallet balance before every send and fires `LowBalanceDetected`. When `abort` is `true`, throws `InsufficientBalanceException` to prevent the API call (applies to both SMS and WhatsApp):

```env
FAST2SMS_BALANCE_GATE=true
FAST2SMS_BALANCE_THRESHOLD=10.0
FAST2SMS_BALANCE_ABORT=true
```

### Batch Splitting

Splits large recipient lists into chunks and issues one API call per chunk:

```env
FAST2SMS_BATCH_SIZE=100   # 0 = disabled
```

If a batch fails, a queued job retries only the batches that did not go out.
Outside the queue, repeating the call does the same while the dedup guard is on.

### SMS Credit Estimation

Use `SmsMessage` helpers to estimate cost before sending:

```php
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;

$msg = new SmsMessage('Your OTP is 123456');

$msg->charCount();      // 22
$msg->isUnicode();      // false
$msg->creditCount();    // 1
$msg->exceedsOneSms();  // false
```

> **Full cost-saving features guide:** [docs/cost-saving-features.md](docs/cost-saving-features.md)

> **Full upgrade guide:** [UPGRADING.md](./UPGRADING.md#new-in-v200-cost-saving-features)

---

## Sending SMS

### Quick SMS

```php
use Shakil\Fast2sms\Facades\Fast2sms;

Fast2sms::quick(numbers: '9876543210', message: 'Hello from Fast2SMS!');
```

### DLT SMS

`templateId` is the **Message ID** shown in the Fast2SMS DLT Manager, not the 19-digit DLT template ID.
`variablesValues` holds one value for each `{#var#}` in the template, in order.

```php
Fast2sms::dlt(
    numbers: ['9876543210', '9123456789'],
    templateId: '111111',
    variablesValues: ['Rahul', '1234'],
    senderId: 'MYSHOP',
);
```

With the DLT Manual route you pass the full approved text instead:

```php
use Shakil\Fast2sms\Enums\SmsRoute;

Fast2sms::to('9876543210')
    ->route(SmsRoute::DLT_MANUAL)
    ->senderId('MYSHOP')
    ->message('Dear Rahul, your order 1234 has shipped.')
    ->send();
```

### Scheduled SMS

```php
Fast2sms::to('9876543210')
    ->route(SmsRoute::QUICK)
    ->message('Your sale starts now!')
    ->schedule(now()->addDay())
    ->send();
```

### Multiple Recipients

```php
Fast2sms::quick(
    numbers: ['9876543210', '9123456789', '9000000001'],
    message: 'Broadcast message',
);
```

### Track a Message

Attach up to three of your own IDs, then read the delivery status and cost without a webhook:

```php
$response = Fast2sms::to('9876543210')
    ->route(SmsRoute::QUICK)
    ->message('Your order has shipped')
    ->udf('order-1042')
    ->send();

$report = Fast2sms::deliveryReport($response->requestId);

foreach ($report->statuses() as $status) {
    echo "{$status->mobile}: {$status->status->value}";
}

echo 'Cost: ₹' . $report->totalDebited();
```

> **Full SMS guide:** [docs/sms-guide.md](docs/sms-guide.md)

---

## Smart OTP

Fast2SMS creates, sends and checks the code, so you do not store it.
Create an OTP template under **Smart OTP > OTP Template List** in the Fast2SMS panel and add its ID to `.env`:

```env
FAST2SMS_OTP_ID=your_otp_id
```

```php
Fast2sms::sendOtp('9876543210');

if (Fast2sms::verifyOtp('9876543210', '123456')->isSuccess()) {
    // The number is confirmed.
}

Fast2sms::resendOtp('9876543210');
```

A wrong or expired code gives an unsuccessful response, not an exception.
Each number can request 5 codes, and each visitor IP 30, in 10 minutes.
Above that, `ThrottleExceededException` is thrown before anything is sent.

In a form, check the code with the `Fast2smsOtp` rule.
A code works once, so validate the other fields first:

```php
use Shakil\Fast2sms\Rules\Fast2smsOtp;
use Shakil\Fast2sms\Rules\Fast2smsPhone;

$request->validate(['phone' => ['required', Fast2smsPhone::single()]]);
$request->validate(['code' => ['required', new Fast2smsOtp('phone')]]);
```

> **`Fast2sms::otp()` is deprecated.** Fast2SMS has [discontinued the API behind it](https://www.fast2sms.com/help/otp-sms-kyc/).
> Use `sendOtp()`, or `dlt()` with your own approved OTP template.

> **Full Smart OTP guide:** [docs/smart-otp.md](docs/smart-otp.md)

---

## Sending WhatsApp Messages

> **Phone number format for WhatsApp:** Always include the country code prefix (e.g. `919876543210` for India — `91` + 10-digit number). This differs from SMS, which accepts 10-digit numbers directly.

### Text

```php
Fast2sms::whatsapp()
    ->to('919876543210')
    ->sendText('Hello from Fast2SMS!');
```

### Image

```php
Fast2sms::whatsapp()
    ->to('919876543210')
    ->sendImage('https://example.com/image.jpg');
```

### Document

```php
Fast2sms::whatsapp()
    ->to('919876543210')
    ->sendDocument('https://example.com/invoice.pdf');
```

### Location

```php
Fast2sms::whatsapp()
    ->to('919876543210')
    ->sendLocation(latitude: 28.6139, longitude: 77.2090, name: 'New Delhi');
```

### Interactive

```php
Fast2sms::whatsapp()
    ->to('919876543210')
    ->sendInteractive([
        'type' => 'button',
        'body' => ['text' => 'Choose an option'],
        'action' => ['buttons' => [/* ... */]],
    ]);
```

> **Convenience alias:** `Fast2sms::viaWhatsApp($to)` is shorthand for `Fast2sms::whatsapp()->to($to)`. Both are public API; `whatsapp()->to(...)` is the canonical form.

> **Full WhatsApp guide:** [docs/whatsapp.md](docs/whatsapp.md)

---

## Laravel Notifications

### SMS Notification

```php
use Illuminate\Notifications\Notification;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;

class OrderShipped extends Notification
{
    public function via(object $notifiable): array
    {
        return ['fast2sms'];
    }

    public function toSms(object $notifiable): SmsMessage
    {
        return SmsMessage::create("Your order #{$this->order->id} has shipped!")
            ->withRoute(SmsRoute::QUICK);
    }
}
```

Add `routeNotificationForFast2sms()` to your **notifiable model** (e.g. `User`) to tell the channel which number to use:

```php
// app/Models/User.php
public function routeNotificationForFast2sms(): string
{
    return $this->phone_number;
}
```

### WhatsApp Notification

```php
use Illuminate\Notifications\Notification;
use Shakil\Fast2sms\Notifications\Messages\WhatsAppMessage;

class OrderShippedWhatsApp extends Notification
{
    public function via(object $notifiable): array
    {
        return ['whatsapp'];
    }

    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        return WhatsAppMessage::text("Your order #{$this->order->id} has shipped!");
    }
}
```

Add `routeNotificationForWhatsapp()` to your **notifiable model** (e.g. `User`) to tell the channel which number to use:

```php
// app/Models/User.php
public function routeNotificationForWhatsapp(): string
{
    return $this->phone_number;
}
```

> **Full notifications guide:** [docs/notifications.md](docs/notifications.md)

---

## Queuing

Enable queuing in `.env`:

```env
FAST2SMS_QUEUE_ENABLED=true
FAST2SMS_QUEUE_NAME=sms
FAST2SMS_QUEUE_TRIES=3
```

Then send as usual.
The package dispatches a background job, and the response tells you so:

```php
$response = Fast2sms::quick(numbers: '9876543210', message: 'Queued message');

$response->isQueued(); // true: there is no request ID yet, listen for SmsSent to get it
```

To queue one message without turning queuing on for all of them, use `quickQueue()`, `dltQueue()` or `->queue()`.
To send one message right away while queuing is on, use `->sendNow()`.

Override queue settings per-send:

```php
Fast2sms::onQueue('high-priority')
    ->onConnection('redis')
    ->quick(numbers: '9876543210', message: 'Urgent!');
```

> **Full queuing guide:** [docs/queuing.md](docs/queuing.md)

---

## Events & Listeners

The package dispatches the following events:

| Event | When |
|-------|------|
| `SmsSent` | After a successful SMS send |
| `SmsFailed` | When an SMS send fails |
| `WhatsAppSent` | After a successful WhatsApp send |
| `WhatsAppFailed` | When a WhatsApp send fails |
| `LowBalanceDetected` | When wallet balance drops below threshold |
| `MessageDelivered` | When a delivery-status webhook reports a delivered message |
| `MessageFailed` | When a delivery-status webhook reports a failed message |

### Listening to Events

```php
// In EventServiceProvider
protected $listen = [
    \Shakil\Fast2sms\Events\SmsSent::class => [
        \App\Listeners\LogSmsSent::class,
    ],
    \Shakil\Fast2sms\Events\LowBalanceDetected::class => [
        \App\Listeners\NotifyAdminOfLowBalance::class,
    ],
];
```

### Discover All Events

```bash
php artisan fast2sms:events
```

> **Full events guide:** [docs/events.md](docs/events.md)

---

## Delivery-Status Webhooks

"Accepted" is not "delivered". Fast2SMS can POST a delivery report (DLR) for every message, and the package ships an opt-in receiver that verifies the request, dispatches `MessageDelivered` / `MessageFailed`, and updates the matching `fast2sms_logs` row.

```env
FAST2SMS_WEBHOOK_ENABLED=true
FAST2SMS_WEBHOOK_SECRET=a-long-random-string
FAST2SMS_DATABASE_LOGGING=true
```

Then point the Fast2SMS dashboard (**Create Webhook**, Standard format) at:

```
https://your-app.com/fast2sms/webhook/a-long-random-string
```

```php
use Shakil\Fast2sms\Events\MessageFailed;

class AlertOnDeliveryFailure
{
    public function handle(MessageFailed $event): void
    {
        $status = $event->response; // DeliveryStatusResponse

        report("SMS {$status->requestId} to {$status->mobile} failed: {$status->getMessage()}");
    }
}
```

Fast2SMS does not sign webhooks, so the secret in the URL is the authenticity check. Treat it like a credential. Prefer your own route? Set `FAST2SMS_WEBHOOK_AUTO_ROUTE=false` and call `Fast2sms::webhook()->handle($request)` yourself.

> **Full webhooks guide:** [docs/webhooks.md](docs/webhooks.md)

---

## Testing

Use `Fast2sms::fake()` to prevent real HTTP calls in tests:

```php
use Shakil\Fast2sms\DataTransferObjects\SmsParameters;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Facades\Fast2sms;

Fast2sms::fake();

// Run code that sends SMS...
$this->post('/send-otp', ['phone' => '9876543210']);

// Assert
Fast2sms::assertSmsSent();
Fast2sms::assertSmsSentTo('9876543210');
Fast2sms::assertSmsSentWithMessage('Your OTP'); // part of the text is enough
Fast2sms::assertSmsSentCount(1);
Fast2sms::assertSmsSentWithRoute(SmsRoute::QUICK);
Fast2sms::assertOtpSentTo('9876543210'); // sendOtp() and resendOtp()

// Closure-based assertion
Fast2sms::assertSmsSent(function (SmsParameters $params): bool {
    return str_contains($params->message, 'OTP');
});

// Or, when nothing should go out
Fast2sms::assertNothingSent();
```

The fake accepts any OTP. To test a wrong one, name the code that is valid:

```php
Fast2sms::fake()->acceptOtp('123456');

Fast2sms::verifyOtp('9876543210', '999999')->isSuccess(); // false
```

### WhatsApp Assertions

```php
use Shakil\Fast2sms\Enums\WhatsAppType;

Fast2sms::assertWhatsAppSent();
Fast2sms::assertWhatsAppSentTo('919876543210');
Fast2sms::assertWhatsAppSentCount(1);
Fast2sms::assertWhatsAppSentWithType(WhatsAppType::TEXT);

// Closure-based assertion
use Shakil\Fast2sms\DataTransferObjects\WhatsAppParameters;

Fast2sms::assertWhatsAppSent(function (WhatsAppParameters $params): bool {
    return $params->to === '919876543210'
        && $params->type === WhatsAppType::TEXT;
});
```

### Combined Assertions

```php
// Assert nothing was sent (SMS or WhatsApp)
Fast2sms::assertNothingSent();

// Assert total sends across both channels (counts typed SMS + WhatsApp records)
Fast2sms::assertSentCount(3);

// Assert exact total sends via raw sentMessages log entries
Fast2sms::assertSentTimes(3);

// Generic low-level assertion with optional closure (closure receives raw array payload)
Fast2sms::assertSent(fn (array $message) => $message['numbers'] === '9876543210');

// Assert no message matching criteria was sent
Fast2sms::assertNotSent(fn (array $message) => $message['numbers'] === '9000000000');
```

### Webhook Assertions

When the fake is active, every delivery-status webhook that reaches the package route (or `Fast2sms::webhook()->handle()`) is recorded. Events and log reconciliation still run as normal.

```php
use Shakil\Fast2sms\Responses\DeliveryStatusResponse;

Fast2sms::fake();

// Simulate Fast2SMS calling your webhook
$this->postJson('/fast2sms/webhook/' . config('fast2sms.webhook.secret'), [
    'request_id' => 'req_123',
    'status' => 'delivered',
    'mobile' => '9876543210',
]);

Fast2sms::assertWebhookHandled();
Fast2sms::assertWebhookHandledCount(1);
Fast2sms::assertMessageDelivered('req_123');
Fast2sms::assertWebhookNotHandled(fn (DeliveryStatusResponse $r) => $r->mobile === '9000000000');

// Closure-based assertion
Fast2sms::assertWebhookHandled(fn (DeliveryStatusResponse $r) => $r->mobile === '9876543210');

// Inspect what was recorded
foreach (Fast2sms::handledWebhooks() as $webhook) {
    $webhook->response;   // DeliveryStatusResponse
    $webhook->receivedAt; // DateTimeImmutable
}
```

### Stopping the Fake

`Fast2sms::fake()` stores the fake in a static property. Call `Fast2sms::stopFaking()` in `tearDown` to restore real HTTP behaviour when managing the fake lifecycle manually in plain PHPUnit tests:

```php
protected function tearDown(): void
{
    Fast2sms::stopFaking();
    parent::tearDown();
}
```

> **Note:** When using Orchestra Testbench or Laravel's full boot cycle the container is re-booted between tests, so `stopFaking()` is usually not required.

> **Full testing guide:** [docs/testing.md](docs/testing.md)

---

## Artisan Commands

| Command | Description |
|---------|-------------|
| `fast2sms:doctor` | Check your setup and explain what to fix. Never sends a message |
| `fast2sms:balance` | Check wallet balance and alert if below threshold |
| `fast2sms:waba` | Show WhatsApp Business Account details |
| `fast2sms:events` | List all package events |
| `fast2sms:ide-helper` | Generate IDE helper stub for better autocomplete *(non-production only)* |

```bash
# Check the setup, or only the local settings
php artisan fast2sms:doctor
php artisan fast2sms:doctor --offline

# Check balance with custom threshold
php artisan fast2sms:balance --threshold=500

# Output as JSON (for scripting/CI)
php artisan fast2sms:balance --json

# Show WABA details
php artisan fast2sms:waba

# List all events
php artisan fast2sms:events

# Generate IDE helper
php artisan fast2sms:ide-helper
```

---

## Phone Validation

Use the `Fast2smsPhone` rule to validate Indian mobile numbers:

```php
use Shakil\Fast2sms\Rules\Fast2smsPhone;

$request->validate([
    'phone' => ['required', 'string', new Fast2smsPhone],
]);
```

The rule validates 10-digit Indian mobile numbers starting with 6–9.

> **Public forms:** by default this rule also accepts a comma-separated list, such as `9876543210,9876543211`.
> Every number in it is texted and billed, so one visitor could spend your wallet balance.
> Use `single()` for any field a visitor can fill in:

```php
$request->validate([
    'phone' => ['required', Fast2smsPhone::single()],
]);
```

---

## Error Handling

All exceptions extend `Fast2smsException`, so you can catch broadly or specifically:

```php
use Shakil\Fast2sms\Exceptions\ApiException;
use Shakil\Fast2sms\Exceptions\AuthenticationException;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Exceptions\NetworkException;
use Shakil\Fast2sms\Exceptions\RateLimitException;
use Shakil\Fast2sms\Exceptions\ValidationException;

try {
    Fast2sms::quick(numbers: '9876543210', message: 'Hello!');
} catch (AuthenticationException $e) {
    // Invalid API key — check FAST2SMS_API_KEY
} catch (RateLimitException $e) {
    // Too many requests — back off and retry
} catch (ValidationException $e) {
    // Invalid input — $e->getMessage() describes the problem
} catch (ApiException $e) {
    // API returned an error — check $e->getMessage()
} catch (NetworkException $e) {
    // Network timeout or connection failure
} catch (Fast2smsException $e) {
    // Catch-all for any other package exception
}
```

### Exception Reference

| Exception | When |
|-----------|------|
| `ConfigurationException` | Invalid config (missing API key, bad driver) |
| `ValidationException` | Invalid input (empty numbers, bad phone format) |
| `AuthenticationException` | Invalid or missing API key (HTTP 401) |
| `RateLimitException` | Too many requests (HTTP 429) |
| `ServerException` | Fast2SMS server error (HTTP 5xx) |
| `ApiException` | Other API error (4xx) |
| `NetworkException` | Network timeout or connection failure |
| `DuplicateSendException` | Identical send repeated within the deduplication TTL |
| `InsufficientBalanceException` | Wallet balance too low when Balance Gate `abort` is `true` |
| `ThrottleExceededException` | Send-rate limit reached for the configured window |

> **Full error handling guide:** [docs/error-handling.md](docs/error-handling.md)

> **Full API reference:** [docs/api-reference.md](docs/api-reference.md)

---

## Upgrade Guide

Upgrading from v1.x? See **[UPGRADING.md](UPGRADING.md)** for the full migration guide, including:

- New exception types to catch
- Readonly DTO changes
- Fake assertion API changes
- Deprecated method renames (`content()` → `withContent()`, `to()` → `withNumbers()`)
- Response type-hint updates

Also available as an extended guide: [docs/upgrade-v1-to-v2.md](docs/upgrade-v1-to-v2.md)

---

## Contributing

Contributions are welcome! Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a pull request.

```bash
# Run the full test suite
composer test

# Static analysis
composer analyse

# Auto-fix code style
composer lint:fix

# Full QA pipeline
composer qa
```

---

## More Packages

Other packages by the same author:

| Package | What it does |
| --- | --- |
| [itxshakil/laravel-aadhaar-offline](https://github.com/itxshakil/laravel-aadhaar-offline) | Read and verify Aadhaar Offline e-KYC and Secure QR codes locally in Laravel |
| [itxshakil/aadhaar-offline](https://github.com/itxshakil/aadhaar-offline) | The same Aadhaar Offline verification for any PHP app |
| [itxshakil/laravel-form-shield](https://github.com/itxshakil/laravel-form-shield) | CAPTCHA-free spam scoring for Laravel forms |
| [itxshakil/cpanel-whm](https://github.com/itxshakil/cpanel-whm) | Typed, fakeable cPanel WHM API client for Laravel |

---

## License

The MIT License (MIT). Please see [LICENSE.md](LICENSE.md) for more information.

---

<p align="center">
  Made with ❤️ for the Laravel community &middot; <a href="https://www.shakiltech.com">Shakil Alam</a>
</p>
