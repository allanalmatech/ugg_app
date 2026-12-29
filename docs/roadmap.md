# Implementation roadmap and acceptance criteria

Source: `SPECIFICATION.md`, Sections 14 to 18. One phase is built at a time. A phase is finished only when its acceptance list passes against a real database, with synthetic data only.

| Phase | Status |
|---|---|
| 0. Discovery | Written down; executive decisions still open (see `decisions-pending.md`) |
| 1. Foundation | Built |
| 2 to 8 | Not started |

## Phase 0. Discovery

- [x] Roadmap, acceptance criteria and data dictionary written before code.
- [x] Section 17 decisions listed, each with a safe default and the phase it blocks.
- [ ] Executive has answered the decisions. This does not block Phase 1.
- [ ] Inventory of old record sources (needs the group's books and scans; blocks Phase 7).
- [ ] OCR tried on real handwritten minutes (needs samples; blocks the OCR engine choice in Phase 3).

No separate wireframes were drawn. The working Phase 1 screens set the layout for later phases.

## Phase 1. Foundation

- [x] Direct PHP pages with shared functions; only `web/public` is reachable from the web.
- [x] Versioned migrations that detect edited or half-applied files and refuse to run twice.
- [x] Setup from the command line that cannot be reused once configured.
- [x] Login with rate limiting, session timeouts, CSRF protection and forced change of temporary passwords.
- [x] Permissions checked on the server for every page and API call; roles can overlap and can expire.
- [x] Nobody can change their own roles or status, and the last administrator cannot be removed.
- [x] Append-only audit history whose tampering can be detected.
- [x] Group settings edited with conflict detection.
- [x] Dashboard that shows only real information; modules appear in the menu when they work.
- [x] API v1 login, token rotation, logout and dashboard, for the later Android app.

## Phase 2. Membership and meetings

- Member register with status and share history by effective date; former members stay visible.
- Policy versions by effective date, linked to a resolution. March to August 2026 records keep their rates after the policy changes.
- Meetings, attendance, late-fine recommendation that needs confirmation, minutes with revisions, resolutions, action items, activities.
- A member sees only their own private record. Test this through pages and API.
- A full synthetic meeting can be created, submitted, and approved by someone other than its preparer.

## Phase 3. Document archive and OCR

- Private storage, checksums, versions, links to records, authorized download.
- Reject disguised executables, bad names, oversized files and unsafe DOCX archives.
- OCR runs in the background; every result needs human review; failed and unreadable pages are shown as such.
- Search covers approved text only, limited to what the reader may see.

## Phase 4. Financial historical register

- Cycles, cash-round records, recipients, obligations, assessments, receipts, allocations, fines, expenses, journal.
- Amounts use exact decimals. Journal entries balance; posted entries are reversed, never edited.
- Gross payout, retained savings and net payout stay distinct. The odd final meeting is recorded, not calculated.
- Retrying or re-uploading cannot create a second receipt or posting. Preparers cannot approve their own entries.

## Phase 5. Accounts and reconciliation

- Statement entry and CSV import, matching, transfers in transit, valuations, consolidated position by cutoff date.
- Transfers between accounts never raise income or total assets. Flows are never added to balances.

## Phase 6. Flutter Android

- Login, dashboard, authorized records, document capture, offline drafts, notifications.
- A retry does not duplicate an upload; logout clears local data.

## Phase 7. Reports and migration

- PDF, CSV and DOCX exports that respect permissions and state their cutoff and source quality.
- Staged import with row-level review. An opening balance and the transactions behind it are never both posted.

## Phase 8. Production readiness

- Encrypted backup and tested restore, security review, HTTPS deployment, signed APK, guides, pilot.
- No real group data should be entered before the restore test passes.
