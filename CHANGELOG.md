# Changelog

All notable changes to this package are documented in this file.

## [0.2.0] - 2026-12-20

### Added

- `ignore` config to skip known-safe calls: HTTP `methods`, request `hosts` (with leading `*.` wildcards) and database `connections`. Empty by default, so existing behavior does not change. Invalid values throw an explicit `InvalidArgumentException`.
- Laravel 13 support (PHP 8.3 – 8.5).
- Laravel 11 support (11.33.2+, PHP 8.2 – 8.4). Laravel 11 is past its security support; see the README.
- PHP 8.4 and 8.5 support for Laravel 12.
- CI matrix covering every supported Laravel and PHP combination, plus a `prefer-lowest` job for each Laravel version.
- Tests on a real MySQL 8 server (rollback, savepoints, `afterCommit`), run in CI and locally when `TG_MYSQL_HOST` is set.
- `UnsafeHttpRequest::location()`, the same `file:line` helper the event already has.
- `SECURITY.md` with private vulnerability reporting, and `CONTRIBUTING.md`.
- `homepage` and `support` links in `composer.json`.

## [0.1.0] - 2026-12-19

### Added

- Listener on Laravel's `RequestSending` event that detects HTTP client requests sent while a database transaction is open on any resolved connection.
- Modes: `auto` (warn locally, off elsewhere), `warn`, `throw`, `off`.
- `UnsafeHttpRequest` exception, thrown before the request is sent, with `method`, `connection` and `depth` properties.
- Configurable log channel for warnings.
- `UnsafeHttpRequestDetected` event, dispatched in `warn` and `throw` modes, so applications can send their own alerts. HTTP calls made by its listeners are not inspected, so they cannot loop.
- Code location (`file:line` of the first frame outside `vendor/`) in the warning, the exception and the event.
- Diagnostics that never include the URL, headers or body.
