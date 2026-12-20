# Laravel Transaction Guard

[![Latest Version on Packagist](https://img.shields.io/packagist/v/ismailelbery/laravel-transaction-guard.svg?style=flat-square)](https://packagist.org/packages/ismailelbery/laravel-transaction-guard)
[![Tests](https://img.shields.io/github/actions/workflow/status/IsmailElbery/laravel-transaction-guard/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/IsmailElbery/laravel-transaction-guard/actions)
[![License](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE.md)

Catch a Laravel HTTP call made while a database transaction is still open — **before** it leaves your application.

## The problem

```php
DB::transaction(function () use ($order) {
    $order->save();

    Http::post('https://sms.example/send', [...]);   // the customer gets the SMS
    Http::post('https://gateway.example/charge', [...]); // the card is charged

    $order->items()->createMany($items); // ...then this write fails
});
```

The database rolls back. The order is gone. The SMS was delivered and the charge went through, and an HTTP call cannot be rolled back. If the transaction is retried (`DB::transaction($callback, attempts: 3)`) or the job is retried, the customer gets the SMS again and can be charged again.

Transaction Guard listens to Laravel's `RequestSending` event and checks every database connection already in use. If one has an open transaction it warns you, or stops the request before it is sent.

## Requirements

| Laravel | PHP |
|---|---|
| 13 | 8.3 – 8.5 |
| 12 | 8.2 – 8.5 |
| 11.33.2+ | 8.2 – 8.4 |

Every combination above runs in CI, including the lowest supported release of each Laravel version.

> **Laravel 11** is past the end of its security support, and every Laravel 11 release has open security advisories. The package works on it and stays tested there, as a convenience for applications that cannot upgrade yet, but support may be dropped in a future major version. Upgrading Laravel is the real fix.

## Installation

```bash
composer require --dev ismailelbery/laravel-transaction-guard
```

Installing it as a dev dependency fits the default `auto` mode, which is off outside `local`. If you want `warn` mode (or alerts) in staging or production, install it without `--dev`.

The service provider is auto-discovered. Optionally publish the config:

```bash
php artisan vendor:publish --tag="transaction-guard-config"
```

## Configuration

| Mode | Behavior |
|---|---|
| `auto` (default) | `warn` in the `local` environment, `off` everywhere else |
| `warn` | Write a warning to the log; the request still goes out |
| `throw` | Throw `Elbery\TransactionGuard\UnsafeHttpRequest` **before** the request is sent |
| `off` | Do nothing |

```dotenv
TRANSACTION_GUARD_MODE=warn
TRANSACTION_GUARD_LOG_CHANNEL=single   # optional, defaults to your default channel
```

Run `php artisan config:clear` (or `config:cache`) after changing these.

A warning looks like this:

```
HTTP POST during open transaction (connection=mysql, depth=1) at app/Services/SmsService.php:42. Move the call after commit.
```

The location is the first line of **your** code in the call stack (frames in `vendor/` are skipped), so it points at the `Http::post(...)` call, not at Laravel's internals.

The message contains only the HTTP method, the connection name, the transaction depth and the code location. The URL, headers and body are **never** included: they can carry tokens, API keys and personal data. `UnsafeHttpRequest` also exposes `$method`, `$connection`, `$depth`, `$callerFile` and `$callerLine` as read-only properties, and the same `location()` helper as the event. (The names differ from the event's `file` and `line` because PHP's `Exception` already defines those, for where the exception was thrown.)

## Ignoring known-safe calls

Some calls inside a transaction are acceptable, such as a read-only lookup on an internal service. Skip them in `config/transaction-guard.php`. An ignored call produces no warning, no event and no exception.

```php
'ignore' => [
    'methods' => ['GET', 'HEAD'],
    'hosts' => ['rates.internal.test', '*.example.com'],
    'connections' => ['logs'],
],
```

| Key | Matches |
|---|---|
| `methods` | HTTP methods, case-insensitive |
| `hosts` | The request's host only, case-insensitive. The scheme, port, path and query are never compared. `*.example.com` matches any subdomain (`api.example.com`, `a.b.example.com`) but not `example.com` itself; list both if you want both. A wildcard is only allowed as a leading `*.`. |
| `connections` | Database connection names, exact match. A transaction open on an ignored connection is not reported, but the other connections are still checked. |

Everything is empty by default. An invalid value, such as a string instead of an array or a pattern like `api.*.com`, throws an `InvalidArgumentException` on the first HTTP request instead of being silently ignored.

Ignoring `GET` is a trade-off: a read-only request cannot charge a card twice, but it still keeps the transaction, and its locks, open for as long as the remote service takes to answer.

If you published the config file before v0.2, add the `ignore` section yourself. Without it, nothing is ignored.

## Getting notified

In `warn` and `throw` modes the guard dispatches `Elbery\TransactionGuard\Events\UnsafeHttpRequestDetected` before it logs or throws. It carries `method`, `connection`, `depth`, `mode`, `file`, `line` and a `location()` helper, and never the URL, headers or body.

The package does not send mail or SMS itself. You decide where alerts go.

**Simplest: send the warning to a log channel you already watch.** For example, Laravel's `slack` log channel (it posts through Monolog, not through Laravel's HTTP client):

```dotenv
TRANSACTION_GUARD_LOG_CHANNEL=slack
```

**Custom: listen to the event.** For example, mail the team at most once per hour for each code location:

```php
use Elbery\TransactionGuard\Events\UnsafeHttpRequestDetected;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

// In AppServiceProvider::boot()
Event::listen(function (UnsafeHttpRequestDetected $event) {
    $key = 'transaction-guard:'.$event->location();

    if (RateLimiter::tooManyAttempts($key, 1)) {
        return; // already reported this line recently
    }
    RateLimiter::hit($key, 3600);

    Mail::raw(
        "HTTP {$event->method} inside a transaction at {$event->location()}",
        fn ($message) => $message->to('dev-team@example.com')->subject('Transaction guard'),
    );
});
```

Keep these points in mind when writing a listener:

- **It runs while the transaction is still open,** before the request is sent, so keep it fast.
- **Always rate-limit.** Without that, one bad line inside a loop or a busy endpoint sends hundreds of alerts.
- **HTTP calls made by the listener are not inspected,** so an alert sent through Laravel's HTTP client (Slack webhook, SMS API) cannot trigger the guard again.
- **Beware queued notifications with the `database` queue driver.** The job row is written inside the same transaction: if that transaction rolls back, the alert disappears with it. Send synchronously, or use a queue that is not on the same database connection (e.g. Redis).

## Using it in tests

Opt into `throw` mode in focused tests so an unsafe call fails the test:

```php
public function test_order_placement_does_not_call_out_inside_a_transaction(): void
{
    config(['transaction-guard.mode' => 'throw']);
    Http::fake();

    $this->post('/orders', [...])->assertCreated();

    Http::assertSentCount(1);
}
```

> **Do not combine `throw` mode with `RefreshDatabase` or `DatabaseTransactions`.** They wrap the whole test in a transaction, so every HTTP call would look unsafe. Keep `auto` (which is `off` in `testing`) for those tests and use `throw` only in tests without that wrapper.

## The fix

Move the call after commit:

```php
DB::transaction(function () use ($order, $items) {
    $order->save();
    $order->items()->createMany($items);

    DB::afterCommit(function () use ($order) {
        Http::post('https://sms.example/send', ['order_id' => $order->id])->throw();
    });
});
```

If the transaction rolls back, the callback never runs. Dispatching a queued job with `->afterCommit()` works the same way.

`afterCommit` is not a delivery guarantee: a failed HTTP call cannot undo the saved order, and a process crash can lose the callback. For durable delivery, write an *outbox* record in the same transaction, process it with retries, and send a stable idempotency key (for example `order-{id}-sms`) so the provider ignores duplicates. That workflow is outside this package.

## What it covers, and what it doesn't

**Covered:** synchronous requests made through Laravel's HTTP client (`Http::get/post/...`), including `GET`, on any database connection already resolved when the request is sent.

**Not covered:**

- SDKs that call Guzzle or cURL directly instead of Laravel's `Http` client (many payment and SMS SDKs)
- Raw PDO transactions started outside Laravel's connection
- Mail, notifications and queued jobs
- Side effects made with no open transaction, such as a job that sends an SMS and is then retried after a failure. Use idempotency keys for that case.
- Automatic fixes: the guard reports, you move the call.

**Conservative by design:** a warning means an HTTP attempt overlapped an open transaction. The guard cannot tell whether the request changed remote state; a read-only `GET` only prolongs locks. The open transaction might also be on an unrelated connection. When several connections have open transactions, the first one found is reported.

## Testing

```bash
composer test
```

The suite includes a real-transport check: it starts PHP's built-in web server and asserts that it receives zero requests in `throw` mode inside a transaction and one request outside.

The tests use in-memory SQLite. A second set runs on a real MySQL server, covering real rollbacks, savepoints and `afterCommit`. It is skipped unless `TG_MYSQL_HOST` is set:

```bash
TG_MYSQL_HOST=127.0.0.1 TG_MYSQL_DATABASE=transaction_guard TG_MYSQL_USERNAME=root composer test
```

`TG_MYSQL_PORT` and `TG_MYSQL_PASSWORD` are also read. CI runs this set against MySQL 8 on every push.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
