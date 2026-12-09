# Keen v3: own audit and serve every package's history

Ticket: [Refactor-Circus/Keen#14](https://github.com/Refactor-Circus/Keen/issues/14) · Release: **v3.0.0** (major, breaking) · Blocked by Keystone spec `2026-12-09-1718-keystone-v3-keep-only-generic-helpers` (Keystone v3.0.0)

## Goal

Keen becomes the single home of the suite's audit seams and history surfaces: it owns the audit contracts, hooks and data Keystone v3 drops, and serves a history route and MCP tool for every registered package itself, so packages declare nothing but an optional authorization rule.

## Acceptance criteria

### Moved from Keystone

1. These exist under `RefactorCircus\Keen\` with the public constants, properties and method signatures they had under `RefactorCircus\Keystone\` in 2.1: `Audit\AuditHooks`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\AuditEntry`, `Audit\Data\AuditFilter`, `Audit\Data\AuditPage`, `Audit\History` (including `ABILITY = 'viewAuditLog'`, `pagination()`, `rules()`, `available()`, `allows(Package, ?Authenticatable, array)`, `page(Package, array)`), and `Contracts\UnauditedActionEvent`. Keystone's `tests/Unit/AuditHooksTest.php` cases pass ported to Keen's namespace.
2. No file under `src/`, `config/`, `tests/` or `workbench/` contains `Keystone\Audit`, `Keystone\Contracts\UnauditedActionEvent`, `Keystone\Http\Controllers\HistoryController`, `Keystone\Http\Requests\ListHistoryRequest`, `Keystone\Mcp\Requests\ListHistoryMcpRequest`, `Keystone\Mcp\Tools\ListHistoryTool`, `registerCortex`, `loadHistoryRoutes` or `withoutHistory`, and no code calls `audits()`, `authorizeHistory()`, `decidesHistory()` or `allowsHistory()` on a Keystone `Package` (source scan in `tests/ArchTest.php`). Arch: `RefactorCircus\Keen` does not use `RefactorCircus\Cortex`.
3. The container resolves `Audit\Contracts\AuditTrail` to `KeenAuditTrail`, and `Audit\AuditHooks`, `Audit\HistoryRules` and `Keen` each as one shared instance: a label hook registered on `app(AuditHooks::class)` from a provider's `boot()` is used by the recorder. `NullAuditTrail` is not bound by Keen.

### Composer

4. `composer.json` requires `refactor-circus/keystone` `^3.0`; `refactor-circus/cortex` appears in none of `require`, `require-dev`, `suggest`, `conflict`; `extra.branch-alias.dev-main` is `3.0.x-dev` (`tests/Feature/ComposerTest.php`). Until Keystone v3.0.0 is tagged the job installs through a gitignored `composer.local.json` path repository to the Keystone job worktree (not committed, not asserted).

### Recording

5. Keen still records from Keystone's `ActionStartingEvent`/`ActionFinishedEvent` and still skips: events implementing Keystone's `ReadActionEvent`, events implementing Keen's `Contracts\UnauditedActionEvent`, read-named events, Keen's own events, `keen.ignore` entries, and events of a package for which `Keen::audits()` is false. `RecordingTest` passes with only import changes; the Shop fixture's `ProductRowImportedActionEvent` implements Keen's `UnauditedActionEvent` and is not recorded.
6. `Auditable` events and every `AuditHooks` hook (`label`, `snapshot`, `subject`, `context`, `scope`, `redact`) registered under Keen's namespace shape entries exactly as before (existing `RecordingTest` and `SurfacesTest` cases).

### Keen API

7. `Keen::audits(Package|string $package): bool` is true when the package's `audit.enabled` (`Package::flag()`, default true) is on and the bound `AuditTrail` is available; a string names a registered key, and an unknown key throws Keystone's `UnknownPackageException`.
8. `Keen::authorizeHistory(Package|string $package, Closure $rule): Keen` stores one rule per package key (a later call replaces it; a key not yet registered is accepted). `Keen::decidesHistory(Package|string $package): bool` is true once a rule is stored. `Keen::allowsHistory(Package|string $package, ?Authenticatable $user, Model|string|null $subject = null): bool` is true without a rule, else exactly when the rule returns `true`. `HistoryRules` answers the same without the facade. The `Keen` facade's `@method static` lines match every public `Keen` method.
9. `History::allows($package, $user, $input)` decides, in order: false when `Authorizer::for($package)` says the user is not authenticated; the package's rule when one is stored, called with the user and the subject the input names (the model, its class once the model is gone, or null); `view` (model) or `viewAny` (class) on that subject; true while the package's authorization is off; the Gate ability named by `keen.abilities.history` (default `History::ABILITY`) with `[$package->key]` when the Gate defines it; otherwise Keen's `view` ability (`keen.abilities.view`, default `keen.entries.view`) through Keystone's `Permissions`. A null or empty `keen.abilities.history` skips the Gate step.

### History route

10. For every registered package other than `keen` — those registered before Keen's provider boots and those registered after — a route `{key}.history.index` answers `GET {routePrefix}/history` with that package's route middleware and a `package` default of the key, without the package calling anything. The Shop fixture (whose provider no longer calls `loadHistoryRoutes()`) has `shop.history.index` at `/shop/history`; a package registered in a test after boot gets its route; `keen.history.index` does not exist and `RemovedSurfacesTest`'s exact list of `keen.*` routes is unchanged.
11. The route answers as Keystone 2.1's did: 200 with `{"data": [AuditEntry::toArray(), …], "next_cursor": …}` from `AuditTrail::entries()` filtered by `source` = the key and the validated `subject_type`/`subject_id`/`action`/`per_page`/`cursor`; 422 for `subject_type` without `subject_id`; 401 for a guest; 403 when `History::allows()` refuses a signed-in user; 404 `{"message": "Auditing is turned off for this package."}` while `Keen::audits()` is false; 404 `{"message": "No audit log is available."}` while the bound trail is not available.
12. No history route is registered for any package while `keen.history.enabled` or `keen.history.routes` is off (env strings such as `"false"` read as false), for a key listed in `keen.history.except`, or while that package's own `routes.enabled` is off. Keen's own `keen.routes.enabled` does not affect other packages' history routes.

### History MCP tool

13. On every registered package's MCP server other than `KeenServer`, `tools/list` includes `list-{key}-history-tool` while `keen.history.enabled` and `keen.history.mcp` are on, the key is not in `keen.history.except` and `Keen::audits()` is true, and omits it otherwise; the switches are read on each `createContext()`, so changing config in a test needs no reboot. On a server whose tools sit in a `ToolSearch` group, the tool is found by tool search.
14. Calling the tool (`McpTools::call(ShopServer::class, $tool, …)`, output schema checked) answers structured `{"data": […], "next_cursor": …}` with the same filters and the same `History::allows()` decision for the tool's package as the route, `Unauthorized.` when refused, and `Auditing is turned off for this package.` / `No audit log is available.` as errors.
15. The tool's name is `list-{key}-history-tool`; its input schema is `subject_type`, `subject_id`, `action` plus `History::pagination()`'s fields; its output schema is Keystone 2.1's; its description is 2.1's text without "Needs refactor-circus/keen installed.", unless an `McpHooks::description()` callback answers for it, which receives the tool and the history's package (a callback answering only for package `shop` changes `list-shop-history-tool`, not Keen's tools).

### Audited packages

16. `ListAuditedPackagesAction` keeps packages for which `Keen::audits()` is true and `History::allows($package, $viewer, [])` is true; a rule registered with `Keen::authorizeHistory()` hides a package from a viewer it refuses (`AuditedPackagesActionsTest` rewritten to use it).

### Provider and config

17. `KeenServiceProvider::boot()` no longer calls `registerCortex()`; Keen's own MCP server, routes, policies and abilities are registered as before.
18. `config/keen.php` gains a `history` section (with a banner: what it serves, each key, that authorization follows each package's rule, and `{key}.audit.enabled`) placed among Keen's own keys before `routes`: `enabled` (`KEEN_HISTORY_ENABLED`, default true, boolean-coerced), `routes` (true), `mcp` (true), `except` (`[]`). The `cortex` section stays. `tests/Feature/ConfigPatternTest.php` passes against Keystone v3's `ConfigShape`.

### Documentation and release

19. `README.md` says packages that register audit hooks or emit `Auditable`/`UnauditedActionEvent` events require Keen; documents the history route and tool Keen adds to every package, the `keen.history` switches, `Keen::authorizeHistory()` with an example, `Keen::audits()`, and imports `AuditHooks`/`Auditable` from `RefactorCircus\Keen\Audit`. It no longer says "No package depends on Keen" or names `Keystone\Audit`. `tests/Feature/DocsTest.php` asserts these.
20. A new `UPGRADE.md` "Upgrading to 3.0 from 2.x" holds the mapping table under Design ("Upgrade") and the consumer steps; a test asserts every old name in the table's left column appears.
21. `CHANGELOG.md` `[Unreleased]` states v3.0.0 and has `### Breaking` (Keystone ^3.0; moved namespaces; stricter default history authorization of criterion 9; history route and tool on every package), `### Added` (criteria 7, 8, 10, 13, 18) and `### Removed` (`registerCortex()` call), pointing at `UPGRADE.md`.
22. `AGENTS.md` "Role in the suite" describes Keen as owning the audit seams and serving every package's history, names `Keen::authorizeHistory()`, and no longer says no package depends on Keen or that it binds Keystone's `AuditTrail`.
23. `openapi.json`, `client/` and `dist/atrium/` are unchanged (`OpenApiTest` and `AtriumModuleTest` pass without regenerating).
24. `composer test` passes: PHPStan, Pint, type coverage 100% and `vendor/bin/pest` (arch tests included).

## Design

### Layout

```
src/Audit/AuditHooks.php                 (moved)
src/Audit/History.php                    (moved; rule lookup, ability name and default changed)
src/Audit/HistoryRules.php               (new, final, singleton)
src/Audit/NullAuditTrail.php             (moved)
src/Audit/Contracts/{AuditTrail,Auditable}.php
src/Audit/Data/{AuditEntry,AuditFilter,AuditPage}.php
src/Contracts/UnauditedActionEvent.php
src/Domains/Audit/Http/Controllers/HistoryController.php      (final, __invoke)
src/Domains/Audit/Http/Requests/ListHistoryRequest.php        (on Keystone Http\Requests\Request)
src/Domains/Audit/Mcp/Requests/ListHistoryMcpRequest.php      (on Keystone Mcp\Requests\Request)
src/Domains/Audit/Mcp/Tools/ListHistoryTool.php               (final, on Keystone Mcp\Tool)
```

Public seams other packages import are top-level package-wide code; the surfaces live with Keen's other HTTP/MCP code in `Domains/Audit` ([[domain-modules]]). The moved names are kept rather than renamed to `IndexHistoryRequest` so consumers and the Cortex spec can rely on them ([[naming]] departure, logged in `standards-feedback.md`).

### Public API added

```php
namespace RefactorCircus\Keen;

class Keen
{
    public function record(string $action): PendingAuditEntry;                        // unchanged
    public function audits(Package|string $package): bool;
    /** @param Closure(?Authenticatable, Model|class-string<Model>|null): bool $rule */
    public function authorizeHistory(Package|string $package, Closure $rule): self;
    public function decidesHistory(Package|string $package): bool;
    /** @param Model|class-string<Model>|null $subject */
    public function allowsHistory(Package|string $package, ?Authenticatable $user, Model|string|null $subject = null): bool;
}

namespace RefactorCircus\Keen\Audit;

final class HistoryRules
{
    public function authorize(string $package, Closure $rule): self;
    public function decides(string $package): bool;
    public function allows(string $package, ?Authenticatable $user, Model|string|null $subject = null): bool;
}

namespace RefactorCircus\Keen\Domains\Audit\Mcp\Tools;

final class ListHistoryTool extends \RefactorCircus\Keystone\Mcp\Tool
{
    public function __construct(private readonly Package $history);
    public function name(): string;          // list-{key}-history-tool
    public function description(): string;   // McpHooks::descriptionFor($this, $this->history) ?? declared
    public function handle(ListHistoryMcpRequest $request): Response|ResponseFactory; // forPackage($this->history)->persist()
    protected function package(): Package;   // $this->history
}
```

`Keen` methods resolve a string through `PackageRegistry::get()` (except `authorizeHistory()`, which only needs the key) and delegate to `HistoryRules`/`Package::flag()`/`AuditTrail` ([[public-api]]). `HistoryRules` keeps the closures private ([[value-objects]]).

### Wiring (`Domains\Audit\AuditServiceProvider`)

`register()`: `singleton(AuditTrail::class, KeenAuditTrail::class)` (as today), `singletonIf(AuditHooks::class)`, `singleton(HistoryRules::class)`.

`boot()` adds `registerHistory()`:

```php
$packages->each(function (Package $package): void {
    if (! $this->servesHistory($package, 'routes')) {
        return;
    }

    $this->loadApiRoutesFrom(
        fn () => Route::get('history', HistoryController::class)->name('history.index')->defaults('package', $package->key),
        $package,
    );
});

$this->app->make(McpHooks::class)->tools(
    fn (Package $package): array => $this->servesHistory($package, 'mcp') && $keen->audits($package)
        ? [new ListHistoryTool($package)]
        : [],
);
```

`servesHistory($package, $surface)`: `$package->key !== 'keen'`, `keen.history.enabled` and `keen.history.{$surface}` on (read with Keen's `Package::flag()`, default true), and the key not in `keen.history.except` (a non-array reads as `[]`). Route switches are read at boot; the tool callback runs on every `createContext()`. `Keen::audits()` is checked per request by both requests (404 / error), as 2.1 did.

### Requests

Both history requests return `History::rules()` and authorize with `History::allows($this->package(), $this->user(), $this->all())`. `ListHistoryRequest::package()` reads the `package` route default through `PackageRegistry::get()`; the MCP request is answered `forPackage()` by the tool. `persist()`/`handle()`: trail not available → 404/error `No audit log is available.`; `! Keen::audits()` → 404/error `Auditing is turned off for this package.`; else `History::page()` → JSON `{data, next_cursor}` / `structuredCollection(…, ['next_cursor' => …])`. Wire format is Keystone 2.1's, not Keen's own `AuditEntryResource` (whose fields differ), so existing clients and the Atrium module keep working.

### History authorization default

2.1 let any signed-in user read a package's whole history when the package set no rule and the application defined no `viewAuditLog`. That was acceptable while each package opted in with `loadHistoryRoutes()`; Keen v3 serves history on every package (Guardian, Atrium, Spotlight, … never had it), so the last fallback becomes Keen's own `view` ability (criterion 9). Per-record history (`subject_type`/`subject_id`) still follows the subject's `view` policy.

### Upgrade

`UPGRADE.md` "Upgrading to 3.0 from 2.x" (for packages and applications moving to Keystone 3 / Keen 3):

| Keystone 2.x | Keen 3.0 |
| --- | --- |
| `RefactorCircus\Keystone\Audit\AuditHooks` | `RefactorCircus\Keen\Audit\AuditHooks` |
| `RefactorCircus\Keystone\Audit\History` (`History::ABILITY`, `allows()`, `page()`, `rules()`, `pagination()`) | `RefactorCircus\Keen\Audit\History` (same members) |
| `RefactorCircus\Keystone\Audit\NullAuditTrail` | `RefactorCircus\Keen\Audit\NullAuditTrail` (not bound; bind it yourself to switch reading off) |
| `RefactorCircus\Keystone\Audit\Contracts\AuditTrail` | `RefactorCircus\Keen\Audit\Contracts\AuditTrail` |
| `RefactorCircus\Keystone\Audit\Contracts\Auditable` | `RefactorCircus\Keen\Audit\Contracts\Auditable` |
| `RefactorCircus\Keystone\Audit\Data\AuditEntry`, `AuditFilter`, `AuditPage` | `RefactorCircus\Keen\Audit\Data\AuditEntry`, `AuditFilter`, `AuditPage` |
| `RefactorCircus\Keystone\Contracts\UnauditedActionEvent` | `RefactorCircus\Keen\Contracts\UnauditedActionEvent` |
| `RefactorCircus\Keystone\Contracts\ReadActionEvent` | Unchanged (stays in Keystone) |
| `Package::make(…)->authorizeHistory($rule)` | `Keen::authorizeHistory('{key}', $rule)` from the provider's `boot()` (same closure signature) |
| `$package->decidesHistory()`, `$package->allowsHistory($user, $subject)` | `Keen::decidesHistory($package)`, `Keen::allowsHistory($package, $user, $subject)` |
| `$package->audits()` / `$this->package()->audits()` | `Keen::audits($package)` (or `app(Keen::class)->audits(...)`) |
| `$this->loadHistoryRoutes()` | Delete; Keen serves `{prefix}/history` (`{key}.history.index`) for every package |
| `final class List{Package}HistoryTool extends ListHistoryTool {}` and its `TOOLS` entry | Delete both; Keen adds `list-{key}-history-tool` to the package's server |
| `RefactorCircus\Keystone\Http\Controllers\HistoryController`, `Http\Requests\ListHistoryRequest`, `Mcp\Requests\ListHistoryMcpRequest`, `Mcp\Tools\ListHistoryTool` | Keen internals (`RefactorCircus\Keen\Domains\Audit\…`); nothing to call |
| `Server::withoutHistory($server::TOOLS)` (tests) | `$server::TOOLS` (the history tool is no longer declared) |
| `$this->registerCortex()` | Delete (Cortex v3 pulls every package; see Keystone's UPGRADE) |
| `{key}.audit.enabled` | Unchanged; also hides the package's history tool and 404s its route |
| Whole-history access without a rule or `viewAuditLog` | Now needs Keen's `keen.entries.view` (or a rule / `viewAuditLog`) |

Steps: require `refactor-circus/keen ^3.0` (with `refactor-circus/keystone ^3.0`) when the package registers audit hooks or emits `Auditable`/`UnauditedActionEvent` events, or wants a history rule; switch the imports; move `authorizeHistory()` out of `definition()` into `boot()` as `Keen::authorizeHistory()`; drop `loadHistoryRoutes()`, the history tool class and `withoutHistory()`; replace `->audits()` guards. Hosts turn history off with `keen.history.*`.

### Standards

Follows `architecture/dependencies` as being rewritten (D6): packages that integrate with the audit log require Keen; no `class_exists()` guard is added anywhere, and Keen does not require Cortex. `config/keen.php`'s `history` switches default on, a departure from "opt-in flags default false" already logged for Keen's routes/MCP and recorded again in `docs/agent/standards-feedback.md`, along with the kept `ListHistoryRequest`/`HistoryController` names.

## Out of scope

- Migrating Cortex, Guardian, Impex, PennantPlus, Polycart, Roster, Showroom, Atrium, Foundry, Troupe, RingMaster, Spotlight (their own specs; Cortex v3 is the parallel spec and relies on the names above).
- Keystone v3 itself and its hooks; Cortex's registry pull.
- A `{key}.history` OpenAPI document for other packages' routes; changes to Keen's own JSON API, MCP server, Atrium module or client.
- Tagging or publishing v3.0.0; the entry stays under `[Unreleased]`.
- Deprecation shims or class aliases for the old Keystone names.

## Risks and open questions

- **Lockstep upgrade.** Keen v3 needs Keystone ^3 while consumers stay on ^2.1, so no application can install Keen v3 until every suite package it uses has migrated. Mitigation: Keen 2.1 stays installable; consumers migrate in their own specs.
- **New history surfaces.** Packages that never served history (Guardian, Atrium, Foundry, Spotlight, …) get `/history` and a tool. Mitigated by the stricter default (criterion 9), `keen.history.except` and `{key}.audit.enabled`.
- **Tool name clashes.** A package still declaring its own `list-{key}-history-tool` would make laravel/mcp throw on duplicates; impossible on Keystone 3 (the base class is gone), noted in UPGRADE.
- **Keystone hook shape.** Built against the unmerged Keystone job; if spec review changes `McpHooks`, `each()` or `loadApiRoutesFrom()`, this spec follows.
- **laravel/mcp is suggest-only.** The tool hook only builds `ListHistoryTool` when a server asks, so Keen still boots without laravel/mcp; not separately tested.
- **Open design questions** (for `/ring-master-spec-review`):
  1. Layout of the moved HTTP/MCP pieces: `Domains/Audit/{Http,Mcp}` (chosen, S1) or top-level `src/Http`, `src/Mcp` mirroring Keystone. Public seams stay at `RefactorCircus\Keen\Audit\…` either way (fixed naming).
  2. Where rules live: `Keen::authorizeHistory()` delegating to an `Audit\HistoryRules` singleton (chosen, S2), rules held on `Keen` itself, or a `history()` method on `AuditHooks` that consumers already resolve.
  3. Default whole-history authorization without a rule or `viewAuditLog`: Keen's `view` ability (chosen, S4, breaking), any signed-in user as in 2.1, or deny.
  4. Per-package opt-out: Keen's `keen.history.except` plus `{key}.audit.enabled` (chosen), a package-side `{key}.audit.history` switch, or serve only packages whose config has an `audit` section.
  5. Which packages get history: every registered package (chosen, per D1) or only packages that registered a rule / opted in.
  6. `NullAuditTrail`: move it unbound (chosen, S8) or drop it (Keen always binds its trail).
  7. Description overrides for the history tool: Keen's tool overrides `description()` (chosen, S9), or ask the Keystone v3 spec to make `Mcp\Tool::description()` use `$this->package()` so any tool built for another package works without overriding.
  8. Wire format of the tool and route: Keystone 2.1's `{data, next_cursor}` (chosen, S3) or Keen's `AuditEntryResource` collection with `meta.next_cursor`.
  9. The ability name: `keen.abilities.history` (chosen, S5) or the `History::ABILITY` constant only.
