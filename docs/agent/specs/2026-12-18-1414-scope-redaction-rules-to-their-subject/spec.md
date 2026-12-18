# Scope redaction rules to their subject

## Goal

Let each package redact its own models' fields in Keen's audit log without redacting fields of the same name that belong to other packages, keeping global redaction as an explicit, documented opt-in and every existing registration working.

## Acceptance criteria

1. `AuditHooks::redactFor(Model::class, ...$fields)` redacts those fields in the recorded `changes` of entries whose subject is that class or a subclass, and still shows that the field changed (`[redacted]` on both sides).
2. A rule registered with `redactFor()` for one package's model does not redact a field of the same name on another model's entry: Package A's rule leaves Package B's `name` in the log.
3. Class-scoped rules also redact the entry's `context`, and they apply to entries recorded with `Keen::record()` whose subject is given as a model or as a subject type that resolves (directly or through the morph map) to the class.
4. `AuditHooks::redactEverywhere(...$fields)` redacts those fields in every entry, whatever its subject or none.
5. `AuditHooks::redact()` keeps its current global behaviour, is marked `@deprecated` and documented as global; `redacted()` keeps returning the global list. `redactedFor($subject)` returns the global names plus the subject's scoped names.
6. A dotted rule (`meta.email`) redacts only that path from the root of the snapshot, `changes` or `context`, leaving a key of the same last segment elsewhere intact; a plain name still matches at any depth.
7. `keen.redact` accepts a class-keyed form (`Model::class => ['field']`) scoped like `redactFor()`; plain list entries stay global. The config banner documents both.
8. README, UPGRADE.md, CHANGELOG (Unreleased), the bundled Boost skill and `AuditHooks`' docblock describe scoped, global and deprecated redaction.
9. `composer test` is green.

## Design

- `AuditHooks` (final, singleton):
  - `redactFor(string $class, string ...$fields): self` — `class-string<Model>`, stored as `array<class-string, list<string>>`, unique per class.
  - `redactEverywhere(string ...$fields): self` — appends to the global list (today's `$redacted`).
  - `redact(string ...$fields): self` — `@deprecated`, delegates to `redactEverywhere()`.
  - `redacted(): list<string>` — unchanged, the global list.
  - `redactedFor(Model|string $subject): list<string>` — global plus every scoped list whose class the subject `is_a` (string subjects are class names).
- `Snapshots`:
  - Secret matching takes an optional subject class. The name set is cached per class (`null` for global) and rebuilt when the hooks' lists or `keen.redact` change, as now.
  - Every check knows the key's path from the root: a key is secret when its own name, its full dotted path, or (for BC) its literal key is in the set.
  - `of(Model $model)` uses the model's class. `redact(array $values, ?string $subjectClass = null)` uses the given class.
  - `keen.redact` is read as: int-keyed string values global; string keys that name a class with a list value scoped to it. Anything else is ignored (cast-and-default read).
- `AuditRecorder::write()` resolves the subject class: the model's class, else `Relation::getMorphedModel($subjectType) ?? $subjectType` when that is a class, else null; and passes it to `redact()` for `changes` and `context`.
- No new config key, route, event, migration or stored data. Entries already written are untouched (the log is append-only and hash-chained).

## Out of scope

- Package-key (`source`) scoped rules (D-8).
- Re-writing or re-redacting existing entries.
- Editing Callsheet or Guardian; their change is a follow-up.
- Value-pattern redaction (emails, card numbers inside free text).

## Risks and open questions

- Scoped rules do not reach a Callsheet model's values that another package copies into its own entry's context under a generic name. That package owns that context and must scope or name it. Decided during build, pending owner review.
- A morph alias that is not registered when the entry is written resolves to no class, so only global rules apply to it.
