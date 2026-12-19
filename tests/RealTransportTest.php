<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Checks the real Guzzle transport, separately from Http::fake(): the guard
 * must stop the request before a single byte reaches the server.
 */
final class RealTransportTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private int $port;

    private string $hitsFile;

    protected function setUp(): void
    {
        parent::setUp();

        // Drop the fake installed by the base class: use the real transport.
        Http::swap(new Factory($this->app['events']));

        $this->port = $this->freePort();
        $this->hitsFile = sys_get_temp_dir().'/transaction-guard-hits-'.$this->port.'.txt';
        @unlink($this->hitsFile);

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$this->port, __DIR__.'/Fixtures/counter-server.php'],
            [['pipe', 'r'], ['file', $this->devNull(), 'w'], ['file', $this->devNull(), 'w']],
            $pipes,
        );

        $this->waitForServer();
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        @unlink($this->hitsFile);

        parent::tearDown();
    }

    public function test_throw_mode_sends_nothing_inside_a_transaction_and_one_request_outside(): void
    {
        $this->mode('throw');
        $url = 'http://127.0.0.1:'.$this->port.'/charge';

        try {
            DB::transaction(fn () => Http::post($url, ['amount' => 100]));
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest) {
        }

        self::assertSame(0, $this->hits());

        Http::post($url, ['amount' => 100])->throw();
        self::assertSame(1, $this->hits());
    }

    private function hits(): int
    {
        clearstatcache();

        return is_file($this->hitsFile) ? (int) file_get_contents($this->hitsFile) : 0;
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function waitForServer(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $this->port);
            if ($connection) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }

        self::markTestSkipped('Could not start the PHP built-in server.');
    }

    private function devNull(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    }
}
