# Changelog

All notable changes to this package are documented in this file.

## [0.1.0] - 2026-12-19

### Added

- Listener on Laravel's `RequestSending` event that detects HTTP client requests sent while a database transaction is open on any resolved connection.
- Modes: `auto` (warn locally, off elsewhere), `warn`, `throw`, `off`.
- `UnsafeHttpRequest` exception, thrown before the request is sent, with `method`, `connection` and `depth` properties.
- Configurable log channel for warnings.
- `UnsafeHttpRequestDetected` event, dispatched in `warn` and `throw` modes, so applications can send their own alerts. HTTP calls made by its listeners are not inspected, so they cannot loop.
- Code location (`file:line` of the first frame outside `vendor/`) in the warning, the exception and the event.
- Diagnostics that never include the URL, headers or body.
