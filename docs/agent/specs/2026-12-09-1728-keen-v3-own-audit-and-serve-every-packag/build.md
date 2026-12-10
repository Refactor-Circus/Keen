# Build log

## Group 1 (salvaged)

**Found.** The first build agent ended without a result and committed nothing. The worktree held almost all of group 1, uncommitted:
- `composer.json` was on `refactor-circus/keystone ^3.0` with alias `3.0.x-dev`.
- The gitignored `composer.local.json` was installed: `vendor/refactor-circus/keystone` symlinks to the Keystone job worktree.
- The Unit testsuite was in place.
- The moved seams were under `src/Audit/` and `src/Contracts/`. They are identical to Keystone 2.1 apart from the namespace and docblocks.
- `HistoryRules` and the four new `Keen` methods existed, along with matching facade lines.
- The wiring and import switches were done.
- All group 1 tests were written.

There was no lock file and no merge or rebase in progress.

**Fixed while salvaging.**
- `tests/Unit/MovedSurfaceTest.php`: the reflection helper joined empty parts into double spaces. It also compared reflection's resolved `self` (the full class name) and its own union order (`string|int`) with the declared signatures. It now drops empty parts, writes the class's own name as `self` and sorts union members. The expected 2.1 signatures are unchanged.
- Pint import order and brace fixes in six group files.
- Task 1.7: added the two `docs/agent/standards-feedback.md` rows, for the kept `ListHistoryRequest`/`HistoryController` names (naming) and the `keen.history` switches being on by default (configuration).

**Committed.** Tasks 1.1 to 1.7, only the group's listed paths. `composer.local.json` is not committed. `composer lint:check` and `composer analyse` pass. `composer test:unit` passes 246 of 249; every test in the group's files passes.

**Left (task 1.8 is not ticked).** Three tests outside the group's file list fail. The salvage run could not touch them:
- `tests/Feature/Http/AuditedPackagesTest.php` ("lists the audited packages by key and label") and `tests/Feature/Mcp/ListAuditedPackagesToolTest.php` ("answers the audited packages as structured content"): with no rule and no `viewAuditLog`, the viewer now needs Keen's `keen.entries.view`. This is the intended change in criterion 16 and D-001/D-010. Both tests should grant it, as `AuditedPackagesActionsTest`'s `historyReader()` does with `FakePermissions`.
- `tests/Modes/RenamedTables/RenamedTablesTest.php` ("lists, shows and records entries over the json api and mcp"): `/shop/history` returns 404 because the Shop fixture no longer calls `loadHistoryRoutes()`. It should pass once group 2 serves `{key}.history.index`. That request names a subject whose model has no policy, so whether the viewer passes `History::allows()` depends on `shop.authorization.enabled` (step 4) or a `keen.entries.view` grant. Group 2 should check this when the route exists.

## Group 1 (retry: task 1.8)

**Files.**
- `tests/Pest.php`: `historyReader()` moved here from `AuditedPackagesActionsTest.php`, so other test files can use it. It returns a user granted `keen.entries.view` through `FakePermissions`.
- `tests/Feature/AuditedPackagesActionsTest.php`: the local `historyReader()` and its unused `Permissions` import are removed.
- Outside the group's file list: `tests/Feature/Http/AuditedPackagesTest.php` and `tests/Feature/Mcp/ListAuditedPackagesToolTest.php`. Their viewer is now `historyReader()`. This follows criterion 16 and D-001/D-010: a package with no rule is listed only to a viewer with Keen's `view` ability.

**Tests.**
- `composer lint:check` passes.
- `composer analyse` passes.
- `composer test:unit` passes 248 of 249.

The one failure is `tests/Modes/RenamedTables/RenamedTablesTest.php` ("lists, shows and records entries over the json api and mcp"). At line 72, `/shop/history` answers 404 because no route serves it until group 2 adds `{key}.history.index` (task 2.4). Group 1 cannot fix this inside its scope, so task 1.8 stays unticked.

**Deviations.** Two test files outside the group's list were edited, as listed above.

## Group 2

**Files.**
- `config/keen.php`: a new `history` section (`enabled` from `KEEN_HISTORY_ENABLED`, boolean-coerced; `routes`, `mcp`, `except`), placed after `tables` and before `routes`. Its banner names each key, `{key}.audit.enabled`, the authentication middleware each package's `routes.middleware` must keep (`auth:api`) and the `route:cache` re-run. The `cortex` section stays. The `abilities.history` note in the Authorization banner no longer calls `viewAuditLog` Keystone's.
- `src/Domains/Audit/Http/Controllers/HistoryController.php`: final and invokable; returns `$request->persist()`.
- `src/Domains/Audit/Http/Requests/ListHistoryRequest.php`: final, on Keystone's `Http\Requests\Request`. `package()` reads the route's `package` default through `PackageRegistry::get()`, `rules()` is `History::rules()`, and `authorize()` is `History::allows($this->package(), $this->user(), $this->all())`. `persist()` answers 404 `No audit log is available.` while the trail is unavailable, then 404 `Auditing is turned off for this package.` while `Keen::audits()` is false, else `History::page()->toArray()`.
- `src/Domains/Audit/AuditServiceProvider.php`: `boot()` calls `registerHistory()`. It runs `PackageRegistry::each()` and calls `loadApiRoutesFrom(closure, $package)` with `Route::get('history', HistoryController::class)->name('history.index')->defaults('package', $key)`. `servesHistory($package, $surface)` refuses Keen's own key and checks `keen.history.enabled` and `keen.history.{surface}` through Keen's `Package::flag()` (default true). A package listed in `keen.history.except` is refused; a non-array `except` reads as none. Group 3 reuses the `$surface` argument for `mcp`.
- `tests/Fixtures/Billing/BillingServiceProvider.php`: the second fixture package.
- `tests/TestCase.php`: registers `BillingServiceProvider` before `KeenServiceProvider`, so one package registers before Keen and Shop registers after. Billing's config has prefix `billing`, middleware `['api', 'auth:api']` (Shop has `['api']`) and `audit.enabled` false.
- Tests: `tests/Feature/Http/HistoryRouteTest.php` (criteria 9b/D-010, 10, 11, 12, 26), `tests/Feature/HistoryConfigTest.php` (criterion 18) and `tests/Feature/StoredClassNamesTest.php` (criterion 25).
- `tests/Feature/ConfigPatternTest.php` and `tests/Feature/HistoryTest.php` are unchanged. `ConfigPatternTest` passes against Keystone v3's `ConfigShape`, and group 1 already covered criteria 9/9a/D-010 at the `History` level.

**Tests.**
- `composer test:unit` passes 290 of 290. This includes `tests/Modes/RenamedTables/RenamedTablesTest.php`, which group 1 left failing (D-011). Its per-record `/shop/history` read now passes through the authorization-off shortcut (Shop's authorization is off and `ProductModel` has no policy), so group 1's task 1.8 is now met too.
- `composer lint:check` passes.
- `composer analyse` passes.
- `composer test:types` is at 100%.
- Criterion 25 holds: no stored column and no decoded cursor names a moved class under either namespace, so `UPGRADE.md` needs no data upgrade step.

**Deviations.**
- Outside the group's file list: `tests/Feature/RemovedSurfacesTest.php`. Its exact `array_keys(config('keen'))` list gains `history` between `tables` and `routes`, which criterion 18 requires. Its `keen.*` route list is unchanged.
- Billing keeps `audit.enabled` off. Otherwise it would join the exact package lists asserted in `AuditedPackagesActionsTest`, `Http/AuditedPackagesTest` and `Mcp/ListAuditedPackagesToolTest`, which are outside this group's files. Its route is still served and answers 404 `Auditing is turned off for this package.`, which `HistoryRouteTest` asserts.
- `StoredClassNamesTest` derives the Keystone 2.x names from Keen's class names instead of writing them out. The criterion 2 source scan in `tests/ArchTest.php` would otherwise flag the file.

## Group 3

**Files.**
- `src/Domains/Audit/Mcp/Requests/ListHistoryMcpRequest.php`: final, on Keystone's `Mcp\Requests\Request`. It uses `History::rules()` and authorizes with `History::allows($this->package(), $this->user(), $this->all())`. `handle()` answers the error `No audit log is available.` while the trail is unavailable, then `Auditing is turned off for this package.` while `Keen::audits()` is false. Otherwise it answers `structuredCollection(AuditEntry::toArray()…, ['next_cursor' => …])`. The tool names the package through `forPackage()`.
- `src/Domains/Audit/Mcp/Tools/ListHistoryTool.php`: final, on Keystone's `Mcp\Tool`, built with `__construct(Package $history)`.
  - `name()` is `list-{key}-history-tool`.
  - `description()` is `McpHooks::descriptionFor($this, $this->history)`, else the literal of criterion 15. A throwing callback is reported and the literal kept, as Keystone's `Tool::description()` does.
  - `handle()` is `forPackage($this->history)->persist()`. `package()` returns `$this->history`.
  - The input and output schemas are 2.1's.
- `src/Domains/Audit/AuditServiceProvider.php`: `registerHistory()` also registers `McpHooks::tools(fn (Package) => servesHistory($package, 'mcp') && Keen::audits($package) ? [new ListHistoryTool($package)] : [])`. It caches nothing: each `createContext()` reads the switches and builds a new tool.
- `tests/Fixtures/Shop/Mcp/ShopServer.php` (tools listed directly), `tests/Fixtures/Shop/Mcp/SearchShopServer.php` (`[ToolSearch::class => self::TOOLS]`) and `tests/Fixtures/Shop/Mcp/Tools/PingShopTool.php`.
- `tests/Fixtures/Shop/ShopServiceProvider.php`: declares `->server(ShopServer::class)`. It does not call `registerMcpServer()`, because the tests reach the servers directly.
- `.github/workflows/tests.yml`: a new `without-mcp` job. It installs, runs `composer remove --dev laravel/mcp`, fails if `laravel/mcp` is still installed, and runs `vendor/bin/pest tests/Feature/BootWithoutMcpTest.php`.
- Tests:
  - `tests/Feature/Mcp/HistoryToolTest.php` covers criteria 9b/D-010, 13, 14 and 15.
  - `tests/Feature/BootWithoutMcpTest.php` covers criterion 17. It boots and resolves `McpHooks` and `Keen` without resolving an MCP server, and asserts that the CI lane exists.

**Tests.**
- `composer test:unit` passes 322 of 322.
- `composer lint:check` passes.
- `composer analyse` passes.
- `composer test:types` is at 100%.
- The no-MCP lane was checked locally with a prepended autoloader that hides every `Laravel\Mcp` class. `BootWithoutMcpTest` passes that way. Before the `TestCase` change below, it failed with `Class "Laravel\Mcp\Server\McpServiceProvider" not found`.

**Deviations.**
- Outside the group's file list: `tests/TestCase.php`. `getPackageProviders()` now lists `McpServiceProvider` only when the class exists. Without this, no Feature test can boot in the lane that removes laravel/mcp. Pest binds `TestCase` to `tests/Feature`, so the test file cannot pick another test case.
- Criterion 14's "turned off" case: Keen no longer lists the tool while `shop.audit.enabled` is off. The test therefore gives `ShopServer` a directly built `ListHistoryTool` through its own `McpHooks::tools()` callback, then calls it with `McpTools::call`.
- Criterion 15's description case: the test's callback answers only for package `shop` and a `ListHistoryTool`. A callback keyed on the package alone would also change the Shop's own `ping-shop-tool`. The test asserts that Billing's history tool, `ping-shop-tool` and every Keen tool keep their descriptions, and that the history tool is asked with `shop` while Keen's tools are asked with `keen`.
- The tool-search case calls `search_tools`, laravel/mcp's name for the tool-search tool, through a real `tools/call` on `SearchShopServer`.

## Group 3 (retry)

**Found.** Commit 2143c48 already holds every group 3 task (3.1 to 3.6), and the worktree was clean. The retry checked that work against criteria 9b/D-010, 13, 14, 15 and 17 and changed no code.

**Tests.**
- `composer test:unit` passes 322 of 322.
- `composer lint:check` passes.
- `composer analyse` passes.
- `composer test:types` is at 100%.

**Deviations.** None beyond those listed under Group 3.

## Group 4

**Files.**
- `tests/Feature/DocsTest.php`: written before the docs, and it failed on 15 cases first. It covers:
  - Criterion 19 (README): the paragraph that says to require refactor-circus/keen names audit hooks, `Auditable` and `UnauditedActionEvent`. The README imports `AuditHooks` and `Auditable` from Keen (built from `::class`). It documents the history route, the tool, the wire format and both 404 messages, the four `keen.history.*` switches with `KEEN_HISTORY_ENABLED`, a PHP example calling `Keen::authorizeHistory('…', fn (…`, `Keen::audits()`, and the `route:cache` paragraph. It does not say "no package depends on Keen".
  - Criterion 20 (UPGRADE.md): the test parses the table under "Upgrading to 3.0 from 2.x". Every name in `tests/ArchTest.php`'s criterion 2 list, read from that file, must appear in the left column, and every left cell must name something. Every right-hand class, `Class::method()`, `Class::CONSTANT`, `Class::class` and bare `method()` (on the cell's class) must exist. At least 15 names must be checked. The test also requires `route:cache` "after upgrading" and after `keen.history.*` changes, the audited-packages listing change, `keen.entries.view` and the "No data upgrade" note (criterion 25).
  - Criterion 21 (CHANGELOG): `[Unreleased]` names v3.0.0, has `### Breaking`, `### Added` and `### Removed`, and mentions `UPGRADE.md`. Breaking and Added must also cover their criteria.
  - Criterion 22 (AGENTS.md and CLAUDE.md): "Role in the suite" contains `Keen::authorizeHistory()`, "audit seams" and "every package". Neither file says "no (other) package depends on" or "binds Keystone's `AuditTrail`".
  - Every document (README, the Boost skill, CLAUDE.md, AGENTS.md) names neither the old audit namespace nor any old class name that the upgrade table maps to a Keen class.
  - The v2.0.0 CHANGELOG cases are kept. Their misnamed helpers (`keenDocsUnreleased`, which read v2.0.0) became `keenDocsRelease()` and `keenDocsReleaseSubsection()`.
  - A mutation check passed: renaming `Keen::decidesHistory` in the table made the existence case fail.
- `UPGRADE.md` (new): "Upgrading to 3.0 from 2.x" has the spec's mapping table. Abbreviated names (`AuditFilter`, `Http\Requests\ListHistoryRequest`, `Domains\Audit\…`) are written out in full so every name is checkable. It has steps for packages and steps for applications. The application steps cover `route:cache` after upgrading and after changing `keen.history.*`, history on every package and how to turn it off, the stricter whole-history default (D-001, D-010), and the audited-packages listing change (criterion 16). A "Stored data" section gives criterion 25's outcome: no data upgrade.
- `README.md`: the intro no longer says no package depends on Keen. It says which packages require Keen and links UPGRADE.md. There is a new "Package history" section: route, tool, wire format, status codes, the `keen.history` switch table, `route:cache`, the authorization order of `History::allows()` as amended by D-010, the `Keen::authorizeHistory()` example, `decidesHistory`/`allowsHistory`, `Keen::audits()` and `NullAuditTrail`. The config table gains `keen.history.enabled`. The audited-packages text follows criterion 16. The "How packages shape their entries" section imports from `RefactorCircus\Keen\Audit` and adds an `Auditable` example and `UnauditedActionEvent`.
- `CHANGELOG.md`: `[Unreleased]` states v3.0.0, with Breaking (Keystone ^3.0, moved namespaces, stricter history default, history on every package, audited-packages listing), Added (criteria 7, 8, 10, 13, 18) and Removed (the `registerCortex()` call). It points at UPGRADE.md.
- `AGENTS.md`: "Role in the suite" describes Keen as owning the audit seams and serving every package's history. It names `Keen::authorizeHistory()`, the history wiring, `History::allows()`'s order and where the removed names live. A duplicated "Auth" bullet is gone, and the Config and Audited packages bullets are updated. `CLAUDE.md` is a symlink to `AGENTS.md`, so it changes with it.

**Tests.**
- `composer test` passes: PHPStan has no errors, Pint passes, type coverage is 100% and Pest passes 341 of 341.
- Criterion 23: `git diff --stat main -- openapi.json client dist/atrium` is empty, and `OpenApiTest` and `AtriumModuleTest` pass without regenerating.

**Deviations.**
- Outside the group's file list: `resources/boost/skills/keen-development/SKILL.md`. It told consumers to import `AuditHooks` and `Auditable` from Keystone. It now uses the Keen names and documents the history route, the tool, the switches, `route:cache`, `Keen::authorizeHistory()` and `Keen::audits()`. DocsTest's "names none of the audit seams" case covers it.
- `tests/ArchTest.php` is unchanged. Task 4.1 says to exempt the UPGRADE test from the criterion 2 scan, but `DocsTest` writes none of the forbidden names. It reads them from `ArchTest.php` and `UPGRADE.md`, or derives them from Keen's class names. The scan therefore still covers `DocsTest` and proves criterion 2's "hardcodes none".

## Group 4 (retry)

**Found.** Commit 6a7edf4 already holds every group 4 task (4.1 to 4.4), and the worktree was clean. The retry re-ran the release gate and changed no code or documents.

**Tests.**
- `composer test` passes: PHPStan has no errors, Pint passes, type coverage is 100% and Pest passes 341 of 341.
- Criterion 23: `git diff --stat main -- openapi.json client dist/atrium` is empty.

**Deviations.** None beyond those listed under Group 4.
