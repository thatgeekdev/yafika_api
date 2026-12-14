<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A business-rule failure the client is expected to handle, for example an
 * invalid order state transition (409) or an expired quote (410).
 *
 * The code is a stable machine-readable identifier the apps can switch on;
 * the message is safe to show to the user.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
