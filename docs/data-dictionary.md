# Data dictionary

Conventions: InnoDB, `utf8mb4`. Internal keys are `BIGINT UNSIGNED`; anything shown in a URL or API uses the random `public_id`. Technical times are `DATETIME` in UTC. Business dates are `DATE`. Money will be `DECIMAL(18,2)` and travels as text in JSON. `row_version` supports conflict detection.

## Tables that exist now (Phase 1)

### users
| Field | Type | Notes |
|---|---|---|
| id, public_id | BIGINT, CHAR(36) | public_id is unique |
| name | VARCHAR(120) | |
| login_identifier | VARCHAR(100) | Lower case, unique |
| password_hash | VARCHAR(255) | Argon2id |
| status | ENUM active, disabled | Accounts are disabled, never deleted |
| must_change_password | TINYINT | Set for temporary passwords |
| temp_password_expires_at | DATETIME null | |
| auth_version | INT | Raising it ends every web session of the user |
| last_login_at, created_by, created_at, updated_at, row_version | | |

The specification's `users.member_id` arrives in Phase 2 together with `members`, so that it can be a real foreign key.

### roles, permissions, role_permissions
`roles`: code (unique), name, description, `requires_expiry` (auditor), `is_protected` (the administrator role cannot be edited), row_version. `permissions`: code (unique), module, description. `role_permissions` joins them. Each phase adds the permissions it enforces, so no permission is listed that does nothing.

### user_roles
user_id, role_id (primary key together), expires_at DATETIME null, granted_by, granted_at. An expired row gives no access.

### api_tokens
user_id, family_id CHAR(36), token_type ENUM access/refresh, token_hash CHAR(64) unique (SHA-256; the token itself is never stored), device_label, created_at, expires_at, last_used_at, revoked_at. A family is one sign-in on one device. Reusing an old refresh token revokes its family.

### login_attempts
identifier_hash CHAR(64) (keyed hash), ip_address, attempted_at, succeeded. Used for rate limiting and removed after 30 days.

### group_settings
A single row: group_name, timezone, currency, meeting_day (1 to 28), meeting_time, default_venue, updated_by, updated_at, row_version. `logo_document_id` arrives in Phase 3 with documents. Contribution rates and fines do **not** belong here; they are `policy_versions` in Phase 2.

### audit_events
| Field | Notes |
|---|---|
| id | Order of the chain |
| event_time | UTC with microseconds |
| actor_id | Null for failed logins and command-line work |
| action | For example `user.updated` |
| entity_type, entity_id | The record concerned |
| request_id | Matches the technical log |
| details | JSON text without passwords or contact details |
| prev_hash, event_hash | Keyed hash chain |

Database triggers refuse UPDATE and DELETE. `audit_chain_head` (one row) holds the last id, hash and event count, so removing the newest events is also detected.

### schema_migrations
version, checksum, status (running, applied), started_at, applied_at.

## Tables planned for later phases

Fields are in Section 7.2 of the specification and are fixed when each phase begins.

| Phase | Tables |
|---|---|
| 2 | members, member_status_history, share_history, policy_versions, meetings, attendance, minutes, resolutions, action_items, activities, activity_participants, approvals, notifications |
| 3 | documents, document_versions, document_links, document_notes, ocr_jobs, ocr_pages, transcription_versions, system_jobs |
| 4 | cycles, cycle_member_snapshot, cash_round_records, round_recipient_records, obligations, assessments, assessment_lines, receipts, receipt_allocations, fines, expense_records, accounts, journal_entries, journal_lines |
| 5 | account_statements, statement_lines, reconciliation_sessions, reconciliation_matches, valuation_records |
| 7 | data_import_batches, import_rows |
| 8 | backup_runs |
