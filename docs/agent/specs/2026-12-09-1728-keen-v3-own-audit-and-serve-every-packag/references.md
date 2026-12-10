# References

## Code that moves in (Keystone 2.1, `/Users/jay/Projects/packages/Keystone`)

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Audit/AuditHooks.php`, `Contracts/AuditTrail.php`, `Contracts/Auditable.php`, `NullAuditTrail.php`, `Data/AuditEntry.php`, `Data/AuditFilter.php`, `Data/AuditPage.php` | Moved verbatim (namespace and doc comments only). | Keep public signatures; reword docblocks that say "whether or not Keen is installed". |
| `src/Audit/History.php` | Validation rules, pagination, `allows()`, `page()`. | Moves; `allows()` reads Keen's `HistoryRules` instead of `Package::decidesHistory()`, the ability name from `keen.abilities.history`, and falls back to Keen's `view` ability (spec S4). |
| `src/Contracts/UnauditedActionEvent.php` | Marker the recorder skips. | Moves to `RefactorCircus\Keen\Contracts`. |
| `src/Http/Controllers/HistoryController.php`, `Http/Requests/ListHistoryRequest.php` | Invokable controller; request resolves the package from the `package` route default, 404s while no trail / auditing off. | Same flow in Keen's `Domains/Audit/Http`; request overrides `package()`. |
| `src/Mcp/Requests/ListHistoryMcpRequest.php`, `Mcp/Tools/ListHistoryTool.php` | Abstract tool subclassed per package; request answered `forPackage()`. | One `final` tool constructed with a `Package`; input/output schemas and name/description kept. |
| `src/Packages/Package.php` `authorizeHistory()/decidesHistory()/allowsHistory()/audits()` | Per-package rule and audit switch. | Become `Keen::authorizeHistory/decidesHistory/allowsHistory/audits`, keyed by package. |
| `src/Support/PackageServiceProvider.php` `loadHistoryRoutes()` | `Route::get('history', HistoryController::class)->name('history.index')->defaults('package', $key)` inside `loadApiRoutesFrom()`. | Same route through Keystone v3's `loadApiRoutesFrom($routes, $package)` for each package. |
| `src/Mcp/Server.php` `withoutHistory()` / `createContext()` | Strips the history tool while the package does not audit. | Replaced by the `McpHooks::tools()` callback returning nothing then. |
| `tests/Feature/HistoryTest.php`, `tests/Unit/AuditHooksTest.php`, `tests/Fixtures/FakeAuditTrail.php` | Cases for route, tool, authorization, rules, audit switch, hooks and filters. | Port into Keen's tests against the Shop fixture. |

## Keystone v3 hooks used (spec in `Keystone--2026-12-09-1718-keystone-v3-keep-only-generic-helpers`)

| Hook | Use |
| --- | --- |
| `PackageRegistry::each(Closure)` | Add the history route for every package, including ones registered later. |
| `Support\ServiceProvider::loadApiRoutesFrom($routes, ?Package $package)` | Load `GET history` into each package's group (prefix, middleware, `{key}.` names, its `routes.enabled`, route cache). |
| `Mcp\McpHooks::tools()` / `descriptionFor()` | Add `ListHistoryTool` to each package server; resolve description overrides for the history's package. |
| `Mcp\Requests\Request::forPackage()` | MCP history request answers for the tool's package. |
| `Testing\McpTools::call($server, Tool $instance, …)` | Call the per-package tool instance in tests with its output schema checked. |
| `Package::flag()` | `audit.enabled` and Keen's switch reads. |

## Keen code that changes (`/Users/jay/Projects/packages/Keen`)

| Location | Change |
| --- | --- |
| `src/KeenServiceProvider.php` | Drop `registerCortex()`. |
| `src/Domains/Audit/AuditServiceProvider.php` | Bind `AuditHooks`, `HistoryRules`; keep `AuditTrail` → `KeenAuditTrail`; register history routes and tool hook in `boot()`. |
| `src/Domains/Audit/Services/AuditRecorder.php`, `Snapshots.php`, `Labels.php`, `KeenAuditTrail.php`, `Models/AuditEntryModel.php` | Import Keen's own `Audit\…`/`Contracts\…`; `Keen::audits()` for the package switch. |
| `src/Domains/Audit/Actions/ListAuditedPackagesAction.php`, `Policies/AuditEntryPolicy.php` | `History`/`Keen::audits()` from Keen. |
| `src/Keen.php`, `src/Facades/Keen.php` | New methods + docblock. |
| `config/keen.php` | New `history` section; `abilities.history` banner names Keen's `History::ABILITY`. |
| `tests/Fixtures/Shop/ShopServiceProvider.php` | Drop `loadHistoryRoutes()`; add a `ShopServer` so the tool hook has a server. |
| `tests/Feature/AuditedPackagesActionsTest.php` | `Keen::authorizeHistory()` in place of `Package::authorizeHistory()`. |

## Consumers (for UPGRADE.md; their migrations are out of scope)

| Package | Uses today |
| --- | --- |
| Cortex | `authorizeHistory()` in `definition()`, `loadHistoryRoutes()`, `ListCortexHistoryTool extends ListHistoryTool`, tests call `History::allows()` |
| Guardian | `AuditHooks` (Scim, Sso, TwoFactor, `Support\Labels`), `AuditTrail::available()` guard, tests use `NullAuditTrail`, `registerCortex()` |
| Impex | `authorizeHistory()`, `loadHistoryRoutes()`, `ListImpexHistoryTool`, `Auditable` on `MessageReplayedActionEvent`, tests `Server::withoutHistory()`, `->audits()` |
| PennantPlus | `authorizeHistory()`, `loadHistoryRoutes()`, `ListPennantPlusHistoryTool`, `Auditable` |
| Polycart | `loadHistoryRoutes()`, `ListPolycartHistoryTool`, `Auditable` events, `AuditHooks` behind `$this->package()->audits()`, tests `withoutHistory()` |
| Roster | `authorizeHistory()`, `loadHistoryRoutes()`, `ListRosterHistoryTool`, `AuditHooks` (`Support\Audit`), `History::ABILITY` Gate definition, `Roster::auditing()` → `->audits()`, `UnauditedActionEvent` on import-row events, tests `withoutHistory()` |
| Showroom | `authorizeHistory()`, `loadHistoryRoutes()`, `ListShowroomHistoryTool`, `AuditHooks` in nine domain providers behind `->audits()`, `UnauditedActionEvent` on transfer chunk events, tests `withoutHistory()` |
| Atrium | tests fake `AuditTrail`/`AuditEntry`/`AuditFilter`/`AuditPage` |
