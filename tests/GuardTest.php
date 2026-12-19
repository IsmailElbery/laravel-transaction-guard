<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The first milestone: inside a transaction the guard interrupts the request
 * before the gateway handler runs; after rollback the same call goes through.
 */
final class GuardTest extends TestCase
{
    public function test_blocks_inside_and_allows_after_rollback(): void
    {
        $this->mode('throw');

        $url = 'https://gateway.test/charge?token=secret';

        try {
            DB::transaction(fn () => Http::post($url));
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest $e) {
            self::assertStringContainsString('depth=1', $e->getMessage());
            self::assertStringNotContainsString('secret', $e->getMessage());
        }

        // Counting real handler calls proves the guard fired *before* sending.
        self::assertSame(0, $this->calls);
        self::assertSame(0, DB::transactionLevel());

        Http::post($url);
        self::assertSame(1, $this->calls);
    }
}
