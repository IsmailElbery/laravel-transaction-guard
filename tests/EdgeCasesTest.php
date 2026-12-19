<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class EdgeCasesTest extends TestCase
{
    public function test_warn_mode_logs_one_warning_and_lets_the_request_through(): void
    {
        $this->mode('warn');

        DB::transaction(fn () => Http::post('https://sms.test/send')); $line = __LINE__;

        self::assertSame(1, $this->calls);
        self::assertSame(
            ['HTTP POST during open transaction (connection=sqlite, depth=1) at '
                .str_replace('\\', '/', __FILE__).':'.$line.'. Move the call after commit.'],
            $this->warnings(),
        );
    }

    public function test_get_requests_are_covered_too(): void
    {
        $this->mode('warn');

        DB::transaction(fn () => Http::get('https://api.test/rates'));

        self::assertSame(1, $this->calls);
        self::assertCount(1, $this->warnings());
        self::assertStringContainsString('HTTP GET', $this->warnings()[0]);
    }

    public function test_off_mode_does_nothing_inside_a_transaction(): void
    {
        $this->mode('off');

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertSame(1, $this->calls);
        self::assertSame([], $this->warnings());
    }

    public function test_no_warning_outside_a_transaction(): void
    {
        $this->mode('warn');
        DB::select('select 1'); // resolve the connection, no transaction

        Http::post('https://sms.test/send');

        self::assertSame(1, $this->calls);
        self::assertSame([], $this->warnings());
    }

    public function test_nested_transaction_reports_depth_two_and_keeps_the_outer_one(): void
    {
        $this->mode('throw');
        $message = null;
        $depth = null;
        $outerDepth = null;

        DB::transaction(function () use (&$message, &$depth, &$outerDepth) {
            try {
                DB::transaction(fn () => Http::post('https://sms.test/send'));
            } catch (UnsafeHttpRequest $e) {
                $message = $e->getMessage();
                $depth = $e->depth;
            }

            $outerDepth = DB::transactionLevel();
        });

        self::assertStringContainsString('depth=2', (string) $message);
        self::assertSame(2, $depth);
        self::assertSame(1, $outerDepth);
        self::assertSame(0, $this->calls);
        self::assertSame(0, DB::transactionLevel());
    }

    public function test_reports_the_connection_that_has_the_open_transaction(): void
    {
        $this->mode('throw');
        DB::select('select 1'); // default connection resolved, but idle

        $secondary = DB::connection('secondary');
        $secondary->beginTransaction();

        try {
            Http::post('https://sms.test/send');
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest $e) {
            self::assertStringContainsString('connection=secondary', $e->getMessage());
            self::assertSame('secondary', $e->connection);
        } finally {
            $secondary->rollBack();
        }

        self::assertSame(0, $this->calls);
    }

    public function test_after_commit_callback_reaches_the_gateway_once(): void
    {
        $this->mode('throw');

        DB::transaction(function () {
            DB::afterCommit(fn () => Http::post('https://sms.test/send'));
        });

        self::assertSame(1, $this->calls);
    }

    public function test_after_commit_callback_never_runs_on_rollback(): void
    {
        $this->mode('throw');

        try {
            DB::transaction(function () {
                DB::afterCommit(fn () => Http::post('https://sms.test/send'));

                throw new \RuntimeException('Database write failed.');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('Database write failed.', $e->getMessage());
        }

        self::assertSame(0, $this->calls);
    }

    public function test_warning_never_contains_url_headers_or_body(): void
    {
        $this->mode('warn');

        DB::transaction(fn () => Http::withToken('header-secret')
            ->post('https://sms.test/send?api_key=url-secret', ['password' => 'body-secret']));

        self::assertCount(1, $this->warnings());
        $warning = $this->warnings()[0];

        foreach (['url-secret', 'body-secret', 'header-secret', 'sms.test'] as $secret) {
            self::assertStringNotContainsString($secret, $warning);
        }
    }

    public function test_auto_mode_warns_in_local(): void
    {
        $this->mode('auto');
        $this->app['env'] = 'local';

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertSame(1, $this->calls);
        self::assertCount(1, $this->warnings());
    }

    public function test_auto_mode_is_off_outside_local(): void
    {
        $this->mode('auto');
        $this->app['env'] = 'production';

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertSame(1, $this->calls);
        self::assertSame([], $this->warnings());
    }

    public function test_invalid_mode_is_an_explicit_configuration_error(): void
    {
        $this->mode('loud');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid transaction guard mode [loud]');

        Http::post('https://sms.test/send');
    }
}
