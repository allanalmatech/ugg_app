# Roadmap and acceptance

Source: `SPECIFICATION.md`, Sections 14 to 18. "Built" means tested end to end against a real database with invented data.

| Phase | Status | Still needed from the group |
|---|---|---|
| 0. Discovery | Written down | Answers to `decisions-pending.md`; list of old books and scans |
| 1. Foundation | Built | Logo |
| 2. Members and meetings | Built | |
| 3. Documents and text reading | Built | Samples of handwritten minutes |
| 4. Financial register | Built | |
| 5. Accounts and reconciliation | Built | Chart of accounts and verified balances |
| 6. Android app | Built; test and release files compile and sign. Not yet tried on a real phone | A test phone and the server address |
| 7. Reports and import | Built | Real records and executive sign-off of the import |
| 8. Production readiness | Backup, restore, clean install and guides done | Server, domain, release signing key, pilot |

## Section 15, test and acceptance matrix

| Requirement | Tested by |
|---|---|
| Login and permissions | `AccountsTest`, `WebTest`, `RecordsWebTest` (every page for six roles) |
| Effective-dated policy, admission evidence, monthly record, odd final meeting | `GovernanceTest`, `FinanceTest` |
| Duplicates, partial allocations, fines and expenses, journal, transfer, unit trust, historical reference | `FinanceTest` |
| Text reading, upload safety | `DocumentsTest` with printed, blank and damaged files. **Handwriting has not been tried on real samples** |
| Mobile | `mobile/test`, and `mobile/test_live` against a real server. **Camera and Keystore have not been tried on a phone** |
| Approval, concurrency | `FinanceTest`, `RecordsWebTest`, `AccountsTest` |
| Reports | `ReportsTest` |
| Website layout, keyboard, contrast | `ComponentsTest`, `InterfaceTest`, and `web/tests/browser/check.cjs` in Chromium. **Not yet tried on a real phone, in Safari or Firefox** |
| Backup restoration | `BackupTest`, and by hand on a clean install |
| Performance | By hand: 20,000 receipts and journal entries, 2,000 members, 5,000 documents. Lists under 0.05 s, reports under 0.2 s. Twelve photographed pages (35 MB) uploaded in 0.4 s and read in the background in 34 s |

## Known limits

- With one Chairman there is one approver for most records. If they are away, records wait. See decision 5.
- The approver may approve something that benefits them, such as their own waiver, if somebody else prepared it.
- Savings kept from a payout settle the member's treasury obligation by themselves only if the assessment was approved before the cash round. Otherwise use "Use of credit".
- One receipt can be applied to the same obligation once.
- Reports show payments as applied up to today, also for earlier periods.
- Accounts for people are managed on the website, not in the app.
- Computer reading of handwriting is weak. Expect to type handwritten minutes.
- There is no email or SMS. Notices appear inside the website and the app, when it is opened.
- Not done: a test by an outside security specialist, a screen-reader test, MySQL 8.4.
