<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

use DateTimeInterface;
use Shakil\Fast2sms\Responses\DeliveryReportResponse;

/**
 * Reads SMS delivery reports on demand, for apps that cannot receive webhooks.
 */
interface DeliveryReportsInterface
{
    /**
     * The delivery status and cost of one send, per recipient.
     */
    public function deliveryReport(string $requestId): DeliveryReportResponse;

    /**
     * Every SMS in a period. Fast2SMS keeps the last 3 days.
     *
     * @param string|DateTimeInterface $from YYYY-MM-DD
     * @param string|DateTimeInterface $to   YYYY-MM-DD
     */
    public function smsLogs(string|DateTimeInterface $from, string|DateTimeInterface $to, ?int $page = null, ?int $limit = null): DeliveryReportResponse;

    /**
     * Totals per status for a period of up to 30 days.
     *
     * @param string|DateTimeInterface $from YYYY-MM-DD
     * @param string|DateTimeInterface $to   YYYY-MM-DD
     */
    public function smsSummary(string|DateTimeInterface $from, string|DateTimeInterface $to): ResponseInterface;
}
