---
name: keen-development
description: >
  Record and read the Refactor Circus suite's audit log with refactor-circus/keen, a JSON API plus MCP tools: application
  events through Keen::record(), per-package history, the audited packages endpoint, the OpenAPI document and the
  @refactor-circus/keen-client TypeScript client, AuditHooks, authorization abilities, and the keen:verify / keen:prune commands.
license: MIT
metadata:
  author: Jay Fletcher
---

# Keen

Use this skill when a Laravel application uses `refactor-circus/keen`, the audit log of the Refactor Circus package suite. Keen is a JSON API plus MCP tools with no Blade screens; Atrium v2 is the optional UI. Keen ships its own Atrium front-end module (JS only, prebuilt in `dist/atrium/`, declared in `composer.json` `extra.atrium`), which Atrium 2.1 or later loads (it is built for shared API `2.0`; Atrium 2.0 refuses it); it is configured under Atrium's `atrium.integrations.keen` keys.

## What Keen records on its own

- Every action of every installed suite package, from refactor-circus/keystone's shared action events. Reads are skipped. Model lifecycle events (`ModelLifecycleEvent`, including `AuditEntryModel`'s own `AuditEntry{Hook}Event`s) and Keen's own actions are not recorded.
- Each entry: `source` (package key or `app`), `action` (`product.updated`), actor, subject, optional scope, `surface` (`atrium`, `web`, `api`, `mcp`, `cortex`, `cli`, `code`), `changes` as `field => [old, new]`, `context`, and a hash chained to the previous entry.

## Record the application's own events

```php
use RefactorCircus\Keen\Facades\Keen;

Keen::record('invoice.paid')->on($invoice)->in($organization)->with(['amount' => 100])->save();
```

Action names are dotted and lower case. Application entries always have source `app`.

## Read history

- JSON (prefix `keen.routes.prefix`, default `api/keen`): `GET api/keen/entries` (filters `source`, `action`, `subject_type`, `subject_id`, `actor_type`, `actor_id`, `scope_type`, `scope_id`, `since`, `until`, `cursor`, `per_page`), `GET api/keen/entries/{id}`, `POST api/keen/entries`.
- Audited packages: `GET api/keen/packages` (route `keen.packages.index`) answers `{"data": [{"key", "label"}]}`, the registered packages that audit and whose history rule lets the caller read them, sorted by label then key; never `keen` or `app`. Use it to build a per-package History nav. A guest gets 401 from `auth:api`, and from Keen too while `keen.authorization.enabled` is on (the default).
- MCP: `list-audit-entries-tool`, `show-audit-entry-tool`, `record-audit-event-tool`, `list-audited-packages-tool`. Each declares an output schema; entries come under `data`, and listings carry `meta.next_cursor` to pass back as `cursor`.
- Actions take Data objects: `ListAuditEntriesAction` a `ListAuditEntriesData`, `RecordAuditEventAction` a `RecordAuditEventData` (`RefactorCircus\Keen\Domains\Audit\Data`). Build them with `XData::from($input)` for untrusted input (validates) or `new XData(...)`; prefer `Keen::record()` for the application's own events. `ListAuditedPackagesAction::execute($viewer)` takes no Data.
- Per package (opt-in): Keen injects nothing into other packages. A package serves its history with two building blocks, behind its own flags `{key}.keen.history.routes` and `{key}.keen.history.mcp` (booleans, read strictly: only `true` serves; absent is off; turn them on only for signed-in or staff surfaces). `Keen::historyRoutes('{key}')`, called inside the package's own API route group, registers `GET {package prefix}/history` (route `{key}.history.index`, behind the package's own route middleware). `Keen::historyTools('{key}')` returns `[list-{key}-history-tool]` or `[]`, for the package's MCP server. `Keen::servesHistory('{key}', 'routes'|'mcp')` reads the flags and the host kill switch `keen.history.enabled` (`KEEN_HISTORY_ENABLED`). Both answer `{"data": [...], "next_cursor": ...}`, filtered by `subject_type` + `subject_id`, `action`, `per_page`, `cursor`; a package's `{key}.audit.enabled` off hides the tool and makes the route answer 404. Routes are cached with the application: re-run `php artisan route:cache` after changing `keen.history.*` or a package's flags.

  ```php
  // The package's routes file, loaded with $this->loadApiRoutesFrom(...)
  Keen::historyRoutes('billing');

  // The package's MCP server
  public function createContext(): ServerContext
  {
      $this->tools = [...self::TOOLS, ...Keen::historyTools('billing')];

      return parent::createContext();
  }

  // config/billing.php
  'keen' => ['history' => ['routes' => true, 'mcp' => true]],
  ```
- Who may read a package's history: never a guest, whatever the package's authorization mode. Then the package's rule (`Keen::authorizeHistory('{key}', fn (?Authenticatable $user, Model|string|null $subject): bool => ...)` from its provider's `boot()`), else for one record the record's `view` policy, else the `viewAuditLog` Gate ability (`keen.abilities.history`) asked with the key, else Keen's `keen.entries.view`. A record whose model has no policy is decided like the whole history. `Keen::audits($package)` tells whether a package is audited (its `{key}.audit.enabled` and an available trail; no query).
- Keen ships no Blade views or components. A UI reads the API; Atrium v2 is the optional one, and Keen's Atrium module (sources in the repository's `atrium/`, rebuilt with `pnpm build`) is what it shows.

## OpenAPI and TypeScript client

- `openapi.json` (repository root) is the OpenAPI 3.1 document of the JSON API, exported by Scramble against the Testbench workbench. Paths are relative to a server ending in `/api/keen`.
- `@refactor-circus/keen-client` (`client/`) is generated from it. Install it as a git dependency on the release tag (pnpm: `github:Refactor-Circus/Keen#v2.1.0&path:/client`; npm can't install a subfolder), then `createKeenClient({ baseUrl: 'https://app.test/api/keen' })` and call `GET('/entries')`, `GET('/packages')`. Types: `KeenClient`, `paths`, `components`, `AuditEntry`, `AuditedPackage`.
- After changing a route, request rule or resource, run `composer client:generate` (needs Node): it exports `openapi.json`, runs `npm --prefix client ci` and `npm --prefix client run generate`, and writes `client/openapi.sha256`. Commit all of it.
- The staleness test (`tests/Feature/OpenApiTest.php`, in `composer test`, no Node needed) fails when a fresh export differs from `openapi.json` or `client/openapi.sha256` doesn't match it; the `client` CI job fails when the regenerated client differs.

## Authorization

Keen requires `laravel/passport`: `keen.routes.middleware` and `keen.mcp.web.middleware` default to `['api', 'auth:api']`. Install Passport (`php artisan passport:install`, the `api` guard on the `passport` driver in `config/auth.php`, `HasApiTokens` on the user model). Atrium 2.1's page signs the module's calls in with Passport's `laravel_token` cookie; scripts send a Passport access token. To keep another guard, replace `auth:api` in those middleware keys (`['api', 'auth:sanctum']`). In tests, sign in to the `api` guard (`actingAs($user, 'api')` or `Passport::actingAs($user)`). `keen.authorization.enabled` is on by default (`KEEN_AUTHORIZATION_ENABLED`; a v2.0 published `'authorization' => false` is still read); off, every signed-in caller reads the whole log and records events, authentication still applies. With it on, the bundled policy asks Keen's abilities of the role store (Guardian; run `php artisan guardian:sync-permissions`), or of the Gate without one, which denies an undefined ability: `keen.entries.view` reads the whole log, `keen.entries.view-personal-data` shows `ip` and `user_agent`, `keen.entries.record` records events (all granted to the built-in `admin` role, none to `member`). A defined `viewAuditLog` Gate ability (receives the source key) also lets people read the sources it allows. `keen.abilities` renames each ability the policy asks. People always see entries they made or that are about them. To replace the rules, point `AuditEntryModel` at your own policy class in `keen.policies`.

## Config switches

`config/keen.php` follows the suite pattern, in this order after Keen's own keys (`enabled`, `retention_days`, `redact`, `ignore`, `tables`, `history`): `routes{enabled,prefix,middleware}`, `mcp{web{enabled,route,middleware},local{enabled,handle}}`, `authorization{enabled}`, `abilities`, `policies`, `cortex{enabled,server,tools}`. Defaults: routes on (`KEEN_ROUTES_ENABLED`), web MCP on at `mcp/keen` (`KEEN_MCP_WEB_ENABLED`), local MCP `php artisan mcp:start keen` only while `APP_ENV=local` (`KEEN_MCP_LOCAL_ENABLED`), authorization on (`KEEN_AUTHORIZATION_ENABLED`), Cortex on (`KEEN_CORTEX_ENABLED`). Routes and web MCP run behind `auth:api`; always keep an authentication middleware there. In code read the authorization switch with `app(PackageRegistry::class)->get('keen')->authorizes()`. `tests/Feature/ConfigPatternTest.php` checks the shipped config with Keystone's `ConfigShape::assertFollowsSuitePattern()`. Tests that need authorization off set `keen.authorization.enabled` to false.

## Tables

Keen never loads its migrations itself: publish them with `php artisan vendor:publish --tag=keen-migrations`, then `php artisan migrate`. An application that already ran them from the package (before 3.1) copies them with their original names instead (`cp vendor/refactor-circus/keen/database/migrations/*.php database/migrations/`), since publishing re-dates them. The log is `keen_entries` and the chain head `keen_chain`. Rename them under `keen.tables` (`entries`, `chain`) before migrating; in package code ask `RefactorCircus\Keen\Support\Tables::name('entries')`, never a literal name.

## Teach Keen about your own models

Use `RefactorCircus\Keen\Audit\AuditHooks` (`label`, `snapshot`, `subject`, `context`, `scope`, `redactFor`, `redactEverywhere`) from a provider's `boot()`, or implement `RefactorCircus\Keen\Audit\Contracts\Auditable` on an action event. Per-row steps of a larger job implement `RefactorCircus\Keen\Contracts\UnauditedActionEvent` and are not recorded. Keen 3 owns these seams (they were Keystone's in 2.x; see the package's `UPGRADE.md`), so code that uses them requires `refactor-circus/keen`.

Redact your own models' personal data with `redactFor(Model::class, ...$fields)`: it applies only to entries about that model (its snapshots, and the `changes` and `context` of entries whose subject it is). `redactEverywhere(...$fields)` applies to every entry; keep it for names that are secret everywhere. There is no `redact()` (removed in Keen 4). A dotted name (`contact.phone`) matches that path from the root; a plain name any depth. `keen.redact` takes list entries (global) and model class keys (scoped).

## Operate

- `php artisan keen:verify` checks the hash chain.
- Schedule `php artisan keen:prune`; `keen.retention_days` sets the period (null keeps everything).
- `php artisan keen:import-roster` once, when moving from Roster's own audit log.