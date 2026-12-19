<?php

namespace Elbery\TransactionGuard\Events;

/**
 * Dispatched in "warn" and "throw" modes when a Laravel HTTP client request is
 * about to be sent while a database transaction is open.
 *
 * Listen to it to notify your team (mail, Slack, SMS, error tracker...).
 * HTTP requests made by your listeners are not inspected by the guard, so a
 * notification sent through Laravel's HTTP client cannot loop.
 *
 * It never carries the URL, headers or body of the request.
 */
final class UnsafeHttpRequestDetected
{
    public function __construct(
        public readonly string $method,
        public readonly string $connection,
        public readonly int $depth,
        public readonly string $mode,
        public readonly ?string $file,
        public readonly ?int $line,
    ) {}

    /** "app/Services/SmsService.php:42", or null when unknown. */
    public function location(): ?string
    {
        return $this->file === null ? null : $this->file.':'.$this->line;
    }
}
