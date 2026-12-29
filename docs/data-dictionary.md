# Data dictionary

Engine InnoDB, `utf8mb4`. `id` is internal; pages and the API use the random `public_id`. Technical times are UTC, business dates are plain dates. Money is `DECIMAL(18,2)` and travels as text in JSON, never as a floating-point number.

Columns found in many tables: `created_by`, `updated_by`, `created_at`, `updated_at`; `row_version` detects two people changing the same record; `status` is draft, submitted, approved, rejected, reversed or superseded, with `submitted_by/at` and `approved_by/at`. They are left out below. The exact rules are in `web/database/migrations`.

## Accounts and access

### users
People who sign in. Disabled, never deleted.

- `member_id` → members, optional
- `name` varchar(120)
- `login_identifier` varchar(100)
- `password_hash` varchar(255)
- `status` one of (active,disabled)
- `must_change_password` tinyint(1)
- `temp_password_expires_at` datetime, optional
- `auth_version` int
- `last_login_at` datetime, optional

### roles

- `code` varchar(40)
- `name` varchar(80)
- `description` varchar(255)
- `requires_expiry` tinyint(1)
- `is_protected` tinyint(1)
- `sort_order` int

### permissions

- `code` varchar(60)
- `module` varchar(40)
- `description` varchar(255)

### role_permissions

- `role_id` → roles
- `permission_id` → permissions

### user_roles
Roles can overlap. An expired row gives no access.

- `user_id` → users
- `role_id` → roles
- `expires_at` datetime, optional
- `granted_by` → users, optional
- `granted_at` datetime

### api_tokens
App sign-ins. Only a SHA-256 of each token is kept. Reusing an old refresh token ends that sign-in.

- `user_id` → users
- `family_id` char(36)
- `token_type` one of (access,refresh)
- `token_hash` char(64)
- `device_label` varchar(80)
- `expires_at` datetime
- `last_used_at` datetime, optional
- `revoked_at` datetime, optional

### login_attempts
For rate limiting. Kept 30 days.

- `identifier_hash` char(64)
- `ip_address` varchar(45)
- `attempted_at` datetime
- `succeeded` tinyint(1)

### group_settings
One row. Rates and fines are in policy_versions, never here.

- `group_name` varchar(120)
- `timezone` varchar(64)
- `currency` char(3)
- `meeting_day` tinyint
- `meeting_time` time
- `default_venue` varchar(160)

## History and messages

### audit_events
Hash chain. Triggers refuse UPDATE and DELETE.

- `event_time` datetime(6)
- `actor_id` → users, optional
- `action` varchar(60)
- `entity_type` varchar(40)
- `entity_id` varchar(40), optional
- `request_id` varchar(40)
- `details` text
- `prev_hash` char(64)
- `event_hash` char(64)

### audit_chain_head
Last id and hash. Also the single lock that puts approvals and postings in order.

- `last_event_id` bigint
- `last_hash` char(64)

### approvals
Every submit, approve, send-back and withdrawal.

- `actor_id` → users
- `entity_type` varchar(40)
- `entity_id` bigint
- `decision` one of (submitted,withdrawn,approved,rejected)
- `reason` varchar(500)
- `entity_version` int
- `decided_at` datetime

### notifications
Messages inside the system.

- `user_id` → users
- `notification_type` varchar(40)
- `message` varchar(300)
- `entity_type` varchar(40)
- `entity_public_id` char(36)
- `read_at` datetime, optional

### idempotency_keys
Makes a repeated request return the first result.

- `user_id` → users
- `idempotency_key` varchar(80)
- `operation` varchar(60)
- `request_hash` char(64)
- `result_public_id` char(36)

### schema_migrations

- `version` varchar(100)
- `checksum` char(64)
- `started_at` datetime
- `applied_at` datetime, optional

## Members and meetings

### members
A person on file. Status and shares come only from approved changes.

- `member_code` varchar(20)
- `full_name` varchar(120)
- `phone` varchar(40)
- `email` varchar(120)
- `notes` text, optional

### membership_changes
A request to admit, end or change shares, with its approval.

- `member_id` → members
- `resolution_id` → resolutions, optional
- `change_type` one of (admit,leave,shares)
- `effective_date` date
- `shares` smallint, optional
- `reason` varchar(500)

### member_status_history
Status from a date. Written on approval.

- `member_id` → members
- `change_id` → membership_changes
- `resolution_id` → resolutions, optional
- `previous_status` one of (prospective,active,former)
- `new_status` one of (active,former)
- `effective_date` date

### share_history
Shares from a date. Written on approval.

- `member_id` → members
- `change_id` → membership_changes
- `resolution_id` → resolutions, optional
- `shares` smallint
- `effective_from` date

### policy_versions
Rates and fine rules from a date. Old records keep their own version.

- `resolution_id` → resolutions, optional
- `version_label` varchar(80)
- `effective_from` date
- `ordinary_amount` decimal(18,2)
- `receiver_amount` decimal(18,2)
- `nonreceiver_amount` decimal(18,2)
- `membership_fee` decimal(18,2)
- `late_fine` decimal(18,2)
- `basis` varchar(500)
- `approved_from` date, optional

### meetings

- `meeting_code` varchar(20)
- `meeting_date` date
- `planned_time` time
- `started_at` time, optional
- `venue` varchar(160)
- `state` one of (scheduled,held,cancelled)
- `agenda` text, optional
- `notes` text, optional
- `change_reason` varchar(500)

### attendance

- `meeting_id` → meetings
- `member_id` → members
- `attendance_status` one of (present,late,absent,apology,not_applicable)
- `arrival_time` time, optional
- `exception_reason` varchar(300)

### minutes
A correction is a new revision; the earlier one becomes superseded.

- `meeting_id` → meetings
- `title` varchar(200)
- `revision` smallint
- `discussion` mediumtext
- `next_meeting` varchar(300)
- `published` tinyint(1)

### resolutions

- `meeting_id` → meetings
- `title` varchar(200)
- `approved_text` text
- `effective_date` date
- `decision` one of (passed,not_passed,deferred)
- `votes_for` smallint, optional
- `votes_against` smallint, optional
- `votes_abstained` smallint, optional
- `published` tinyint(1)

### action_items

- `meeting_id` → meetings, optional
- `resolution_id` → resolutions, optional
- `assigned_user_id` → users, optional
- `description` varchar(500)
- `due_date` date, optional
- `state` one of (open,done,cancelled)
- `completion_note` varchar(500)

### activities

- `responsible_user_id` → users, optional
- `title` varchar(200)
- `activity_type` one of (visit,meeting,orientation,social,training,other)
- `activity_date` date
- `location` varchar(200)
- `notes` text, optional
- `visibility` one of (officers,members)

### activity_participants

- `activity_id` → activities
- `member_id` → members
- `participation` one of (attended,apology)

## Documents

### documents
One paper, whatever its number of pages or versions.

- `member_id` → members, optional
- `meeting_id` → meetings, optional
- `doc_code` varchar(20)
- `category` one of (minutes,receipt,bank_statement,unit_trust_statement,contribution_sheet,membership_decision,expense,constitution,activity_picture,other)
- `title` varchar(200)
- `document_date` date, optional
- `visibility` one of (officers,finance,member,members)
- `source_quality` one of (official,member_supplied,reconstructed,unverified)
- `notes` text, optional

### document_versions

- `document_id` → documents
- `uploaded_by` → users
- `version` smallint

### document_files
The untouched originals. sha256 is unique, so a file is stored once.

- `version_id` → document_versions
- `page_order` smallint
- `storage_key` char(64)
- `original_filename` varchar(200)
- `mime_type` varchar(100)
- `byte_size` bigint
- `sha256` char(64)

### document_links

- `document_id` → documents
- `entity_type` varchar(40)
- `entity_id` bigint

### document_notes
Comments by officers.

- `document_id` → documents
- `author_id` → users
- `note_text` varchar(1000)

### ocr_jobs
Queue of the background reader.

- `version_id` → document_versions
- `state` one of (queued,processing,needs_review,reviewed,failed)
- `engine` varchar(80)
- `attempts` tinyint
- `scheduled_at` datetime
- `locked_until` datetime, optional
- `error_code` varchar(60)
- `finished_at` datetime, optional

### ocr_pages
What the reader found on each page. Never used by other modules.

- `job_id` → ocr_jobs
- `page_number` smallint
- `raw_text` mediumtext
- `confidence` decimal(5,2), optional
- `page_status` one of (read,unreadable,failed)

### transcription_versions
Text a person has checked. Only approved text is searched.

- `document_id` → documents
- `version_id` → document_versions
- `editor_id` → users
- `revision` smallint
- `transcription` mediumtext
- `state` one of (draft,approved,superseded)

## Cash rounds and treasury

### cycles
The order agreed on paper is only recorded.

- `policy_version_id` → policy_versions, optional
- `evidence_id` → documents, optional
- `name` varchar(120)
- `starts_on` date
- `ends_on` date, optional
- `schedule_reference` varchar(300)
- `notes` text, optional

### cycle_members

- `cycle_id` → cycles
- `member_id` → members
- `shares` smallint
- `share_value` decimal(18,2)
- `recipient_order` smallint, optional

### cash_rounds
Money passing between members at one sitting. Not group money.

- `cycle_id` → cycles
- `meeting_id` → meetings
- `retained_account_id` → accounts, optional
- `evidence_id` → documents, optional
- `sitting_number` smallint
- `explanation` varchar(1000)
- `review_flags` text, optional

### round_contributions

- `round_id` → cash_rounds
- `member_id` → members
- `expected_amount` decimal(18,2)
- `paid_amount` decimal(18,2)

### round_recipients
gross_payout = retained_savings + net_payout, enforced by the database.

- `round_id` → cash_rounds
- `member_id` → members
- `gross_payout` decimal(18,2)
- `retained_savings` decimal(18,2)
- `net_payout` decimal(18,2)
- `recipient_ack` date, optional
- `treasurer_ack` date, optional
- `chairman_ack` date, optional

### assessments
Says what is owed, never that it was paid.

- `meeting_id` → meetings, optional
- `policy_version_id` → policy_versions, optional
- `resolution_id` → resolutions, optional
- `evidence_id` → documents, optional
- `title` varchar(200)
- `assessment_type` one of (meeting,catch_up,other)
- `due_date` date
- `source_rule` varchar(500)

### assessment_lines

- `assessment_id` → assessments
- `member_id` → members
- `category` one of (treasury_receiving,treasury_nonreceiving,membership_fee,catch_up,fine,ordinary_arrears,other)
- `description` varchar(200)
- `quantity` smallint
- `unit_amount` decimal(18,2)

### fines

- `member_id` → members
- `meeting_id` → meetings
- `policy_version_id` → policy_versions, optional
- `amount` decimal(18,2)
- `reason` varchar(500)
- `rate_source` varchar(300)

### obligations
One amount owed by one member. Created only by approval.

- `member_id` → members
- `meeting_id` → meetings, optional
- `assessment_line_id` → assessment_lines, optional
- `fine_id` → fines, optional
- `policy_version_id` → policy_versions, optional
- `category` one of (treasury_receiving,treasury_nonreceiving,membership_fee,catch_up,fine,ordinary_arrears,other)
- `description` varchar(200)
- `assessed_amount` decimal(18,2)
- `due_date` date
- `source_rule` varchar(500)
- `cancelled` tinyint(1)

### waivers

- `obligation_id` → obligations
- `resolution_id` → resolutions, optional
- `amount` decimal(18,2)
- `effective_date` date
- `reason` varchar(500)

### receipts
Money that really arrived.

- `member_id` → members, optional
- `meeting_id` → meetings, optional
- `account_id` → accounts
- `round_recipient_id` → round_recipients, optional
- `evidence_id` → documents, optional
- `receipt_no` varchar(20)
- `received_on` date
- `amount` decimal(18,2)
- `category` one of (member_payment,bank_interest,other_income)
- `method` one of (cash,mobile_money,bank,retained)
- `external_reference` varchar(80), optional
- `notes` varchar(500)

### receipt_allocations
Which obligations a receipt settles. Never more than the receipt.

- `receipt_id` → receipts
- `obligation_id` → obligations
- `amount` decimal(18,2)

### expenses

- `meeting_id` → meetings, optional
- `account_id` → accounts
- `evidence_id` → documents, optional
- `expense_no` varchar(20)
- `paid_on` date
- `category` one of (refreshments,bank_charges,administration,transport,other)
- `description` varchar(300)
- `payee` varchar(120)
- `amount` decimal(18,2)
- `external_reference` varchar(80), optional

### reversals
How an approved record is undone.

- `entity_type` varchar(40)
- `entity_id` bigint
- `entity_label` varchar(200)
- `reversal_date` date
- `reason` varchar(500)

## Accounts and reconciliation

### accounts

- `code` varchar(20)
- `name` varchar(120)
- `class` one of (asset,liability,fund,income,expense)
- `account_type` one of (cash,bank,unit_trust,control)
- `purpose` one of (member_receipts,other_income,expenses,opening,valuation), optional
- `masked_reference` varchar(30)
- `reconciliation_required` tinyint(1)
- `active` tinyint(1)
- `notes` varchar(500)

### journal_entries
Double entry. Triggers refuse UPDATE and DELETE. The source keys are unique, so a record posts once.

- `posted_by` → users
- `reversal_of` → journal_entries, optional
- `journal_no` varchar(20)
- `business_date` date
- `entry_type` varchar(30)
- `source_type` varchar(40)
- `source_id` bigint
- `description` varchar(300)
- `total` decimal(18,2)
- `posted_at` datetime

### journal_lines

- `journal_entry_id` → journal_entries
- `account_id` → accounts
- `member_id` → members, optional
- `debit` decimal(18,2)
- `credit` decimal(18,2)
- `description` varchar(300)

### transfers
Between the group's own accounts.

- `from_account_id` → accounts
- `to_account_id` → accounts
- `evidence_id` → documents, optional
- `transfer_no` varchar(20)
- `sent_on` date
- `amount` decimal(18,2)
- `external_reference` varchar(80), optional
- `notes` varchar(500)

### manual_journals
Opening balances and corrections.

- `evidence_id` → documents, optional
- `entry_kind` one of (opening,adjustment)
- `business_date` date
- `description` varchar(300)

### manual_journal_lines

- `journal_id` → manual_journals
- `account_id` → accounts
- `debit` decimal(18,2)
- `credit` decimal(18,2)
- `description` varchar(300)

### statements
A bank or unit trust statement as printed.

- `account_id` → accounts
- `evidence_id` → documents, optional
- `statement_from` date
- `statement_to` date
- `opening_value` decimal(18,2)
- `closing_value` decimal(18,2)
- `source_quality` one of (official,member_supplied,reconstructed,unverified)
- `notes` varchar(500)

### statement_lines

- `statement_id` → statements
- `line_date` date
- `description` varchar(300)
- `line_reference` varchar(80)
- `money_out` decimal(18,2)
- `money_in` decimal(18,2)
- `import_fingerprint` char(64)

### valuations
Capital, net earnings and closing value, kept apart.

- `account_id` → accounts
- `evidence_id` → documents, optional
- `valuation_date` date
- `capital` decimal(18,2)
- `earnings` decimal(18,2)
- `closing_value` decimal(18,2)
- `source_quality` one of (official,member_supplied,reconstructed,unverified)
- `notes` varchar(500)

### reconciliations

- `statement_id` → statements
- `ledger_balance` decimal(18,2), optional
- `difference` decimal(18,2), optional
- `notes` varchar(1000)

### reconciliation_matches

- `reconciliation_id` → reconciliations
- `statement_line_id` → statement_lines
- `journal_line_id` → journal_lines
- `matched_amount` decimal(18,2)

### reconciliation_explanations

- `reconciliation_id` → reconciliations
- `statement_line_id` → statement_lines
- `explanation` varchar(500)

## Import and backup

### import_batches

- `source_document_id` → documents
- `import_type` one of (members,meetings,receipts,expenses)
- `title` varchar(200)

### import_rows
The original text and the corrected values side by side.

- `batch_id` → import_batches
- `source_row` int
- `source_page` varchar(40)
- `raw_data` text
- `reviewed_data` text
- `row_state` one of (needs_review,verified,excluded)
- `problems` text
- `reviewed_by` → users, optional
- `result_public_id` char(36), optional

### backup_runs

- `kind` one of (backup,restore_test)
- `file_name` varchar(120)
- `checksum` char(64)
- `byte_size` bigint
- `outcome` one of (ok,failed)
- `details` varchar(500)
- `finished_at` datetime

## View

`obligation_balances`: assessed, waived, paid and open amount of each obligation, always worked out from approved records.
