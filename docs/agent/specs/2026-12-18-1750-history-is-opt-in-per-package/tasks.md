# Tasks: History is opt-in per package

## Group 1: Building blocks, removed injection and hardened authorization
depends on: none
files: src/Keen.php, src/Facades/Keen.php, src/Domains/Audit/AuditServiceProvider.php, src/Audit/History.php, src/Audit/AuditHooks.php, config/keen.php, tests/TestCase.php, tests/Fixtures/Shop/ShopServiceProvider.php, tests/Fixtures/Shop/Mcp/ShopServer.php, tests/Fixtures/Shop/Mcp/SearchShopServer.php, tests/Fixtures/Billing/BillingServiceProvider.php, tests/Feature/HistoryTest.php, tests/Feature/HistoryConfigTest.php, tests/Feature/Http/HistoryRouteTest.php, tests/Feature/Mcp/HistoryToolTest.php, tests/Unit/AuditHooksTest.php, tests/Feature/RedactionTest.php, tests/Feature/RecordingTest.php
criteria: 1, 2, 3, 4, 5, 6, 7, 8, 10

- [ ] 1.1 Write tests: opt-in routes and tools (flag on, off, absent, non-boolean, master switch, unknown surface/key), no injection for a package that opts in to nothing, guest refused on an authorization-off package with and without subject (unit, route, tool), subject without policy needs the history check, config defaults; drop `redact()` uses
- [ ] 1.2 Implement `Keen::servesHistory()`, `historyRoutes()`, `historyTools()`, facade docblock; remove the injection and `keen.history.{routes,mcp,except}`; harden `History::allows()`; remove `AuditHooks::redact()`; fixtures opt in; `Http::preventStrayRequests()` in the test base
- [ ] 1.3 Run composer test:unit; all green

## Group 2: Documentation
depends on: 1
files: README.md, UPGRADE.md, CHANGELOG.md, AGENTS.md, CLAUDE.md, resources/boost/skills/keen-development/SKILL.md, tests/Feature/DocsTest.php, docs/agent/standards-feedback.md
criteria: 9, 10

- [ ] 2.1 Write tests: update `DocsTest` for the building blocks, the flag convention and the removed switches
- [ ] 2.2 Update README, UPGRADE.md, CHANGELOG, AGENTS.md/CLAUDE.md, the Boost skill and the standards feedback
- [ ] 2.3 Run composer test:unit; all green, then composer test
