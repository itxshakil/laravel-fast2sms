<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Traits;

use function count;

use InvalidArgumentException;

trait ManagesSmsTracking
{
    /**
     * Values Fast2SMS returns in the delivery webhook.
     *
     * @var list<string>
     */
    protected array $udf = [];

    /**
     * Whether the reply should include details such as the cost.
     */
    protected bool $details = false;

    /**
     * {@inheritdoc}
     */
    public function udf(string ...$values): self
    {
        if (count($values) > 3) {
            throw new InvalidArgumentException('Fast2SMS accepts at most three user-defined fields.');
        }

        $this->udf = array_values($values);

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function withDetails(bool $details = true): self
    {
        $this->details = $details;

        return $this;
    }

    /** @return list<string> */
    public function getUdf(): array
    {
        return $this->udf;
    }

    public function wantsDetails(): bool
    {
        return $this->details;
    }

    /**
     * @return array<string, string>
     */
    protected function trackingPayload(): array
    {
        $payload = $this->details ? ['sms_details' => '1'] : [];

        foreach ($this->udf as $index => $value) {
            $payload['udf' . ($index + 1)] = $value;
        }

        return $payload;
    }
}
