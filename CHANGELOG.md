# Changelog

## 1.0.0-rc1, 29 December 2026

Everything in Section 14 of the specification except the steps that need the group itself (see `docs/roadmap.md`).

- **Members and meetings:** register, membership and share changes by date, policy versions, attendance, minutes with revisions, resolutions, actions, activities, notices.
- **Documents:** private archive with versions and checksums, background text reading, checking by a person, search.
- **Finance:** cycles, cash rounds, assessments, receipts and what they settle, fines, waivers, expenses, transfers, journal, statements, reconciliation, unit trust values, position on a day, reversals.
- **Reports:** 17 reports as page, PDF, CSV and Word. Staged import with a check of every row.
- **API v1:** 117 addresses in `docs/openapi.json`. **Android app** in `mobile`.
- **Operations:** encrypted backup, checked restore, system status, demo data.

Migrations 0003 to 0007 are new. 0003 also adds `users.member_id`. Nothing in 0001 or 0002 changed. Needs new packages and settings: see "Upgrades" in `docs/installation.md`.

Security changes made in the final review: a backup now fails if the protective triggers are missing from it; only someone who may publish can show a document to all members; an import row can no longer change at the moment the import is submitted.

## 0.1.0 (Phase 1, foundation), 29 December 2026

- Command-line setup, migrations 0001 (tables) and 0002 (standard roles, permissions and group settings).
- Sign-in, password change, sessions, roles and permissions, accounts, group settings, audit history, system status, overview.
- API v1: login, refresh, logout, password, me, dashboard.
