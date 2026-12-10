VERDICT: PASS

Compat review, round 1. Every break in the diff is one the spec and decisions D-001 to D-011 state: Keystone ^3.0, moved namespaces, stricter default history authorization, history route and tool on every package, the audited-packages listing change, and removal of registerCortex(). The break is documented in UPGRADE.md, CHANGELOG.md and README.md.

No undeclared break found in the config shape (the history section is added, abilities.history keeps its viewAuditLog default), the facade, the route names, the schema or the public Keen methods.

Nit: Keen now takes constructor arguments, so a direct new Keen() fails. It is a singleton and the facade resolves it, so no finding.
