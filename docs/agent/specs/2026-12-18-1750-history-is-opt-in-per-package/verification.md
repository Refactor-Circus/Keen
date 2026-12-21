# Verification: History is opt-in per package

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: no injection; a package that opts in to nothing has no route or tool | pass | tests/Feature/Http/HistoryRouteTest.php "serves no route for a registered package that does not opt in"; tests/Feature/Mcp/HistoryToolTest.php "adds no tool to any package's server through McpHooks", "gives no tool to a package that does not opt in to it"; `AuditServiceProvider` has no `registerHistory()` / `McpHooks` |
| Criterion 2: `Keen::historyRoutes()` registers in the calling group, only while served | pass | HistoryRouteTest "registers the route in the group Keen::historyRoutes() is called from", "registers nothing from Keen::historyRoutes() while the package's flag is not exactly true", "serves each package behind its own route middleware", "is cacheable", switches "serves no history route while keen.history.enabled is off" / "...the package's flag is off or not exactly true" |
| Criterion 3: `Keen::historyTools()` returns the tool or `[]`; listed directly and behind tool search | pass | HistoryToolTest "offers list-shop-history-tool on the Shop server next to its declared tools", "omits the tool while the package's mcp flag is not exactly true", "appears and disappears as shop.audit.enabled flips", "omits the tool while the bound trail is not available", "builds a new tool for the package on every Keen::historyTools() call", "finds list-shop-history-tool through tool search", "answers the tool on a tool-search server" |
| Criterion 4: `Keen::servesHistory()` strict flags, master switch, errors; facade | pass | tests/Feature/HistoryTest.php describe "Keen::servesHistory()" (all six tests); tests/Unit/FacadeDocblockTest.php "documents every public Keen method on the facade", "documents the history and auditing methods" |
| Criterion 5: `keen.history` holds only `enabled`; banner | pass | tests/Feature/HistoryConfigTest.php "holds only the kill switch, on by default", "documents the history section in its banner"; ConfigPatternTest |
| Criterion 6: guest refused on authorization-off package, with and without subject (unit, route, tool) | pass | HistoryTest "step 1: refuses a guest while the package's authorization is off, with or without a subject, whatever allows", "step 1: refuses a guest a subject without a policy on a package whose authorization is off"; HistoryRouteTest "answers 401 to a guest", "answers 401 to a guest asking for one record on a package with authorization off and no auth middleware"; HistoryToolTest "answers Unauthorized. to a guest, with or without a subject" |
| Criterion 7: subject without policy needs the history check; other steps unchanged | pass | HistoryTest "step 3: decides a subject whose model has no policy by the gate's history ability", "step 3: refuses a subject without a policy while the package's authorization is off, unless Keen's view ability allows", and the unchanged step 2 to step 5 tests; HistoryRouteTest/HistoryToolTest "refuses one record's history without a policy..." / "serves one record's history without a policy to a user who may read the package's" |
| Criterion 8: `AuditHooks::redact()` removed, others work | pass | tests/Unit/AuditHooksTest.php "has no redact() of its own", "merges context and redacted fields", "keeps class-scoped redaction apart from the global list"; tests/Feature/RedactionTest.php; tests/Feature/RecordingTest.php |
| Criterion 9: docs | pass | tests/Feature/DocsTest.php "documents the history route and tool a package opts in to in the readme", "documents the kill switch and the package flags...", "documents the opt-in history and the hardened authorization to agents", "documents no redact() but the removal in the readme", "maps the 4.0 removals with package adoption steps in the upgrade guide", "notes the 4.0 breaking changes under Unreleased in the changelog" |
| Criterion 10: `Http::preventStrayRequests()`; `composer test` green | pass | tests/TestCase.php `setUp()`; `composer test`: phpstan 0 errors, pint passed, type coverage 100%, pest 382 passed |
| Tasks | pass | every box in tasks.md ticked |
| Full gate | pass | `composer test` exit 0 |
| Standards drift | pass | `vendor/bin/ringside check` exit 0 (after `vendor/bin/ringside sync` regenerated the ignored skill files in this worktree) |

## Notes

- Groups were implemented directly by the job agent, not by per-group subagents, in the job worktree (its `vendor/` copied from the redaction job's worktree, with the phpstan extension-installer path repointed).
- Decisions D-1 to D-10 in shape.md were decided during build, pending owner review.
- `ringside impact --list`: Almanac, Atrium, BoxOffice, Callsheet, Cortex, Dromedary, Guardian, Heckler, Impex, PennantPlus, Polycart, Roster, Showroom, Spotlight, Tarmac. Impact tests were not run (they create worktrees beside other packages); dependents are adapted by later per-package work.
