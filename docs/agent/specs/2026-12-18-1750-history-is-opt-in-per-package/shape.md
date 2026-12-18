# History is opt-in per package — Shaping Notes

## Scope

Breaking change (next major, 4.0). Keen 3 injects history into every other registered package: `AuditServiceProvider::registerHistory()` loads `GET {prefix}/history` into each package's route group and registers `list-{key}-history-tool` on each package's MCP server through Keystone's `McpHooks::tools()`. A package cannot say no, and a package with a public surface gets an audit endpoint it never asked for. Worse, `History::allows()` takes Keystone's `Authorizer::authenticated()`, which is true for a guest while the package's authorization is off, and then allows any subject without a policy (step 4). Barker's UCP endpoint (`->authorization(false)`, no auth middleware) would therefore let a guest read a record's audit trail.

Outcome: Keen stops injecting; packages declare history themselves with public building blocks, behind per-package config flags; history always needs a signed-in user. The owner asked for no backwards compatibility: remove, don't deprecate. The deprecated global `AuditHooks::redact()` (from the merged redaction job) is removed at the same time.

## Decisions

Owner approved the work. Every choice below was decided during build, pending owner review.

- D-1 Remove the `McpHooks::tools()` registration and the automatic per-package routes from `AuditServiceProvider`. Keen keeps its own JSON API and MCP server unchanged.
- D-2 Building blocks on the `Keen` entry point (and facade): `Keen::historyRoutes(Package|string $package): void`, called inside the package's own route group (its routes file, loaded with `loadApiRoutesFrom()`), so the group's prefix, middleware and `{key}.` name prefix apply; and `Keen::historyTools(Package|string $package): array` (`list<Tool>`), spread into the package server's `$tools` in its `createContext()` (laravel/mcp's `boot()` runs only from `start()`, which Keystone's `McpTools::call()` skips, and `createContext()` re-decides per message). A list, not a nullable single tool, so "off" is `[]` and the call site is one spread.
- D-3 Flag convention: `{key}.keen.history.routes` and `{key}.keen.history.mcp`, booleans, read strictly (`=== true`; absent, `'true'` or `1` are off). Packages default them on only for authenticated or staff surfaces. Helper: `Keen::servesHistory(Package|string $package, string $surface): bool` (`routes` or `mcp`, anything else throws `InvalidArgumentException`), true only while `keen.history.enabled` is on and the package's flag is `true`. The building blocks ask it, so a package's one line plus its flag is the whole opt-in.
- D-4 `keen.history.enabled` stays the host's master kill switch (`KEEN_HISTORY_ENABLED`, on by default: it enables nothing by itself). `keen.history.routes`, `keen.history.mcp` and `keen.history.except` are removed.
- D-5 `historyTools()` also returns `[]` while `Keen::audits()` is false, as the injected tool was hidden then. The route still answers 404 in that case.
- D-6 `History::allows()`: a guest (null user) is always refused, whatever the package's authorization mode, rule or abilities. The "subject allowed while the package's authorization is off" step is removed: a subject whose model has no policy falls through to the whole-history check (the `keen.abilities.history` Gate ability, else Keen's `view` ability), so only someone who may read the package's history may read that subject's. Order: guest → package rule → subject policy → history Gate ability → Keen `view`.
- D-7 `AuditHooks::redact()` is removed; `redactFor()` / `redactEverywhere()` replace it. `redacted()` and `redactedFor()` stay.
- D-8 Version: the CHANGELOG `Unreleased` section is marked breaking (next major, 4.0); `UPGRADE.md` gains "Upgrading to 4.0 from 3.x" with adoption steps for packages and hosts, and the "Scoped redaction (3.x)" section folds into it. The `composer.json` branch alias is left for the release.
- D-9 Test fixtures adopt the building blocks (Shop: routes and both MCP servers; Billing: routes only, to keep the "own middleware" check). `Http::preventStrayRequests()` is added to the test base.
- D-10 Dependents are adapted by later per-package work; this job lists them only.

## Context

- References: see `references.md`.
- No product docs; no UI surface (Atrium's History pages read Keen's own `entries?source=` API, unaffected).
- Dependents (`ringside impact --list`): Almanac, Atrium, BoxOffice, Callsheet, Cortex, Dromedary, Guardian, Heckler, Impex, PennantPlus, Polycart, Roster, Showroom, Spotlight, Tarmac.

## Standards

- architecture/public-api — new entry-point methods; facade docblock must match.
- architecture/configuration — `keen.history` loses keys; package flags are opt-in booleans (absent = off), which resolves the 2026-12-09 feedback row on history defaults.
- http/authorization — a refused guest gets 401, a refused user 403; history authorization is hardened.
- http/routes — the history route is registered inside the owning package's group.
- testing/test-layers — feature tests for routes, MCP and `History::allows()`.
