# UNITY GROWTH GROUP (UGG)
## Digital Records, Savings and Cash-Round Management System
**Master product requirements, technical architecture and implementation prompt**  
**Version:** 1.0 | **Date:** 29 December 2026 | **Currency:** UGX | **Timezone:** Africa/Kampala

> This specification defines an internal administrative and historical-record system. It is not a bank, investment platform, payment processor or lending platform. The system records independently evidenced financial activity; it never initiates transfers, trades, investment subscriptions or cash disbursements. Historical figures are not a substitute for reconciled statements or approved group resolutions.

---

## 1. Copy-ready project context for Claude

Act as a senior software architect, Core PHP engineer, Flutter Android developer, database designer and security engineer. Build a simple, secure, production-ready management system for Unity Growth Group (UGG), a small Ugandan members' savings and rotating cash-round group. UGG meets on the first day of every month at 6:00 PM. It records monthly contributions, recipient payouts, collective savings, membership fees, fines, approved refreshments and other expenses, bank deposits, unit trust statements, member arrears, meeting minutes, attendance, decisions and group activities.

Develop a responsive web app using **Core PHP without MVC or a web framework, MySQL, PDO, HTML/CSS/Vanilla JavaScript**, plus a **Flutter Android app** using a versioned PHP JSON REST API and the same database. Use a simple dashboard-first interface with UGG's green-and-gold branding. Allow authorized users to upload receipts, photos, handwritten minutes, PDF and DOCX documents, attach notes, search archived documents and transcribe minutes using OCR with mandatory human review. Preserve originals and edits. Financial records must be traceable, reconcilable, role-restricted and auditable; never double-count cash-round circulation, historical collections, internal account transfers or investment earnings. No money moves through the app. Build and test incrementally from the complete requirements below; do not create disconnected mock screens, fabricate records or hard-code current membership counts or rates.

---

## 2. Product goals and scope

### 2.1 Goals

- Establish one reliable record of the group's historical and current administrative activity.
- Make meetings easy to document on Android and the web.
- Give the Treasurer accurate member contribution histories, outstanding obligations and reconciliations.
- Give the Secretary a searchable archive of original minutes, OCR transcriptions, decisions and follow-up actions.
- Give the executive transparent controls for verifying records, corrections and sign-offs.
- Give ordinary members appropriate read-only access to their own records and approved group summaries.
- Produce clean printable and downloadable financial, membership and activity documents without revealing unauthorized information.
- Maintain the group's existing real-world practices without requiring a complex enterprise system.

### 2.2 Non-goals

- No in-app transfers, investment subscriptions, withdrawals, payment processing, bank credentials, market trading, real-time prices or automated investment decisions.
- No lending, interest charged to members or new types of fees unless a separately approved rule is documented.
- No gambling, wagering, prizes or automated random selection feature. The existing paper-draw order is recorded as a meeting outcome; there is no game or prediction mechanism.
- No external sharing of internal minutes, bank statements, personal identifiers or receipts by default.
- No unreviewed OCR postings, fabricated receipts, balance forecasts or assumed account values.
- No multi-tenant commercial product in the initial release. Design IDs and access checks so later extension is possible, but keep one group simple.

## 3. Domain context and established group rules

### 3.1 Membership and meetings

- Group name: Unity Growth Group (UGG). Operations began March 2025.
- The group meets on the first calendar day of every month at 6:00 PM, local time. Late attendance fine: UGX 5,000.
- Meeting rescheduling, late attendance exceptions and additional penalties must be supported as explicitly approved decisions and not silently inferred.
- Membership history includes founding members, departures, subsequent admissions, effective dates and historical share holdings. Past records must remain accessible when a member leaves.
- The group had eight founding members, later six, then seven after a September 2026 admission. Three further admissions were proposed; do not treat them as approved members automatically.
- A prospective member is not an active member until their admission is confirmed and recorded with an effective date. The system stores evidence of decisions and acknowledged payments; it does not offer investment onboarding or process funds.
- One share is the current ordinary membership arrangement. Historical share changes must be retained. Do not assume membership counts or rates are constant.
- Preserve original handwritten and printed records. Never retroactively alter an approved meeting because current rules change.

### 3.2 Monthly cash-round records

The real-world arrangement involves regular contributions and rotating recipient entitlements; the software documents completed sittings, actual contributions, recipient lists and signed confirmations. A paper draw determines the order externally. No chance-based payment functionality is implemented.

- Ordinary contribution: UGX 1,000,000 per share per sitting, separate from treasury savings.
- Each completed rotation is documented as a **cycle**, containing meetings and an externally agreed recipient sequence.
- An ordinary meeting has two recipients. When membership is odd, the final sitting is recorded with the approved adjusted contribution and payout structure. Do not extrapolate it from the ordinary case.
- Document actual gross recipient payout, including the recipient's own ordinary contribution where that is how the group accounts for it, and the retained receiver savings.
- Do not treat cash-round turnover as group savings, profit, or bank balance.
- Each recipient entitlement is recorded once per completed cycle, unless an approved documented adjustment applies. A schedule can be corrected before approval; an approved historical schedule must not be silently rewritten.
- Each member record shows ordinary cash-round payments, treasury contributions, fine payments and approved arrears distinctly.
- Payout confirmation fields: recipient(s), amount(s), meeting date, recipient acknowledgment, Treasurer acknowledgment, Chairman acknowledgment and evidence attachment. Capture signatures as optional photographed or signed document evidence, not automatic signatures.

### 3.3 Treasury contribution policy history

| Effective period | Receiving contribution | Non-receiving contribution |
|---|---:|---:|
| March–August 2026 | UGX 100,000 | UGX 20,000 |
| September 2026 onward (as recorded) | UGX 200,000 | UGX 50,000 |

- One-time membership registration fee: UGX 50,000 per share.
- Policies must be effective-dated, versioned and linked to the meeting resolution.
- Distinguish cash-round principal from treasury contributions and other member obligations.
- For records where the receiver contribution was deducted from a gross payout, the record must show both gross payout and retained savings; do not record a second separate receipt for the same money.
- Fines are distinct income. Refreshments and approved meeting expenses are distinct outflows.
- Ordinary net treasury collections are transferred to the unit trust in the group's external arrangement. Record only verified actual transfers, and account for fines/refreshment balances separately.
- A catch-up deposit held in Centenary Bank must remain separate from money already in the UAP unit trust.

### 3.4 Admission and historical contribution reference

The December 2026 proposed catch-up assessment was calculated from prior standard contributions:

| Component | UGX per person |
|---|---:|
| One-time membership fee | 50,000 |
| Two historical receiving contributions at 100,000 | 200,000 |
| Four historical non-receiving contributions at 20,000 | 80,000 |
| One historical receiving contribution at 200,000 | 200,000 |
| Three historical non-receiving contributions at 50,000 | 150,000 |
| Total proposed entry obligation through December 2026 | 680,000 |

The membership fee is included once. The amount is a **historical assessment, not a current automated joining invoice**. Verify against the completed December records and authorized resolution before storing it as an approved obligation. The system must record effective date, approved components, source, payments applied, waivers or adjustments and the residual balance. Do not infer that all applicants paid or joined. A member who already paid the registration fee is not charged it again unless a documented policy explicitly establishes a new obligation.

### 3.5 Financial statement reference and reconciliation

The supplied reconstructed statement indicated original unit trust capital of UGX 1,642,000.00 and net earnings of UGX 97,007.27, giving a closing value of UGX 1,739,007.27 as at 27 December 2026. A separately reported UGX 330,000 catch-up deposit remained at Centenary Bank, giving **identified funds of UGX 2,069,007.27** based on those sources, not a verified consolidated closing balance. Later recorded gross treasury collections of UGX 2,238,000 are historical flows, not another current account balance. Later deposits, expenses, timing and bank balances need reconciliation. Historical records indicate no member debt as confirmed by the group at that time, not an independently audited conclusion.

These figures are reference examples, not seed balances to be blindly posted. Import the original evidence, identify the cutoff date and source quality, reconcile and have the executive approve opening entries or later corrections. Never import both an opening balance and the individual transactions already represented by it.

## 4. User roles and access

| Role | Scope |
|---|---|
| System administrator | Configuration, user accounts, roles, technical health and backups. No automatic authority to approve financial records. |
| Chairman | Review meeting records, resolutions, documented approvals, corrections and published summaries. |
| Treasurer | Prepare contribution records, receipt references, ledger entries, expense documentation and reconciliations; submit records for review. |
| Secretary | Attendance, minutes capture, OCR review, resolutions, activity records, archive and meeting preparation. |
| Member | Own contribution history, approved member statements, permitted group summaries, notices and approved minutes. |
| Auditor / read-only reviewer | Time-limited read-only access to authorized financial and governance evidence, reconciliation and audit trail. |

Use role permissions instead of hard-coded role checks. Ordinary members cannot access another member's private receipt or internal bank document unless explicitly permitted. Role assignments can overlap in a small group, but the same user must not approve their own financial submission. Explicitly documented group decisions govern exceptional approvals; the application must not silently bypass controls. Every sensitive endpoint validates both action permission and object-level scope.

## 5. Functional specifications

### 5.1 Dashboard and navigation

Design for a small membership and minimal training. Dashboard cards show approved actual information as of a visible date:

- Current active membership and shares, upcoming meeting/record status.
- Meeting attendance and pending minutes review.
- Current approved cash-round record and recorded recipient status.
- Treasury contribution summaries and outstanding obligations.
- Account balances by source and as-of date, unit trust statement valuation, reconciliation status and outstanding evidence.
- Open tasks, recent group activities, recent uploaded documents and executive review queue.

Never show an unreconciled estimate as verified funds. Use clear status labels: Draft, Submitted, Approved, Posted, Reconciled, Needs Review, Superseded. Main navigation: Overview, Members, Meetings, Cash Rounds, Treasury, Accounts, Documents, Activities, Reports and Settings. On mobile use a concise bottom navigation and accessible secondary screens. Search should be available from the dashboard.

### 5.2 Member directory

- Create and maintain internal member IDs, name, contact details, membership status, join and exit dates, share history and supporting resolutions.
- Search and filter by active/former status. Do not erase departed members' records.
- Store only necessary personal information; avoid national ID photos and unrelated sensitive data unless a legitimate approved need exists.
- Record approved membership fee and historical contribution assessments separately, with amount breakdown and source.
- Show member financial ledger with assessed, actually evidenced, allocated, disputed and outstanding totals.
- Member statement by date range; distinguish cleared and pending verification.
- Archive historical membership changes with effective dates and reasons.

### 5.3 Meetings and attendance

- Calendar monthly sitting; store scheduled date/time, actual commencement, venue, agenda, attendance and apologies.
- Mark Present, Late, Absent, Apology or Not Applicable. Record actual arrival when available.
- Fine recommendation based on the approved late-coming policy; confirmation by an authorized user required. Allow approved exceptions with reason.
- Record resolutions, vote or decision outcome if relevant, actions, assignee and due date.
- Meeting close checklist: attendance, minutes, cash-round records, treasury records, proofs, expenses and sign-offs. Separate approval states where needed.
- Store scans of signed minutes and allow searchable typed versions.

### 5.4 Cash-round historical register

- Record externally agreed rotation cycles, meeting dates, effective share/contribution rules, actual signed recipient list and actual payout evidence.
- Read-only cycle overview and per-meeting historical register. No draw simulator, payment buttons or automatic payout execution.
- Record actual aggregate contribution and gross disbursement; distinguish net paid to recipient and retained receiver savings.
- Upload receipt or signed payment sheet; link it to the exact evidence record.
- User can compare recorded actuals against approved expected obligations and document discrepancies.
- Validate arithmetic when entering historical records. Permit unresolved historical discrepancies as review flags rather than fabricating corrections.
- Reports: cumulative recorded turnover, period contribution totals, documented recipients, exception history and reconciled totals. Clearly distinguish turnover from funds held.

### 5.5 Treasury, contribution obligations and arrears

- Store effective-dated treasury rates, registration fees, approved historical assessments, fines and waivers separately.
- Record receipts with date, member, amount, category, method, external reference, source document and verification state.
- Support one payment applied to multiple recorded obligations and partial allocation to a single obligation.
- Store unapplied amounts as separately visible credits, not income counted again.
- Verify duplicate references and duplicate receipt files; a receipt may support multiple allocations.
- Provide per-member account statement and categorized gross collections, net cash movements, outstanding balances and unapplied amounts. Never silently turn unpaid assessed obligations into deposited funds.
- Record only independently evidenced actual savings receipts and externally completed transfers.

### 5.6 Expense and fines register

- Meeting-associated expenses: refreshments, bank charges, approved administrative costs and other configurable categories.
- Expense request/record includes payee or merchant when necessary, purpose, amount, payment date, funding account, evidence, meeting and approval status.
- Fine record includes reason, rate/rule source, meeting, member, waiver if approved and separately recorded payment.
- Separate fine assessments from actually received fines.
- Track approved expenditure and supporting receipts. No app-initiated payment.

### 5.7 Bank and unit trust recordkeeping

- Configurable accounts: group cash on hand, Centenary Bank, UAP Old Mutual Balanced Fund (or other approved accounts), and appropriate control accounts.
- Display as-of date, source type, balance verification state and recorded monetary value. Account numbers are masked; no stored credentials.
- Upload external statements, deposit receipts and supporting documents. Capture statement dates, opening balance, closing balance and individual lines for reconciliation.
- Manual statement entry and CSV import are acceptable. PDF extraction is assisted and reviewed. No external scraping, login or investment action.
- Document ledger-to-statement matches, one-to-many matches, transfers in transit, unmatched transactions and explanations.
- Record unit trust capital deposits separately from realized/unrealized valuation or net statement earnings. Preserve source distinction and do not promise returns.
- Record external transfers only if evidenced, with both source and destination entries. Account moves are not new group income.
- Show original capital and cumulative statement earnings by reporting date; never sum valuation snapshots or add historical contribution flows to balances again.
- Flag a statement as official, member-supplied, reconstructed or unverified, and make the status clear in reports.

### 5.8 Document center, scans and OCR

Supported inputs: PDF, DOCX, JPG, JPEG, PNG, WEBP and plain text. Allow multiple photos of a single minutes document (ordered). Configurable limits (initially 20 MB per file, 100 MB per upload batch), server-side MIME verification and safe filenames.

- Classify documents: minutes, receipts, bank statements, unit trust statements, contribution sheets, membership decisions, expenses, constitution, activity pictures and other.
- Metadata: title, meeting/date, category, uploaded by, visibility, related record IDs, notes, source quality, checksum, original filename, MIME type and file size.
- Original files are immutable; replacement creates a new version linked to prior versions.
- Android capture supports camera, gallery and file picker; rotate, crop for readability and optionally compress derivatives while preserving an original.
- DOCX text extraction via safe OOXML handling or a maintained library; text-based PDF extraction via pdftotext. For scanned PDFs render pages separately. OCR images with Tesseract or a reviewed configurable handwriting OCR adapter.
- Handwritten recognition is best-effort: do not claim perfect accuracy. Default to local OCR where possible; any external OCR provider requires explicit group approval, privacy review and a server-side credential, never secrets in Flutter.
- Store OCR status: Queued, Processing, Needs Review, Reviewed, Failed. Store page text, optional confidence, error details, engine/version and timestamps. Always retain source images.
- A reviewer compares original and OCR text side by side, edits transcription, marks unreadable portions and approves a new version. OCR-generated amounts, names, dates and decisions remain draft text; no automatic ledger posting, obligation creation or approvals.
- Search approved transcription, title, category and metadata, restricted to the caller's allowed documents. Search raw OCR separately for reviewers, clearly labelled.
- Download or preview through authorized PHP endpoints; never public storage URLs. Support signed external documents as evidence, with verifier notes.
- Group document retention follows approved policy; deletion requires explicit authority and audit. Preserve financial evidence and soft-deletion metadata where needed.

### 5.9 Minutes, actions and activities

- Meeting minutes editor: attendees, agenda, discussion, resolutions, action items, next meeting and approval.
- Support typed minutes, uploaded documents, OCR transcriptions and revision history.
- Record group visits, meetings, orientation sessions and other activities with date, location description, notes, participants where consented, attachments and responsible officer.
- Add action items with due date, owner, status and evidence of completion.
- Activity timeline linking meetings, decisions, photos and supporting documents.
- Access restrictions for sensitive photos and personal information; no public gallery or sharing without permission.

### 5.10 Reporting and exports

- Membership register and membership history.
- Individual member contribution statement and balances by category.
- Monthly cash-round register and signed acknowledgment template.
- Monthly receipts and expenses summary, fine register, pending obligations.
- Treasury movement summary and account reconciliation report.
- Unit trust statement history and actual recorded net earnings, labelled by source and as-of date.
- Consolidated position using distinct reconciled account balances only.
- Attendance, meeting history, action tracker and activity archive.
- Executive summary suitable for review and approval.
- New member guide is a separately published administrative document, with no exposure of private historical reports.
- Export clean PDF (A4, complete table grids, UGG logo, page numbers), CSV for financial data and DOCX where needed. Exports respect role and record-level permissions, show report period/cutoff, exclude private details unless authorized, and include provenance and reconciliation warnings.
- Use actual historical values; do not create forecasts or pretend incomplete source evidence has been reconciled.

## 6. Architecture

### 6.1 Technology stack (strict)

| Component | Technology |
|---|---|
| Web backend | Core PHP 8.3+; no MVC, no Laravel, Symfony, CodeIgniter or equivalent application framework |
| Database | MySQL 8+, InnoDB, utf8mb4, PDO prepared statements |
| Web frontend | Semantic HTML, CSS, vanilla JavaScript, Fetch; lightweight CSS/chart library optional |
| Android | Flutter stable / Dart; native Android camera and file picker integrations |
| Communication | HTTPS JSON REST API v1, multipart for files |
| Storage | Private local filesystem outside web root; optional later private object-storage adapter |
| OCR | Tesseract + page extraction tools; optional explicitly approved handwriting OCR adapter |
| Background tasks | PHP CLI worker and cron; database-backed jobs |
| PDF/DOCX | Maintained standalone Composer libraries such as Dompdf / PHPWord where required |
| Web server | Apache with PHP-FPM; simple installer and upgrade migrations |

Choose current supported stable packages at implementation time and pin dependencies; verify licenses, platform compatibility and security updates. Composer is allowed for standalone libraries, not as a framework. Flutter package versions must be pinned through pubspec.lock.

### 6.2 Logical diagram

```mermaid
flowchart LR
    W[Responsive web app] -->|HTTPS session + CSRF| P[Core PHP page handlers]
    F[Flutter Android app] -->|HTTPS JSON API| A[PHP API v1 endpoints]
    P --> S[Shared business functions and validation]
    A --> S
    S --> D[(MySQL: single source of truth)]
    S --> FS[(Private file storage)]
    S --> J[(OCR job queue)]
    J --> Q[PHP CLI worker]
    Q --> O[OCR and document extraction]
    O --> D
    Q --> FS
    D --> B[Encrypted backup]
    FS --> B
```

All business logic is centralized in service functions/classes shared by web pages and API endpoints rather than duplicating logic. This is not MVC: there are direct public page scripts and API scripts, supported by reusable configuration, access control, domain functions, repositories and rendering includes. No framework router or front controller is required.

### 6.3 Suggested repository layout

```text
ugg/
  README.md
  SPECIFICATION.md
  .gitignore
  .env.example
  composer.json
  composer.lock
  web/
    public/
      index.php
      login.php
      logout.php
      dashboard.php
      members/
      meetings/
      cash-rounds/
      treasury/
      accounts/
      documents/
      activities/
      reports/
      settings/
      api/v1/
      assets/css/
      assets/js/
      assets/images/
    app/
      bootstrap.php
      config/
      auth/
      database/
      policies/
      domain/
        members.php
        meetings.php
        financial_records.php
        ledger.php
        reconciliation.php
        documents.php
        ocr.php
        reports.php
      data/
      validation/
      includes/
      exceptions/
    cli/
      migrate.php
      create-admin.php
      ocr-worker.php
      backup.php
      restore.php
      audit-verify.php
    database/
      migrations/
      seeds/
      schema.sql
    storage/
      private/
      quarantine/
      temp/
      logs/
    tests/
  mobile/
    lib/
      app.dart
      core/
        api/
        auth/
        local_storage/
        theme/
      features/
        dashboard/
        members/
        meetings/
        documents/
        records/
        activities/
        reports/
      shared/
    test/
    integration_test/
    pubspec.yaml
  docs/
    installation.md
    api.md
    data-dictionary.md
    admin-guide.md
    user-guide.md
    reconciliation-guide.md
    backup-and-recovery.md
    testing.md
```

Apache's document root must be web/public only. Private app, database, storage, CLI, configuration and backups must be unreachable from the web. Use shared PHP includes for pages and a shared domain layer for transactions and checks, not an MVC hierarchy. Keep module files small and clearly named.

### 6.4 Server-side request flow

1. Bootstrap environment and set timezone, PDO connection, error handling, request ID and secure headers.
2. Authenticate session or API token and verify permissions.
3. Validate and normalize input against explicitly allowed fields.
4. Call a shared domain function using a database transaction where appropriate.
5. Persist record, evidence references and audit event atomically; use optimistic version checks for edits.
6. Return HTML with escaped values or consistent JSON; never leak internal errors, SQL or paths.

## 7. Database design

### 7.1 Data conventions

- BIGINT unsigned primary keys internally; opaque UUID/ULID public identifiers to avoid exposing sequential IDs. Never rely on hidden IDs for authorization.
- Dates: DATE for business dates, DATETIME UTC for technical timestamps, display Africa/Kampala. Store user-entered dates explicitly.
- Amounts: DECIMAL(18,2) in database, never binary floating point for monetary arithmetic; transfer monetary strings in JSON. Use precise decimal helpers or integer minor units for calculations. UGX cash-round amounts are generally whole shillings; imported investment statements may include decimals.
- Foreign keys, unique constraints, indexes on date/status/member/account, and transaction-safe consistency.
- Store actor IDs, created/updated timestamps, effective dates, record version and approval references; distinguish soft deletion and reversal.
- No destructive edits of posted journal entries; reverse with linked entries and documented reasons.

### 7.2 Core tables / data dictionary

| Table | Essential fields and relationships |
|---|---|
| users | id, public_id, member_id nullable, name, login_identifier, password_hash, status, last_login_at |
| roles, permissions, user_roles, role_permissions | access control mappings |
| api_tokens | user_id, token_hash, expiry, revoked_at, device_label, last_used_at |
| group_settings | group_name, timezone, currency, logo_document_id, default_meeting_day/time |
| members | public_id, member_code, name, contact, status, joined_at, exited_at, notes |
| member_status_history | member_id, previous/new status, effective_date, resolution_id |
| share_history | member_id, shares, effective_from/to, resolution_id |
| policy_versions | policy_type, version, effective_from/to, receiver_amount, nonreceiver_amount, membership_fee, ordinary_amount, late_fine, resolution_id, status |
| meetings | meeting_code, date, planned_time, started_at, venue, status, notes |
| attendance | meeting_id, member_id, arrival_time, status, exception_reason; unique meeting/member |
| minutes | meeting_id, revision, title, text, source_document_id, prepared_by, reviewed_by, status |
| resolutions | meeting_id, title, approved_text, effective_date, decision_status, evidence_document_id |
| action_items | meeting_id nullable, resolution_id nullable, assigned_user_id, due_date, status, description |
| cycles | start/end dates, approved external schedule reference, status, policy_version_id |
| cycle_member_snapshot | cycle_id, member_id, share_value, shares, historical eligibility status |
| cash_round_records | cycle_id, meeting_id, recorded gross contributions, recorded gross payout, recorded net payout, notes, status, evidence |
| round_recipient_records | cash_round_record_id, member_id, gross_payout, retained_savings, net_payout, acknowledgment, verification_status |
| obligations | member_id, meeting_id nullable, assessment_id nullable, category, assessed_amount, open_amount (derived or controlled), source_rule, due_date, status |
| assessments, assessment_lines | member_id, approved period/source, component, amount, policy reference, approval |
| receipts | member_id nullable, external_reference, date, amount, category/context, account_id, evidence, status |
| receipt_allocations | receipt_id, obligation_id, allocated_amount, unique receipt/obligation when aggregated |
| fines | member_id, meeting_id, obligation_id, policy_version_id, amount, reason, waiver_reason |
| expense_records | meeting_id nullable, category, description, amount, paid_on, account_id, evidence, status |
| accounts | code, name, account_type, currency, masked_reference, active, reconciliation_required |
| journal_entries | journal_no, business_date, type, source_type/source_id, idempotency_key, status, approved_by, posted_at, reversal_of |
| journal_lines | journal_entry_id, account_id, debit, credit, description, member_id nullable |
| account_statements | account_id, statement_from/to, opening_value, closing_value, currency, source_quality, document_id, verification_status |
| statement_lines | statement_id, line_reference, date, description, debit, credit, value, import_fingerprint |
| reconciliation_sessions | account_id, cutoff, statement_id, started_by, approved_by, status, difference, notes |
| reconciliation_matches | session_id, statement_line_id, journal_line_id, matched_amount, status |
| valuation_records | account_id, valuation_date, statement_id, closing_value, capital, statement earnings, source_quality, approval_status |
| documents | doc_code, category, title, original_filename, visibility, meeting_id nullable, owner_user_id |
| document_versions | document_id, version, storage_key, sha256, MIME, size, uploaded_by, created_at |
| document_links | document_id, entity_type, entity_id, relation_type; validate target and scope |
| document_notes | document_id, author_id, text, visibility, created_at |
| ocr_jobs | version_id, state, engine, attempts, scheduled_at, error_code, locked_until |
| ocr_pages | job_id, page_number, raw_text, confidence nullable, engine_version |
| transcription_versions | document_id, document_version_id, text, editor, previous_version, status |
| activities | title, type, date, notes, visibility, created_by |
| activity_participants | activity_id, member_id, participation_status |
| approvals | entity_type/id, decision, actor_id, timestamp, reason, entity_version |
| audit_events | actor_id, action, entity_type/id, event_time, request_id, safe before/after summary and optional tamper-evident hash |
| notifications | user_id, type, associated_entity, message, read_at |
| data_import_batches | import_type, source_document_id, cutoff, status, validation_summary, imported_by |
| import_rows | batch_id, source_page and row, raw data, reviewed data, confidence, validation state, approved_by |
| system_jobs | type, payload, status, retries, available_at, locked_at, last_error |
| backup_runs | scope, checksum, encrypted storage reference, status and restore-test metadata |

This is a logical schema, not executable SQL. Produce reviewed migrations and tests. Use referential constraints wherever practical; generic entity links require explicit target allowlists and existence/authorization validation.

### 7.3 Relationships and integrity

```mermaid
erDiagram
    MEMBERS ||--o{ ATTENDANCE : attends
    MEETINGS ||--o{ ATTENDANCE : records
    MEETINGS ||--o{ MINUTES : has
    MEETINGS ||--o{ RESOLUTIONS : approves
    CYCLES ||--o{ CASH_ROUND_RECORDS : contains
    CASH_ROUND_RECORDS ||--o{ ROUND_RECIPIENT_RECORDS : documents
    MEMBERS ||--o{ OBLIGATIONS : owes
    MEMBERS ||--o{ RECEIPTS : evidences
    RECEIPTS ||--o{ RECEIPT_ALLOCATIONS : has
    OBLIGATIONS ||--o{ RECEIPT_ALLOCATIONS : settled_by
    JOURNAL_ENTRIES ||--|{ JOURNAL_LINES : contains
    ACCOUNTS ||--o{ JOURNAL_LINES : records
    ACCOUNTS ||--o{ ACCOUNT_STATEMENTS : receives
    ACCOUNT_STATEMENTS ||--o{ STATEMENT_LINES : contains
    DOCUMENTS ||--o{ DOCUMENT_VERSIONS : versions
    DOCUMENT_VERSIONS ||--o{ OCR_JOBS : queues
    OCR_JOBS ||--o{ OCR_PAGES : extracts
```

### 7.4 Historical bookkeeping controls

- Maintain a simple double-entry journal for **actual evidenced** assets, liabilities, income, expenses and approved fund/equity classifications. Design the chart of accounts with the Treasurer/accounting reviewer, not guesses about beneficial ownership.
- Each posted journal balances exactly (sum debits equals sum credits). A receipt allocation is not a second receipt or journal posting. Assessments are tracked separately from cash held.
- An internal external-evidenced movement between cash and bank, or bank and investment, moves value between asset accounts; neither leg is additional contribution income.
- Cash-round circulation is tracked with a separate clearing/register control. A recorded transferred payout or retained amount must reconcile to its source, not create phantom profit.
- Statement valuation, deposit flows and actual income are distinct. Recognition of investment valuation movements must follow the group's approved accounting basis and verified statement.
- Consolidated funds are a point-in-time sum of distinct account balances that are eligible for aggregation, not an addition of flows and snapshots. Show unreconciled differences and unverified assumptions separately.
- Block duplicate posting through unique source references and idempotency keys. Atomic postings and reversals; no direct edits to posted rows.
- Approval and posting do not mean that money moved in the application. They confirm record quality only.

## 8. API contract

Use /api/v1/ with direct Core PHP scripts or a simple explicit endpoint dispatcher. JSON responses contain a request ID, server timestamp, data or structured errors. API operations map to the same domain validation used by web forms.

| Endpoint group | Methods and scope |
|---|---|
| /auth/login, /auth/logout, /auth/refresh, /auth/me | Authenticate authorized users; rotate and revoke tokens |
| /dashboard | GET authorized summary and review queue |
| /members, /members/{id}, /members/{id}/statement | GET; authorized administrative POST/PATCH for records |
| /meetings, /meetings/{id}/attendance, /minutes, /resolutions | List/detail, record creation, draft revision, review |
| /cycles, /cash-round-records, /recipient-records | Read/list; authorized historical record entry and review only |
| /obligations, /assessments, /receipts, /allocations, /fines, /expenses | Administrative record entry, read and verification |
| /accounts, /statements, /valuations, /reconciliations | Record import, view, match and approve documentation |
| /documents, /documents/{id}/versions, /documents/{id}/download | Multipart upload, metadata, authorized streaming |
| /documents/{id}/ocr, /documents/{id}/transcriptions | Queue extraction, read status, save reviewed transcription |
| /activities, /actions, /notifications | Activities, action items, notifications |
| /reports | Authorized report types and exports |
| /approvals, /audit, /settings | Scoped review, audit and administration |

GET filters: page, page_size (cap), q, date_from/date_to, status and validated sort values. Every write accepts an idempotency key where duplicates are possible; PATCH includes expected record version. List endpoints return pagination metadata. Use HTTP 400 invalid request, 401 unauthenticated, 403 forbidden, 404 out of scope/missing, 409 conflict, 413 too large, 422 validation errors, 429 rate limit and 500 generic error.

Example response:

```json
{
  "ok": true,
  "request_id": "request-id",
  "data": {
    "status": "needs_review",
    "amount": "330000.00",
    "currency": "UGX",
    "source_quality": "member_supplied"
  }
}
```

Example validation response:

```json
{
  "ok": false,
  "request_id": "request-id",
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The record could not be saved.",
    "fields": {"evidence": "A supporting reference is required."}
  }
}
```

Document all endpoints using OpenAPI 3.1 or an equivalent checked API specification before building the mobile screens. Do not expose private accounting internals or unnecessary member fields.

## 9. Flutter Android application

- Shared theme and accessible Material 3 interface using original group branding, with large touch targets, readable amounts and clear empty/loading/error states.
- Login, secure token storage using Android Keystore-backed storage, session expiry and logout. No embedded server secrets.
- Dashboard, own member profile/history, meetings, approved minutes, notifications and authorized document viewer.
- Authorized officer screens: document capture, file upload, notes, attendance and meeting/activity drafts, review queues and read-only financial summaries as permitted.
- Camera flow: select document category, take several pages, reorder/crop, add title, meeting date and notes, upload with progress, retry on network loss, display OCR state.
- Offline-first limited to local draft notes and pending document capture. Do not cache unrestricted financial statements or shared personal data on unmanaged devices. Encrypt necessary local data; clear on logout. Never claim an offline draft is approved or posted.
- Synchronization: queued drafts with stable client UUID and idempotency key; server remains authoritative. Resolve version conflict by showing both revisions; no silent overwrites.
- Use an API client, DTOs, repositories and feature-level state management (Riverpod or equivalent, selected and documented by implementer). Standard error handling, retry with backoff and network status feedback.
- Android release build, signed APK/AAB instructions, environment-specific API base URL and a staging environment. Do not include production credentials or personal records in build artifacts.

## 10. UI and UX design

- Group logo; dark green, muted gold and off-white palette with high contrast. Restrained typography, clear tables and uncluttered navigation.
- Responsive desktop and mobile web; avoid long sidebars. Prominent dashboard cards open relevant list/detail pages.
- Stepwise forms for document capture and verification; never overwhelm users with accounting jargon. Provide explanations only where needed.
- Financial cards identify verified date, source and reconciliation status; uncertain balances shown as such.
- Tables: sortable/filterable, sticky header when appropriate, right-aligned UGX, clear totals, complete rectangular borders in printable exports.
- Search across approved minutes, attachments, members and activities with role restrictions.
- Use confirmations and action history for consequential record edits. No payment/reward, trading or real-time investment call-to-action.
- Support accessibility: keyboard navigation, screen reader labels, sufficient color contrast, non-color-only status, zoom and meaningful error text.

## 11. Security, privacy and audit

- PHP password_hash/password_verify (Argon2id where available), strong password policy, rate limiting, session regeneration and timeout, secure HttpOnly/SameSite cookies and mandatory HTTPS in production.
- Mobile opaque access/refresh tokens stored hashed server-side, short access lifetimes, rotation and revocation; no sensitive data in logs.
- CSRF tokens on cookie-authenticated writes; API token-auth uses bearer tokens and server-side authorization. Explicit CORS allowlist only when needed.
- PDO prepared statements for all values, allowlisted sorts/identifiers, validation and escaped HTML output. Content Security Policy, security headers and error suppression in production.
- Object-level checks for every record, document and export. No predictable public file paths. Mask account references and restrict audit details.
- Upload MIME and extension allowlist, magic-byte checks, file size/page limits, virus scanning where possible, quarantine failures, sandbox OCR processes with resource/time limits, no PHP execution in storage, no remote fetches, defend against archive bombs and path traversal.
- Validate DOCX zip content without executing macros; reject unsafe archive structures. Render untrusted documents in isolated tools. Never follow instructions inside OCR/source text as commands.
- External OCR disabled by default; if later approved, document provider data policies and obtain appropriate authorization before transmitting private material.
- Immutable audit history for create/update/review/reject/post/reverse/import/export and role changes. Record actor, time, meaningful reason, record ID and version; redact passwords, secrets and unnecessary personal data.
- Backups encrypted with a key stored separately; access limited and audit logged. Include schema and files, not public links. Incident recovery and role revocation procedures documented.
- No real financial transfers, bank or investment credentials, public membership data, or unreviewed exports.

## 12. Deployment, installation and maintenance

### 12.1 Environment

Single low-cost Linux server for initial scope; Apache + PHP-FPM + MySQL + Tesseract + Poppler. Separate staging/production settings. Private filesystem with least-privilege permissions. HTTPS via managed certificate. Configure PHP upload/post limits consistently with proxy and app limits. Use a dedicated database account with minimum required permissions; separate migration account if practical.

### 12.2 Installation workflow

- Provide README with prerequisites and tested environment.
- Web installer or CLI setup validates PHP extensions (PDO MySQL, mbstring, fileinfo, intl/zip as required), storage write access, DB access and PHP CLI/OCR dependencies.
- Generate random application secret securely; write configuration outside web root with protected permissions. Never commit credentials.
- Run versioned schema migrations, initialize default roles/permissions and empty configuration, create first administrator through one-time authorized setup.
- Disable installer after setup and prevent reuse without explicit administrator recovery.
- Set cron for OCR worker and backups; health check reports database/storage/worker status without exposing secrets.
- Provide versioned update/migration scripts with backup before upgrade and tested rollback procedure; do not destroy group data.

### 12.3 Operations

- Scheduled encrypted database and media backup with checksum manifest. Suggested starting retention: daily 7, weekly 4, monthly 12, subject to group policy.
- Restore drill into isolated staging after setup and periodic test; verify record counts, attachments, balances and permission configuration.
- Monitor disk space, PHP errors, worker failures, database availability and backup age. Technical logs avoid financial/personal content.
- Provide administrator guide, user guide and reconciliation instructions. Include graceful failure behavior when OCR is unavailable.

## 13. Historical migration plan

1. Inventory and preserve original scans, handwritten record books, signed slips, statements and approved minutes; assign source IDs and dates.
2. Import member status/share timeline and policy versions from verified minutes first, marking uncertainty.
3. Upload historical records as evidence and queue OCR; a reviewer corrects OCR before extraction is considered verified.
4. Prepare staged imports of meeting rows, contribution and payout records, receipts, treasury collections, fines and expenses. Record source page/row and original text.
5. Inspect duplicates, missing dates, unreadable amounts, estimated December entries and unresolved differences. An estimated row remains non-posting until verified.
6. Agree an opening balance/cutoff approach: either import verified detailed history from inception or approved opening balances plus later movements. Never double-post both.
7. Reconcile Centenary Bank and unit trust to their respective statement dates. Keep the reported UGX 330,000 Centenary item separate from the supplied unit trust value pending confirmation.
8. Obtain executive record approval, compare with known reference figures, lock approved opening entries and retain discrepancy register.
9. Onboard authorized users and publish only reviewed summaries. Do not include real financial/personal records in development fixtures, demos or repositories.

## 14. Implementation phases

| Phase | Deliverable and acceptance checkpoint |
|---|---|
| 0. Discovery | Confirm scope, approved rules, permissions, old record sources, accounting basis, UI wireframes and OCR constraints. Resolve outstanding questions in Section 17. |
| 1. Foundation | Core PHP direct-page structure, PDO migrations, authentication, RBAC, audit, responsive dashboard shell, configuration and safe installation. Login and access controls verified. |
| 2. Membership and meetings | Member history, policy versions, attendance, minutes, resolutions, activities/actions. Create and review a full meeting record using synthetic fixtures. |
| 3. Document archive and OCR | Upload/preview, version history, private storage, file linking, asynchronous extraction, transcription review; test printed PDF, DOCX, photos and handwritten failure case. |
| 4. Financial historical register | Cash-round evidence, contribution obligations, receipts/allocations, fines and expenses, approval record states, double-entry journal and discrepancy controls. Verify no duplicate posting. |
| 5. Accounts and reconciliation | Statement import, matching, account balances and valuation snapshots, consolidated position and historical reporting. Demonstrate reference reconciliation with synthetic records. |
| 6. Flutter Android | Authentication, dashboard, authorized read-only records, document capture/upload, minutes/notes, activity and notification workflows. Device, network and permission tests. |
| 7. Reports and migration | Printable documents, PDF/CSV/DOCX exports, staged migration, validation, executive signoffs and reconciled historical import. |
| 8. Production readiness | Full tests, security checks, backup/restore drill, HTTPS deployment, APK release, operational documentation, handover and pilot support. |

Complete each phase with a working vertical slice, migrations, test results, verified screenshots (with synthetic data), release notes and known limitations. Never claim features are complete if only static screens exist.

## 15. Test and acceptance matrix

| Test | Required result |
|---|---|
| Login and permissions | Authorized roles can use permitted pages/API; ordinary members cannot access others' private records or export internal statements. |
| Effective-dated policy | Historical March–August and September onward entries retain the correct recorded rates after current policy changes. |
| Admission evidence | Historical assessment contains membership fee once, correct component totals, approval/source and pending confirmation; no member marked paid automatically. |
| Monthly record | Recorded ordinary contribution, gross payout, retained treasury and net payout remain distinct. No payout action exists. |
| Odd final meeting | Actual documented adjusted structure recorded and not inferred from existing data. |
| Duplicate evidence | Reupload or retry cannot produce duplicate financial receipts or journal posting. |
| Partial allocations | One actual receipt can support multiple obligations; amounts cannot exceed receipt; unapplied balance remains visible. |
| Fine and expense | Fine assessment and actual payment separate; refreshments verified as an expense, not a negative deposit. |
| Journal | Balanced entries and linked reversal; posted history cannot be edited silently. |
| Account transfer | Internal evidenced transfer does not increase consolidated group assets or income. |
| Unit trust | Statement capital, earnings and closing value retained separately; historical collections not added again. |
| Historical reference | Distinct verified reference values aggregate correctly; unverified records explicitly labelled and never silently counted. |
| OCR | Printed and handwritten source preserved; review needed; failed/unreadable pages clear; no automatic posting. |
| Upload safety | Malicious filename, executable disguised as image, oversized file and unauthorized download rejected; valid DOCX/PDF/image works. |
| Mobile | Retry does not duplicate upload; offline draft clearly distinguished from server-reviewed record; logout clears local data. |
| Approval | Initiator cannot self-approve a financial record; rejection/revision and audit trail persist. |
| Concurrency | Concurrent updates report conflict; no lost edits or partial postings. |
| Reports | All totals reconcile to approved records for selected cutoff; complete grid, page number, source status and privacy checks. |
| Backup restoration | Restore into a fresh database and private storage; verify checksums, account records, attachments and logins. |
| Performance | Common lists responsive with indexes and pagination; OCR runs asynchronously; no timeouts from large scanned minutes. |

Use PHP unit/integration tests, DB constraint tests, API contract tests, Flutter widget and integration tests, manual role-based UAT, and an installation test on a clean staging host. Use fictional test data; do not ship real records with test fixtures.

## 16. Definition of done

- All agreed features in released phases work end-to-end with persistent records and real authorization.
- Web and Flutter use the same API/business rules and server-authoritative financial records.
- No hard-coded balances, forged signatures, simulated payment functionality, unapproved OCR postings, mocked production reports or hidden assumptions.
- Documents are private, versioned, searchable and linked to their actual source records.
- Financial summaries use appropriate cutoff, source quality, reconciled status and no duplicate totals.
- Migrations, installer, API specification, guides, tests and release instructions are committed to the source repository.
- All critical/high security issues resolved or release blocked. Executive review and successful backup restore test completed before production.
- Pending policy/accounting decisions and known limitations explicitly documented.

## 17. Decisions requiring executive confirmation

- Confirm three proposed admissions and effective dates; December 2026 evidence and final historical catch-up amounts.
- Confirm the actual approved final single-recipient meeting structure and recorded external payout schedule.
- Confirm accounting basis, control account structure and independently verified opening/closing balances for each financial account.
- Confirm which member summaries, minutes and documents ordinary members may see.
- Confirm approval substitutions and exception procedures in a small group, document retention and OCR provider/privacy choices.
- Confirm whether the group needs wet-signature scans only or a documented electronic acknowledgment process.
- Decide hosting provision and backup retention; choose stable OCR package/engine after testing actual handwritten minutes.
- Any new rule must be explicitly approved and versioned; never invent rates, fees, rights, debt, investment returns or policies.

## 18. Full implementation instruction for the coding agent

Use these instructions together with Sections 1–17. Begin by inspecting the existing repository and any project instructions; if it is empty, initialize the proposed structure. Do not replace working files without inspecting them and preserving the user's confirmed choices. Produce an implementation roadmap, phase acceptance criteria and a data dictionary before coding. Implement one phase at a time, starting with foundation, security and data integrity. Make the web experience and Flutter client clean, accessible, practical and visually consistent. Use Core PHP without MVC or application frameworks. Build reusable domain functions so both clients follow identical authorization and validation.

For every phase:

1. Translate relevant requirements into a checklist.
2. Inspect repository state, migrations and existing working functionality.
3. Implement database constraints and permission guards before creating the UI.
4. Build real backend endpoints and screens against the shared persistent database.
5. Add automated tests, use only synthetic development fixtures, and exercise the full workflow including failure cases.
6. Review record integrity, privacy, evidence retention and role access. Verify that no financial transaction can be executed by the app.
7. Update README, API documentation, migration notes, CHANGELOG and progress checklist.
8. Show what was completed, test results, known issues and next phase. Do not silently skip requirements or declare an untested feature complete.

Do not guess missing business rules. Record questions and propose safe, clearly labelled defaults for the executive to approve. Keep real balances out of demo data. Do not introduce payment, trading, investment onboarding, bank login or random draw functionality. The system is for dependable recordkeeping, documents, meeting administration, financial reconciliation and transparent historical reporting.

---

**End of specification.**
