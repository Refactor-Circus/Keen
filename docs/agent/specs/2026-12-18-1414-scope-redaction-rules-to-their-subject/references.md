# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Audit/AuditHooks.php` `label()`, `labelFor()`, `snapshot()`, `snapshotFor()` | Existing class-keyed hooks | `class-string` first argument, `instanceof` match so subclasses inherit |
| `src/Domains/Audit/Services/Snapshots.php` | Where redaction happens (snapshot hashing, `redact()` of changes/context) | Keep the hash-then-reveal approach so a redacted field still shows it changed; cache the name set and rebuild when hooks/config change |
| `src/Domains/Audit/Services/AuditRecorder.php` `write()` | Knows the entry's subject (model or type string) | Pass the subject class to `redact()` |
| `tests/Feature/RecordingTest.php` "redacts secrets..." / "uses the labels..." | Existing redaction coverage | Shop `ProductModel` fixture + `UpdateProductAction` |
| `tests/Fixtures/Host/OrganizationModel.php` | A second model with a `name` field, owned by "another package" | Cross-package test subject |
| Callsheet `src/CallsheetServiceProvider.php` (`REDACTED_FIELDS`, `registerAuditHooks()`), `docs/privacy.md` | The consumer that exposed the bug | Follow-up: switch to `redactFor()` per model |
| Guardian `src/Domains/TwoFactor/TwoFactorServiceProvider.php`, `src/Domains/Approval/ApprovalServiceProvider.php` | Another consumer registering generic names globally | Follow-up |
| OWASP Logging Cheat Sheet ("Data to exclude"; "Attacks on logs" / integrity) | Industry practice | Never log sensitive data; do not destroy the rest of the record |
