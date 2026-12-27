<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use DateTimeInterface;
use Illuminate\Support\Arr;
use Shakil\Fast2sms\Contracts\ResponseInterface;
use Shakil\Fast2sms\Responses\DeliveryReportResponse;

trait ManagesDeliveryReports
{
    /**
     * {@inheritdoc}
     */
    public function deliveryReport(string $requestId): DeliveryReportResponse
    {
        return new DeliveryReportResponse($this->client()->get('/dlr/' . rawurlencode($requestId))->getRawData());
    }

    /**
     * {@inheritdoc}
     */
    public function smsLogs(string|DateTimeInterface $from, string|DateTimeInterface $to, ?int $page = null, ?int $limit = null): DeliveryReportResponse
    {
        $query = Arr::whereNotNull([...$this->period($from, $to), 'limit' => $limit, 'page' => $page]);

        return new DeliveryReportResponse($this->client()->get('/sms_logs', $query)->getRawData());
    }

    /**
     * {@inheritdoc}
     */
    public function smsSummary(string|DateTimeInterface $from, string|DateTimeInterface $to): ResponseInterface
    {
        return $this->client()->get('/sms_summary', $this->period($from, $to));
    }

    /**
     * @return array{from: string, to: string}
     */
    private function period(string|DateTimeInterface $from, string|DateTimeInterface $to): array
    {
        $format = static fn (string|DateTimeInterface $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        return ['from' => $format($from), 'to' => $format($to)];
    }
}
