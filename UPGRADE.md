# Upgrade guide

## Upgrading to 4.0 from 3.x

Keen 4 stops injecting history into other packages, requires a signed-in user for every history read, and removes the global `AuditHooks::redact()`. Nothing is deprecated first: each change below is a removal.

Keen 4.0 needs `refactor-circus/keystone` `^4.0`: require both together, `composer require refactor-circus/keen:^4.0 refactor-circus/keystone:^4.0`.

| Keen 3.x | Keen 4.0 |
| --- | --- |
| Keen added `GET {prefix}/history` (`{key}.history.index`) to every package's route group | The package calls `Keen::historyRoutes('{key}')` inside its own route group and sets `{key}.keen.history.routes` to `true` |
| Keen added `list-{key}-history-tool` to every package's MCP server (through Keystone's `McpHooks`) | The package spreads `Keen::historyTools('{key}')` into its server's tools in `createContext()` and sets `{key}.keen.history.mcp` to `true` |
| `keen.history.routes`, `keen.history.mcp`, `keen.history.except` | Removed. Each package's `{key}.keen.history.*` flags decide; `keen.history.enabled` stays as the host's kill switch |
| A guest could read a record's history on a package whose authorization was off | Refused (401, or `Unauthorized.` from the tool), whatever the package's authorization mode |
| A signed-in user could read any record without a policy while the package's authorization was off | Needs the package's rule, the `viewAuditLog` Gate ability or `keen.entries.view`, like the whole history |
| `$hooks->redact('email', 'phone')` for your own models' fields | `$hooks->redactFor(ContactModel::class, 'email', 'phone')`, once per model whose fields they are |
| `$hooks->redact('signing_key')` for a name that is secret wherever it appears | `$hooks->redactEverywhere('signing_key')` |
| `'redact' => ['diagnosis']` in `config/keen.php`, meant for one model | `'redact' => [Patient::class => ['diagnosis']]` (list entries stay global) |

### Steps for packages

A package that served history through Keen 3 and should keep serving it (a signed-in or staff API; leave a public, unauthenticated surface without it):

1. Add the flags to the package's config, on by default only for signed-in or staff surfaces. They are read strictly: only the boolean `true` serves, so coerce env values.

   ```php
   // config/billing.php
   'keen' => [
       'history' => [
           'routes' => filter_var(env('BILLING_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
           'mcp' => filter_var(env('BILLING_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
       ],
   ],
   ```

2. Register the route inside the package's own API group, so its prefix, middleware and `{key}.` name prefix apply. In the routes file the provider loads with `$this->loadApiRoutesFrom(...)`:

   ```php
   use RefactorCircus\Keen\Facades\Keen;

   Keen::historyRoutes('billing');
   ```

   Keep an authentication middleware such as `auth:api` in the package's `routes.middleware`.

3. Offer the tool on the package's MCP server. Assign from the `TOOLS` constant so building the context twice adds it once:

   ```php
   use Laravel\Mcp\Server\ServerContext;
   use RefactorCircus\Keen\Facades\Keen;

   public function createContext(): ServerContext
   {
       $this->tools = [...self::TOOLS, ...Keen::historyTools('billing')];
       // Behind tool search:
       // $this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('billing')]];

       return parent::createContext();
   }
   ```

4. Replace every `$hooks->redact(...)` with `redactFor()` or `redactEverywhere()` (see the table).
5. Tests that read a record's history as a plain signed-in user while the package's authorization is off now need a policy on the model, a history rule (`Keen::authorizeHistory()`), `viewAuditLog` or `keen.entries.view`. Tests that list the server's tools see `list-{key}-history-tool` only while the flag is on.

`redactFor()` covers the model's snapshots and the `changes` and `context` of every entry whose subject is that model or a subclass. Context a package adds to entries about other subjects is not covered by it; to hide such a value, redact its exact path with `redactEverywhere('contact.phone')`, since a dotted name matches only that path from the root. Entries already in the log are not changed.

### Steps for applications

1. Remove `routes`, `mcp` and `except` from the `history` section of a published `config/keen.php`. To keep a package from serving its history, set its `{key}.keen.history.routes` / `{key}.keen.history.mcp` to `false`; to switch all of them off, set `KEEN_HISTORY_ENABLED=false`.
2. Re-run `php artisan route:cache` after upgrading, and after changing a package's flags.
3. Packages serve history again only once their release adopts the steps above; until then their history route and tool are gone. Keen's own `GET {prefix}/entries?source={key}` and the Atrium History pages keep working.
4. Grant `keen.entries.view` (or define `viewAuditLog`, or let the package set a rule) to anyone who read records' history on a package whose authorization is off.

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
