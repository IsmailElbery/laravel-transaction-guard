<?php

namespace Elbery\TransactionGuard;

/**
 * Thrown in "throw" mode when a Laravel HTTP client request is about to be
 * sent while a database transaction is still open.
 *
 * The caller is exposed as $callerFile / $callerLine because \Exception
 * already defines $file and $line (where the exception was thrown).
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

    /** "app/Services/SmsService.php:42", or null when unknown. Same as the event's location(). */
    public function location(): ?string
    {
        return $this->callerFile === null ? null : $this->callerFile.':'.$this->callerLine;
    }
}
