# Changelog

## 1.0.0-rc2, 30 December 2026

The website has a new design on every page. Permissions, sign-in, audit history, business rules and the API are unchanged. There are no new migrations since rc1.

- One menu for each role, in groups, drawn for phone, tablet and desktop. The current place is always marked.
- One set of components, colours, type (Figtree) and icons (Lucide). Tables become cards in narrow spaces. See `docs/design-system.md`.
- Decisions that cannot be undone ask in a dialog first. A form cannot be sent twice by a double press.
- Clearer names: "Bank and accounts" (was Accounts), "All accounts", "Money held" (was Position), "Owed by members" (was Obligations), "Sign-in accounts" and "Group details" in Settings.
- The security policy now allows fonts from our own server. Nothing else in it changed.
- Fixed for the newest PHP versions: some account pages and all Word reports failed with an error.
- Corrected in the installation guide: PDF and Word reports need `composer install --no-dev`.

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
