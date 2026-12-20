<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The same guarantees on a real MySQL server: real transactions, real
 * savepoints, real rollbacks.
 *
 * Runs only when TG_MYSQL_HOST is set, e.g.:
 *   TG_MYSQL_HOST=127.0.0.1 TG_MYSQL_DATABASE=guard TG_MYSQL_USERNAME=root composer test
 */
final class MySqlTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => getenv('TG_MYSQL_HOST') ?: '127.0.0.1',
            'port' => getenv('TG_MYSQL_PORT') ?: '3306',
            'database' => getenv('TG_MYSQL_DATABASE') ?: 'transaction_guard',
            'username' => getenv('TG_MYSQL_USERNAME') ?: 'root',
            'password' => getenv('TG_MYSQL_PASSWORD') ?: '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        if (getenv('TG_MYSQL_HOST') === false) {
            self::markTestSkipped('Set TG_MYSQL_HOST to run the MySQL tests.');
        }

        parent::setUp();

        $this->mysql()->statement('DROP TABLE IF EXISTS guard_orders');
        $this->mysql()->statement('CREATE TABLE guard_orders (id INT AUTO_INCREMENT PRIMARY KEY, status VARCHAR(20) NOT NULL) ENGINE=InnoDB');
    }

    protected function tearDown(): void
    {
        if (getenv('TG_MYSQL_HOST') !== false) {
            $this->mysql()->statement('DROP TABLE IF EXISTS guard_orders');
        }

        parent::tearDown();
    }

    private function mysql(): Connection
    {
        return DB::connection('mysql');
    }

    public function test_it_is_really_mysql(): void
    {
        self::assertSame('mysql', $this->mysql()->getDriverName());
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $this->mysql()->selectOne('select version() as v')->v);
    }

    public function test_blocks_the_sms_and_mysql_rolls_the_order_back(): void
    {
        $this->mode('throw');

        try {
            $this->mysql()->transaction(function () {
                $this->mysql()->table('guard_orders')->insert(['status' => 'pending']);
                Http::post('https://sms.test/send', ['to' => '+20100']);
            });
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest $e) {
            self::assertSame('mysql', $e->connection);
            self::assertSame(1, $e->depth);
        }

        self::assertSame(0, $this->calls);
        self::assertSame(0, $this->mysql()->table('guard_orders')->count());
        self::assertSame(0, $this->mysql()->transactionLevel());
    }

    public function test_nested_transaction_uses_a_real_savepoint(): void
    {
        $this->mode('throw');
        $depth = null;

        $this->mysql()->transaction(function () use (&$depth) {
            $this->mysql()->table('guard_orders')->insert(['status' => 'outer']);

            try {
                $this->mysql()->transaction(function () {
                    $this->mysql()->table('guard_orders')->insert(['status' => 'inner']);
                    Http::post('https://sms.test/send');
                });
            } catch (UnsafeHttpRequest $e) {
                $depth = $e->depth;
            }
        });

        self::assertSame(2, $depth);
        self::assertSame(0, $this->calls);
        // Rolled back to the savepoint: the outer row is committed, the inner one is not.
        self::assertSame(['outer'], $this->mysql()->table('guard_orders')->pluck('status')->all());
    }

    public function test_after_commit_sends_once_the_order_is_really_saved(): void
    {
        $this->mode('throw');
        $rowsSeenBySms = null;

        // Laravel runs every fake callback, so the base class still counts the call.
        Http::fake(function () use (&$rowsSeenBySms) {
            // Read on a fresh session: only committed rows are visible.
            $rowsSeenBySms = DB::connection('mysql_observer')->table('guard_orders')->count();

            return Http::response(['ok' => true]);
        });

        config(['database.connections.mysql_observer' => config('database.connections.mysql')]);

        $this->mysql()->transaction(function () {
            $this->mysql()->table('guard_orders')->insert(['status' => 'pending']);
            $this->mysql()->afterCommit(fn () => Http::post('https://sms.test/send'));
        });

        self::assertSame(1, $this->calls);
        self::assertSame(1, $rowsSeenBySms);
    }

    public function test_warn_mode_reports_the_mysql_connection(): void
    {
        $this->mode('warn');

        $this->mysql()->transaction(fn () => Http::post('https://sms.test/send'));

        self::assertSame(1, $this->calls);
        self::assertCount(1, $this->warnings());
        self::assertStringContainsString('connection=mysql, depth=1', $this->warnings()[0]);
    }
}
