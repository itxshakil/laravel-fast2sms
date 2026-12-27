<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Console\Commands;

use Illuminate\Console\Command;

use function in_array;
use function is_array;

use Shakil\Fast2sms\Contracts\WhatsAppInterface;
use Shakil\Fast2sms\Exceptions\Fast2smsException;

class WhatsAppWabaDetails extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fast2sms:waba
                          {type=number : The type of details to fetch (number or template)}
                          {--json : Output the result as JSON}
                          {--refresh : Has no effect; details are always fetched live}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get WhatsApp WABA and Template details from Fast2SMS';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppInterface $whatsapp): int
    {
        $type = $this->argument('type');

        if (! in_array($type, ['number', 'template'])) {
            $this->error('Invalid type. Must be "number" or "template".');

            return self::FAILURE;
        }

        try {
            if (! $this->option('json')) {
                $this->components->info("Fetching WhatsApp {$type} details...");
            }

            $response = $whatsapp->getWabaDetails($type);

            if ($response->isSuccess()) {
                $data = $response->getRawData();

                if ($this->option('json')) {
                    $this->line(json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

                    return self::SUCCESS;
                }

                $rows = $this->rows($data, $type);

                if ($rows === []) {
                    $this->components->warn("No details found for type: {$type}");

                    return self::SUCCESS;
                }

                if ($type === 'number') {
                    $this->table(
                        ['WABA ID', 'Phone Number ID', 'Number', 'Verified Name', 'Status'],
                        array_map(fn (array $item): array => [
                            $item['waba_id'] ?? '',
                            $item['phone_number_id'] ?? '',
                            $item['number'] ?? '',
                            $item['verified_name'] ?? '',
                            $item['connection_status'] ?? '',
                        ], $rows),
                    );
                } else {
                    $this->table(
                        ['Template Name', 'Message ID', 'Meta Template ID', 'Status', 'Category'],
                        array_map(fn (array $item): array => [
                            $item['template_name'] ?? '',
                            $item['message_id'] ?? '',
                            $item['meta_template_id'] ?? $item['template_id'] ?? '',
                            $item['status'] ?? '',
                            $item['category'] ?? '',
                        ], $rows),
                    );
                }

                return self::SUCCESS;
            }

            if ($this->option('json')) {
                $this->line(json_encode(['error' => $response->message], JSON_THROW_ON_ERROR));
            } else {
                $this->components->error('Failed to fetch details: ' . $response->message);
            }

            return self::FAILURE;

        } catch (Fast2smsException $e) {
            if ($this->option('json')) {
                $this->line(json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR));
            } else {
                $this->components->error("Error: {$e->getMessage()}");
            }

            return self::FAILURE;
        }
    }

    /**
     * Find the rows to list: Fast2SMS puts numbers under "data", and templates
     * under the number they belong to.
     *
     * @param  array<int|string, mixed>         $data
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $data, string $type): array
    {
        $rows = array_filter($data['data'] ?? $data, is_array(...));

        $templates = $type === 'template' ? array_column($rows, 'templates') : [];

        return array_values($templates === [] ? $rows : array_merge(...$templates));
    }
}
