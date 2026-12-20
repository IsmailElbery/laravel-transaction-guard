# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 0.2.x | ✅ |
| < 0.2 | ❌ |

Fixes are released for the latest minor version only.

## Reporting a vulnerability

Please **do not open a public issue**. Report it privately through GitHub:

**[Report a vulnerability](https://github.com/IsmailElbery/laravel-transaction-guard/security/advisories/new)**

Include the package version, the Laravel and PHP versions, and the smallest code that reproduces the problem. You will get a first answer within 7 days. Once a fix is released, the advisory is published with credit to you, unless you prefer to stay anonymous.

## What counts as a vulnerability here

This package reads every outgoing HTTP request in your application. Its main security promise is that **the URL, headers and body of a request never reach a log message, an exception or an event**, because they can carry tokens, API keys and personal data.

For example, these are security issues:

- Any part of a request URL, header or body appearing in a warning, in `UnsafeHttpRequest` or in `UnsafeHttpRequestDetected`
- A way to make the guard send, block or alter a request it should not touch

Known Laravel 11 advisories are not issues in this package. Laravel 11 is past its security support; see the README.
