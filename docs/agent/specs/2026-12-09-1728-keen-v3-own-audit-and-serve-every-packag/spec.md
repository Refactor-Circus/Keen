# Keen v3: own audit and serve every package's history

Ticket: [Refactor-Circus/Keen#14](https://github.com/Refactor-Circus/Keen/issues/14) · Release: **v3.0.0** (major, breaking) · Blocked by Keystone spec `2026-12-09-1718-keystone-v3-keep-only-generic-helpers` (Keystone v3.0.0)

## Goal

Keen becomes the single home of the suite's audit seams and history surfaces: it owns the audit contracts, hooks and data Keystone v3 drops, and serves a history route and MCP tool for every registered package itself, so packages declare nothing but an optional authorization rule.

## Acceptance criteria

### Moved from Keystone

1. These exist under `RefactorCircus\Keen\` with the public constants, properties and method signatures they had under `RefactorCircus\Keystone\` in 2.1: `Audit\AuditHooks`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\AuditEntry`, `Audit\Data\AuditFilter`, `Audit\Data\AuditPage`, `Audit\History` (including `ABILITY = 'viewAuditLog'`, `pagination()`, `rules()`, `available()`, `allows(Package, ?Authenticatable, array)`, `page(Package, array)`), and `Contracts\UnauditedActionEvent`. Keystone's `tests/Unit/AuditHooksTest.php` cases pass ported to Keen's namespace, and a reflection test (`tests/Unit/MovedSurfaceTest.php`) asserts the public constants, properties and method signatures of the moved `History`, `AuditEntry`, `AuditFilter`, `AuditPage` and `NullAuditTrail`.
2. No file under `src/`, `config/`, `workbench/` or `tests/` (except `tests/ArchTest.php`, which holds the names it scans for, and the `UPGRADE.md` test of criterion 20, which reads them from `UPGRADE.md` and hardcodes none) contains `Keystone\Audit`, `Keystone\Contracts\UnauditedActionEvent`, `Keystone\Http\Controllers\HistoryController`, `Keystone\Http\Requests\ListHistoryRequest`, `Keystone\Mcp\Requests\ListHistoryMcpRequest`, `Keystone\Mcp\Tools\ListHistoryTool`, `registerCortex`, `loadHistoryRoutes` or `withoutHistory` (source scan in `tests/ArchTest.php`, which skips itself). A grep cannot tell `$package->audits()` on a Keystone `Package` from `Keen::audits($package)` or `$keen->audits()` (likewise `authorizeHistory()`, `decidesHistory()`, `allowsHistory()`), so that part is enforced differently: Keystone v3's `Package` has no such methods, and PHPStan (part of `composer test`, criterion 24) fails any call on a `Package`-typed receiver; the scan does not grep those four method names. Arch: `RefactorCircus\Keen` does not use `RefactorCircus\Cortex`.
3. The container resolves `Audit\Contracts\AuditTrail` to `KeenAuditTrail`, and `Audit\AuditHooks`, `Audit\HistoryRules` and `Keen` each as one shared instance: a label hook registered on `app(AuditHooks::class)` from a provider's `boot()` is used by the recorder. `NullAuditTrail` is not bound by Keen.

### Composer

4. `composer.json` requires `refactor-circus/keystone` `^3.0`; `refactor-circus/cortex` appears in none of `require`, `require-dev`, `suggest`, `conflict`; `extra.branch-alias.dev-main` is `3.0.x-dev` (`tests/Feature/ComposerTest.php`). Until Keystone v3.0.0 is tagged the job installs through a gitignored `composer.local.json` path repository to the Keystone job worktree (not committed, not asserted). The Keen PR must not merge until Keystone v3.0.0 is tagged (merging `^3.0` earlier leaves `main` uninstallable for the other packages' jobs that build against this checkout); this is a PR checklist item and the ticket's blocked-by.

### Recording

5. Keen still records from Keystone's `ActionStartingEvent`/`ActionFinishedEvent` and still skips: events implementing Keystone's `ReadActionEvent`, events implementing Keen's `Contracts\UnauditedActionEvent`, read-named events (an event class whose short name starts with a read verb, by the 2.1 naming rule already in `RecordingTest`, e.g. `ListProductsActionEvent`, `ShowProductActionEvent`), Keen's own events, `keen.ignore` entries, and events of a package for which `Keen::audits()` is false. `RecordingTest` asserts each skip case above (one case per case listed) and that the Shop fixture's `ProductRowImportedActionEvent`, which implements Keen's `UnauditedActionEvent`, is not recorded.
6. `Auditable` events and every `AuditHooks` hook (`label`, `snapshot`, `subject`, `context`, `scope`, `redact`) registered under Keen's namespace shape entries exactly as before (existing `RecordingTest` and `SurfacesTest` cases).

### Keen API

7. `Keen::audits(Package|string $package): bool` is true when the package's `audit.enabled` (`Package::flag()`, default true) is on and the bound `AuditTrail` is available (`available()` must be cheap: Keen's `KeenAuditTrail::available()` returns `true` without touching the schema or database, and a test asserts it runs no query; `NullAuditTrail` returns `false`); a string names a registered key, and an unknown key throws Keystone's `UnknownPackageException`.
8. `Keen::authorizeHistory(Package|string $package, Closure $rule): Keen` stores one rule per package key (a later call replaces it; a key not yet registered is accepted). `Keen::decidesHistory(Package|string $package): bool` is true once a rule is stored. `Keen::allowsHistory(Package|string $package, ?Authenticatable $user, Model|string|null $subject = null): bool` is true without a rule, else exactly when the rule returns `true`. `HistoryRules` answers the same without the facade. A reflection test (`tests/Unit/FacadeDocblockTest.php`) asserts the `Keen` facade's `@method static` lines match every public `Keen` method.
9. `History::allows($package, $user, $input)` decides, in order: false when `Authorizer::for($package)` says the user is not authenticated; the package's rule when one is stored, called with the user and the subject the input names (the model, its class once the model is gone, or null); `view` (model) or `viewAny` (class) on that subject; true while the package's authorization is off; the Gate ability named by `keen.abilities.history` (default `History::ABILITY`) with `[$package->key]` when the Gate defines it; otherwise Keen's `view` ability (`keen.abilities.view`, default `keen.entries.view`) through Keystone's `Permissions`. A null or empty `keen.abilities.history` skips the Gate step. "Authorization is off" means `Authorizer::for($package)->enabled()` is false, i.e. `Package::authorizes()` is false (the package's `{key}.authorization.enabled` config); step 1 treats a guest as authenticated in that state. Where step 3 finds no policy for the subject's model (`Gate::getPolicyFor()` null), `view`/`viewAny` is not decisive and the check continues to step 4. A rule that returns a non-`true` value counts as a refusal. A subject whose model no longer exists is passed to the rule and to `viewAny` as its class.

9a. `tests/Feature/HistoryTest.php` has one case per step of criterion 9, each with every earlier step made inapplicable so a later step is never the one that decides: (1) guest with authorization on is refused; (2) a stored rule decides, true and false, with a Gate ability defined that would answer the opposite; (3) with no rule, the subject's `view` (model) and `viewAny` (class) policy decides, and a model with no policy falls through; (4) authorization off answers true with no rule and no policy; (5) with no rule, no policy and authorization on, the Gate ability named by `keen.abilities.history` decides; (6) with that ability undefined, Keen's `view` ability through `Permissions` decides. Further cases: `keen.abilities.history` null and `''` skip step 5; a rule returning a non-true value (`1`, `'yes'`, `null`) refuses; a subject whose model row no longer exists reaches the rule as its class.

9b. Authorization-off case. A package whose authorization is off is covered by its own `HistoryTest` case and its own route and tool cases, so the outcome is pinned rather than implied. The expected outcome follows the answer to the open question under Risks ("when a package's authorization is switched off, may any signed-in user read its whole audit history?"); this spec does not settle it, and until it is answered criterion 9 as written (step 4 answers true) is what the case asserts.

### History route

10. For every registered package other than `keen` — those registered before Keen's provider boots and those registered after — a route `{key}.history.index` answers `GET {routePrefix}/history` with that package's route middleware (asserted by comparing the route's `gatherMiddleware()` with `Package::routeMiddleware()` on two fixture packages with distinguishable middleware: the Shop fixture and a second `Billing` fixture whose `routes.middleware` differs) and a `package` default of the key, without the package calling anything. The Shop fixture (whose provider no longer calls `loadHistoryRoutes()`) has `shop.history.index` at `/shop/history`; a package registered in a test after boot gets its route (this case depends on Keystone v3's `PackageRegistry::each()` running callbacks for later keys, see "Required from Keystone v3"; the route is also asserted not to use closures, criterion 26); `keen.history.index` does not exist and `RemovedSurfacesTest`'s exact list of `keen.*` routes is unchanged.
11. The route answers as Keystone 2.1's did (stated here; no test compares against 2.1 code): 200 with `{"data": [AuditEntry::toArray(), …], "next_cursor": …}` from `AuditTrail::entries()` filtered by `source` = the key and the validated `subject_type`/`subject_id`/`action`/`per_page`/`cursor`; 422 for `subject_type` without `subject_id`; 401 for a guest; 403 when `History::allows()` refuses a signed-in user; 404 `{"message": "No audit log is available."}` while the bound trail is not available, checked first; else 404 `{"message": "Auditing is turned off for this package."}` while `Keen::audits()` is false. Because `Keen::audits()` is also false while the trail is unavailable (criterion 7), the "turned off" message is reached only when the trail is available and `{key}.audit.enabled` is off. One test per message: the first binds `NullAuditTrail` for the test; the second sets `{key}.audit.enabled` false with Keen's trail bound.
12. No history route is registered for any package while `keen.history.enabled` or `keen.history.routes` is off (string values such as `"false"` and `"0"` set in config read as false; this is a config-coercion test, not an env test), for a key listed in `keen.history.except`, or while that package's own `routes.enabled` is off. Keen's own `keen.routes.enabled` does not affect other packages' history routes. Route switches are read at boot, so each switch test sets config in `defineEnvironment()` before the app boots.

### History MCP tool

13. On every registered package's MCP server other than `KeenServer`, `tools/list` includes `list-{key}-history-tool` while `keen.history.enabled` and `keen.history.mcp` are on, the key is not in `keen.history.except` and `Keen::audits()` is true, and omits it otherwise; the switches are read on each `createContext()`, so changing config in a test needs no reboot. On the fixture `SearchShopServer` (a Shop-style server whose tools sit in a `ToolSearch` group), a `tools/call` of `tool-search` with the query `history` returns `list-shop-history-tool` among its matches. `Keen::audits()` costs nothing per call (criterion 7), so the callback needs no memoisation; no state is cached in `Keen` across requests (Octane safe), and a test asserts the tool appears and disappears when `{key}.audit.enabled` flips between two calls in one process.
14. Calling the tool (`McpTools::call(ShopServer::class, $tool, …)`, output schema checked) answers structured `{"data": […], "next_cursor": …}` with the same filters and the same `History::allows()` decision for the tool's package as the route, `Unauthorized.` when refused, and `No audit log is available.` / `Auditing is turned off for this package.` as errors, with the same precedence as criterion 11. The first is reached through a direct `ListHistoryTool::handle()` call with `NullAuditTrail` bound (the tool is not listed then, so `McpTools::call` cannot reach it); the second through `McpTools::call` with `{key}.audit.enabled` off and the tool built directly.
15. The tool's name is `list-{key}-history-tool`; its input schema is `subject_type`, `subject_id`, `action` plus `History::pagination()`'s fields; its output schema is `data` (required array of objects with `id` (integer or string), `source`, `action`, `surface`, `actor` (nullable object `id`, `label`), `subject` (nullable object `type`, `id`, `label`), `changes` (object), `context` (object), `created_at`) and `next_cursor` (nullable string, required); its description is the literal `List {label}'s audit history, newest first: who did what, through which surface, and which fields changed. Pass subject_type and subject_id for one record's history. Cursor paginated.` where `{label}` is the package's label, unless an `McpHooks::description()` callback answers for it, which receives the tool and the history's package (a callback answering only for package `shop` changes the description of `list-shop-history-tool` and of no other tool, including Keen's own). Both literals above are asserted verbatim.

### Audited packages

16. `ListAuditedPackagesAction` keeps packages for which `Keen::audits()` is true and `History::allows($package, $viewer, [])` is true; a rule registered with `Keen::authorizeHistory()` hides a package from a viewer it refuses (`AuditedPackagesActionsTest` rewritten to use it). This is an intended change to Keen's own audited-packages endpoint and MCP tool: packages the viewer's rule refuses disappear from their result. It is the only change to Keen's own JSON API or MCP server in this spec (see Out of scope).

### Provider and config

17. `KeenServiceProvider::boot()` no longer calls `registerCortex()`; Keen's own MCP server, routes, policies and abilities are registered as before, asserted by the existing `RemovedSurfacesTest`, the surface tests and the policy and ability registration tests staying green unchanged. A new test boots Keen's provider and resolves `McpHooks` and `Keen` without creating an MCP server and passes; the CI lane without `laravel/mcp` runs it.
18. `config/keen.php` gains a `history` section (with a banner containing the word `history`, each key name below and `{key}.audit.enabled`) placed before `routes` (asserted by `array_keys(config('keen'))` order): `enabled` (`KEEN_HISTORY_ENABLED`, default true, boolean-coerced), `routes` (true), `mcp` (true), `except` (`[]`). The `cortex` section stays. The default values above are asserted. `tests/Feature/ConfigPatternTest.php` passes against Keystone v3's `ConfigShape`.

### Documentation and release

19. `README.md` says packages that register audit hooks or emit `Auditable`/`UnauditedActionEvent` events require Keen; documents the history route and tool Keen adds to every package, the `keen.history` switches, `Keen::authorizeHistory()` with an example, `Keen::audits()`, and imports `AuditHooks`/`Auditable` from `RefactorCircus\Keen\Audit`. It no longer says "No package depends on Keen" or names `Keystone\Audit`. `tests/Feature/DocsTest.php` asserts these, and that the README says history routes are cached with the application so `php artisan route:cache` must be re-run after changing `keen.history.*` or registering a package.
20. A new `UPGRADE.md` "Upgrading to 3.0 from 2.x" holds the mapping table under Design ("Upgrade") and the consumer steps; `DocsTest` parses the table's left column from `UPGRADE.md` (no old name is hardcoded in tests, criterion 2), asserts every left-column name appears, and asserts each row's right-hand names exist as a class or method. `UPGRADE.md` also tells hosts to re-run `route:cache` after upgrading and after changing `keen.history.*`, and lists the audited-packages listing change (criterion 16) among its steps.
21. `CHANGELOG.md` `[Unreleased]` states v3.0.0 and has `### Breaking` (Keystone ^3.0; moved namespaces; stricter default history authorization of criterion 9; history route and tool on every package; the audited-packages listing hiding packages the viewer's rule refuses, criterion 16), `### Added` (criteria 7, 8, 10, 13, 18) and `### Removed` (`registerCortex()` call), pointing at `UPGRADE.md`. `DocsTest` asserts the three headings and the `UPGRADE.md` mention.
22. `AGENTS.md` "Role in the suite" describes Keen as owning the audit seams and serving every package's history, names `Keen::authorizeHistory()`, and no longer says no package depends on Keen or that it binds Keystone's `AuditTrail`; `DocsTest` asserts the file contains `Keen::authorizeHistory()` and omits those two phrases.
23. `openapi.json`, `client/` and `dist/atrium/` are unchanged (`OpenApiTest` and `AtriumModuleTest` pass without regenerating).
24. `composer test` passes: PHPStan, Pint, type coverage 100% and `vendor/bin/pest` (arch tests included).

### Stored data and routes

25. No persisted column and no pagination cursor holds a fully qualified class name from `RefactorCircus\Keystone\Audit` or from the moved contracts. A test records entries through the Shop fixture and asserts no `audit_entries` column value and no decoded `next_cursor` contains such a name; if one does, the data upgrade is documented in `UPGRADE.md` instead.
26. The history routes are cacheable: `{key}.history.index` uses an invokable controller class, never a closure, and a test asserts the route's `uses` action is a string.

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

`servesHistory($package, $surface)`: `$package->key !== 'keen'`, `keen.history.enabled` and `keen.history.{$surface}` on (read with Keen's `Package::flag()`, default true), and the key not in `keen.history.except` (a non-array reads as `[]`). Route switches are read at boot, so `route:cache` freezes them: a cached route file ignores later changes to `keen.history.*`, and a package registered after the cache was built gets no history route until the host re-runs `route:cache`. The tool callback runs on every `createContext()` and is never cached. `Keen::audits()` is checked per request by both requests (404 / error), as 2.1 did.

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

### Required from Keystone v3

Keen assumes exactly these from Keystone v3.0.0 (spec `2026-12-09-1718-keystone-v3-keep-only-generic-helpers`). Anything missing blocks this spec and is not added in Keen:

- `PackageRegistry::each(Closure $callback): void`: calls back once per registered package and once for each package registered later under a new key.
- `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes, ?Package $package = null): void`: loads into that package's API group (its `routePrefix()`, `routeMiddleware()`, `{key}.` name prefix; nothing when its `routes.enabled` is off).
- `McpHooks::tools(Closure $tools): self` (callback `fn (Package): array` of class strings or `Tool` instances, run on every `createContext()`) and `McpHooks::descriptionFor(Tool $tool, Package $package): ?string`.
- `Package::routePrefix(): string`, `Package::routeMiddleware(): array`, `Package::flag(string $path, bool $default): bool`, `Package::authorizes(): bool`.
- `Mcp\Tool::package(): Package` (protected, overridable).
- `Surface::entered(): ?string`.

### Standards

Follows `architecture/dependencies` as being rewritten (D6): packages that integrate with the audit log require Keen; no `class_exists()` guard is added anywhere, and Keen does not require Cortex. `config/keen.php`'s `history` switches default on, a departure from "opt-in flags default false" already logged for Keen's routes/MCP and recorded again in `docs/agent/standards-feedback.md`, along with the kept `ListHistoryRequest`/`HistoryController` names.

## Out of scope

- Migrating Cortex, Guardian, Impex, PennantPlus, Polycart, Roster, Showroom, Atrium, Foundry, Troupe, RingMaster, Spotlight (their own specs; Cortex v3 is the parallel spec and relies on the names above).
- Keystone v3 itself and its hooks; Cortex's registry pull.
- A `{key}.history` OpenAPI document for other packages' routes; changes to Keen's own JSON API, MCP server, Atrium module or client, other than the audited-packages listing now hiding packages the viewer's rule refuses (criterion 16), which is the only change to Keen's own API.
- Tagging or publishing v3.0.0; the entry stays under `[Unreleased]`.
- Deprecation shims or class aliases for the old Keystone names.

## Risks and open questions

- **Lockstep upgrade.** Keen v3 needs Keystone ^3 while consumers stay on ^2.1, so no application can install Keen v3 until every suite package it uses has migrated. Mitigation: Keen 2.1 stays installable; consumers migrate in their own specs. Keen's PR does not merge before Keystone v3.0.0 is tagged (criterion 4).
- **New history surfaces.** Packages that never served history (Guardian, Atrium, Foundry, Spotlight, …) get `/history` and a tool. Mitigated by the stricter default (criterion 9), `keen.history.except` and `{key}.audit.enabled`. The stricter default does not cover a package whose authorization is off: criterion 9 answers true there before the Gate and `view` steps, so any signed-in user may read that package's whole history (snapshots, context, actor data). That is the open question below; criterion 9b pins whatever is decided.
- **Cached routes.** History routes are cached with the application (see Wiring); hosts re-run `route:cache` after changing `keen.history.*` or adding a package (README, `UPGRADE.md`, criterion 26).
- **Stored data.** Criterion 25 checks that no stored value names a moved class.
- **Tool name clashes.** A package still declaring its own `list-{key}-history-tool` would make laravel/mcp throw on duplicates; impossible on Keystone 3 (the base class is gone), noted in UPGRADE.
- **Keystone hook shape.** Built against the unmerged Keystone job; the surface Keen depends on is listed under "Required from Keystone v3". If spec review changes any of it, this spec follows.
- **laravel/mcp is suggest-only.** The tool hook only builds `ListHistoryTool` when a server asks, so Keen still boots without laravel/mcp; criterion 17 tests it.
- **Design questions from shaping.** All nine are resolved: see `decisions.md` D-001 to D-009 (default authorization D-001, layout D-002, rule storage D-003, opt-out D-004, which packages D-005, `NullAuditTrail` D-006, description override D-007, wire format D-008, ability name D-009).
- **Open question (not decided here).** When a package's authorization is switched off, may any signed-in user read its whole audit history? Criterion 9 as written says yes; criterion 9b pins the outcome once answered.


## Addendum 2026-12-09: spec review decisions (D-010)

- Criterion 9's order changes for whole-history reads (no subject): not authenticated -> false; the package's registered rule; the `keen.abilities.history` Gate ability if defined; Keen's own `view` ability. The 'true while the package's authorization is off' step applies only when a subject is given (after `view`/`viewAny` on the subject). Tested: authorization off + no rule + user without `view` gets 403 on `/history` and from the tool.
