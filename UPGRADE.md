# Upgrade guide

## Scoped redaction (3.x)

`AuditHooks::redact()` is deprecated. It redacts a field name in every entry of every package, so a package that redacts a generic name (`value`, `name`, `note`) hides other packages' audit data. It keeps working, unchanged, until the next major.

| Before | After |
| --- | --- |
| `$hooks->redact('email', 'phone')` for your own models' fields | `$hooks->redactFor(ContactModel::class, 'email', 'phone')`, once per model whose fields they are |
| `$hooks->redact('signing_key')` for a name that is secret wherever it appears | `$hooks->redactEverywhere('signing_key')` |
| `'redact' => ['diagnosis']` in `config/keen.php`, meant for one model | `'redact' => [Patient::class => ['diagnosis']]` (list entries stay global) |

`redactFor()` covers the model's snapshots and the `changes` and `context` of every entry whose subject is that model or a subclass. Context a package adds to entries about other subjects is not covered by it; to hide such a value, redact its exact path with `redactEverywhere('contact.phone')`, since a dotted name matches only that path from the root. Entries already in the log are not changed.

## Upgrading to 3.0 from 2.x

Keen 3.0 is built on Keystone 3.0, which keeps only generic helpers. The audit seams Keystone 2.x held (audit hooks, the `Auditable` and `UnauditedActionEvent` contracts, the audit trail and its data, the history authorization) now live in Keen. Keen also serves every package's history route and MCP tool itself, so packages no longer declare them.

Keen 3.0 needs `refactor-circus/keystone` `^3.0`, so an application upgrades in lockstep: every suite package it uses must have a release on Keystone 3 first. Keen 2.1 stays installable until then.

### What moved

For packages and applications moving to Keystone 3 and Keen 3:

| Keystone 2.x | Keen 3.0 |
| --- | --- |
| `RefactorCircus\Keystone\Audit\AuditHooks` | `RefactorCircus\Keen\Audit\AuditHooks` |
| `RefactorCircus\Keystone\Audit\History` (`History::ABILITY`, `allows()`, `page()`, `rules()`, `pagination()`) | `RefactorCircus\Keen\Audit\History`, with the same members (`History::ABILITY`, `allows()`, `page()`, `rules()`, `pagination()`) |
| `RefactorCircus\Keystone\Audit\NullAuditTrail` | `RefactorCircus\Keen\Audit\NullAuditTrail` (not bound; bind it yourself to switch reading off) |
| `RefactorCircus\Keystone\Audit\Contracts\AuditTrail` | `RefactorCircus\Keen\Audit\Contracts\AuditTrail` |
| `RefactorCircus\Keystone\Audit\Contracts\Auditable` | `RefactorCircus\Keen\Audit\Contracts\Auditable` |
| `RefactorCircus\Keystone\Audit\Data\AuditEntry`, `RefactorCircus\Keystone\Audit\Data\AuditFilter`, `RefactorCircus\Keystone\Audit\Data\AuditPage` | `RefactorCircus\Keen\Audit\Data\AuditEntry`, `RefactorCircus\Keen\Audit\Data\AuditFilter`, `RefactorCircus\Keen\Audit\Data\AuditPage` |
| `RefactorCircus\Keystone\Contracts\UnauditedActionEvent` | `RefactorCircus\Keen\Contracts\UnauditedActionEvent` |
| `RefactorCircus\Keystone\Contracts\ReadActionEvent` | Unchanged: `RefactorCircus\Keystone\Contracts\ReadActionEvent` stays in Keystone |
| `Package::make(…)->authorizeHistory($rule)` | `Keen::authorizeHistory('{key}', $rule)`, called from the provider's boot method (same closure signature) |
| `$package->decidesHistory()`, `$package->allowsHistory($user, $subject)` | `Keen::decidesHistory($package)`, `Keen::allowsHistory($package, $user, $subject)` |
| `$package->audits()`, `$this->package()->audits()` | `Keen::audits($package)` (or `app(Keen::class)->audits($package)`) |
| `$this->loadHistoryRoutes()` | Delete it: Keen serves `GET {prefix}/history` (`{key}.history.index`) for every package |
| `final class List{Package}HistoryTool extends ListHistoryTool {}` and its `TOOLS` entry | Delete both: Keen adds `list-{key}-history-tool` to the package's MCP server |
| `RefactorCircus\Keystone\Http\Controllers\HistoryController`, `RefactorCircus\Keystone\Http\Requests\ListHistoryRequest`, `RefactorCircus\Keystone\Mcp\Requests\ListHistoryMcpRequest`, `RefactorCircus\Keystone\Mcp\Tools\ListHistoryTool` | Keen internals, nothing to call: `RefactorCircus\Keen\Domains\Audit\Http\Controllers\HistoryController`, `RefactorCircus\Keen\Domains\Audit\Http\Requests\ListHistoryRequest`, `RefactorCircus\Keen\Domains\Audit\Mcp\Requests\ListHistoryMcpRequest`, `RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool` |
| `Server::withoutHistory($server::TOOLS)` (tests) | `$server::TOOLS` (the history tool is no longer declared) |
| `$this->registerCortex()` | Delete it: Cortex 3 pulls every package itself (see Keystone's upgrade guide) |
| `{key}.audit.enabled` | Unchanged; off, it also hides the package's history tool, and its history route answers 404 |
| Whole-history reads without a rule or `viewAuditLog` | Now need Keen's `keen.entries.view` (or a rule set with `Keen::authorizeHistory()`, or `viewAuditLog`) |

### Steps for packages

1. Require Keen when the package registers audit hooks, emits `Auditable` or `UnauditedActionEvent` events, or wants a history rule: `composer require refactor-circus/keen:^3.0 refactor-circus/keystone:^3.0`. A package that only announces its actions through Keystone's action events needs Keystone alone; Keen records them whenever it is installed.
2. Switch the imports to the Keen names in the table above. There are no aliases for the old names.
3. Move `authorizeHistory()` out of the package's `definition()` and into its provider's `boot()`, as `Keen::authorizeHistory('{key}', $rule)`. The closure keeps its signature: it gets the user and the subject (a model, its class once the model is gone, or null for the whole history), and only `true` allows.
4. Drop the `loadHistoryRoutes()` call, the `List{Package}HistoryTool` class and its `TOOLS` entry, and the `withoutHistory()` calls in tests. Keen adds the route and the tool, and a package that kept its own `list-{key}-history-tool` would clash with Keen's.
5. Replace `->audits()` guards with `Keen::audits($package)`.
6. Drop the `registerCortex()` call from the provider's `boot()`.

### Steps for applications

1. Require both together, once every suite package you use has a release on Keystone 3: `composer require refactor-circus/keen:^3.0 refactor-circus/keystone:^3.0`.
2. Re-run `php artisan route:cache` after upgrading. History routes are cached with the application, so also re-run it after changing `keen.history.*` or installing a package.
3. Every registered package other than Keen now has `GET {prefix}/history` (`{key}.history.index`, behind the package's own `routes.middleware`) and `list-{key}-history-tool` on its MCP server, including packages that never served history (Guardian, Atrium, Spotlight, …). Keep an authentication middleware such as `auth:api` in every package's `routes.middleware`. To serve less, use the new `keen.history` config section: `enabled` (`KEEN_HISTORY_ENABLED`), `routes`, `mcp` and `except` (package keys), or set a package's `{key}.audit.enabled` to false. A published `config/keen.php` without the `history` section serves history with these defaults (all on); add the section, or republish with `php artisan vendor:publish --tag=keen-config --force`, to change them.
4. Reading a package's whole history is stricter. 2.x let any signed-in user read it while the package set no rule and the application defined no `viewAuditLog`; now it needs the package's rule (`Keen::authorizeHistory()`), the Gate ability named by `keen.abilities.history` (`viewAuditLog`), or Keen's `view` ability, `keen.entries.view`. This holds even while the package's own authorization is off. Grant `keen.entries.view` to the roles that read history (with Guardian, `php artisan guardian:sync-permissions`, then grant it), or define `viewAuditLog`. One record's history (`subject_type` and `subject_id`) still follows the record's `view` policy.
5. The audited packages listing, `GET {prefix}/packages` (`keen.packages.index`) and `list-audited-packages-tool`, now lists only the packages whose whole history the viewer may read by the rules of step 4: a package whose `Keen::authorizeHistory()` rule refuses the viewer disappears from it, and so does every package without a rule for a viewer without `keen.entries.view` or `viewAuditLog`. Keen's JSON API, MCP server, OpenAPI document and client are otherwise unchanged.

### Stored data

No data upgrade. Entries store package keys, actions and your models' morph names, never a class name of the moved seams, and the history cursors hold none either, so entries written under Keen 2.x read and verify unchanged.
