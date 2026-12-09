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
