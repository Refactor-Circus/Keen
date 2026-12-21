# Changelog

## [Unreleased](https://github.com/Refactor-Circus/Keen/compare/v4.0.0...HEAD)

Breaking: the next release is a major, 4.0.0. See "Upgrading to 4.0 from 3.x" in [UPGRADE.md](UPGRADE.md).

### Breaking

- Keen requires `refactor-circus/keystone` `^4.0`, whose MCP servers serve only the tools they declare. `dev-main` is now aliased to `4.0.x-dev`.
- Keen no longer serves other packages' history. It registers no `list-{key}-history-tool` through Keystone's `McpHooks` and loads no `GET {prefix}/history` (`{key}.history.index`) into other packages' route groups. A package that wants them opts in with `Keen::historyRoutes()` and `Keen::historyTools()` and turns on its `{key}.keen.history.routes` / `{key}.keen.history.mcp` flags; until it does, it serves no history.
- `keen.history.routes`, `keen.history.mcp` and `keen.history.except` are removed. `keen.history.enabled` (`KEEN_HISTORY_ENABLED`) stays, as the host's kill switch over every package's history route and tool.
- `History::allows()` always refuses a guest, also on a package whose authorization is off (which let a guest read a record's history on a public package before). A record whose model has no policy is no longer readable by any signed-in user while the package's authorization is off: it needs the package's rule, the `viewAuditLog` Gate ability or `keen.entries.view`, like the whole history.
- `AuditHooks::redact()` is removed. Use `redactFor()` for a package's own models, or `redactEverywhere()` for names that are secret everywhere.

### Added

- `Keen::historyRoutes(Package|string $package)`, `Keen::historyTools(Package|string $package)` and `Keen::servesHistory(Package|string $package, string $surface)`: the building blocks a package uses to serve its own history route and MCP tool, behind its `{key}.keen.history.{routes,mcp}` flags (read strictly: only `true` serves).
- `AuditHooks::redactFor(Model::class, ...$fields)` redacts fields only in entries about that model or a subclass: its snapshots, and the `changes` and `context` of entries whose subject it is (a model, or a `subject_type` naming the class or its morph alias). `AuditHooks::redactEverywhere(...$fields)` is the explicit global rule, and `AuditHooks::redactedFor($subject)` lists the fields redacted for a subject.
- A dotted redaction name (`contact.phone`) matches only that path from the root of a snapshot, `changes` or `context`; a plain name still matches at any depth.
- `keen.redact` accepts model class keys (`Patient::class => ['diagnosis']`), scoped like `redactFor()`; list entries stay global.

### Fixed

- One package's redaction rule no longer hides another package's field of the same name: packages that use `redactFor()` redact only their own models' fields.

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).
  
- Keen no longer loads its migrations from the package: it only publishes them, under the `keen` and `keen-migrations` tags. A new install runs `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`. See "Upgrading to v3.1.0" for applications that already ran them.
  

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

### Upgrading to v3.1.0

- Keen's migrations no longer run from `vendor/`. An application that already ran them from the package must **not** run `php artisan vendor:publish --tag=keen-migrations`: publishing gives every file a new date, so `php artisan migrate` would try to create `keen_entries` and `keen_chain` again. Copy the files with their original names instead, so the `migrations` table already lists them: `cp vendor/refactor-circus/keen/database/migrations/*.php database/migrations/`. `php artisan migrate:status` then shows them as ran. Copy migrations added by later Keen releases by name too, since publishing would also re-date the ones already copied.
- A new install publishes them: `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`.

## [v4.0.0](https://github.com/Refactor-Circus/Keen/compare/v3.1.0...v4.0.0) - 2026-12-21

Breaking: the next release is a major, 4.0.0. See "Upgrading to 4.0 from 3.x" in [UPGRADE.md](UPGRADE.md).

### Breaking

- Keen requires `refactor-circus/keystone` `^4.0`, whose MCP servers serve only the tools they declare. `dev-main` is now aliased to `4.0.x-dev`.
- Keen no longer serves other packages' history. It registers no `list-{key}-history-tool` through Keystone's `McpHooks` and loads no `GET {prefix}/history` (`{key}.history.index`) into other packages' route groups. A package that wants them opts in with `Keen::historyRoutes()` and `Keen::historyTools()` and turns on its `{key}.keen.history.routes` / `{key}.keen.history.mcp` flags; until it does, it serves no history.
- `keen.history.routes`, `keen.history.mcp` and `keen.history.except` are removed. `keen.history.enabled` (`KEEN_HISTORY_ENABLED`) stays, as the host's kill switch over every package's history route and tool.
- `History::allows()` always refuses a guest, also on a package whose authorization is off (which let a guest read a record's history on a public package before). A record whose model has no policy is no longer readable by any signed-in user while the package's authorization is off: it needs the package's rule, the `viewAuditLog` Gate ability or `keen.entries.view`, like the whole history.
- `AuditHooks::redact()` is removed. Use `redactFor()` for a package's own models, or `redactEverywhere()` for names that are secret everywhere.

### Added

- `Keen::historyRoutes(Package|string $package)`, `Keen::historyTools(Package|string $package)` and `Keen::servesHistory(Package|string $package, string $surface)`: the building blocks a package uses to serve its own history route and MCP tool, behind its `{key}.keen.history.{routes,mcp}` flags (read strictly: only `true` serves).
- `AuditHooks::redactFor(Model::class, ...$fields)` redacts fields only in entries about that model or a subclass: its snapshots, and the `changes` and `context` of entries whose subject it is (a model, or a `subject_type` naming the class or its morph alias). `AuditHooks::redactEverywhere(...$fields)` is the explicit global rule, and `AuditHooks::redactedFor($subject)` lists the fields redacted for a subject.
- A dotted redaction name (`contact.phone`) matches only that path from the root of a snapshot, `changes` or `context`; a plain name still matches at any depth.
- `keen.redact` accepts model class keys (`Patient::class => ['diagnosis']`), scoped like `redactFor()`; list entries stay global.

### Fixed

- One package's redaction rule no longer hides another package's field of the same name: packages that use `redactFor()` redact only their own models' fields.

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).
  
- Keen no longer loads its migrations from the package: it only publishes them, under the `keen` and `keen-migrations` tags. A new install runs `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`. See "Upgrading to v3.1.0" for applications that already ran them.
  

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

### Upgrading to v3.1.0

- Keen's migrations no longer run from `vendor/`. An application that already ran them from the package must **not** run `php artisan vendor:publish --tag=keen-migrations`: publishing gives every file a new date, so `php artisan migrate` would try to create `keen_entries` and `keen_chain` again. Copy the files with their original names instead, so the `migrations` table already lists them: `cp vendor/refactor-circus/keen/database/migrations/*.php database/migrations/`. `php artisan migrate:status` then shows them as ran. Copy migrations added by later Keen releases by name too, since publishing would also re-date the ones already copied.
- A new install publishes them: `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`.

## [v3.1.0](https://github.com/Refactor-Circus/Keen/compare/v3.0.3...v3.1.0) - 2026-12-18

### Changed

- Keen no longer loads its migrations from the package: it only publishes them, under the `keen` and `keen-migrations` tags. A new install runs `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`. See "Upgrading to v3.1.0" for applications that already ran them.
- `main` is aliased as `3.1.x-dev`.

### Upgrading to v3.1.0

- Keen's migrations no longer run from `vendor/`. An application that already ran them from the package must **not** run `php artisan vendor:publish --tag=keen-migrations`: publishing gives every file a new date, so `php artisan migrate` would try to create `keen_entries` and `keen_chain` again. Copy the files with their original names instead, so the `migrations` table already lists them: `cp vendor/refactor-circus/keen/database/migrations/*.php database/migrations/`. `php artisan migrate:status` then shows them as ran. Copy migrations added by later Keen releases by name too, since publishing would also re-date the ones already copied.
- A new install publishes them: `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`.

## [v3.0.3](https://github.com/Refactor-Circus/Keen/compare/v3.0.2...v3.0.3) - 2026-12-10

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.2](https://github.com/Refactor-Circus/Keen/compare/v3.0.1...v3.0.2) - 2026-12-10

### Changed

- Require Laravel `^13.46` (`laravel/framework`), up from `^13.35`.

### Fixed

- Composer could not install any Laravel 13 release: Packagist lists two advisories, `PKSA-4hy6-m98j-dz9f` and `PKSA-8qx3-n5y5-vvnd`, with version ranges that match every later release. `composer.json` now ignores those two IDs; the issues they describe were fixed in Laravel 13.27.0 and 12.1.1.

## [v3.0.1](https://github.com/Refactor-Circus/Keen/compare/v3.0.0...v3.0.1) - 2026-12-09

### Changed

- Keen's entries name the surfaces Keystone 3.0.1's `Surface` gives: `web` for a browser Passport signed in with its `CreateFreshApiToken` cookie, `api` for a Passport access token (was `http`). Updates the README example, Boost skill and the MCP server instructions, and requires `refactor-circus/keystone` `^3.0.1`.

## [v3.0.0](https://github.com/Refactor-Circus/Keen/compare/v2.1.0...v3.0.0) - 2026-12-09

Released as v3.0.0. Keen follows Keystone 3, which keeps only generic helpers. Keen now owns the suite's audit seams and serves every package's history itself, so packages declare nothing but an optional history rule. See [UPGRADE.md](UPGRADE.md) ("Upgrading to 3.0 from 2.x") for the full mapping and the steps.

### Breaking

- `refactor-circus/keystone` is required at `^3.0`, and `composer.json`'s branch alias is `3.0.x-dev`. `refactor-circus/cortex` is not required or suggested.
- The audit seams move from Keystone into Keen, with the same public members and no aliases: `RefactorCircus\Keen\Audit\AuditHooks`, `Audit\History`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\AuditEntry`, `Audit\Data\AuditFilter`, `Audit\Data\AuditPage` and `RefactorCircus\Keen\Contracts\UnauditedActionEvent`. `ReadActionEvent` stays in Keystone. Packages that register audit hooks or emit `Auditable` or `UnauditedActionEvent` events now require Keen. Keen binds `AuditTrail` to its own trail and leaves `NullAuditTrail` unbound.
- Stricter default history authorization. Reading a package's whole history needs the package's rule, the Gate ability `keen.abilities.history` names (`viewAuditLog`) or Keen's `keen.entries.view`, even while the package's own authorization is off. 2.x let any signed-in user read it while the package set no rule and `viewAuditLog` was undefined. One record's history still follows the record's `view` policy, and is allowed while the package's authorization is off and the record's model has no policy.
- Keen serves a history route, `GET {prefix}/history` (`{key}.history.index`, behind the package's own route middleware), and adds a `list-{key}-history-tool` to the MCP server of every registered package other than itself, including packages that never served history. Packages no longer declare them. They answer 2.1's `{"data": [...], "next_cursor": ...}`. History routes are cached with the application: re-run `php artisan route:cache` after upgrading, after changing `keen.history.*` and after installing a package.
- The audited packages listing, `GET {prefix}/packages` and `list-audited-packages-tool`, hides the packages whose history rule refuses the viewer, and with the stricter default, every package without a rule from a viewer without `keen.entries.view` or `viewAuditLog`. Keen's JSON API, MCP server, `openapi.json` and client are otherwise unchanged.

### Added

- `Keen::audits($package)`: whether the package's `{key}.audit.enabled` is on and the bound audit trail is available, without a query (`Keen::audits()` takes a `Package` or a registered key).
- `Keen::authorizeHistory()`, `Keen::decidesHistory()` and `Keen::allowsHistory()`: a package sets the rule for reading its history from its provider's `boot()`, one per package key, kept by the new `RefactorCircus\Keen\Audit\HistoryRules` singleton.
- Every registered package's history route, `{key}.history.index` at `GET {prefix}/history`, including packages registered after Keen boots.
- Every registered package's `list-{key}-history-tool`, listed on its MCP server while history is on and `Keen::audits()` is true. An `McpHooks::description()` callback can change its description per package.
- The `keen.history` config section, before `routes`: `enabled` (`KEEN_HISTORY_ENABLED`), `routes`, `mcp` (all on by default) and `except` (package keys served neither).

### Removed

- `KeenServiceProvider::boot()` no longer calls `registerCortex()`: Cortex 3 pulls every package itself. The `keen.cortex` config section stays.

## [v2.1.0](https://github.com/Refactor-Circus/Keen/compare/v2.0.0...v2.1.0) - 2026-12-09

Keen 2.1 follows Atrium 2.1, which rebuilds its front end on Nuxt 4 (moving the shared module API to `2.0`) and signs its API in through Laravel Passport. Keen's Atrium module is rebuilt against the 2.1 SDK, and Keen's JSON API and MCP route move to Passport's `auth:api` by default, so the Atrium page's Passport cookie reaches them.

### Breaking

- Keen's Atrium module is built against Atrium 2.1's SDK: `dist/atrium/build.json` records `shared_api` `2.0`. It needs Atrium 2.1, and Atrium 2.0 refuses to load it (the rest of Atrium still loads).
- The JSON API's default middleware, `keen.routes.middleware`, changes from `['api']` to `['api', 'auth:api']`, and the MCP route's, `keen.mcp.web.middleware`, from `['api']` to `['api', 'auth:api']`. Guests now get 401 even with `keen.authorization` off, and callers must be signed in to the `api` guard through Passport (the Atrium 2.1 page's `laravel_token` cookie, or an access token).
- Keen's config follows the suite's shared pattern, on by default. `keen.authorization` becomes `keen.authorization.enabled` and defaults to `true` (was `false`): a fresh install now checks Keen's policy, so signed-in callers without Keen's abilities read only the entries they made or that are about them and cannot record. A published v2.0 config's plain `'authorization' => false` is still read as off.
- `keen.mcp.web.enabled` defaults to `true` (was `false`): the MCP server is served at `mcp/keen`, behind `['api', 'auth:api']`. `keen.mcp.local.enabled` defaults to `true` only while `APP_ENV=local` (was `false`).
- The switches read env variables: `KEEN_ROUTES_ENABLED`, `KEEN_MCP_WEB_ENABLED`, `KEEN_MCP_LOCAL_ENABLED`, `KEEN_AUTHORIZATION_ENABLED`, `KEEN_CORTEX_ENABLED`. The shared sections now sit in the suite's order: `routes`, `mcp`, `authorization`, `abilities`, `policies`, `cortex`.
- Keen requires `laravel/passport` (`^13.12`).
- `refactor-circus/keystone` is required at `^2.1`.
- With `keen.authorization` on, the bundled `AuditEntryPolicy` no longer lets everyone signed in read the whole log and record events while the `viewAuditLog` and `recordAuditEvent` Gate abilities are undefined. It asks Keen's own abilities (`keen.entries.view`, `keen.entries.view-personal-data`, `keen.entries.record`, named in the new `keen.abilities` config) of the role store, or of the Gate without one, which denies an ability nobody defined. People still read the entries they made or that are about them, and a defined `viewAuditLog` still lets people read the sources it allows. IP addresses and user agents now need `keen.entries.view-personal-data` (before: whoever `viewAuditLog` allowed). `recordAuditEvent` is no longer asked, and `AuditEntryPolicy::RECORD_ABILITY` is gone.

### Upgrading to v2.1.0

1. Upgrade Atrium to 2.1 at the same time: `composer require refactor-circus/keen:^2.1 refactor-circus/atrium:^2.1`.
2. Install Passport: `php artisan passport:install`, give the `api` guard the `passport` driver in `config/auth.php` (`'api' => ['driver' => 'passport', 'provider' => 'users']`), and add `HasApiTokens` (and the `OAuthenticatable` contract) to your user model.
3. A published `config/keen.php` keeps its v2.0 `['api']`: change `routes.middleware` (and `mcp.web.middleware`) to `['api', 'auth:api']`, or republish with `php artisan vendor:publish --tag=keen-config --force`. To keep another guard, set it there instead (`['api', 'auth:sanctum']`).
4. Tests that call Keen's API sign in to the `api` guard: `actingAs($user, 'api')` or `Passport::actingAs($user)`.
5. Republish the config (`php artisan vendor:publish --tag=keen-config --force`) or edit the published one: replace `'authorization' => false` with `'authorization' => ['enabled' => filter_var(env('KEEN_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN)]`, and give `mcp.web.enabled` / `mcp.local.enabled` the new defaults if you want them. To keep v2.0's open log, set `KEEN_AUTHORIZATION_ENABLED=false`; to keep web MCP off, `KEEN_MCP_WEB_ENABLED=false`.
6. With `keen.authorization.enabled` on (the new default), grant the new abilities. With Guardian, run `php artisan guardian:sync-permissions`, then grant `keen.entries.view`, `keen.entries.view-personal-data` and `keen.entries.record` to the existing roles that need them (new built-in `admin` roles get all three). Without a role store, define them on the Gate (`Gate::define('keen.entries.view', ...)`), or point `keen.abilities.*` at abilities you already define. An application that defined `recordAuditEvent` sets `keen.abilities.record` to `'recordAuditEvent'` to keep it.

### Added

- `KeenAbilities` (`RefactorCircus\Keen\Support\Authorization`) defines `keen.entries.view`, `keen.entries.view-personal-data` and `keen.entries.record` in Keystone's `Abilities` registry, granted to the built-in `admin` role, so a role store can list, seed and grant them. The README's new Permissions table lists them.
- `keen.abilities` config: the ability names the bundled policy asks (`view`, `view_personal_data`, `record`) and the per-source Gate ability (`history`, default `viewAuditLog`; null stops asking it).

### Changed

- The OpenAPI document (`info.version` `2.1.0`) and `@refactor-circus/keen-client` (`2.1.0`) describe the 401 answer every route can now give; install the client from `#v2.1.0`.
- `composer.json`'s branch alias is `2.1.x-dev`.

## [v2.0.0](https://github.com/Refactor-Circus/Keen/compare/v0.1.0...v2.0.0) - 2026-11-28

### Breaking

- Keen is a JSON API plus MCP tools, and nothing else: its Atrium plugin, Blade views, translations and Atrium config are removed, with no aliases. The UI moves to Atrium v2 (see "Upgrading to v2.0.0").
- Removed routes: `atrium.keen.entries.*` (the Atrium audit log pages under `/atrium/keen/entries`) and `atrium.keen.history.show` (`GET /atrium/history/{package}`).
- Removed screens: `keen.entries`, `keen.entry` and `keen.history`. Removed the `keen.history` History section and the `keen.activity` Activity tab, so other packages' Atrium screens no longer get them, and the per-package "History" nav items.
- Removed components: `x-keen::audit-trail`, `x-keen::audit.entries` and `x-keen::audit.changes`, and the `keen` view namespace (`resources/views`).
- Removed classes: `RefactorCircus\Keen\Atrium\KeenPlugin`, `RefactorCircus\Keen\Atrium\HistoryExtensions` and the Atrium controllers `AuditUiController` and `HistoryUiController` (`src/Atrium`). `KeenServiceProvider` no longer calls `registerAtriumPlugin()`.
- Removed config: `keen.ui.enabled` and all of `keen.atrium.*` (`keen.atrium.history.screens`, `slot`, `exclude`, `tabs` and `nav`). Nothing reads them any more; delete them from a published `config/keen.php`.
- Removed publish tags: `keen-views` and `keen-lang`. Removed the translations (`lang/en/keen.php`, the `keen::` translation namespace).
- `composer.json`: `refactor-circus/atrium` is no longer in `require-dev`, `suggest` or `conflict` (the `<0.1.0` conflict is gone), and its VCS repository is removed. The `test:without-atrium` script, its place in `composer test`, `phpunit.without-atrium.xml` and the `without-atrium` CI job are removed: no suite installs Atrium any more.

### Added

- `GET {prefix}/packages` (route `keen.packages.index`, default `/api/keen/packages`) answers `{"data": [{"key", "label"}]}`: the registered packages that audit and whose history rule lets the caller read them, sorted by label then key. Keen and the `app` source are never listed. `ListAuditedPackagesAction` dispatches `AuditedPackagesListingActionEvent` and `AuditedPackagesListedActionEvent` (both `ReadActionEvent`s), and `AuditedPackageResource` describes the items.
- The MCP tool `list-audited-packages-tool` (`ListAuditedPackagesTool`) answers the same items as structured content, with its output schema declared.
- `openapi.json`: an OpenAPI 3.1 document of the JSON API, exported with Scramble (`dedoc/scramble`, `require-dev` only) and committed at the repository root.
- `@refactor-circus/keen-client` in `client/`: a TypeScript client generated from `openapi.json` with `openapi-typescript`, wrapping `openapi-fetch`. `createKeenClient({ baseUrl })` returns a typed client, and the package exports `KeenClient`, `paths`, `components`, `AuditEntry` and `AuditedPackage`. Install it as a git dependency on the release tag; `dist/` is committed.
- `composer client:generate` regenerates `openapi.json`, the client and `client/openapi.sha256`. `composer test` fails when the committed document or stamp is stale, and a `client` CI job fails when the regenerated client differs from the committed one.
- Keen ships its Atrium v2 front-end module: the audit log pages, the per-package History pages and nav, the History section and the Activity tab, as Vue sources in `atrium/` built to the committed `dist/atrium/` (`atrium.js`, `atrium.css`) and declared in `composer.json` under `extra.atrium` (key `keen`). Atrium v2 loads it on its page; Keen still has no Atrium PHP and no Composer dependency on Atrium.
- Keen declares its Atrium integration (feature, nav items, screens, the History section and Activity tab hooks) in a static JSON manifest, `atrium/src/integration.json`, built to `dist/atrium/integration.json` and declared as `extra.atrium.integration` in `composer.json`. Atrium v2 reads it instead of its own PHP declaration for Keen; its `atrium.integrations.keen.*` config keys still apply.
- Keen's Atrium module composes Nuxt UI throughout: the entries and changes tables are `UTable`s, the filter bar and "Record an event" form `UForm`s, the empty audit log a `UEmpty`. The source filter is an `AtriumSelect` with a blank "All sources" item and the entry's facts an `AtriumDetails`. A guard test (the SDK's `rawHtmlIn()`) fails on raw `<button>`, `<input>`, `<select>`, `<textarea>`, `<table>`, `<details>` or `<a href>` in `atrium/src`. The SDK pin moves to Atrium `b45aa2a`.

### Fixed

- `GET {prefix}/entries` and `list-audit-entries-tool` take a typed `subject_id` or `scope_id` as the record's route key (such as an organization's slug, which Atrium screens pass to the `keen.history` section and `keen.activity` tab) or its key, and match the key entries store. An organization's History and Activity were empty on a host whose organizations route by slug. An unknown type or record still matches as given.

### Upgrading to v2.0.0

- The Atrium UI for the audit log is now Keen's own Atrium v2 module (`dist/atrium/`), which Atrium v2 loads and which reads Keen through this JSON API and `@refactor-circus/keen-client`. Install Atrium v2 for the audit log pages, the per-package History pages and nav items, the History section and the Activity tab, and configure them under its `atrium.integrations.keen.*` config. Move any `keen.atrium.history.*` settings there, and remove `keen.ui` and `keen.atrium` from a published `config/keen.php`.
- Keep the JSON API on (`keen.routes.enabled`, the default): Atrium v2 reads the log only through it, and builds its History nav from `GET {prefix}/packages`.
- Remove `<x-keen::audit-trail>`, `<x-keen::audit.entries>` and `<x-keen::audit.changes>` from your own views. Render the entries from `GET {prefix}/entries` (or a package's `GET {package prefix}/history`) yourself, or link to Atrium v2's history pages.
- Delete any published Keen views (`resources/views/vendor/keen`) and translations (`lang/vendor/keen`); nothing reads them now.
- Keen no longer serves `/atrium/history/{package}` or `/atrium/keen/entries`; update links and bookmarks to Atrium v2's pages.

## [v0.1.0](https://github.com/Refactor-Circus/Keen/commits/v0.1.0) - 2026-10-30

### Breaking

- Moved to the Refactor Circus organisation: the package is now `refactor-circus/keen` with the PHP namespace `RefactorCircus\Keen` (it was `jayi/keen` and `JayI\Keen`). Update `composer.json` requirements and `use` statements. Old class names are not kept as aliases, so stored values written under them - polymorphic `*_type` columns, audit subjects, Pennant feature names - need updating to the new names.
  
- Actions take Data objects, not arrays: `ListAuditEntriesAction` takes a `ListAuditEntriesData` and `RecordAuditEventAction` a `RecordAuditEventData` (`Domains\Audit\Data`). Their validation moved from the Actions' `rules()` to the Data's, and the `AuditEntriesListing`/`AuditEntriesListed`/`AuditEventRecording` action events carry the Data. `Keen::record()` and the `AuditTrail` are unchanged.
  
- `list-audit-entries-tool` answers with the next cursor under `meta.next_cursor` (beside `meta.per_page` and `meta.prev_cursor`), not a top-level `next_cursor`.
  
- Keen now owns the history UI that refactor-circus/atrium removed with its screen registry. Each removed piece is replaced as follows; no aliases are kept:
  
  - the `atrium.history.show` route: `atrium.keen.history.show`, at the same path `/atrium/history/{package}`, so bookmarked URLs keep working
  - `<x-atrium::audit-trail>`: Keen's History section attaches itself to every package's Atrium screens, so hosts remove their inline trails. For an application's own views, use `<x-keen::audit-trail>` with the same props.
  - `<x-atrium::audit.entries>` and `<x-atrium::audit.changes>`: `<x-keen::audit.entries>` and `<x-keen::audit.changes>`
  - `Plugin::historyNavItem()`: Keen adds a "History" nav item for every package itself
  
- `composer.json` conflicts with `refactor-circus/atrium` `<0.1.0`, Atrium releases without the screen registry. Atrium stays a suggestion; `dev-main` installs are not affected.
  

### Added

- `keen.tables` names Keen's tables (`entries` => `keen_entries`, `chain` => `keen_chain`); rename them before migrating. `RefactorCircus\Keen\Support\Tables::name()` reads them, and a published config that lists only some keeps the defaults for the rest.
  
- `AuditLog::appendMany()` appends many entries in order with one chain lock and one bulk insert.
  
- `keen.policies` is documented as the place to swap `AuditEntryModel`'s policy; every model has one there.
  
- History in Atrium, with no declaration from the packages:
  
  - a history page per package: `GET /atrium/history/{package}`, route `atrium.keen.history.show`
  - a "History" nav item per auditing package, in the package's nav group
  - a `keen.history` History section on every Atrium screen. It shows the record's history on a detail screen and the package's on a list screen.
  - a `keen.activity` "Activity" tab on configured screens (by default `roster.organization`, listing what was recorded in the organization)
  
  All of them show only while the package audits and its history rule lets the viewer read it.
  
- The components `x-keen::audit-trail` (`source`, `subject`, `scope`, `action`, `limit`, `title`), `x-keen::audit.entries` (`entries`, `withoutSubject`, plus `screen` and `rows` for row sections) and `x-keen::audit.changes` (`changes`).
  
- Config `keen.atrium.history`:
  
  - `screens` (default `['*']`), `slot` (`after`), `exclude` (`['keen.*', 'atrium.*']`) and `tabs` (`['roster.organization' => ['scope' => true]]`)
  - `nav.enabled` (true), `nav.sort` (90), `nav.exclude` (`[]`) and `nav.groups` (Showroom's and PennantPlus's groups)
  
  A bad screen target or slot throws an `InvalidArgumentException` at boot in `local` and `testing`. Elsewhere it is reported once and skipped, and the application boots.
  
- Keen's Atrium pages declare the screens `keen.entries`, `keen.entry` and `keen.history`, so other packages can add tabs and sections to them.
  
- `composer test` runs `test:without-atrium`, which boots Keen with Atrium unloadable. A `without-atrium` CI job uninstalls Atrium and runs it too.
  
- Events implementing refactor-circus/keystone's `UnauditedActionEvent` (a per-row or per-page step of a larger job, such as one import row) are not recorded; the Actions the step runs still are.
  
- Records nothing for a package that turns its auditing off with its `{key}.audit.enabled` config key (refactor-circus/keystone's `Package::audits()`).
  
- The audit log for the Refactor Circus suite: every package's actions are recorded from refactor-circus/keystone's shared action events, with field changes, actor, subject, scope and surface, in an append-only hash chain.
  
- `Keen::record()` for the application's own events.
  
- A JSON API, an MCP server and an Atrium section for reading and recording entries, and the `AuditTrail` every package's history endpoint, tool and screens read through.
  
- `keen:verify`, `keen:prune` and `keen:import-roster`.
  
- `AuditEntryModel` fires a class-based event for every Eloquent hook (`AuditEntryCreatingEvent`, `AuditEntryCreatedEvent`, ... in `Domains\Audit\Events`, each a refactor-circus/keystone `ModelLifecycleEvent`). They are never recorded as audit entries themselves: recording one entry writes exactly one row.
  

### Changed

- An entry recorded inside a database transaction (`Keen::record()->save()`, `RecordAuditEventAction`, `AuditLog::append()`) is appended once the transaction commits, rather than locking the chain head until the surrounding transaction ends; until then the returned `AuditEntryModel` is unsaved (`exists` false, no id or hash) and it is filled in on commit. A rolled-back transaction writes no entry, as before.
- A person's own entries (`AuditEntryModel::about()`) are found as the ids of two indexed lookups (by actor, by subject) rather than one `actor OR subject` condition; a new migration replaces the `(subject_type, subject_id)` and `(actor_type, actor_id)` indexes with `(subject_type, subject_id, id)` and `(actor_type, actor_id, id)`, which serve the newest-first order and cursor too. Run `php artisan migrate`.
- `AuditEntryResource` asks the policy's `viewPersonalData` once per user and source per request rather than once per entry; a custom policy that decides per entry should decide by source.
- `keen:import-roster` appends in chunks with one chain lock and one bulk insert each (`AuditLog::appendMany()`), so imported entries fire no model events, and checks for an earlier import by Roster's first and last entries rather than scanning every entry's context.
- `AuditLog::verify()` reads plain rows rather than models; `Snapshots` builds its set of secret field names once (rebuilt when the hooks or `keen.redact` change); `AuditRecorder` keeps at most `AuditRecorder::MAX_SNAPSHOTS` (1000) snapshots of actions that have not finished, dropping the oldest, so a long-running command does not pile them up.
- Requires PHP 8.5 or later.
- MCP tools answer through `AuditEntryResource::toStructuredResponse()` (refactor-circus/keystone's resources) and declare their output schema; `AuditEntryResource` describes its fields with `schema()`.
- `RecordAuditEventAction` writes inside a database transaction, so `AuditEventRecordedActionEvent` fires only after the entry commits. The list and show action events implement refactor-circus/keystone's `ReadActionEvent`.
- A missing entry over the JSON API answers `{"message": "Not found."}`, and guests get 401 rather than 403 (refactor-circus/keystone's request base).
