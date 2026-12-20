<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\Events\UnsafeHttpRequestDetected;
use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * The guard skips ignored requests and connections end to end:
 * no warning, no event, no exception.
 */
final class IgnoreTest extends TestCase
{
    private int $events = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->events = 0;
        Event::listen(UnsafeHttpRequestDetected::class, function () {
            ++$this->events;
        });
    }

    private function ignore(array $rules): void
    {
        config(['transaction-guard.ignore' => $rules]);
    }

    public function test_defaults_ignore_nothing(): void
    {
        $this->mode('warn');

        DB::transaction(function () {
            Http::get('https://api.example.com/rates');
            Http::head('https://api.example.com/ping');
        });

        self::assertCount(2, $this->warnings());
        self::assertSame(2, $this->events);
    }

    public function test_a_published_v01_config_without_ignore_still_works(): void
    {
        $this->mode('warn');
        config(['transaction-guard' => ['mode' => 'warn', 'log_channel' => 'guard_test']]);

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertCount(1, $this->warnings());
    }

    public function test_ignored_method_produces_no_warning_no_event_and_no_exception(): void
    {
        $this->mode('throw');
        $this->ignore(['methods' => ['get', 'HEAD']]);

        DB::transaction(function () {
            Http::get('https://api.example.com/rates');
            Http::head('https://api.example.com/ping');
        });

        self::assertSame(2, $this->calls);
        self::assertSame(0, $this->events);
        self::assertSame([], $this->warnings());
    }

    public function test_methods_that_are_not_ignored_are_still_caught(): void
    {
        $this->mode('throw');
        $this->ignore(['methods' => ['GET']]);

        $this->expectException(UnsafeHttpRequest::class);

        DB::transaction(fn () => Http::post('https://api.example.com/charge'));
    }

    public function test_ignored_host_is_compared_case_insensitively_and_without_port_or_path(): void
    {
        $this->mode('warn');
        $this->ignore(['hosts' => ['Internal.Service.test']]);

        DB::transaction(function () {
            Http::post('https://internal.service.test/a?token=x');
            Http::post('http://INTERNAL.service.test:8080/b');
        });

        self::assertSame(2, $this->calls);
        self::assertSame([], $this->warnings());
        self::assertSame(0, $this->events);
    }

    public function test_wildcard_host_matches_subdomains_only(): void
    {
        $this->mode('warn');
        $this->ignore(['hosts' => ['*.example.com']]);

        DB::transaction(function () {
            Http::post('https://api.example.com/x');     // ignored
            Http::post('https://a.b.example.com/x');     // ignored
            Http::post('https://example.com/x');         // reported: not a subdomain
            Http::post('https://badexample.com/x');      // reported
            Http::post('https://example.com.evil.test'); // reported
        });

        self::assertSame(5, $this->calls);
        self::assertCount(3, $this->warnings());
        self::assertSame(3, $this->events);
    }

    public function test_ignored_connection_is_skipped_but_other_connections_are_still_checked(): void
    {
        $this->mode('throw');
        $this->ignore(['connections' => ['sqlite']]);

        // Only the ignored connection has a transaction: nothing to report.
        DB::transaction(fn () => Http::post('https://sms.test/send'));
        self::assertSame(1, $this->calls);
        self::assertSame(0, $this->events);

        // Both have one: the guard reports the connection that is not ignored.
        $secondary = DB::connection('secondary');
        DB::beginTransaction();
        $secondary->beginTransaction();

        try {
            Http::post('https://sms.test/send');
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest $e) {
            self::assertSame('secondary', $e->connection);
        } finally {
            $secondary->rollBack();
            DB::rollBack();
        }

        self::assertSame(1, $this->calls);
        self::assertSame(1, $this->events);
    }

    public function test_invalid_ignore_config_is_an_explicit_error(): void
    {
        $this->mode('warn');
        $this->ignore(['hosts' => 'example.com']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('[ignore.hosts] must be an array of strings');

        Http::post('https://sms.test/send');
    }

    public function test_ignore_config_is_not_validated_when_the_guard_is_off(): void
    {
        $this->mode('off');
        $this->ignore(['hosts' => 'example.com']);

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertSame(1, $this->calls);
    }
}
