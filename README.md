# UGG records system

Private records for Unity Growth Group: a website (Core PHP and MySQL), a JSON API and an Android app (Flutter). It records what happened; it never moves money.

**Status: release candidate.** Every phase is built and tested with invented data. Before real records go in: install it on the group's server, pass a restore test there, and have the executive answer [the open decisions](docs/decisions-pending.md).

| For | Read |
|---|---|
| Officers and members | [User guide](docs/user-guide.md) |
| Treasurer | [Reconciliation guide](docs/reconciliation-guide.md) |
| Administrator | [Administrator guide](docs/admin-guide.md) |
| Server | [Installation](docs/installation.md), [Backup and restore](docs/backup-restore.md) |
| Android app | [Building and releasing](docs/mobile-release.md) |
| Developer | [API](docs/api.md), [Data dictionary](docs/data-dictionary.md), [Testing](docs/testing.md), [Design system](docs/design-system.md), [Roadmap](docs/roadmap.md), [Changelog](CHANGELOG.md), [Specification](SPECIFICATION.md) |

## How the code is arranged

| Place | Purpose |
|---|---|
| `web/public` | The only folder the web server may serve: pages, assets, `api/v1` |
| `web/app/domain` | Business rules, shared by pages and the API. Each function checks permission itself |
| `web/app/domain/records.php` | The common life of a record: validate, detect conflicts, submit, approve, audit. Each kind of record is described once in a `..._types()` function |
| `web/app/includes` | What pages are made of: shell and menus, components, list, form and record pages. No business rules |
| `web/app/auth`, `policies` | Sign-in, sessions, app tokens, permissions |
| `web/cli` | Setup, migrations, backup, text reader, demo data |
| `web/database/migrations` | Numbered SQL files. Never edit one that has been applied; add another |
| `web/storage` | Private files, sessions and logs |
| `mobile` | The Android app |
| `deploy` | Apache, PHP and cron examples |

To add a kind of record: write a migration, describe the record in a `..._types()` function, and add it to `API_RESOURCES`. Pages, API, approval and audit follow from the description. Escape all page output with `e()`.
