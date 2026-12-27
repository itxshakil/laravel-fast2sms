# SMS Guide

This guide covers all SMS sending options available in Laravel Fast2SMS.

---

## Routes Overview

| Route | Enum | Use Case |
|-------|------|----------|
| Quick | `SmsRoute::QUICK` | Promotional / general messages |
| DLT | `SmsRoute::DLT` | Transactional messages (DLT registered) |
| DLT Manual | `SmsRoute::DLT_MANUAL` | DLT, passing the full approved text |

`SmsRoute::OTP` is deprecated: Fast2SMS has [discontinued that API](https://www.fast2sms.com/help/otp-sms-kyc/).
Use [Smart OTP](smart-otp.md) or a DLT template instead.

---

## Quick SMS

Send a simple message without DLT registration:

```php
use Shakil\Fast2sms\Facades\Fast2sms;

$response = Fast2sms::quick(
    numbers: '9876543210',
    message: 'Hello from Fast2SMS!',
);
```

---

## DLT SMS

Send a DLT-registered transactional message:

```php
$response = Fast2sms::dlt(
    numbers: ['9876543210', '9123456789'],
    templateId: '111111',
    variablesValues: ['Rahul', '1234'],
    senderId: 'MYSHOP',
);
```

`templateId` is the **Message ID** shown in the Fast2SMS DLT Manager, not the 19-digit DLT template ID.
`variablesValues` holds one value for each `{#var#}` in the template, in order.

### DLT Manual

Pass the full approved text, with the variables already filled in:

```php
use Shakil\Fast2sms\Enums\SmsRoute;

$response = Fast2sms::to('9876543210')
    ->route(SmsRoute::DLT_MANUAL)
    ->senderId('MYSHOP')
    ->message('Dear Rahul, your order 1234 has shipped.')
    ->send();
```

Every character must match the approved template.
If the template is not in DLT Manager, also pass `->templateId()` and `->entityId()`.

---

## Scheduled SMS

```php
$response = Fast2sms::to('9876543210')
    ->route(SmsRoute::QUICK)
    ->message('Your sale starts now!')
    ->schedule(now()->addDay())
    ->send();
```

`schedule()` accepts a date object, a Unix timestamp, an ISO 8601 date or `DD-MM-YYYY-HH-MM`.
A date object or timestamp is safest, because it does not depend on a timezone.

---

## Flash SMS

Fast2SMS [no longer offers flash SMS](https://www.fast2sms.com/help/send-sms-dev-api/) and ignores the setting, so `->flash()` sends a normal message.

---

## Multiple Recipients

Pass an array of numbers to send to multiple recipients in one API call:

```php
$response = Fast2sms::quick(
    numbers: ['9876543210', '9123456789', '9000000001'],
    message: 'Broadcast message to all users',
);
```

> **Note:** Routes other than DLT can reject more than 100 numbers per request ([error 996](https://docs.fast2sms.com/reference/error-code-list)).
> Set `FAST2SMS_BATCH_SIZE=100` to split larger lists automatically.

---

## Checking the Response

All send methods return an `SmsResponse` object:

```php
$response = Fast2sms::quick(numbers: '9876543210', message: 'Hello!');

if ($response->isSuccess()) {
    echo 'Sent! Request ID: ' . $response->requestId;
} else {
    echo 'Failed: ' . $response->message;
}
```

### `SmsResponse` Properties

| Property | Type | Description |
|----------|------|-------------|
| `isSuccess()` | `bool` | Whether the send was accepted |
| `requestId` | `string\|null` | Unique request ID from Fast2SMS |
| `message` | `string` | API response message |
| `data` | `array` | Raw response data |

---

## Delivery and Cost

Read the report of one send, or everything in a period:

```php
$report = Fast2sms::deliveryReport($response->requestId);

foreach ($report->statuses() as $status) {
    echo "{$status->mobile}: {$status->status->value} (₹{$status->amountDebited})";
}

echo 'Total: ₹' . $report->totalDebited();

Fast2sms::smsLogs(from: now()->subDays(2), to: now(), page: 1); // the last 3 days
Fast2sms::smsSummary(from: '2026-12-01', to: '2026-12-30');     // totals per status
```

### Your Own IDs

Attach up to three values, which Fast2SMS returns in the [delivery webhook](webhooks.md):

```php
Fast2sms::to('9876543210')
    ->route(SmsRoute::QUICK)
    ->message('Your order has shipped')
    ->udf('order-1042', 'shop-7')
    ->withDetails()
    ->send();
```

`withDetails()` asks Fast2SMS to include details such as the cost in its reply.
Fast2SMS does not document where they appear, so read them with `$response->getRawData()`.

---

## Using SmsMessage Builder

For notification-style usage, use the fluent `SmsMessage` builder:

```php
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Notifications\Messages\SmsMessage;

$message = SmsMessage::create('Your OTP is 123456')
    ->withRoute(SmsRoute::QUICK)
    ->withNumbers(['9876543210', '9123456789']);
```

---

## Wallet Balance

Check your remaining SMS balance:

```php
$balance = Fast2sms::checkBalance();

echo 'Balance: ₹' . $balance->balance;
```

---

## DLT Manager Details

Retrieve your DLT registration details:

```php
use Shakil\Fast2sms\Enums\DltManagerType;

$dlt = Fast2sms::dltManager(DltManagerType::SENDER);
```

---

## See Also

- [Cost-Saving Features](cost-saving-features.md) — deduplication, throttling, balance gate, and more
- [Notifications](notifications.md)
- [Queuing](queuing.md)
- [Error Handling](error-handling.md)
