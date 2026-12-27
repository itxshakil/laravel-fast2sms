<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use Illuminate\Support\Str;

use function is_array;

use Shakil\Fast2sms\Exceptions\ConfigurationException;
use Shakil\Fast2sms\Jobs\SendSmsJob;
use Shakil\Fast2sms\Jobs\SendWhatsAppJob;

trait HasQueueing
{
    protected ?string $queueConnection = null;

    protected ?string $queueName = null;

    protected ?int $queueDelay = null;

    /**
     * Set the queue connection to be used.
     *
     * @throws ConfigurationException if queuing is not enabled in config.
     */
    public function onConnection(string $connection): self
    {
        $this->ensureQueuingEnabled();
        $this->queueConnection = $connection;

        return $this;
    }

    /**
     * Set the queue name to be used.
     *
     * @throws ConfigurationException if queuing is not enabled in config.
     */
    public function onQueue(string $queue): self
    {
        $this->ensureQueuingEnabled();
        $this->queueName = $queue;

        return $this;
    }

    /**
     * Set the queue delay.
     */
    public function delay(int $seconds): self
    {
        $this->queueDelay = $seconds;

        return $this;
    }

    protected function resetQueueConfig(): void
    {
        $this->queueConnection = null;
        $this->queueName = null;
        $this->queueDelay = null;
    }

    /**
     * Whether send() should dispatch a job. The fake always records directly.
     */
    protected function shouldQueue(): bool
    {
        return $this->queuingEnabled() && ! self::isFaking();
    }

    /**
     * Apply the per-send queue options, falling back to the config.
     */
    protected function configureJob(SendSmsJob|SendWhatsAppJob $job): SendSmsJob|SendWhatsAppJob
    {
        $connection = $this->queueConnection ?? config('fast2sms.queue.connection');
        $queue = $this->queueName ?? config('fast2sms.queue.name');
        $tries = (int) config('fast2sms.queue.tries', 0);

        if ($connection) {
            $job->onConnection($connection);
        }

        // "default" is the shipped value and means the connection's own default
        // queue, which is not always named "default".
        if ($queue && ($this->queueName !== null || $queue !== 'default')) {
            $job->onQueue($queue);
        }

        if ($this->queueDelay) {
            $job->delay($this->queueDelay);
        }

        $job->tries = $tries > 0 ? $tries : null;
        $job->sendId = (string) Str::uuid();

        return $job;
    }

    private function queuingEnabled(): bool
    {
        $config = config('fast2sms.queue', false);

        return (bool) (is_array($config) ? ($config['enabled'] ?? false) : $config);
    }

    /**
     * Ensure queuing is enabled in config before setting queue options.
     *
     * @throws ConfigurationException
     */
    private function ensureQueuingEnabled(): void
    {
        if (! $this->queuingEnabled()) {
            throw ConfigurationException::queuingNotEnabled();
        }
    }
}
