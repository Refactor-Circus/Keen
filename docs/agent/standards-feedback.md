# Standards Feedback

Every time work has to break a standard, add a row. `/ring-master-discover-standards` reads this log, so changes to the shared standards are based on evidence.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-12-04 | chore/atrium-2-1 (no spec) | architecture/dependencies | `laravel/passport` is a hard `require`, and `keen.routes.middleware` / `keen.mcp.web.middleware` default to `['api', 'auth:api']`, against "an optional integration is never in require" | User decision 2026-12-04: Passport by default with Atrium 2.1. Atrium 2.1's page signs the suite's module calls in with Passport's cookie, so the default guard must exist without a `class_exists()` check |
| 2026-12-07 | chore/atrium-2-1 (no spec) | architecture/configuration | `keen.routes.enabled` and `keen.mcp.web.enabled` default to `true` (and `keen.mcp.local.enabled` to `APP_ENV === 'local'`), against "optional behaviour is an opt-in flag that defaults to false" | User decision 2026-12-07: every suite package serves its API and web MCP by default, behind `auth:api`, with authorization on; local MCP only for local development |
