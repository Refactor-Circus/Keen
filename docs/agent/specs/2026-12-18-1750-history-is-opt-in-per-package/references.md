# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Domains/Audit/AuditServiceProvider.php` `registerHistory()`, `servesHistory()` | The injection being removed | Route shape (`history`, `history.index`, `package` default) moves into `Keen::historyRoutes()` |
| `src/Audit/History.php` `allows()` | The authorization being hardened | Keep rule → policy → Gate ability → Keen `view` order, drop the authorization-off shortcut |
| Keystone `Auth\Authorizer::authenticated()` | Why a guest passed | Not used by `History` any more |
| Keystone `Support\ServiceProvider::loadApiRoutesFrom()` | How a package groups its routes | Packages call `Keen::historyRoutes()` inside it |
| Keystone `Mcp\Server::createContext()` | Where a package adds an instance tool | `$this->tools = [...self::TOOLS, ...Keen::historyTools('{key}')]` before `parent::createContext()` |
| `tests/Fixtures/Shop`, `tests/Fixtures/Billing` | Fixture packages | Adopt the building blocks as a real package would |
| Barker UCP server (`->authorization(false)`, no auth middleware) | The public surface that exposed the hole | Guest test on Shop (authorization off, `api` middleware only) |
