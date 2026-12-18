# Scope redaction rules to their subject — Shaping Notes

## Scope

Change (bug fix plus API addition). Keen's redaction is keyed by field name for the whole log: `AuditHooks::redact()` and `keen.redact` add names to one global set, and `Snapshots` redacts any key with that name in every entry, in model snapshots, `changes` and `context`, at any depth. A package that registers generic names therefore destroys other packages' audit data. Confirmed in code (`src/Audit/AuditHooks.php` `redact()`/`redacted()`, `src/Domains/Audit/Services/Snapshots.php` `secrets()`/`isSecret()`/`redact()`) and in practice: Callsheet (`CallsheetServiceProvider::REDACTED_FIELDS`, `docs/privacy.md`) registers `value`, `organization`, `job_title`, `note`, `latitude`, ... globally, and its own docs admit "Keen redacts by field name, so the list ... applies across the log". Guardian also registers generic names (`destination`, `binding`, `public_key`).

Outcome: a package can scope redaction to its own models; global redaction becomes an explicit, documented opt-in; existing global calls keep working (deprecated). Nested paths can be targeted precisely.

## Decisions

All decided during build, pending owner review (owner approved the work and asked for industry-standard choices on open points).

- D-1 `AuditHooks::redactFor(string $class, string ...$fields)` scopes rules to a model class and its subclasses, mirroring `label()`/`snapshot()`. It applies to that model's snapshots (attributes and snapshot-hook extras, so it also covers a change diff) and to the `changes` and `context` of entries whose subject is such a model, including entries written with a subject type string (`Keen::record()`, the JSON API) that resolves to the class through the morph map.
- D-2 `AuditHooks::redactEverywhere(string ...$fields)` is the explicit global rule, for names that are secret wherever they appear (a credential). OWASP Logging Cheat Sheet: exclude sensitive data, but keep the integrity of the rest of the record; a global name rule is the exception, so it has to be asked for by name.
- D-3 `AuditHooks::redact()` keeps its exact behaviour (global) for backwards compatibility and is marked `@deprecated` in its docblock, pointing at `redactFor()` / `redactEverywhere()`. No runtime deprecation notice: it is called from every provider's boot and Laravel packages deprecate in docblocks and the upgrade guide. Removal is for the next major.
- D-4 `redacted()` keeps returning the global list (unchanged). New `redactedFor(Model|string $subject): list<string>` returns the global names plus every scoped name whose class the subject is (or extends).
- D-5 Field patterns: a plain name (`value`) matches that key at any depth, as today; a dotted name (`address.line1`) matches only that path from the root of the snapshot, `changes` or `context`. This is the keyed redaction for nested context paths, and it applies to every rule source. A key that literally contains the dots keeps matching too.
- D-6 `keen.redact` accepts both forms: list entries stay global (the application owns its config, so a global list there is the host's own explicit choice); a model class key with a list of names scopes them like `redactFor()`.
- D-7 The built-in names (`password`, `remember_token`, `token_hash`, `token`, `client_secret`, `private_key`, `secret`) stay global: credentials are never logged anywhere.
- D-8 An entry without a subject gets only global rules. Package-key (`source`) scoping is out of scope: model-class scoping covers what a package owns, and context about another package's subject belongs to that subject's rules.
- D-9 Callsheet and Guardian are not edited here; the change they should make is recorded as a follow-up.

## Context

- References: see `references.md`.
- No product docs (`docs/agent/product/` is empty). No UI surface, no visuals.
- Dependents (`ringside impact --list`): Almanac, Atrium, BoxOffice, Callsheet, Cortex, Dromedary, Guardian, Heckler, Impex, PennantPlus, Polycart, Roster, Showroom, Spotlight, Tarmac. The change is additive, so none should break.

## Standards

- architecture/public-api — `AuditHooks` registration methods are documented extension points; the new methods follow the existing `label()`/`snapshot()` shape.
- architecture/configuration — `keen.redact` gains a keyed form; its banner must document it and the read must default safely.
- testing/test-layers — unit tests for `AuditHooks`, feature tests for recording through the Shop fixture.
