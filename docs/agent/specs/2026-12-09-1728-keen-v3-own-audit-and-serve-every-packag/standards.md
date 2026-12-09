# Standards for Keen v3: own audit and serve every package's history

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keen owns the audit seams packages require it for; follows the D6 rewrite (require siblings, no `class_exists()` guards); Keen never requires Cortex |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | New `Keen::audits/authorizeHistory/decidesHistory/allowsHistory` delegate to `HistoryRules`; facade docblock; moved namespaces are a breaking major |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | Bindings in `register()`, history routes and MCP hook in `boot()`; `registerCortex()` dropped |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | `AuditHooks`, `HistoryRules` singletons (code-registered state); `AuditTrail` contract → `KeenAuditTrail` |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | New `keen.history` section with banner, boolean-coerced switches, cast-plus-default reads; on-by-default departure logged |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | History controller/requests/tool in `Domains/Audit`; public seams top-level |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | Moved classes keep short names (`ListHistoryRequest`, `HistoryController`); departure logged |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | History authorization order and default; guest 401 vs 403 |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | `GET history` loaded into each package's group, named `{key}.history.index` |
| http/request-persist | vendor/refactor-circus/standards/standards/http/request-persist.md | refactor-circus/standards@dev-main | HTTP and MCP history requests share `History::rules()`, authorize and `persist()` |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Source scan for removed Keystone names; no `RefactorCircus\Cortex` use |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Keystone's history and hooks tests ported to Keen's public seams with fixture packages |
