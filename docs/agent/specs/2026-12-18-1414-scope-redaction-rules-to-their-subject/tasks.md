# Tasks: Scope redaction rules to their subject

## Group 1: Scoped redaction in hooks, snapshots and recorder
depends on: none
files: src/Audit/AuditHooks.php, src/Domains/Audit/Services/Snapshots.php, src/Domains/Audit/Services/AuditRecorder.php, tests/Unit/AuditHooksTest.php, tests/Feature/RedactionTest.php
criteria: 1, 2, 3, 4, 5, 6, 7

- [x] 1.1 Write tests: unit tests for `redactFor()`, `redactEverywhere()`, `redact()`, `redacted()`, `redactedFor()`; feature tests for scoped redaction in changes and context, the cross-package case, `Keen::record()` with a model and a subject type, global rules, dotted paths and the keyed `keen.redact` form
- [x] 1.2 Implement `AuditHooks` methods, `Snapshots` per-class and per-path matching, `AuditRecorder::write()` subject class
- [x] 1.3 Run composer test:unit; all green

## Group 2: Documentation
depends on: 1
files: config/keen.php, README.md, UPGRADE.md, CHANGELOG.md, resources/boost/skills/keen-development/SKILL.md
criteria: 7, 8, 9

- [ ] 2.1 Write tests: existing `DocsTest`/`ConfigPatternTest` cover shape; no new test beyond the config read in group 1
- [ ] 2.2 Update the config banner, README, UPGRADE.md, CHANGELOG Unreleased and the Boost skill
- [ ] 2.3 Run composer test:unit; all green, then composer test
