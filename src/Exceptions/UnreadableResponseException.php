<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Exceptions;

/**
 * Thrown when Fast2SMS accepted a request but its reply could not be read, so
 * whether the message was sent is unknown.
 */
class UnreadableResponseException extends ApiException {}
