<?php

namespace Elbery\TransactionGuard;

use Elbery\TransactionGuard\Events\UnsafeHttpRequestDetected;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Log\LogManager;

final class Guard
{
    /** True while our own event listeners run: their HTTP calls are not inspected. */
    private bool $notifying = false;

    public function __construct(
        private readonly Application $app,
        private readonly DatabaseManager $db,
        private readonly Dispatcher $events,
        private readonly LogManager $log,
        private readonly Config $config,
    ) {}

    public function handle(RequestSending $event): void
    {
        if ($this->notifying) {
            return;
        }

        // Read the mode on every request so it can change at runtime (e.g. in tests).
        $mode = $this->mode();

        if ($mode === 'off') {
            return;
        }

        $ignore = IgnoreRules::fromConfig($this->config->get('transaction-guard.ignore'));

        if ($ignore->ignoresMethod($event->request->method()) || $ignore->ignoresHost($event->request->url())) {
            return;
        }

        // Only look at connections that are already resolved: never open a new
        // connection just to ask whether it has a transaction.
        foreach ($this->db->getConnections() as $name => $connection) {
            if ($ignore->ignoresConnection((string) $name)) {
                continue;
            }

            $depth = $connection->transactionLevel();

            if ($depth < 1) {
                continue;
            }

            // The first connection with an open transaction is enough.
            $this->report(strtoupper($event->request->method()), (string) $name, $depth, $mode);

            return;
        }
    }

    private function report(string $method, string $connection, int $depth, string $mode): void
    {
        [$file, $line] = $this->caller();

        // Never include the URL, headers or body: they can carry secrets.
        $message = sprintf(
            'HTTP %s during open transaction (connection=%s, depth=%d)%s. Move the call after commit.',
            $method,
            $connection,
            $depth,
            $file === null ? '' : " at {$file}:{$line}",
        );

        $this->notifying = true;

        try {
            $this->events->dispatch(new UnsafeHttpRequestDetected($method, $connection, $depth, $mode, $file, $line));
        } finally {
            $this->notifying = false;
        }

        if ($mode === 'throw') {
            throw new UnsafeHttpRequest($message, $method, $connection, $depth, $file, $line);
        }

        // A null channel resolves to the application's default channel.
        $this->log->channel($this->config->get('transaction-guard.log_channel'))->warning($message);
    }

    private function mode(): string
    {
        $mode = $this->config->get('transaction-guard.mode', 'auto');

        if ($mode === 'auto') {
            return $this->app->environment('local') ? 'warn' : 'off';
        }

        if (! in_array($mode, ['warn', 'throw', 'off'], true)) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid transaction guard mode [%s]. Use one of: auto, warn, throw, off.',
                is_scalar($mode) ? (string) $mode : get_debug_type($mode),
            ));
        }

        return $mode;
    }

    /**
     * The first stack frame outside vendor/ and outside this package: the line
     * in the application that made the HTTP call.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private function caller(): array
    {
        $packageDir = $this->normalize(dirname(__DIR__)).'/src/';

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (! isset($frame['file'], $frame['line'])) {
                continue;
            }

            $file = $this->normalize($frame['file']);

            if (str_starts_with($file, $packageDir) || str_contains($file, '/vendor/')) {
                continue;
            }

            return [$this->relative($file), $frame['line']];
        }

        return [null, null];
    }

    private function relative(string $file): string
    {
        $base = rtrim($this->normalize($this->app->basePath()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
