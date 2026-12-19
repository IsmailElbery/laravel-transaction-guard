<?php

namespace Elbery\TransactionGuard;

/**
 * Thrown in "throw" mode when a Laravel HTTP client request is about to be
 * sent while a database transaction is still open.
 */
final class UnsafeHttpRequest extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $method,
        public readonly string $connection,
        public readonly int $depth,
        public readonly ?string $callerFile = null,
        public readonly ?int $callerLine = null,
    ) {
        parent::__construct($message);
    }
}
