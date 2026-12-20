<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\IgnoreRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IgnoreRulesTest extends TestCase
{
    public static function hostCases(): array
    {
        return [
            // pattern, url, ignored?
            'exact' => ['api.example.com', 'https://api.example.com/x', true],
            'exact, other case' => ['API.example.COM', 'https://api.EXAMPLE.com', true],
            'exact, with port' => ['api.example.com', 'http://api.example.com:8080/x', true],
            'exact, trailing dot' => ['api.example.com', 'https://api.example.com./x', true],
            'exact, different host' => ['api.example.com', 'https://web.example.com', false],
            'exact, no subdomains' => ['example.com', 'https://api.example.com', false],
            'wildcard, subdomain' => ['*.example.com', 'https://api.example.com', true],
            'wildcard, deep subdomain' => ['*.example.com', 'https://a.b.example.com', true],
            'wildcard, apex' => ['*.example.com', 'https://example.com', false],
            'wildcard, suffix lookalike' => ['*.example.com', 'https://badexample.com', false],
            'wildcard, prefix lookalike' => ['*.example.com', 'https://example.com.evil.test', false],
            'wildcard, host in path' => ['*.example.com', 'https://evil.test/api.example.com', false],
            'wildcard, host in userinfo' => ['*.example.com', 'https://api.example.com@evil.test/', false],
            'no host in url' => ['example.com', '/relative/path', false],
        ];
    }

    #[DataProvider('hostCases')]
    public function test_host_matching(string $pattern, string $url, bool $ignored): void
    {
        $rules = IgnoreRules::fromConfig(['hosts' => [$pattern]]);

        self::assertSame($ignored, $rules->ignoresHost($url));
    }

    public function test_methods_are_case_insensitive(): void
    {
        $rules = IgnoreRules::fromConfig(['methods' => ['get']]);

        self::assertTrue($rules->ignoresMethod('GET'));
        self::assertTrue($rules->ignoresMethod('get'));
        self::assertFalse($rules->ignoresMethod('POST'));
    }

    public function test_connections_match_exactly(): void
    {
        $rules = IgnoreRules::fromConfig(['connections' => ['logs']]);

        self::assertTrue($rules->ignoresConnection('logs'));
        self::assertFalse($rules->ignoresConnection('Logs'));
        self::assertFalse($rules->ignoresConnection('logs_archive'));
    }

    public function test_empty_or_missing_config_ignores_nothing(): void
    {
        foreach ([null, [], ['methods' => [], 'hosts' => [], 'connections' => []]] as $config) {
            $rules = IgnoreRules::fromConfig($config);

            self::assertFalse($rules->ignoresMethod('GET'));
            self::assertFalse($rules->ignoresHost('https://example.com'));
            self::assertFalse($rules->ignoresConnection('mysql'));
        }
    }

    public static function invalidConfigs(): array
    {
        return [
            'not an array' => ['GET', '[ignore] must be an array'],
            'unknown key' => [['host' => ['example.com']], 'unknown key [host]'],
            'hosts is a string' => [['hosts' => 'example.com'], '[ignore.hosts] must be an array of strings'],
            'method is not a string' => [['methods' => [1]], '[ignore.methods] must contain only non-empty strings'],
            'empty connection' => [['connections' => ['']], '[ignore.connections] must contain only non-empty strings'],
            'bare wildcard' => [['hosts' => ['*']], 'invalid pattern [*]'],
            'wildcard in the middle' => [['hosts' => ['api.*.com']], 'invalid pattern [api.*.com]'],
            'wildcard without dot' => [['hosts' => ['*example.com']], 'invalid pattern [*example.com]'],
            'two wildcards' => [['hosts' => ['*.*.example.com']], 'invalid pattern [*.*.example.com]'],
            'wildcard only' => [['hosts' => ['*.']], 'invalid pattern [*]'],
        ];
    }

    #[DataProvider('invalidConfigs')]
    public function test_invalid_config_is_rejected(mixed $config, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        IgnoreRules::fromConfig($config);
    }
}
