<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Contracts;

/**
 * A client that can mark a request so Fast2SMS sends and bills it only once.
 *
 * Kept separate from ClientInterface so existing custom clients keep working.
 */
interface SupportsDuplicateKeyInterface
{
    /**
     * Return a copy of the client that sends the given key with its requests.
     *
     * @see https://docs.fast2sms.com/reference/duplicate-protection
     */
    public function withDuplicateKey(string $key): ClientInterface;
}
