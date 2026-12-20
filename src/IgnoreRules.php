<?php

namespace Elbery\TransactionGuard;

/**
 * The "ignore" section of the config: requests and connections the guard skips.
 */
final class IgnoreRules
{
    /**
     * @param  list<string>  $methods  upper-case HTTP methods
     * @param  list<string>  $hosts  lower-case hosts or "*.domain" patterns
     * @param  list<string>  $connections  connection names, exact match
     */
    private function __construct(
        private readonly array $methods,
        private readonly array $hosts,
        private readonly array $connections,
    ) {}

    public static function fromConfig(mixed $config): self
    {
        $config ??= [];

        if (! is_array($config)) {
            throw self::invalid('ignore', 'must be an array');
        }

        $unknown = array_diff(array_keys($config), ['methods', 'hosts', 'connections']);
        if ($unknown !== []) {
            throw self::invalid('ignore', 'has unknown key ['.implode(', ', $unknown).']; use methods, hosts or connections');
        }

        $methods = array_map('strtoupper', self::strings($config, 'methods'));
        $connections = self::strings($config, 'connections');
        $hosts = array_map(fn (string $host) => rtrim(strtolower($host), '.'), self::strings($config, 'hosts'));

        foreach ($hosts as $host) {
            $wildcards = substr_count($host, '*');
            $validWildcard = $wildcards === 1 && str_starts_with($host, '*.') && strlen($host) > 2;

            if ($wildcards > 0 && ! $validWildcard) {
                throw self::invalid('ignore.hosts', "has an invalid pattern [{$host}]; a wildcard is only allowed as a leading \"*.\", e.g. \"*.example.com\"");
            }
        }

        return new self($methods, $hosts, $connections);
    }

    public function ignoresMethod(string $method): bool
    {
        return in_array(strtoupper($method), $this->methods, true);
    }

    /** Compare the host only: never the scheme, port, path or query. */
    public function ignoresHost(string $url): bool
    {
        if ($this->hosts === []) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = rtrim(strtolower($host), '.');

        foreach ($this->hosts as $pattern) {
            if (str_starts_with($pattern, '*.')) {
                // ".example.com": the leading dot matches "a.example.com" and
                // "a.b.example.com", but not "example.com" or "badexample.com".
                $suffix = substr($pattern, 1);

                if (str_ends_with($host, $suffix)) {
                    return true;
                }
            } elseif ($host === $pattern) {
                return true;
            }
        }

        return false;
    }

    public function ignoresConnection(string $name): bool
    {
        return in_array($name, $this->connections, true);
    }

    /** @return list<string> */
    private static function strings(array $config, string $key): array
    {
        $values = $config[$key] ?? [];

        if (! is_array($values)) {
            throw self::invalid("ignore.{$key}", 'must be an array of strings');
        }

        foreach ($values as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw self::invalid("ignore.{$key}", 'must contain only non-empty strings');
            }
        }

        return array_values(array_map('trim', $values));
    }

    private static function invalid(string $key, string $problem): \InvalidArgumentException
    {
        return new \InvalidArgumentException("Invalid transaction guard config: [{$key}] {$problem}.");
    }
}
