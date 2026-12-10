
## Round 1

Changes to `spec.md`. The open question (authorization off: may any signed-in user read the whole history?) is left undecided; criterion 9's step order is unchanged.

- Criteria 2 and 20 (scan vs. its own tests): the scan covers `src/`, `config/`, `workbench/` and `tests/` except `tests/ArchTest.php` (which skips itself). The UPGRADE test reads old names from `UPGRADE.md` and hardcodes none. The grep for `audits()`, `authorizeHistory()`, `decidesHistory()`, `allowsHistory()` is dropped: Keystone v3's `Package` loses those methods and PHPStan fails any call on a `Package`.
- Criterion 9 / new 9a, 9b: named the authorization-off state (`Authorizer::enabled()` / `Package::authorizes()`), no-policy fall-through, non-true rule results and deleted-model subjects. 9a lists one `HistoryTest` case per step with earlier steps made inapplicable, plus null/empty ability. 9b adds the authorization-off case, which asserts criterion 9 as written until the open question is answered. Risks now say the stricter default does not cover that case.
- Criterion 16, 21, Out of scope: the audited-packages listing change is named as the only change to Keen's own API, added to CHANGELOG `### Breaking` and UPGRADE steps. I did not edit `shape.md` (outside the assigned file); its Scope list still lacks this item.
- Risks: nine design questions replaced with a pointer to D-001 to D-009. New "Required from Keystone v3" list in Design (signatures taken from the Keystone v3 spec); missing items block this spec. New risks for cached routes and stored data.
- Criterion 7: `available()` is cheap (`KeenAuditTrail` returns `true`), asserted by a no-query test; no per-request memoisation needed. Criterion 13 adds a flip-between-calls test (Octane safe).
- Design Wiring, criteria 19/20, new 26: `route:cache` freezes history routes; README and UPGRADE say to re-run it; route must use an invokable class (no closures), tested.
- Criterion 25 (new): no stored column or cursor holds a moved FQCN, tested; otherwise document the data upgrade.
- Criterion 4, Risks: the Keen PR must not merge before Keystone v3.0.0 is tagged.
- Criteria 11, 14, 15: 2.1 text and schema written out, copied from Keystone's `ListHistoryTool` (note: 2.1's schema has `surface`, `changes`, `created_at`, not the keys I first guessed). The description drops "Needs refactor-circus/keen installed." and the `shop`-only callback case is stated. 404 precedence fixed: trail unavailable first, then auditing off; how each message is reached is stated (direct `handle()` call with `NullAuditTrail`).
- Criteria 10, 12, 13, 17: named fixtures (Shop, a second `Billing` fixture with different middleware, `SearchShopServer`), `gatherMiddleware()` comparison, config set in `defineEnvironment()`, config-coercion wording, the after-boot case marked as dependent on Keystone's `each()`. Criterion 17 points to existing tests that stay green and adds a boot-without-laravel/mcp test.
- Criteria 1, 5, 8, 18: reflection tests for the moved classes and facade docblock; read-named events defined by example; criterion 5 rephrased as asserted skip cases; config checked by `array_keys` order and default values.
- Criteria 20 to 22: `DocsTest` extended to check the mapping rows' new names, CHANGELOG headings and `UPGRADE.md` mention, and the `AGENTS.md` phrases.

Verify when implementing: the exact config key for authorization-off (`{key}.authorization.enabled`) and the `Billing` fixture are assumed; confirm against Keystone v3's `Package::authorizes()`.
