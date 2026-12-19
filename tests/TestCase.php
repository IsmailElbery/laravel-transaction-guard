<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\GuardServiceProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Note: no RefreshDatabase / DatabaseTransactions here. Wrapping each test in a
 * transaction would change the depth the guard sees and keep "after commit"
 * calls inside a transaction.
 */
abstract class TestCase extends Orchestra
{
    /** Number of times the fake gateway handler actually ran. */
    protected int $calls = 0;

    protected function getPackageProviders($app): array
    {
        return [GuardServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('database.connections.secondary', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('logging.channels.guard_test', [
            'driver' => 'monolog',
            'handler' => TestHandler::class,
        ]);
        $app['config']->set('transaction-guard.log_channel', 'guard_test');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->calls = 0;
        Http::fake(function ($request) {
            ++$this->calls;

            return Http::response(['ok' => true]);
        });
    }

    protected function mode(string $mode): void
    {
        config(['transaction-guard.mode' => $mode]);
    }

    protected function logHandler(): TestHandler
    {
        foreach (Log::channel('guard_test')->getLogger()->getHandlers() as $handler) {
            if ($handler instanceof TestHandler) {
                return $handler;
            }
        }

        self::fail('The guard_test log channel has no TestHandler.');
    }

    /** @return list<string> */
    protected function warnings(): array
    {
        return array_map(
            fn ($record) => $record->message,
            array_values(array_filter(
                $this->logHandler()->getRecords(),
                fn ($record) => $record->level->getName() === 'WARNING',
            )),
        );
    }
}
