# Verification: Scope redaction rules to their subject

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: `redactFor()` redacts the class's changes, still shows the change | pass | tests/Feature/RedactionTest.php "redacts a field only in entries about the model it was registered for" |
| Criterion 2: Package A's rule leaves Package B's same-named field | pass | tests/Feature/RedactionTest.php "redacts a field only in entries about the model it was registered for" (Shop `ProductModel` rule on `name`; Host `OrganizationModel` `name` kept in changes and context) |
| Criterion 3: scoped rules cover context, `Keen::record()` with a model, subject type by class or morph alias | pass | tests/Feature/RedactionTest.php "redacts a scoped field in the context of an entry about the model", "redacts by a subject type given as a class or a morph alias"; subclasses: tests/Unit/AuditHooksTest.php "keeps class-scoped redaction apart from the global list" |
| Criterion 4: `redactEverywhere()` is global | pass | tests/Feature/RedactionTest.php "redacts a field everywhere only when asked to, and through the deprecated redact()" |
| Criterion 5: `redact()` global and deprecated, `redacted()` unchanged, `redactedFor()` | pass | tests/Unit/AuditHooksTest.php "keeps the deprecated redact() global", "merges context and redacted fields"; `@deprecated` on `AuditHooks::redact()` (src/Audit/AuditHooks.php); tests/Feature/RecordingTest.php existing `redact('price')` case still green |
| Criterion 6: dotted path from the root; plain name any depth | pass | tests/Feature/RedactionTest.php "redacts a dotted path from the root only, and a plain name at any depth", "tracks a scoped dotted path in a model snapshot by hash, so the change still shows" |
| Criterion 7: `keen.redact` list global, class keys scoped; banner | pass | tests/Feature/RedactionTest.php "reads keen.redact list entries as global and class keys as scoped"; config/keen.php Recording banner |
| Criterion 8: docs | pass | README.md "### Redaction", UPGRADE.md "## Scoped redaction (3.x)", CHANGELOG.md Unreleased Added/Fixed/Deprecated, resources/boost/skills/keen-development/SKILL.md |
| Criterion 9: `composer test` green | pass | phpstan 0 errors, pint passed, type coverage 100%, pest 353 passed |
| Tasks | pass | every box in tasks.md ticked |
| Full gate | pass | `composer test` exit 0 |
| Standards drift | pass | `vendor/bin/ringside check` exit 0 |

## Notes

- Groups were implemented directly by the job agent rather than by per-group subagents, and in the job worktree (dependencies installed there with `composer update` from the committed VCS manifest, as CI does) as the job required.
- Decisions D-1 to D-9 in shape.md were decided during build, pending owner review.
