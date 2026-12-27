<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Fast2sms API Key
    |--------------------------------------------------------------------------
    |
    | This is the API key provided by Fast2sms. You can get this from your
    | Fast2sms dashboard under the 'Dev API' section.
    |
    */
    'api_key' => env('FAST2SMS_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Fast2sms Default Sender ID
    |--------------------------------------------------------------------------
    |
    | This is your DLT approved Sender ID. It's a 3-6 letter ID.
    | This will be used as the default sender ID if not explicitly set.
    |
    */
    'default_sender_id' => env('FAST2SMS_DEFAULT_SENDER_ID', 'FSTSMS'),

    /*
    |--------------------------------------------------------------------------
    | Fast2sms Default Route
    |--------------------------------------------------------------------------
    |
    | This defines the default SMS route to use.
    | Options: 'dlt', 'dlt_manual', 'q' (Quick SMS).
    | 'dlt' is for DLT approved transactional/promotional SMS.
    | 'dlt_manual' is for DLT SMS where you pass the full approved text.
    | 'q' is for Quick SMS (no DLT, random sender ID, higher cost).
    |
    */
    'default_route' => env('FAST2SMS_DEFAULT_ROUTE', 'dlt'),

    /*
    |--------------------------------------------------------------------------
    | Fast2sms API Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL for the Fast2sms API. Do not change this unless
    | Fast2sms updates their API endpoint.
    |
    */
    'base_url' => 'https://www.fast2sms.com/dev',

    /*
    |--------------------------------------------------------------------------
    | Fast2sms API Timeout
    |--------------------------------------------------------------------------
    |
    | The maximum number of seconds to wait for a response from the Fast2sms API.
    |
    */
    'timeout' => 30,

    /*
    |--------------------------------------------------------------------------
    | Fast2sms Driver
    |--------------------------------------------------------------------------
    |
    | This defines the driver to use for sending SMS.
    | Options: 'api' (default), 'log'.
    | 'api' will hit the actual Fast2sms API.
    | 'log' will write the SMS content to your laravel.log file.
    |
    */
    'driver' => env('FAST2SMS_DRIVER', 'api'),

    /*
    |--------------------------------------------------------------------------
    | Database Logging
    |--------------------------------------------------------------------------
    |
    | If set to true, the package will log all sent SMS messages to a
    | 'fast2sms_logs' database table.
    |
    */
    'database_logging' => env('FAST2SMS_DATABASE_LOGGING', false),

    /*
    |--------------------------------------------------------------------------
    | Queue Settings
    |--------------------------------------------------------------------------
    |
    | Configure queued sending for SMS and WhatsApp jobs.
    |
    | enabled — Set to true to dispatch sending as queued jobs instead of
    | sending synchronously. Requires a queue worker to be running.
    | Example: FAST2SMS_QUEUE_ENABLED=true
    |
    | connection — The queue connection to use (e.g. 'redis', 'database').
    | Defaults to the application's default queue connection.
    | Example: FAST2SMS_QUEUE_CONNECTION=redis
    |
    | name — The queue name to push jobs onto. 'default' means the default
    | queue of the connection.
    | Example: FAST2SMS_QUEUE_NAME=sms
    |
    | tries — Maximum number of attempts before a job is marked as failed.
    | Example: FAST2SMS_QUEUE_TRIES=3
    |
    */
    'queue' => [
        'enabled' => env('FAST2SMS_QUEUE_ENABLED', false),
        'connection' => env('FAST2SMS_QUEUE_CONNECTION'),
        'name' => env('FAST2SMS_QUEUE_NAME', 'default'),
        'tries' => env('FAST2SMS_QUEUE_TRIES', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Event Settings
    |--------------------------------------------------------------------------
    |
    | Control whether the package dispatches Laravel events (SmsSent, SmsFailed,
    | WhatsAppSent, WhatsAppFailed, LowBalanceDetected, MessageDelivered,
    | MessageFailed).
    |
    | Set FAST2SMS_EVENTS_ENABLED=false to disable all event dispatching,
    | for example, in high-throughput environments where listeners are not needed.
    |
    */
    'events' => [
        'enabled' => env('FAST2SMS_EVENTS_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cost-Saving Features
    |--------------------------------------------------------------------------
    |
    | These features reduce wasted API credits. All except recipient
    | deduplication are off by default. Set them with environment variables.
    |
    */

    /*
     * Deduplication / Idempotency Guard
     *
     * When enabled, a hash of the whole request is stored in the
     * cache for `ttl` seconds. A second identical call within that window throws
     * DuplicateSendException instead of hitting the API again.
     */
    'deduplication' => [
        'enabled' => env('FAST2SMS_DEDUP_ENABLED', false),
        'ttl' => env('FAST2SMS_DEDUP_TTL', 60),
        'store' => env('FAST2SMS_DEDUP_STORE', null),
    ],

    /*
     * Pre-send Recipient Validation
     *
     * When enabled, each recipient is validated against the Fast2smsPhone rule
     * before the API call. Invalid numbers are stripped and a warning is logged.
     * If all numbers are invalid, ValidationException::allRecipientsInvalid() is thrown.
     */
    'validation' => [
        'strip_invalid_recipients' => env('FAST2SMS_STRIP_INVALID', false),
    ],

    /*
     * Recipient List Deduplication & Batch Splitting
     *
     * `deduplicate` removes duplicate numbers from the recipient list before sending.
     * `batch_size` splits large lists into chunks of that size (0 = no splitting).
     */
    'recipients' => [
        'deduplicate' => env('FAST2SMS_DEDUP_RECIPIENTS', true),
        'batch_size' => env('FAST2SMS_BATCH_SIZE', 0),
    ],

    /*
     * Balance Gate
     *
     * When enabled, the wallet balance is checked before every send. If the balance
     * is at or below `threshold`, a LowBalanceDetected event is fired. When `abort` is
     * true, InsufficientBalanceException is also thrown to prevent the API call.
     */
    'balance_gate' => [
        'enabled' => env('FAST2SMS_BALANCE_GATE', false),
        'threshold' => env('FAST2SMS_BALANCE_THRESHOLD', 10.0),
        'abort' => env('FAST2SMS_BALANCE_ABORT', true),
    ],

    /*
     * Send-Rate Throttle
     *
     * When enabled, a per-minute counter is maintained in the cache.
     * Above `max_per_minute` (0 = no limit), ThrottleExceededException is thrown.
     */
    'throttle' => [
        'enabled' => env('FAST2SMS_THROTTLE_ENABLED', false),
        'max_per_minute' => env('FAST2SMS_THROTTLE_MAX', 60),
        'store' => env('FAST2SMS_THROTTLE_STORE', null),
    ],

    /*
     * Balance Alert
     *
     * The balance in rupees at which the `fast2sms:balance` command warns, when
     * it is run without --threshold.
     */
    'balance_threshold' => env('FAST2SMS_BALANCE_ALERT_THRESHOLD', 1000),

    /*
    |--------------------------------------------------------------------------
    | Smart OTP
    |--------------------------------------------------------------------------
    |
    | Used by Fast2sms::sendOtp(), verifyOtp() and resendOtp().
    |
    | id     — The OTP ID from Smart OTP > OTP Template List in the Fast2sms panel.
    | expiry — Minutes until a code expires (1 to 10080).
    | length — Digits in a generated code (4 to 10).
    | limits — OTPs allowed per phone number and per visitor IP in the given
    |          number of minutes. 0 turns a limit off. Many mobile users can
    |          share one IP, so keep per_ip well above per_mobile.
    | test_code — The one code the log driver accepts, for local development.
    |             The api driver ignores it.
    |
    */
    'otp' => [
        'id' => env('FAST2SMS_OTP_ID'),
        'expiry' => env('FAST2SMS_OTP_EXPIRY', 15),
        'length' => env('FAST2SMS_OTP_LENGTH', 6),
        'test_code' => env('FAST2SMS_OTP_TEST_CODE'),
        'limits' => [
            'per_mobile' => env('FAST2SMS_OTP_LIMIT_PER_MOBILE', 5),
            'per_ip' => env('FAST2SMS_OTP_LIMIT_PER_IP', 30),
            'minutes' => env('FAST2SMS_OTP_LIMIT_MINUTES', 10),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Settings
    |--------------------------------------------------------------------------
    |
    | Configure the WhatsApp settings for sending WhatsApp messages.
    |
    */
    'whatsapp' => [
        'default_phone_number_id' => env('FAST2SMS_WHATSAPP_PHONE_NUMBER_ID', ''),
        'default_waba_id' => env('FAST2SMS_WHATSAPP_WABA_ID', ''),
        'version' => env('FAST2SMS_WHATSAPP_VERSION', 'v24.0'),
        // Language code for templates sent with components().
        'language' => env('FAST2SMS_WHATSAPP_LANGUAGE', 'en_US'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Delivery-Status Webhooks
    |--------------------------------------------------------------------------
    |
    | Fast2sms can POST real-time delivery reports (DLR) back to your app.
    | The receiver is opt-in and nothing is mounted until `enabled` is true.
    |
    | enabled     — Turn the receiver on. Example: FAST2SMS_WEBHOOK_ENABLED=true
    | auto_route  — Register the package route at POST {path}/{secret}. Set to
    |               false to call Fast2sms::webhook()->handle($request) from
    |               your own route instead.
    | path        — URI prefix for the auto-registered route.
    | secret      — Shared secret placed in the webhook URL you configure in
    |               the Fast2sms dashboard. Fast2sms does not sign requests, so
    |               treat this like a credential. Requests are rejected until
    |               it is set. Example: FAST2SMS_WEBHOOK_SECRET=<random string>
    | middleware  — Middleware groups applied to the route. The `api` group is
    |               exempt from CSRF verification.
    | allowed_ips — Optional comma-separated source IP allow-list.
    | update_logs — Reconcile the matching `fast2sms_logs` row (requires
    |               `database_logging`).
    |
    */
    'webhook' => [
        'enabled' => env('FAST2SMS_WEBHOOK_ENABLED', false),
        'auto_route' => env('FAST2SMS_WEBHOOK_AUTO_ROUTE', true),
        'path' => env('FAST2SMS_WEBHOOK_PATH', 'fast2sms/webhook'),
        'secret' => env('FAST2SMS_WEBHOOK_SECRET'),
        'middleware' => ['api'],
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('FAST2SMS_WEBHOOK_ALLOWED_IPS', '')),
        ))),
        'update_logs' => env('FAST2SMS_WEBHOOK_UPDATE_LOGS', true),
    ],

];
