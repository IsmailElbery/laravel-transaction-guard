<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode
    |--------------------------------------------------------------------------
    |
    | What to do when a Laravel HTTP client request is about to be sent while
    | a database transaction is open on any already resolved connection.
    |
    |   "auto"  - "warn" in the local environment, "off" everywhere else
    |   "warn"  - write a warning to the log and let the request continue
    |   "throw" - throw UnsafeHttpRequest before the request is sent
    |   "off"   - do nothing
    |
    */

    'mode' => env('TRANSACTION_GUARD_MODE', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Log Channel
    |--------------------------------------------------------------------------
    |
    | The log channel used in "warn" mode. Null uses the application's default
    | channel. Avoid a channel that itself sends logs through Laravel's HTTP
    | client, or a warning could trigger another request.
    |
    */

    'log_channel' => env('TRANSACTION_GUARD_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Ignore
    |--------------------------------------------------------------------------
    |
    | Requests and connections the guard skips entirely: no warning, no event,
    | no exception. Everything is empty by default.
    |
    |   methods      HTTP methods, case-insensitive, e.g. ['GET', 'HEAD']
    |   hosts        Hosts only, case-insensitive. The scheme, port, path and
    |                query are never compared. "*.example.com" matches any
    |                subdomain such as "api.example.com", but not
    |                "example.com" itself.
    |   connections  Database connection names. A transaction open on one of
    |                these is not reported; other connections are still checked.
    |
    */

    'ignore' => [
        'methods' => [],
        'hosts' => [],
        'connections' => [],
    ],

];
