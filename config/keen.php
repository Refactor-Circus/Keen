<?php

declare(strict_types=1);
use RefactorCircus\Keen\Domains\Audit\Events\AuditedPackagesListedActionEvent;
use RefactorCircus\Keen\Domains\Audit\Events\AuditEntriesListedActionEvent;
use RefactorCircus\Keen\Domains\Audit\Events\AuditEntryShownActionEvent;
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
    | failures:       Also record actions that failed, such as
    |                 `product.updating_failed`, with the exception's class
    |                 and never its message (KEEN_RECORD_FAILURES). Off by
    |                 default: every refused or invalid request to an action
    |                 then adds an entry.
    | retention_days: `php artisan keen:prune` deletes entries older than this;
    |                 schedule it. Null keeps entries forever.
    | redact:         Extra field names never written to the log. A list entry
    |                 (`'ssn'`) is redacted in every entry; a model class key
    |                 (`Patient::class => ['diagnosis']`) only in entries about
    |                 that model or a subclass. A dotted name (`contact.phone`)
    |                 matches that path from the root, a plain name any depth.
    |                 Passwords, remember tokens, tokens, client secrets and
    |                 private keys are always redacted, as is anything a
    |                 package redacts (scoped to its own models).
    | ignore:         Package keys (`impex`) or action event classes never
    |                 recorded.
    |
    | The log is append-only and hash-chained: `php artisan keen:verify`
    | reports the first entry that was altered after it was written.
    |
    */

    'enabled' => true,

    'failures' => filter_var(env('KEEN_RECORD_FAILURES', false), FILTER_VALIDATE_BOOLEAN),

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
    | History
    |--------------------------------------------------------------------------
    |
    | Keen serves no other package's history by itself: each package opts in.
    | A package calls Keen::historyRoutes('{key}') inside its own route group,
    | giving `GET {prefix}/history` named `{key}.history.index` behind its
    | own `routes.middleware`, and spreads Keen::historyTools('{key}') into
    | its MCP server's tools, giving `list-{key}-history-tool`. Each is served
    | only while the package's own flag, `{key}.keen.history.routes` or
    | `{key}.keen.history.mcp`, is exactly `true` (absent is off); packages
    | turn them on only for signed-in or staff surfaces.
    |
    | enabled: The host's kill switch: off, no package serves its history
    |          route or tool, whatever its flags (KEEN_HISTORY_ENABLED).
    |
    | Every read needs a signed-in user, even on a package whose own
    | authorization is off; then the package's rule (Keen::authorizeHistory()),
    | the record's policy, the `history` ability or Keen's `view` ability
    | (see Authorization) decides. A package's `{key}.audit.enabled` set to
    | false hides its tool and makes its route answer 404. Keep an
    | authentication middleware such as `auth:api` in a package's
    | `routes.middleware` when it serves its history route.
    |
    | Routes are read once when they load and cached with the application:
    | re-run `php artisan route:cache` after changing these keys.
    |
    */

    'history' => [
        'enabled' => filter_var(env('KEEN_HISTORY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | The JSON API (`keen.entries.*`, `keen.packages.index`) is served under
    | `prefix` behind `middleware`.
    |
    | enabled:    Serve the routes. On by default (KEEN_ROUTES_ENABLED).
    | prefix:     The URL prefix (`api/keen`).
    | middleware: The route middleware. It runs behind Laravel Passport's
    |             `auth:api` by default, so install Passport (`php artisan
    |             passport:install`, the `api` guard on the `passport` driver
    |             in config/auth.php, `HasApiTokens` on the user model). A page
    |             running Passport's CreateFreshApiToken signs its calls in
    |             with the `laravel_token` cookie; scripts send a Passport
    |             access token. To keep another guard, replace `auth:api`
    |             (`['api', 'auth:sanctum']`), but always keep an
    |             authentication middleware here: without one the log is open
    |             to anyone who reaches the routes.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('KEEN_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'api/keen',
        'middleware' => ['api', 'auth:api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP
    |--------------------------------------------------------------------------
    |
    | Keen's MCP server (list, show and record audit entries).
    |
    | web:   Serve it over HTTP at `route`, behind `middleware`. On by default
    |        (KEEN_MCP_WEB_ENABLED). It runs behind Passport's `auth:api`, as
    |        the JSON API; replace it to keep another guard, but always keep
    |        an authentication middleware here.
    | local: Serve it over stdio as `php artisan mcp:start keen` (`handle`).
    |        On only while APP_ENV is `local` (KEEN_MCP_LOCAL_ENABLED).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('KEEN_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/keen',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('KEEN_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'keen',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | enabled: On (the default, KEEN_AUTHORIZATION_ENABLED), the JSON API and
    |          the MCP tools act as the signed-in user and check the policies
    |          below. Off, every signed-in caller passes Keen's ability checks
    |          and may read the whole log and record events; the route
    |          middleware still authenticates them. This is a security
    |          setting: leave it on in production.
    |
    | The bundled policy asks the abilities in `abilities` of the role store
    | (Guardian), or of the Gate without one, which denies an ability nobody
    | defined:
    |
    | - `view`: read the whole log (default `keen.entries.view`).
    | - `view_personal_data`: see entries' IP addresses and user agents
    |   (default `keen.entries.view-personal-data`).
    | - `record`: record events through the API and MCP (default
    |   `keen.entries.record`).
    | - `history`: the Gate ability asked per source (`viewAuditLog` by
    |   default), which every package's history route and tool ask too
    |   before `view`; whoever it allows for a source reads that source's
    |   entries. Null stops asking it.
    |
    | People may always read entries they made or that are about them.
    |
    | `policies` is the policy the Gate uses for each Keen model. Point a model
    | at a class of your own (extending the bundled one, or not) to change who
    | may read or record entries.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('KEEN_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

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
    | Analytics
    |--------------------------------------------------------------------------
    |
    | refactor-circus/spotlight, the suite's analytics, tracks these events
    | for signed-in users when it is installed. Without it, nothing reads
    | this section.
    |
    | enabled: On by default (KEEN_SPOTLIGHT_ENABLED). With Laravel Pennant
    |          this is only the starting value of `keen.spotlight`.
    | events:  The events to track, by class, and the name of each in your
    |          analytics. Each stores the keys of its models and its enums,
    |          numbers and booleans, never text. Remove a line to stop
    |          tracking it, or add any other event of Keen's, such as a
    |          failed one (`...FailedActionEvent`). `spotlight.events` in
    |          Spotlight's own config wins over this list.
    |
    */

    'spotlight' => [
        'enabled' => filter_var(env('KEEN_SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'events' => [
            AuditEntriesListedActionEvent::class => 'Audit Log Viewed',
            AuditEntryShownActionEvent::class => 'Audit Entry Viewed',
            AuditedPackagesListedActionEvent::class => 'Audited Packages Viewed',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cortex
    |--------------------------------------------------------------------------
    |
    | With refactor-circus/cortex installed, Cortex agents can read and record
    | audit entries.
    |
    | enabled: Offer Keen's tools to Cortex. On by default (KEEN_CORTEX_ENABLED).
    | server:  The MCP server whose tools are offered.
    | tools:   Limits which tools are offered (null offers all).
    |
    */

    'cortex' => [
        'enabled' => filter_var(env('KEEN_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'server' => 'keen',
        'tools' => null,
    ],

];
