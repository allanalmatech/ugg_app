# UGG records system

Private records for Unity Growth Group: Core PHP pages, MySQL, and a JSON API for a later Android app. It records what happened; it never moves money.

**Status: Phase 1 (foundation).** Accounts, roles, settings, audit history, overview and sign-in API work. Members, meetings, documents and financial records are not built. Backups are not built either, so **do not enter real group records yet**.

- Set up a server: [docs/installation.md](docs/installation.md)
- Manage accounts: [docs/admin-guide.md](docs/admin-guide.md)
- Roadmap and acceptance criteria: [docs/roadmap.md](docs/roadmap.md)
- Questions for the executive: [docs/decisions-pending.md](docs/decisions-pending.md)
- Data dictionary: [docs/data-dictionary.md](docs/data-dictionary.md)
- API contract: [docs/openapi.yaml](docs/openapi.yaml)
- Tests: [docs/testing.md](docs/testing.md)
- Full requirements: [SPECIFICATION.md](SPECIFICATION.md)

## How the code is arranged

| Place | Purpose |
|---|---|
| `web/public` | The only folder the web server may serve: pages, assets, `api/v1` |
| `web/app/domain` | Business rules, shared by pages and the API. Each function checks permission itself |
| `web/app/auth`, `policies` | Sign-in, sessions, app tokens, permissions |
| `web/cli` | Setup, migrations and recovery commands |
| `web/database/migrations` | Numbered SQL files. Never edit one that has been applied; add another |
| `web/storage` | Private files, sessions and logs |

To add a page: load `bootstrap.php`, call `page_actor('some.permission')`, call a domain function, and escape all output with `e()`.
