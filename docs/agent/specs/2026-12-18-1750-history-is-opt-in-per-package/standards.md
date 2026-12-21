# Standards for History is opt-in per package

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | New `Keen::historyRoutes()`, `historyTools()`, `servesHistory()`; facade docblock |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | `keen.history` keys removed; per-package opt-in flags |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Hardened `History::allows()`; 401 guest / 403 user split |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | History route registered in the owning package's group |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Feature tests for the building blocks and authorization |
