<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Console\Commands;

use function count;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

use function in_array;

use JsonException;
use Shakil\Fast2sms\Enums\DltManagerType;
use Shakil\Fast2sms\Enums\SmsRoute;
use Shakil\Fast2sms\Fast2sms;
use Shakil\Fast2sms\Responses\DltManagerResponse;
use Throwable;

/**
 * Checks the setup and explains how to fix what is wrong. Never sends a message.
 */
class Doctor extends Command
{
    private const string OK = 'ok';

    private const string INFO = 'info';

    private const string WARN = 'warn';

    private const string FAIL = 'fail';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fast2sms:doctor
                          {--offline : Skip the checks that ask Fast2SMS (wallet, sender IDs and templates)}
                          {--json : Output the result as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check your Fast2SMS setup without sending anything';

    /**
     * @var list<array{check: string, status: string, detail: string}>
     */
    private array $results = [];

    /**
     * Execute the console command.
     *
     * @throws JsonException
     */
    public function handle(): int
    {
        $this->results = [];

        $usable = $this->checkCredentials();
        $usable = $this->checkRoute() && $usable;

        if ($usable && ! $this->option('offline')) {
            $this->checkAccount();
        }

        $this->checkOptionalIds();
        $this->checkQueue();
        $this->checkLogging();
        $this->checkWebhook();

        $failed = in_array(self::FAIL, array_column($this->results, 'status'), true);

        if ($this->option('json')) {
            $this->line(json_encode(['ok' => ! $failed, 'checks' => $this->results], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->render($failed);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkCredentials(): bool
    {
        if (config('fast2sms.driver') === 'log') {
            $this->add('Driver', self::WARN, 'Messages are written to the log, not sent. Set FAST2SMS_DRIVER=api to send them.');

            return false;
        }

        if (! config('fast2sms.api_key')) {
            $this->add('API key', self::FAIL, 'Not set. Add FAST2SMS_API_KEY to your .env file.');

            return false;
        }

        $this->add('API key', self::OK, 'Set.');

        return true;
    }

    private function checkRoute(): bool
    {
        $value = (string) config('fast2sms.default_route');
        $route = SmsRoute::tryFrom($value);

        if (! $route instanceof SmsRoute) {
            $this->add('Default route', self::FAIL, "\"{$value}\" is not a route. Set FAST2SMS_DEFAULT_ROUTE to dlt, dlt_manual or q.");

            return false;
        }

        if ($route->value === 'otp') {
            $this->add('Default route', self::FAIL, 'Fast2SMS has discontinued the otp route. Use dlt or q, and sendOtp() for codes.');

            return true;
        }

        $this->add('Default route', self::OK, $value);

        return true;
    }

    /**
     * Ask Fast2SMS. Every call here only reads.
     */
    private function checkAccount(): void
    {
        /** @var Fast2sms $fast2sms */
        $fast2sms = app('fast2sms');

        try {
            $response = $fast2sms->checkBalance();
            $balance = $response->getRawData()['wallet'] ?? null;

            if ($balance === null) {
                $this->add('Wallet', self::FAIL, 'Fast2SMS did not return a balance: ' . $response->getMessage());
            } elseif ((float) $balance <= 0) {
                $this->add('Wallet', self::FAIL, 'Empty. Recharge before sending.');
            } elseif (config('fast2sms.balance_gate.enabled') && (float) $balance <= (float) config('fast2sms.balance_gate.threshold')) {
                $this->add('Wallet', self::WARN, "₹{$balance} is at or below the balance gate threshold" . (config('fast2sms.balance_gate.abort', true) ? ', so sends are stopped.' : '.'));
            } else {
                $this->add('Wallet', self::OK, "₹{$balance}");
            }
        } catch (Throwable $e) {
            $this->add('Wallet', self::FAIL, $e->getMessage());

            // The next calls would fail for the same reason.
            return;
        }

        try {
            $this->checkDlt($fast2sms);
        } catch (Throwable $e) {
            $this->add('DLT Manager', self::WARN, $e->getMessage());
        }
    }

    private function checkDlt(Fast2sms $fast2sms): void
    {
        $senders = $fast2sms->dltManager(DltManagerType::SENDER);
        $templates = $fast2sms->dltManager(DltManagerType::TEMPLATE);

        if (! $senders instanceof DltManagerResponse || ! $templates instanceof DltManagerResponse) {
            return;
        }

        // Quick SMS does not use DLT, so missing entries only matter on a DLT route.
        $missing = config('fast2sms.default_route') === SmsRoute::QUICK->value ? self::INFO : self::WARN;
        $default = (string) config('fast2sms.default_sender_id');
        $approved = array_filter(array_column($senders->getSenders(), 'sender_id'));

        in_array($default, $approved, true)
            ? $this->add('Sender ID', self::OK, $default)
            : $this->add('Sender ID', $missing, "\"{$default}\" is not in DLT Manager. " . ($approved === [] ? 'No sender IDs are.' : 'Available: ' . implode(', ', $approved) . '.'));

        $count = count($templates->getTemplates());
        $this->add('DLT templates', $count > 0 ? self::OK : $missing, $count > 0 ? "{$count} in DLT Manager." : 'None in DLT Manager. dlt() needs a Message ID from there.');
    }

    private function checkOptionalIds(): void
    {
        config('fast2sms.otp.id')
            ? $this->add('Smart OTP', self::OK, 'OTP template set.')
            : $this->add('Smart OTP', self::INFO, 'Not set up. Set FAST2SMS_OTP_ID to use sendOtp().');

        config('fast2sms.whatsapp.default_phone_number_id')
            ? $this->add('WhatsApp', self::OK, 'Phone number ID set.')
            : $this->add('WhatsApp', self::INFO, 'Not set up. Set FAST2SMS_WHATSAPP_PHONE_NUMBER_ID to send from WhatsApp.');
    }

    private function checkQueue(): void
    {
        if (! config('fast2sms.queue.enabled')) {
            $this->add('Queue', self::INFO, 'Off. Messages are sent during the request.');

            return;
        }

        $connection = (string) (config('fast2sms.queue.connection') ?: config('queue.default'));
        $driver = config("queue.connections.{$connection}.driver");

        if ($driver === null) {
            $this->add('Queue', self::FAIL, "Connection \"{$connection}\" is not in config/queue.php.");
        } elseif ($driver === 'sync') {
            $this->add('Queue', self::WARN, "Connection \"{$connection}\" is sync, so messages are still sent during the request.");
        } else {
            $name = config('fast2sms.queue.name');
            $option = $name && $name !== 'default' ? " --queue={$name}" : '';
            $this->add('Queue', self::OK, "On. Keep a worker running: php artisan queue:work {$connection}{$option}");
        }
    }

    private function checkLogging(): void
    {
        if (! config('fast2sms.database_logging')) {
            $this->add('Database log', self::INFO, 'Off.');

            return;
        }

        try {
            Schema::hasColumns('fast2sms_logs', ['request_id', 'status', 'delivery_timestamp'])
                ? $this->add('Database log', self::OK, 'On.')
                : $this->add('Database log', self::FAIL, 'The fast2sms_logs table is missing or outdated. Run: php artisan migrate');
        } catch (Throwable $e) {
            $this->add('Database log', self::FAIL, "The database cannot be reached: {$e->getMessage()}");
        }
    }

    private function checkWebhook(): void
    {
        if (! config('fast2sms.webhook.enabled')) {
            $this->add('Webhook', self::INFO, 'Off. Use deliveryReport() to check a message yourself.');

            return;
        }

        if (! config('fast2sms.webhook.auto_route', true)) {
            $this->add('Webhook', self::OK, 'On, through your own route, which must check who is calling.');

            return;
        }

        $secret = (string) config('fast2sms.webhook.secret');

        match (true) {
            $secret === '' => $this->add('Webhook', self::FAIL, 'No secret, so every report is rejected. Set FAST2SMS_WEBHOOK_SECRET.'),
            mb_strlen($secret) < 16 => $this->add('Webhook', self::WARN, 'The secret is short. Use at least 16 random characters.'),
            ! str_starts_with((string) config('app.url'), 'https://') => $this->add('Webhook', self::WARN, 'APP_URL is not https, so the secret would be sent in plain text.'),
            default => $this->add('Webhook', self::OK, 'On.'),
        };
    }

    private function add(string $check, string $status, string $detail): void
    {
        $this->results[] = ['check' => $check, 'status' => $status, 'detail' => $detail];
    }

    private function render(bool $failed): void
    {
        $labels = [
            self::OK => '<fg=green>OK  </>',
            self::INFO => '<fg=gray>-   </>',
            self::WARN => '<fg=yellow>WARN</>',
            self::FAIL => '<fg=red>FAIL</>',
        ];

        foreach ($this->results as $result) {
            $this->line(sprintf('  %s  %-14s %s', $labels[$result['status']], $result['check'], $result['detail']));
        }

        $this->newLine();
        $this->line($failed ? '  Fix the lines marked FAIL, then run this again.' : '  Nothing here stops you from sending.');
    }
}
