# Queuing

Laravel Fast2SMS supports dispatching SMS and WhatsApp sends as background jobs, keeping your HTTP responses fast.

---

## Setup

### 1. Enable Queuing

```env
FAST2SMS_QUEUE_ENABLED=true
```

### 2. Configure Queue (optional)

```env
FAST2SMS_QUEUE_CONNECTION=redis
FAST2SMS_QUEUE_NAME=sms
FAST2SMS_QUEUE_TRIES=3
```

### 3. Run Your Queue Worker

```bash
php artisan queue:work --queue=sms
```

---

## How It Works

When `queue.enabled` is `true`, `quick()`, `dlt()`, `send()` and the WhatsApp methods such as `sendText()` automatically dispatch a `SendSmsJob` or `SendWhatsAppJob` instead of making a synchronous HTTP request.

```php
use Shakil\Fast2sms\Facades\Fast2sms;

// This dispatches a job when queue.enabled=true
$response = Fast2sms::quick(numbers: '9876543210', message: 'Hello!');

$response->isQueued(); // true
$response->requestId;  // null: listen for SmsSent to get it
```

- `->sendNow()` sends one message right away.
- `quickQueue()`, `dltQueue()` and `->queue()` queue one message even when `queue.enabled` is `false`.
- Queued notifications (`implements ShouldQueue`) are not queued a second time.
- `sendOtp()`, `sendMetaMessage()`, `sendSessionMessage()` and `sendTemplateMessage()` always send right away.
- `queue.name` set to `default` means the default queue of the connection.

---

## Per-Send Queue Overrides

Override queue settings for a single send without changing the global config:

```php
Fast2sms::onQueue('high-priority')
    ->onConnection('redis')
    ->quick(numbers: '9876543210', message: 'Urgent message!');
```

> **Note:** `onQueue()` and `onConnection()` throw a `ConfigurationException` if `queue.enabled` is `false`.

---

## Job Classes

The package provides two job classes:

| Job | Handles |
|-----|---------|
| `Shakil\Fast2sms\Jobs\SendSmsJob` | SMS sends |
| `Shakil\Fast2sms\Jobs\SendWhatsAppJob` | WhatsApp sends |

Both implement `ShouldQueue` and use the `Dispatchable`, `InteractsWithQueue`, `Queueable`, and `SerializesModels` traits.

---

## Retry Strategy

Configure the number of attempts via `queue.tries`:

```env
FAST2SMS_QUEUE_TRIES=3
```

| Problem | What the job does |
|---------|-------------------|
| Network error, HTTP 429 or 5xx | Retries after 10 seconds, up to `queue.tries` times |
| Fast2SMS refuses the request, or it is invalid | Fails at once, because a retry would be refused too |
| Send-rate throttle reached | Waits until the next message is allowed. This does not use up an attempt |
| Duplicate caught by the dedup guard | Fails at once |

A retry never sends or bills a message twice.
Every attempt carries the same [duplicate key](https://docs.fast2sms.com/reference/duplicate-protection), and batches that already went out are skipped.
Both last 48 hours, so check the delivery report before you retry an older failed job.

---

## Failed Jobs

If all retry attempts are exhausted, the job is moved to the failed jobs table. You can inspect and retry failed jobs with:

```bash
php artisan queue:failed
php artisan queue:retry all
```

---

## Testing with Queues

When using `Fast2sms::fake()`, `quick()`, `dlt()` and `send()` do **not** dispatch jobs, even with `queue.enabled=true`.
Your assertions work without a queue worker.
`queue()` and the `*Queue()` methods still dispatch, so test those with the `sync` connection or `Queue::fake()`.

```php
Fast2sms::fake();

Fast2sms::quick(numbers: '9876543210', message: 'Hello!');

Fast2sms::assertSmsSent(); // Works even with queue.enabled=true
```

---

## See Also

- [Cost-Saving Features](cost-saving-features.md)
- [Configuration](configuration.md)
- [Testing](testing.md)
- [Error Handling](error-handling.md)
