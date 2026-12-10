# Decisions

## D-001: Who may read a package's whole history when it registers no rule?
- Choice: Keen's `view` ability (`keen.entries.view` / `viewAuditLog`); stricter than 2.1 and breaking.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-002: Where do the moved HTTP/MCP history classes live?
- Choice: `Domains/Audit/{Http,Mcp}`; the public seams stay at `Keen\Audit\…`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-003: Where do per-package history rules live?
- Choice: `Keen` delegates to a final `Audit\HistoryRules` singleton.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-004: Per-package history opt-out?
- Choice: `keen.history.except` plus the package's `{key}.audit.enabled`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-005: Which packages get history?
- Choice: Every registered package except `keen`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-006: `NullAuditTrail`?
- Choice: Moved, left unbound.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-007: History tool description?
- Choice: Keen's tool overrides `description()` with `McpHooks::descriptionFor($this, $historyPackage)`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-008: History wire format?
- Choice: 2.1's `{data, next_cursor}` with `AuditEntry::toArray()`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-009: History ability name?
- Choice: Read from `keen.abilities.history`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-010: Whole-history reads when the package's authorization is off?
- Choice: No shortcut: reading a package's whole history always needs a registered rule, `viewAuditLog` or Keen's `view` ability. The authorization-off shortcut remains only for per-record reads that follow the subject's policy.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-011: Group 1 cannot be fully green on its own (RenamedTablesTest needs the history route group 2 adds). How should the run go on?
- Choice: Accept group 1 with that one failing test; group 2 task 2.6 must make it pass.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: build

## D-012: The history requests persist through History::page() instead of one action. Keep that?
- Choice: Keep it as the spec designs it (matches 2.1); recorded in standards-feedback.md.
- Rationale: user chose the recommended option; a read-only audit page needs no write transaction or event pair.
- Date: 2026-12-09
- Raised by: review round 1 (standards)
