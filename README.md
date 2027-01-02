<p align="center">
    <img src="art/icon.png" width="160" alt="Keen icon">
</p>

# Keen

A tamper-evident audit log for every package of the Refactor Circus suite, and for your application's own events, served as a JSON API and MCP tools.

Install Keen and every action of every suite package (Atrium, Cortex, Impex, PennantPlus, Polycart, Roster, Showroom) is recorded: who did it, to which record, through which surface (`atrium`, `http`, `mcp`, `cortex`, `cli`, `code`), and which fields changed. Each package announces its actions through the shared action events of [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), and Keen listens.

Keen owns the suite's audit seams: the audit hooks, the `Auditable` and `UnauditedActionEvent` contracts, the audit trail and history authorization. A package that registers audit hooks, emits `Auditable` or `UnauditedActionEvent` events, or sets a history rule must require refactor-circus/keen; one that only announces its actions needs Keystone alone. Upgrading from 2.x? See [UPGRADE.md](UPGRADE.md).

- **Append-only and hash-chained.** Each entry's hash covers the one before it, so editing or removing any entry breaks the chain. `php artisan keen:verify` finds the first altered entry.
- **Secrets never reach the log.** Passwords, tokens, client secrets and private keys are redacted everywhere, as is anything a package or your config names, scoped to the models it was named for; a redacted field still shows that it changed.
- **A JSON API and MCP.** Read and record entries over the JSON API or the MCP server (and so from Cortex agents). Keen ships no Blade screens: a front end reads the log through the committed OpenAPI document and the generated TypeScript client `@refactor-circus/keen-client`.
- **Every package can serve its own history.** A package opts in with two building blocks: `Keen::historyRoutes()` adds `GET {prefix}/history` to its own route group and `Keen::historyTools()` adds `list-{key}-history-tool` to its own MCP server, both showing that package's own entries, behind the package's `{key}.keen.history.*` flags. Keen injects nothing into other packages. `GET {prefix}/packages` lists the packages whose history the caller may read (see "Package history").
- **Atrium v2 is the optional UI.** Keen ships its own [Atrium](https://github.com/Refactor-Circus/Atrium) v2 front-end module: the audit log pages, every package's History page, section and Activity tab, read from this API. It is JavaScript only, prebuilt in `dist/atrium/` and declared in `composer.json` under `extra.atrium`; Atrium v2 finds it and loads it once the keen integration is active (configured under Atrium's `atrium.integrations.keen` keys). Keen does not require Atrium, and has no Atrium PHP.

## Installation

```bash
composer require refactor-circus/keen
php artisan passport:install
php artisan vendor:publish --tag="keen-migrations"
php artisan migrate
```

Keen never runs its migrations from the package: publish them into your application's `database/migrations`, then migrate. Set any custom table names under `keen.tables` (see below) before you migrate.

Keen's JSON API and MCP route are signed in through [Laravel Passport](https://laravel.com/docs/passport), which Keen requires: their default middleware is `['api', 'auth:api']`. Finish Passport's install as its docs say:

1. `php artisan passport:install` writes the keys and the OAuth tables;
2. give the `api` guard the `passport` driver in `config/auth.php`: `'api' => ['driver' => 'passport', 'provider' => 'users']`;
3. add `Laravel\Passport\HasApiTokens` (and the `OAuthenticatable` contract) to your user model.

Atrium 2.1's page runs Passport's `CreateFreshApiToken`, so Keen's Atrium module calls the API with Passport's `laravel_token` cookie and nothing more to configure. Scripts and other origins send a Passport access token in the `Authorization` header. To keep another guard, set it in a published config: `'middleware' => ['api', 'auth:sanctum']` under `keen.routes` (and `keen.mcp.web`).

Publish the config to change it:

```bash
php artisan vendor:publish --tag=keen-config
```

The log lives in `keen_entries`, with the head of its hash chain in `keen_chain`. To use other names, set them under `keen.tables` (`entries`, `chain`) before running the migrations; a published config that lists only some keeps the defaults for the rest:

```php
'tables' => [
    'entries' => 'audit_entries',
    'chain' => 'audit_chain',
],
```

Schedule pruning if you keep a retention period (365 days by default):

```php
Schedule::command('keen:prune')->daily();
```

### Failed actions

An action that throws announces it with a failed event (Keystone's `ActionFailedEvent`). Keen leaves failures out of the log by default, since every refused or invalid call would add an entry. Set `keen.failures` (`KEEN_RECORD_FAILURES=true`) to record them, as `product.updating_failed` with the record, who tried, and the exception's class under `context.exception`. The exception's message and the action's input are never recorded.

An entry written inside a transaction of the caller's own is rolled back with it.

## Recording your own events

Package actions are recorded on their own. Record your application's events with the facade; they are stored with source `app`, so they can never pass for an entry a package made:

```php
use RefactorCircus\Keen\Facades\Keen;

Keen::record('invoice.paid')
    ->on($invoice)            // the record it happened to
    ->in($organization)       // optional scope, for reading the log per tenant
    ->by($user)               // defaults to the signed-in user
    ->with(['amount' => 100]) // context
    ->changes(['status' => ['open', 'paid']])
    ->save();
```

Recorded inside a database transaction, the entry is appended to the chain once the transaction commits, so the chain is never locked for the rest of your transaction; until then `save()` returns the entry unsaved (`exists` is false, no id or hash yet) and fills it in on commit. If the transaction rolls back, the entry is never written. Package actions' entries already come after the commit.

A package of the suite recording one of its own events adds `->source('polycart')` (a registered package key), so the entry shows in that package's history. The JSON API and MCP always record as `app`.

## Reading the log

| Surface | Read | Record |
|---|---|---|
| JSON API (`keen.routes`) | `GET api/keen/entries`, `GET api/keen/entries/{id}`, `GET api/keen/packages` | `POST api/keen/entries` |
| MCP (`keen.mcp`) | `list-audit-entries-tool`, `show-audit-entry-tool`, `list-audited-packages-tool` | `record-audit-event-tool` |

Both surfaces are on by default. The shared sections of `config/keen.php` follow the suite's pattern:

| Key | Default | Env |
|---|---|---|
| `keen.routes.enabled` | `true` | `KEEN_ROUTES_ENABLED` |
| `keen.mcp.web.enabled` (served at `mcp/keen`, behind `['api', 'auth:api']`) | `true` | `KEEN_MCP_WEB_ENABLED` |
| `keen.mcp.local.enabled` (`php artisan mcp:start keen`) | `true` only while `APP_ENV=local` | `KEEN_MCP_LOCAL_ENABLED` |
| `keen.authorization.enabled` | `true` | `KEEN_AUTHORIZATION_ENABLED` |
| `keen.cortex.enabled` | `true` | `KEEN_CORTEX_ENABLED` |
| `keen.history.enabled` (kill switch for every package's history route and tool, see "Package history") | `true` | `KEEN_HISTORY_ENABLED` |

The JSON API and web MCP run behind Passport's `auth:api` by default; whatever guard you use, keep an authentication middleware in `keen.routes.middleware` and `keen.mcp.web.middleware`. The top-level `keen.enabled` still turns recording off.

The JSON API's routes are `keen.entries.index`, `keen.entries.show`, `keen.entries.store` and `keen.packages.index`, under `keen.routes.prefix` (`api/keen` by default) with the `keen.routes.middleware` (`['api', 'auth:api']`, see "Installation").

Filters: `source` (a package key or `app`), `action` (exact, or a prefix ending in `.`), `subject_type` + `subject_id`, `actor_type` + `actor_id`, `scope_type` + `scope_id`, `since`, `until`. With its type, `subject_id` or `scope_id` may be the record's route key (such as an organization's slug, which Atrium screens pass) or its key: Keen looks the type's model up by route key, then matches the key entries store; an unknown type or record is matched as given. Listings are cursor paginated: pass `per_page` (up to 100) and the previous page's next cursor (`meta.next_cursor`) as `cursor`.

## Audited packages: `GET {prefix}/packages`

`GET {prefix}/packages` (route `keen.packages.index`, default `GET /api/keen/packages`) lists the packages whose history the caller may read, so a front end can build a per-package History nav without knowing the suite:

```json
{
    "data": [
        {"key": "polycart", "label": "Polycart"},
        {"key": "roster", "label": "Roster"}
    ]
}
```

A package is listed while it is registered with refactor-circus/keystone, `Keen::audits()` is true for it and the caller may read its whole history (its `Keen::authorizeHistory()` rule, else `viewAuditLog`, else `keen.entries.view`; see "Package history"). Keen itself and the application's `app` source are never listed. The list is sorted by label, then key, and is not paginated. A guest gets 401 from `auth:api`, and from Keen too while `keen.authorization.enabled` is on (the default).

The MCP tool `list-audited-packages-tool` answers the same items as structured content. Each package's own entries come from its `GET {package prefix}/history` endpoint and `list-{key}-history-tool` tool when the package serves them, or from `GET {prefix}/entries?source={key}`.

## Package history

Keen serves no other package's history by itself. A package opts in, surface by surface, with two building blocks, and a host keeps one kill switch:

- `Keen::historyRoutes('{key}')`, called inside the package's own API route group, registers `GET {prefix}/history`, route `{key}.history.index`, under its `routes.prefix` and behind its `routes.middleware`. Keep an authentication middleware such as `auth:api` in the `routes.middleware` of a package that serves it.
- `Keen::historyTools('{key}')` returns `list-{key}-history-tool` for the package's own MCP server (or `[]`), with the same filters, the same authorization and the same answer as structured content.

Each is served only while the package's own flag is exactly `true`: `{key}.keen.history.routes` for the route, `{key}.keen.history.mcp` for the tool. An absent flag, or any value but the boolean `true`, is off. `Keen::servesHistory('{key}', 'routes')` (or `'mcp'`) reads them, together with the host's `keen.history.enabled`. Turn the flags on only for signed-in or staff surfaces; a public package (an endpoint with authorization off and no authentication middleware) leaves them off.

A package wires them up like this:

```php
// config/billing.php: on for a staff API
'keen' => [
    'history' => [
        'routes' => filter_var(env('BILLING_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
        'mcp' => filter_var(env('BILLING_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
    ],
],

// The package's routes file, loaded into its API group with $this->loadApiRoutesFrom(...)
use RefactorCircus\Keen\Facades\Keen;

Keen::historyRoutes('billing');

// The package's MCP server
use Laravel\Mcp\Server\ServerContext;
use RefactorCircus\Keen\Facades\Keen;

public function createContext(): ServerContext
{
    $this->tools = [...self::TOOLS, ...Keen::historyTools('billing')];
    // Behind tool search: $this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('billing')]];

    return parent::createContext();
}
```

Both answer the package's entries, newest first, cursor paginated:

```json
{
    "data": [
        {
            "id": 42,
            "source": "showroom",
            "action": "product.updated",
            "surface": "web",
            "actor": {"id": 1, "label": "Ada Lovelace"},
            "subject": {"type": "product", "id": "7", "label": "Desk lamp"},
            "changes": {"price": [10, 12]},
            "context": {},
            "created_at": "2026-12-09T10:00:00+00:00"
        }
    ],
    "next_cursor": null
}
```

Filters: `subject_type` with `subject_id` for one record's history (one without the other is a 422), `action`, `per_page`, and the previous page's `next_cursor` as `cursor`. A guest gets 401 and a refused caller 403 (the tool answers `Unauthorized.`). While no audit log is available the route answers 404 `{"message": "No audit log is available."}`; while the package's `{key}.audit.enabled` is off, 404 `{"message": "Auditing is turned off for this package."}`, and `Keen::historyTools()` returns no tool. The tool answers the same messages as errors.

| Key | Default | Does |
|---|---|---|
| `keen.history.enabled` | `true` (`KEEN_HISTORY_ENABLED`) | The host's kill switch: off, no package serves its history route or tool |
| `{key}.keen.history.routes` | off unless the package sets it | The package serves its history route |
| `{key}.keen.history.mcp` | off unless the package sets it | The package offers its history tool |

A package's own `{key}.routes.enabled` set to false serves no route. `keen.routes.enabled` turns off Keen's own JSON API only, never other packages' history routes.

History routes are cached with the application: `Keen::historyRoutes()` reads `keen.history.*` and the package's flags when the routes load, so a cached route file ignores later changes to them. Re-run `php artisan route:cache` after changing `keen.history.*`, a package's flags, or registering a package. The tool is decided again on every request.

### Who may read a package's history

The first of these that applies decides, for the route and the tool alike:

1. A guest is always refused, whatever the package's authorization (`{key}.authorization.enabled`), rule or abilities say.
2. The package's own rule, set with `Keen::authorizeHistory()`. Only `true` allows.
3. For one record's history, when the record's model has a policy: `view` on the record, or `viewAny` on its class once the record is gone.
4. The Gate ability `keen.abilities.history` names (`viewAuditLog` by default; null or `''` skips it), asked with the package key, when the Gate defines it.
5. Keen's `view` ability (`keen.abilities.view`, default `keen.entries.view`), through Keystone's `Permissions`.

One record whose model has no policy is decided like the whole history, by steps 4 and 5, even while the package's authorization is off. So without a rule or a `viewAuditLog` definition, reading a package's whole history needs `keen.entries.view`. A package that guards its API with its own permission usually gives its history the same rule, from its service provider's `boot()`:

```php
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Keen\Facades\Keen;

public function boot(): void
{
    Keen::authorizeHistory('showroom', fn (?Authenticatable $user, Model|string|null $subject): bool => $user?->can('showroom.products.view') === true);
}
```

The rule gets the signed-in user and the subject asked about: a model, its class once the model is gone, or null for the whole history. A later call replaces the package's rule, and the package need not be registered yet. `Keen::decidesHistory($package)` tells whether a package has a rule, and `Keen::allowsHistory($package, $user, $subject)` asks it (true without one).

`Keen::audits($package)` (a `Package` or a registered key; an unknown key throws Keystone's `UnknownPackageException`) is true while the package's `keen` feature is on (without Pennant its `{key}.audit.enabled`, on by default) and the bound audit trail is available. Ask it on every request. In a service provider ask `Keen::mayAudit($package)` instead: it runs no query, and with Pennant it is true even while the flag is off, so a package's labels and redactions are in place whenever the flag is turned on. Keen binds its own trail; to switch reading off, bind `RefactorCircus\Keen\Audit\NullAuditTrail` to `RefactorCircus\Keen\Audit\Contracts\AuditTrail`.

## OpenAPI and TypeScript client

`openapi.json`, at the root of the repository, describes the JSON API as an OpenAPI 3.1 document (`info.version` `2.1.0`). Its paths (`/entries`, `/entries/{entry}`, `/packages`) are relative to a server ending in `/api/keen`, so point your tools at your own `keen.routes.prefix` URL.

`client/` holds `@refactor-circus/keen-client`, a typed [openapi-fetch](https://openapi-ts.dev/openapi-fetch/) client generated from that document. It is not published to a registry: install it as a git dependency on the release tag. npm can't install a subfolder of a git repository, so use pnpm with its `path:` option:

```bash
pnpm add "@refactor-circus/keen-client@github:Refactor-Circus/Keen#v2.1.0&path:/client"
```

The package ships its built `dist/`, so it needs no build step. Create a client with the URL of your `keen.routes.prefix`; it assumes no prefix of its own:

```ts
import { createKeenClient, type AuditEntry, type AuditedPackage } from '@refactor-circus/keen-client';

const keen = createKeenClient({ baseUrl: 'https://app.test/api/keen' });

const { data: packages } = await keen.GET('/packages');
const { data: entries } = await keen.GET('/entries', {
    params: { query: { source: 'roster', per_page: 25 } },
});
```

It also exports `KeenClient`, `paths`, `components`, `AuditEntry` and `AuditedPackage`.

When the API changes, regenerate the document and the client together (this needs Node and npm):

```bash
composer client:generate
```

It exports `openapi.json` with Scramble against the Testbench workbench, runs `npm --prefix client ci` and `npm --prefix client run generate` (`openapi-typescript` and `tsc`), and writes `client/openapi.sha256`. Commit all of it. `composer test` fails, naming `composer client:generate`, when a fresh export differs from `openapi.json` or the stamp does not match it, and the `client` CI job fails when the regenerated files differ from the committed ones.

## Authorization

**Security note.** By default `keen.routes.enabled` is on and `keen.authorization.enabled` is on, so a fresh install serves the log to people signed in through Passport's `auth:api`, and each of them reads only what Keen's policy allows. Turning `keen.authorization.enabled` off (`KEEN_AUTHORIZATION_ENABLED=false`) lets every signed-in caller read the whole log, personal data included, and record events; authentication from the route middleware still applies. If you replace `auth:api` in `keen.routes.middleware` or `keen.mcp.web.middleware`, keep an authentication middleware there: without one the log is open to anyone who reaches the routes.

```php
'authorization' => [
    'enabled' => filter_var(env('KEEN_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
],
```

A config published from v2.0 with a plain `'authorization' => false` is still read (as off); change it to the array above.

With `keen.authorization.enabled` on, every surface acts as the signed-in user and asks the policy in `keen.policies`. The bundled policy checks Keen's abilities through Keystone's `Permissions`: a role store such as Guardian answers them, and without one the Gate does, so an ability nobody defined is denied.

### Permissions

| Ability | Allows | Granted to |
| --- | --- | --- |
| `keen.entries.view` | Read the whole audit log, from every source (`GET entries`, `GET entries/{id}`, `list-audit-entries-tool`, `show-audit-entry-tool`). | `admin` |
| `keen.entries.view-personal-data` | See entries' `ip` and `user_agent`. | `admin` |
| `keen.entries.record` | Record events (`POST entries`, `record-audit-event-tool`). | `admin` |

"Granted to" is the built-in role a role store seeds with the ability. The log is append-only, so there is no delete ability (pruning is the `keen:prune` command); `member` gets none, because members read the entries that concern them without one. Everyone may always read the entries they made or that are about them, without `ip` and `user_agent` unless they hold `keen.entries.view-personal-data`.

Reading also follows each source's history rule: whoever the Gate's `viewAuditLog` ability (Keen's `History::ABILITY`, which every package's history endpoint and tool asks too) allows for a source reads that source's entries in Keen. It receives the source key, or null for the whole log, and only an application or package definition (Roster defines it as `roster.audit.view` when you do not) or a `Gate::before` allows it.

With Guardian, run `php artisan guardian:sync-permissions` to create the permissions and grant them to your roles. Without a role store, define them on the Gate:

```php
Gate::define('keen.entries.view', fn (User $user) => $user->isAuditor());
Gate::define('keen.entries.view-personal-data', fn (User $user) => $user->isAuditor());
Gate::define('keen.entries.record', fn (User $user) => $user->isAdmin());
Gate::define('viewAuditLog', fn (User $user, ?string $source) => $source !== null && $user->owns($source));
```

`keen.abilities` names the ability each check asks (`view`, `view_personal_data`, `record`, and `history` for the per-source Gate ability; null turns that one off), so you can point them at abilities you already have.

To change the rules outright, point the model at a policy of your own in `keen.policies` (extending the bundled one, or not):

```php
'policies' => [
    AuditEntryModel::class => App\Policies\AuditPolicy::class,
],
```

## How packages shape their entries

Packages teach Keen about their models through Keen's `AuditHooks`, from their service provider's `boot()`. A package that does requires refactor-circus/keen:

```php
use RefactorCircus\Keen\Audit\AuditHooks;

app(AuditHooks::class)
    ->label(RoleModel::class, fn (RoleModel $role) => $role->name)
    ->snapshot(RoleModel::class, fn (RoleModel $role) => ['permissions' => $role->permissions->pluck('name')->all()])
    ->context(fn (object $event, ?Model $subject) => ['impersonator' => ...])
    ->scope(fn (object $event, array $models, ?Model $subject) => $models['organization'] ?? null)
    ->redactFor(RoleModel::class, 'invite_email', 'settings.webhook_url')
    ->redactEverywhere('signing_key');
```

### Redaction

Redaction is scoped to the subject, so one package never hides another package's data:

- `redactFor(Model::class, ...$fields)` hides those fields only in entries about a model of that class or a subclass: its snapshots (and so the `changes` of its diffs), and the `changes` and `context` of every entry whose subject it is, including entries recorded with `Keen::record()` or the JSON API whose `subject_type` names the class or its morph alias. Use it for your own models' personal data.
- `redactEverywhere(...$fields)` hides those fields in every entry, whatever its subject. Use it only for names that are secret wherever they appear, such as credentials.

There is no `redact()`: Keen 4 removed it (see UPGRADE.md).

A plain name (`email`) matches that key at any depth; a dotted name (`settings.webhook_url`) matches only that path from the root of the snapshot, `changes` or `context`. A redacted field is kept as a hash, so the entry still shows that it changed, as `[redacted]` on both sides. Passwords, remember tokens, `token`, `token_hash`, `client_secret`, `private_key` and `secret` are always redacted everywhere.

An application redacts through `keen.redact`: a list entry applies everywhere, a model class key only to that class:

```php
'redact' => [
    'signing_key',
    App\Models\Patient::class => ['diagnosis', 'contact.phone'],
],
```

An action event can also name its subject and context itself by implementing Keen's `Auditable`, when Keen's guess (the first model among the event's public properties) is wrong:

```php
use RefactorCircus\Keen\Audit\Contracts\Auditable;

final class RoleAssignedActionEvent implements Auditable
{
    public function __construct(public readonly User $user, public readonly RoleModel $role) {}

    public function auditSubject(): ?Model
    {
        return $this->user;
    }

    public function auditContext(): array
    {
        return ['role' => $this->role->name];
    }
}
```

The events of a step that runs once per row of a larger job, such as applying one import row, implement `RefactorCircus\Keen\Contracts\UnauditedActionEvent` and are not recorded: the job's own start and finish are. Read events implement Keystone's `ReadActionEvent` and are never recorded either.

## Moving from Roster's audit log

Roster kept its own audit log before Keen. Copy it across once, in order, into Keen's chain:

```bash
php artisan keen:import-roster
```

Entries are appended in chunks of 500 (`AuditLog::appendMany()`: one chain lock and one bulk insert per chunk), so their model events do not fire.

## Commands

| Command | Does |
|---|---|
| `keen:verify` | Checks the hash chain and reports the first altered entry |
| `keen:prune {--days=}` | Deletes entries older than `keen.retention_days` |
| `keen:import-roster` | Copies Roster's pre-Keen audit log into Keen |

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/keen.php` | Default | What it covers |
|---|---|---|---|
| `keen.api` | `routes.enabled` | on | The JSON API |
| `keen.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `keen.cortex` | `cortex.enabled` | on | Offering the MCP server and its tools to agents, with Cortex installed. One value for everyone |
| `keen.spotlight` | `spotlight.enabled` | on | Tracking who reads the audit log with Spotlight, when it is installed |

`Feature::for(null)->activate('keen.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('keen.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it.

A package that serves its own history holds the flags for it, and declares them on its own definition:

```php
return Package::make('billing', __NAMESPACE__)
    ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
    ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true);
```

Its auditing is the `keen` feature, declared the same way with `audit.enabled` as its config switch. Turn off the flag `billing.keen` and Keen records nothing of that package's and serves none of its history, until it is turned on again. It has one value for everyone:

```php
    ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
```

A flag can stop a package's audit trail, so decide who may change it. An action that was under way when its package's flag went off is still recorded.

Keen defines no flag for another package. It asks these three when they are declared, and reads `{key}.keen.history.routes`, `{key}.keen.history.mcp` and `{key}.audit.enabled` from the config when they are not. `keen.history.enabled` stays a config switch above both: off, no history is served whatever the flags say. So do `keen.authorization.enabled` and `keen.enabled`, which turns all recording off.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `keen.spotlight.events` are tracked for signed-in users: reading the audit log, one entry, or the list of audited packages. Recording an entry is not among them, since the log already holds it. Keen does not require Spotlight.

## Testing

```bash
composer test
```

`composer test` runs static analysis, the formatting check, type coverage and the Pest suite. It needs no Node: its OpenAPI test compares a fresh Scramble export with the committed `openapi.json`, and `client/openapi.sha256` with that file. Run `composer client:generate` when it asks you to.

In your own application's tests, sign in to the `api` guard before calling Keen's API: `$this->actingAs($user, 'api')`, or `Passport::actingAs($user)` for a user with `HasApiTokens`.

## The Atrium module

The module's Vue sources live in `atrium/` (not part of the Composer archive); the built `dist/atrium/` is committed, so hosts never run Node. It is built against Atrium 2.1's SDK (shared API `2.0`, recorded in `dist/atrium/build.json`), so it needs Atrium 2.1: Atrium 2.0 refuses it. After changing it, rebuild with pnpm and commit both:

```bash
cd atrium
pnpm install
pnpm typecheck && pnpm test && pnpm build
```

`composer test` fails when `dist/atrium/build.json` no longer matches the sources, and the `ui` CI job rebuilds and fails when the result differs from the committed build.

The module's components compose Nuxt UI, as Atrium's own do; a guard test (`atrium/test/nuxt-ui-guard.test.ts`) enforces it.

What Keen adds to Atrium is declared in a static JSON manifest, `atrium/src/integration.json` (no PHP): its feature flag, the "Audit log" and live "History" nav items, the screens `keen.entries`, `keen.entry` and `keen.history`, the `keen.history` History section on every package's screens (config `history`) and the `keen.activity` Activity tab on detail screens (config `history.tabs`). Its `$config` values read Atrium's `atrium.integrations.keen.*` keys, with the manifest's defaults. To change it, edit `atrium/src/integration.json` and rebuild: `pnpm build` validates it against the SDK's schema and writes `dist/atrium/integration.json`, which `composer.json` declares as `extra.atrium.integration`. `pnpm test` checks that every screen, hook section and tab, and live resolver it declares is registered by the module.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
