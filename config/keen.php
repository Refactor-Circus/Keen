<?php

declare(strict_types=1);
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Domains\Audit\Policies\AuditEntryPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Recording
    |--------------------------------------------------------------------------
    |
    | Keen records every action of every package in the suite from the shared
    | action events, plus the events your application records itself with
    | Keen::record(). Reads (listing, showing) are never recorded.
    |
    | enabled:        Turn recording off without uninstalling Keen. Reading the
    |                 log keeps working.
    | retention_days: `php artisan keen:prune` deletes entries older than this;
    |                 schedule it. Null keeps entries forever.
    | redact:         Extra field names never written to the log. Passwords,
    |                 remember tokens, tokens, client secrets and private keys
    |                 are always redacted, as is anything a package redacts.
    | ignore:         Package keys (`impex`) or action event classes never
    |                 recorded.
    |
    | The log is append-only and hash-chained: `php artisan keen:verify`
    | reports the first entry that was altered after it was written.
    |
    */

    'enabled' => true,

    'retention_days' => 365,

    'redact' => [],

    'ignore' => [],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of Keen's records lives in: `entries` holds the log and
    | `chain` the head of its hash chain. Rename them here before running the
    | migrations; the model, the migration and the hash chain all read these
    | names. A published config that lists only some tables keeps the
    | defaults for the rest.
    |
    */

    'tables' => [
        'entries' => 'keen_entries',
        'chain' => 'keen_chain',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | With authorization on, the JSON API and the MCP tools act as the
    | signed-in user and check the policies below. The bundled policy asks
    | the abilities in `abilities` of the role store (Guardian), or of the
    | Gate without one, which denies an ability nobody defined:
    |
    | - `view`: read the whole log (default `keen.entries.view`).
    | - `view_personal_data`: see entries' IP addresses and user agents
    |   (default `keen.entries.view-personal-data`).
    | - `record`: record events through the API and MCP (default
    |   `keen.entries.record`).
    | - `history`: the Gate ability asked per source (Keystone's
    |   `viewAuditLog`, which every package's history endpoint asks too);
    |   whoever it allows for a source reads that source's entries. Null
    |   stops asking it.
    |
    | People may always read entries they made or that are about them.
    |
    | `policies` is the policy the Gate uses for each Keen model. Point a model
    | at a class of your own (extending the bundled one, or not) to change who
    | may read or record entries.
    |
    */

    'authorization' => false,

    'abilities' => [
        'view' => 'keen.entries.view',
        'view_personal_data' => 'keen.entries.view-personal-data',
        'record' => 'keen.entries.record',
        'history' => 'viewAuditLog',
    ],

    'policies' => [
        AuditEntryModel::class => AuditEntryPolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | The JSON API (`keen.entries.*`, `keen.packages.index`) is served under
    | `prefix` behind `middleware`. Every route needs a signed-in user: the
    | default guard is Laravel Passport's `auth:api`, so install Passport
    | (`php artisan passport:install`, the `api` guard on the `passport`
    | driver in config/auth.php, `HasApiTokens` on the user model). A page
    | running Passport's CreateFreshApiToken signs its calls in with the
    | `laravel_token` cookie; scripts send a Passport access token. To keep
    | another guard, replace `auth:api` here (`['api', 'auth:sanctum']`).
    | Removing the guard leaves the log open to anyone who reaches the
    | routes.
    |
    */

    'routes' => [
        'enabled' => true,
        'prefix' => 'api/keen',
        'middleware' => ['api', 'auth:api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP
    |--------------------------------------------------------------------------
    |
    | web:   Serve Keen's MCP server over HTTP at `route`, behind `middleware`
    |        (Passport's `auth:api` by default, as the JSON API; replace it
    |        to keep another guard). Off by default.
    | local: Serve it over stdio as `php artisan mcp:start {handle}`.
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => false,
            'route' => 'mcp/keen',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => false,
            'handle' => 'keen',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cortex
    |--------------------------------------------------------------------------
    |
    | With refactor-circus/cortex installed, Cortex agents can read and record audit
    | entries. `tools` limits which tools are offered (null offers all).
    |
    */

    'cortex' => [
        'enabled' => true,
        'server' => 'keen',
        'tools' => null,
    ],

];
