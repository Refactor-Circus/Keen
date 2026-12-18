# History is opt-in per package

## Goal

Packages decide whether they serve their audit history, and on which surfaces, instead of Keen injecting a route and an MCP tool into every package; and no guest ever reads audit history, whatever a package's authorization mode.

## Acceptance criteria

1. Keen registers no tool through Keystone's `McpHooks` and loads no route into any other package's group: a registered package that calls no building block has no `{key}.history.index` route and no `list-{key}-history-tool`.
2. `Keen::historyRoutes($package)`, called inside a package's route group, registers `GET history` named `history.index` (so `{key}.history.index` under the group's prefix and middleware), with the `package` route default and the invokable `HistoryController`, while `Keen::servesHistory($package, 'routes')` is true; otherwise it registers nothing.
3. `Keen::historyTools($package)` returns `[ListHistoryTool]` for the package while `Keen::servesHistory($package, 'mcp')` and `Keen::audits($package)` are true, else `[]`; spread into a server's tools in `createContext()` it is listed (directly or behind tool search) and answers as before.
4. `Keen::servesHistory($package, $surface)` is true only while `keen.history.enabled` is on and `{key}.keen.history.{surface}` is exactly `true`; an absent or non-boolean flag is off; an unknown surface throws `InvalidArgumentException`; an unknown key throws `UnknownPackageException`. The facade documents all three methods.
5. `keen.history` holds only `enabled`; `routes`, `mcp` and `except` are gone, and the config banner documents the master switch and the package flag convention.
6. `History::allows()` refuses a guest on a package whose authorization is off, with and without a subject (also through the route: 401, and the tool: `Unauthorized.`).
7. `History::allows()` refuses a signed-in user a subject whose model has no policy unless the history check (the `keen.abilities.history` Gate ability, else Keen's `view` ability) allows; the rule, policy, Gate-ability and `view` steps for signed-in users are otherwise unchanged.
8. `AuditHooks::redact()` no longer exists; `redactFor()`, `redactEverywhere()`, `redacted()` and `redactedFor()` work as before.
9. README, the Boost skill, AGENTS.md/CLAUDE.md, the config banner, CHANGELOG (Unreleased, breaking, next major) and UPGRADE.md ("Upgrading to 4.0 from 3.x", with package adoption steps and a copy-paste snippet) describe the opt-in building blocks, the flags, the hardened authorization and the removed `redact()`.
10. The test base calls `Http::preventStrayRequests()`, and `composer test` is green.

## Design

- `Keen` (entry point, facade target):
  - `servesHistory(Package|string $package, string $surface): bool` — `$surface` is `'routes'` or `'mcp'`. `keen` package's `flag('history.enabled', true)` and `config("{key}.keen.history.{surface}") === true`.
  - `historyRoutes(Package|string $package): void` — `Router::get('history', HistoryController::class)->name('history.index')->defaults('package', $key)` when served. Read at route load, so `route:cache` freezes it.
  - `historyTools(Package|string $package): array` (`list<Tool>`) — `[new ListHistoryTool($package)]` when served and audited. Built on each call.
- `AuditServiceProvider`: drops `registerHistory()`/`servesHistory()` and the Keystone `McpHooks` use.
- `History::allows()`: `null` user → false; rule; subject policy; Gate ability; Keen `view`.
- `config/keen.php`: `'history' => ['enabled' => ...]`.
- `AuditHooks`: `redact()` removed.
- Package snippet:

  ```php
  // routes/api.php of the package, loaded with $this->loadApiRoutesFrom(...)
  Keen::historyRoutes('billing');

  // BillingServer
  public function createContext(): ServerContext
  {
      $this->tools = [...self::TOOLS, ...Keen::historyTools('billing')];

      return parent::createContext();
  }

  // config/billing.php
  'keen' => ['history' => ['routes' => true, 'mcp' => true]],
  ```

- Departure: `keen.history.enabled` stays on by default (a kill switch that enables nothing alone); the per-package flags follow "opt-in defaults to false".

## Out of scope

- Adapting dependents (later per-package work).
- Changing Keen's own API, MCP server, the audited-packages endpoint or the Atrium module.
- Bumping the `composer.json` branch alias or tagging.

## Risks and open questions

- Tools added in a server's `createContext()` are not in its `TOOLS` constant, so Keystone's `Package::tools()` (and Cortex, which reads it) does not see the history tool. Decided during build, pending owner review: history stays an MCP-server tool; a package wanting it in Cortex can add it there itself.
- A guest-facing package that keeps its flags off loses nothing; a staff package that forgets the flag silently serves no history. The upgrade guide calls this out.
