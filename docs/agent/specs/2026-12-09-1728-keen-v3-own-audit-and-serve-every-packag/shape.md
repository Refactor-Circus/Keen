# Keen v3: own audit and serve every package's history — Shaping Notes

Ticket: [Refactor-Circus/Keen#14](https://github.com/Refactor-Circus/Keen/issues/14) · Release: **v3.0.0** (major, breaking) · Blocked by Keystone spec `2026-12-09-1718-keystone-v3-keep-only-generic-helpers`

## Scope

Keystone v3.0.0 drops its audit seams and per-package history surface. Keen v3.0.0 takes them over and becomes the one place that records and serves audit history for the suite.

- **Moved in from Keystone** (short names kept, `RefactorCircus\Keystone\Audit\X` → `RefactorCircus\Keen\Audit\X`): `Audit\AuditHooks`, `Audit\History`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\{AuditEntry,AuditFilter,AuditPage}`; `Keystone\Contracts\UnauditedActionEvent` → `RefactorCircus\Keen\Contracts\UnauditedActionEvent`.
- **Rebuilt in Keen** (one copy serving every package, not a base class per package): the history controller, HTTP request, MCP request and MCP tool (`HistoryController`, `ListHistoryRequest`, `ListHistoryMcpRequest`, `ListHistoryTool`, under Keen's `Domains/Audit`).
- **Replaced by Keen API**: `Package::audits()` → `Keen::audits($package)`; `Package::authorizeHistory()/decidesHistory()/allowsHistory()` → `Keen::authorizeHistory()/decidesHistory()/allowsHistory()` keyed by package; `PackageServiceProvider::loadHistoryRoutes()` and every package's `ListHistoryTool` subclass → Keen adds `{routePrefix}/history` and `list-{key}-history-tool` to every registered package through Keystone v3's `PackageRegistry::each()`, `loadApiRoutesFrom($routes, $package)` and `McpHooks::tools()`; `Server::withoutHistory()` → nothing (the tool is no longer declared).
- **Switches**: `keen.history.enabled` (all history surfaces), `keen.history.routes`, `keen.history.mcp`, `keen.history.except` (package keys), plus each package's existing `{key}.audit.enabled`.
- **Kept**: recording from Keystone's `ActionStartingEvent`/`ActionFinishedEvent`, skipping Keystone's `ReadActionEvent` and Keen's `UnauditedActionEvent`; Keen's own JSON API, MCP server, Atrium module, OpenAPI document and client; Keen's `cortex` config section (Cortex v3 reads it).
- **Dropped**: Keen's `registerCortex()` call (gone from Keystone v3).
- **Docs**: `UPGRADE.md` (new) mapping every removed Keystone class/method to its Keen replacement, `CHANGELOG.md`, `README.md`, `AGENTS.md`.

Consumers' own migrations are out of scope; they stay on Keystone `^2.1` until their own specs.

## Decisions

Taken by the user on 2026-12-09 (binding; shared Keystone-split brief):

- D1. Audit and history move from Keystone to Keen. Keen serves every registered package's history itself: loops Keystone's `PackageRegistry`, adds `{prefix}/history` per package and a history MCP tool on each package's server. Packages that emit audit hooks or `Auditable` events require Keen.
- D2. `ReadActionEvent` stays in Keystone (generic read marker); authorization stays in Keystone.
- D3. Cortex pulls every package from the registry; Keystone gains generic hooks (`McpHooks`, `PackageRegistry::each()`, `Package::routePrefix()/routeMiddleware()`, `loadApiRoutesFrom($routes, $package)`, `Surface::entered()`).
- D4. Cortex requires Keen and has its history served by Keen; Keen never requires Cortex (no cycle).
- D5. Keen v3 requires `refactor-circus/keystone ^3.0`, built against the Keystone job worktree through a gitignored `composer.local.json` until v3.0.0 is tagged.
- D6. `architecture/dependencies` is being rewritten (separate PR): require the siblings you integrate with, turn unwanted parts off in config, no `class_exists()` guards or null seams for suite packages.
- D7. Keen registers per-package history authorization itself (Keystone decision S5), e.g. `Keen::authorizeHistory(string $package, Closure $rule)`.
- D8. Fixed naming (shared with the parallel Cortex spec): moved classes keep short names under `RefactorCircus\Keen\Audit\…` and `RefactorCircus\Keen\Contracts\UnauditedActionEvent`.

Taken while shaping (unattended; open for spec review, see spec "Risks and open questions"):

- S1. Public seams (`Audit\…`, `Contracts\…`) are top-level package-wide code; the history controller, requests and tool live in Keen's `Domains/Audit` with Keen's other HTTP/MCP code.
- S2. Per-package rules are held by a small singleton `Audit\HistoryRules`; `Keen` delegates to it (public-api: thin entry point, logic in instances). `History::allows()` reads it.
- S3. Wire format and names stay exactly as Keystone 2.1: route `{key}.history.index` at `GET {prefix}/history`, tool `list-{key}-history-tool`, payload `{data, next_cursor}` of `AuditEntry::toArray()`.
- S4. Stricter default for the whole history of a package with no rule: the Gate's history ability when defined, else Keen's own `view` ability — not "any signed-in user" as in 2.x, because Keen now serves history on packages that never opted in.
- S5. The history ability name comes from `keen.abilities.history` (default `History::ABILITY`), as `AuditEntryPolicy` already does.
- S6. Route switches are read at boot (no route when off); `Keen::audits()` is read per request (404 when off, as 2.x). The tool's switches and `audits()` are read on every `createContext()`.
- S7. Keen's own package (`keen`) gets no history route or tool: its actions are never recorded.
- S8. `NullAuditTrail` moves and stays unbound: a test double and a way for a host to switch reading off.
- S9. Keen's history tool overrides `description()` so `McpHooks::descriptionFor()` receives the history's package, not `keen` (Keystone's `Tool::description()` resolves the class owner).

## Context

- Keystone v3 spec (`Keystone--2026-12-09-1718-keystone-v3-keep-only-generic-helpers/docs/agent/specs/…/spec.md`) defines the hooks used here and an informative Keen example; its UPGRADE table points at "Keen's UPGRADE" for `authorizeHistory()` and `audits()`.
- Product docs: none constrain this beyond Keen being the suite's audit log.
- Consumers today (grep of src/ and tests/ in Cortex, Guardian, Impex, PennantPlus, Polycart, Roster, Showroom, Atrium): see references.md; every call site maps to a row of the UPGRADE table.
- No UI change: the Atrium module reads `keen.entries.index` by source, not package history routes.

## Standards

- `architecture/dependencies` — Keen now owns the audit seams other packages require it for; departures from the current text cite the D6 rewrite.
- `architecture/public-api` — new `Keen` methods delegate to an instance; facade docblock; breaking major for moved namespaces.
- `architecture/service-providers` — history routes and hook registered from `boot()`, bindings in `register()`, switches with strict checks.
- `architecture/container-bindings` — `AuditHooks`, `HistoryRules` singletons (code-registered state), `AuditTrail` contract binding.
- `architecture/configuration` — new `keen.history` section with banner, boolean-coerced switches.
- `architecture/domain-modules` — moved HTTP/MCP pieces live in `Domains/Audit`; public seams top-level.
- `architecture/naming` — moved classes keep their names (departure from `Index{Entity}Request` noted).
- `http/authorization` — history authorization defaults and guest 401 vs 403.
- `http/routes` — routes inside each package's group, named `{key}.history.index`.
- `http/request-persist` — HTTP and MCP history requests share rules and `persist()`.
- `testing/arch-tests`, `testing/test-layers` — arch rules for removed Keystone names, ported tests at the public seams.
