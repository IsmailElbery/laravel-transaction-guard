# Contributing

Thanks for helping. Bug reports, fixes and small focused features are welcome. For a larger change, please open an issue first so we can agree on the approach.

## Running the tests

```bash
composer install
composer test
```

The default suite uses in-memory SQLite. To also run the MySQL tests:

```bash
TG_MYSQL_HOST=127.0.0.1 TG_MYSQL_DATABASE=transaction_guard TG_MYSQL_USERNAME=root composer test
```

CI runs every supported Laravel and PHP combination, so a pull request may fail on a version you did not test locally. The job name shows which one.

## Pull requests

- **Add a test for every change.** A bug fix should come with a test that fails without the fix.
- **Never put request data in diagnostics.** The URL, headers and body must not appear in log messages, exceptions or events. See [SECURITY.md](SECURITY.md).
- **Keep defaults safe.** A new option must not change the behavior of existing installs unless it is enabled.
- **Add a line under `[Unreleased]` in [CHANGELOG.md](CHANGELOG.md)** describing the change for users.
- Keep pull requests small and focused on one change.

## Reporting a bug

Include the package version, the Laravel and PHP versions, the mode you use (`warn`, `throw`, ...) and the smallest code that reproduces the problem.

Security problems should not be reported as issues. See [SECURITY.md](SECURITY.md).
