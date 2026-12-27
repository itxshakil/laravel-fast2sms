<?php

declare(strict_types=1);

namespace Shakil\Fast2sms;

use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\ServiceProvider;
use Override;
use Shakil\Fast2sms\Channels\SmsChannel;
use Shakil\Fast2sms\Channels\WhatsAppChannel;
use Shakil\Fast2sms\Clients\HttpClient;
use Shakil\Fast2sms\Clients\LogClient;
use Shakil\Fast2sms\Console\Commands\Doctor;
use Shakil\Fast2sms\Console\Commands\GenerateIdeHelper;
use Shakil\Fast2sms\Console\Commands\ListEvents;
use Shakil\Fast2sms\Console\Commands\MonitorSmsBalance;
use Shakil\Fast2sms\Console\Commands\WhatsAppWabaDetails;
use Shakil\Fast2sms\Contracts\AccountManagerInterface;
use Shakil\Fast2sms\Contracts\ClientInterface;
use Shakil\Fast2sms\Contracts\DeliveryReportsInterface;
use Shakil\Fast2sms\Contracts\Fast2smsInterface;
use Shakil\Fast2sms\Contracts\ImmediateSmsSenderInterface;
use Shakil\Fast2sms\Contracts\ImmediateWhatsAppSenderInterface;
use Shakil\Fast2sms\Contracts\SmartOtpInterface;
use Shakil\Fast2sms\Contracts\SmsSenderInterface;
use Shakil\Fast2sms\Contracts\SmsTrackingInterface;
use Shakil\Fast2sms\Contracts\WebhookHandlerInterface;
use Shakil\Fast2sms\Contracts\WebhookManagerInterface;
use Shakil\Fast2sms\Contracts\WhatsAppAccountInterface;
use Shakil\Fast2sms\Contracts\WhatsAppInterface;
use Shakil\Fast2sms\Contracts\WhatsAppTemplateInterface;
use Shakil\Fast2sms\DataTransferObjects\Fast2smsConfig;
use Shakil\Fast2sms\Exceptions\Fast2smsException;
use Shakil\Fast2sms\Support\ConfigValidator;
use Shakil\Fast2sms\Webhooks\WebhookHandler;

/**
 * Fast2sms Service Provider for Laravel.
 */
class Fast2smsServiceProvider extends ServiceProvider
{
    /**
     * The classes and contracts each service can be injected as.
     *
     * @var array<string, list<class-string>>
     */
    private const array ALIASES = [
        'fast2sms' => [
            Fast2sms::class,
            Fast2smsInterface::class,
            SmsSenderInterface::class,
            ImmediateSmsSenderInterface::class,
            AccountManagerInterface::class,
            DeliveryReportsInterface::class,
            SmartOtpInterface::class,
            SmsTrackingInterface::class,
            WebhookManagerInterface::class,
        ],
        'fast2sms.whatsapp' => [
            WhatsApp::class,
            WhatsAppInterface::class,
            ImmediateWhatsAppSenderInterface::class,
            WhatsAppAccountInterface::class,
            WhatsAppTemplateInterface::class,
        ],
    ];

    /**
     * Register any application services.
     */
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/fast2sms.php',
            'fast2sms',
        );

        $this->app->register(Fast2smsEventServiceProvider::class);

        $this->app->singleton(ClientInterface::class, function ($app): LogClient|HttpClient {
            $config = $app['config']['fast2sms'];

            if ($config['driver'] === 'log') {
                return new LogClient();
            }

            return new HttpClient(
                apiKey: $config['api_key'] ?? '',
                baseUrl: $config['base_url'] ?? '',
                timeout: (int) ($config['timeout'] ?? 30),
            );
        });

        // Scoped, not singleton: the fluent builders hold state, which must not
        // carry over to the next queued job or Octane request.
        $this->app->scoped('fast2sms', fn ($app): Fast2sms => new Fast2sms(
            $app->make(ClientInterface::class),
            Fast2smsConfig::fromArray($app['config']['fast2sms']),
        ));

        $this->app->scoped('fast2sms.whatsapp', fn ($app): WhatsApp => new WhatsApp(
            $app->make(ClientInterface::class),
            Fast2smsConfig::fromArray($app['config']['fast2sms']),
        ));

        foreach (self::ALIASES as $service => $contracts) {
            foreach ($contracts as $contract) {
                $this->app->alias($service, $contract);
            }
        }

        $this->app->singleton(WebhookHandlerInterface::class, WebhookHandler::class);

        $this->app->extend(ChannelManager::class, function ($service, $app) {
            $service->extend('fast2sms', fn ($app) => $app->make(SmsChannel::class));
            $service->extend('whatsapp', fn ($app) => $app->make(WhatsAppChannel::class));

            return $service;
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @throws Fast2smsException
     */
    public function boot(): void
    {
        if (! $this->app->runningUnitTests()) {
            ConfigValidator::validateForBoot($this->app['config']['fast2sms']);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Doctor::class,
                ListEvents::class,
                MonitorSmsBalance::class,
                WhatsAppWabaDetails::class,
            ]);

            if (! $this->app->isProduction()) {
                $this->commands([
                    GenerateIdeHelper::class,
                ]);
            }

            $this->loadMigrations();
        }

        $this->registerWebhookRoute();

        $this->publishes([
            __DIR__ . '/../config/fast2sms.php' => config_path('fast2sms.php'),
        ], 'fast2sms-config');

        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'fast2sms-migrations');
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array<int, string>
     */
    #[Override]
    public function provides(): array
    {
        return [...array_keys(self::ALIASES), ...array_merge(...array_values(self::ALIASES)), WebhookHandlerInterface::class];
    }

    /**
     * Mount the delivery-status webhook route when the receiver is opted in.
     */
    protected function registerWebhookRoute(): void
    {
        $config = $this->app['config']['fast2sms']['webhook'] ?? [];

        if (! ($config['enabled'] ?? false) || ! ($config['auto_route'] ?? true)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/../routes/webhooks.php');
    }

    /**
     * Load the migrations.
     */
    protected function loadMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
