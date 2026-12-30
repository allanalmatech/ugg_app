CREATE TABLE members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  member_code VARCHAR(20) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(120) NOT NULL DEFAULT '',
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_members_public (public_id),
  CONSTRAINT fk_members_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_members_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  UNIQUE KEY uq_members_code (member_code),
  KEY ix_members_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE users ADD COLUMN member_id BIGINT UNSIGNED NULL AFTER public_id, ADD UNIQUE KEY uq_users_member (member_id), ADD CONSTRAINT fk_users_member FOREIGN KEY (member_id) REFERENCES members (id);

CREATE TABLE meetings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  meeting_code VARCHAR(20) NOT NULL,
  meeting_date DATE NOT NULL,
  planned_time TIME NOT NULL,
  started_at TIME NULL,
  venue VARCHAR(160) NOT NULL DEFAULT '',
  state ENUM('scheduled','held','cancelled') NOT NULL DEFAULT 'scheduled',
  agenda TEXT NULL,
  notes TEXT NULL,
  change_reason VARCHAR(500) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('draft','submitted','approved','rejected','reversed','superseded') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  UNIQUE KEY uq_meetings_public (public_id),
  CONSTRAINT fk_meetings_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_meetings_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_meetings_status (status),
  CONSTRAINT fk_meetings_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_meetings_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_meetings_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by)),
  UNIQUE KEY uq_meetings_code (meeting_code),
  KEY ix_meetings_date (meeting_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE attendance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT UNSIGNED NOT NULL,
  member_id BIGINT UNSIGNED NOT NULL,
  attendance_status ENUM('present','late','absent','apology','not_applicable') NOT NULL,
  arrival_time TIME NULL,
  exception_reason VARCHAR(300) NOT NULL DEFAULT '',
  CONSTRAINT fk_attendance_meeting_id FOREIGN KEY (meeting_id) REFERENCES meetings (id),
  CONSTRAINT fk_attendance_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  UNIQUE KEY uq_attendance (meeting_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE resolutions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  meeting_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  approved_text TEXT NOT NULL,
  effective_date DATE NOT NULL,
  decision ENUM('passed','not_passed','deferred') NOT NULL,
  votes_for SMALLINT UNSIGNED NULL,
  votes_against SMALLINT UNSIGNED NULL,
  votes_abstained SMALLINT UNSIGNED NULL,
  published TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('draft','submitted','approved','rejected','reversed','superseded') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  CONSTRAINT fk_resolutions_meeting_id FOREIGN KEY (meeting_id) REFERENCES meetings (id),
  UNIQUE KEY uq_resolutions_public (public_id),
  CONSTRAINT fk_resolutions_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_resolutions_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_resolutions_status (status),
  CONSTRAINT fk_resolutions_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_resolutions_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_resolutions_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by)),
  KEY ix_resolutions_date (effective_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE membership_changes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  member_id BIGINT UNSIGNED NOT NULL,
  resolution_id BIGINT UNSIGNED NULL,
  change_type ENUM('admit','leave','shares') NOT NULL,
  effective_date DATE NOT NULL,
  shares SMALLINT UNSIGNED NULL,
  reason VARCHAR(500) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('draft','submitted','approved','rejected','reversed','superseded') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  CONSTRAINT fk_membership_changes_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  CONSTRAINT fk_membership_changes_resolution_id FOREIGN KEY (resolution_id) REFERENCES resolutions (id),
  UNIQUE KEY uq_membership_changes_public (public_id),
  CONSTRAINT fk_membership_changes_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_membership_changes_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_membership_changes_status (status),
  CONSTRAINT fk_membership_changes_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_membership_changes_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_membership_changes_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE member_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  member_id BIGINT UNSIGNED NOT NULL,
  change_id BIGINT UNSIGNED NOT NULL,
  resolution_id BIGINT UNSIGNED NULL,
  previous_status ENUM('prospective','active','former') NOT NULL,
  new_status ENUM('active','former') NOT NULL,
  effective_date DATE NOT NULL,
  CONSTRAINT fk_member_status_history_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  CONSTRAINT fk_member_status_history_change_id FOREIGN KEY (change_id) REFERENCES membership_changes (id),
  CONSTRAINT fk_member_status_history_resolution_id FOREIGN KEY (resolution_id) REFERENCES resolutions (id),
  UNIQUE KEY uq_status_change (change_id),
  UNIQUE KEY uq_status_day (member_id, effective_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE share_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  member_id BIGINT UNSIGNED NOT NULL,
  change_id BIGINT UNSIGNED NOT NULL,
  resolution_id BIGINT UNSIGNED NULL,
  shares SMALLINT UNSIGNED NOT NULL,
  effective_from DATE NOT NULL,
  CONSTRAINT fk_share_history_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  CONSTRAINT fk_share_history_change_id FOREIGN KEY (change_id) REFERENCES membership_changes (id),
  CONSTRAINT fk_share_history_resolution_id FOREIGN KEY (resolution_id) REFERENCES resolutions (id),
  UNIQUE KEY uq_share_change (change_id),
  UNIQUE KEY uq_share_day (member_id, effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE policy_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  resolution_id BIGINT UNSIGNED NULL,
  version_label VARCHAR(80) NOT NULL,
  effective_from DATE NOT NULL,
  ordinary_amount DECIMAL(18,2) NOT NULL,
  receiver_amount DECIMAL(18,2) NOT NULL,
  nonreceiver_amount DECIMAL(18,2) NOT NULL,
  membership_fee DECIMAL(18,2) NOT NULL,
  late_fine DECIMAL(18,2) NOT NULL,
  basis VARCHAR(500) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('draft','submitted','approved','rejected','reversed','superseded') NOT NULL DEFAULT 'draft',
  approved_from DATE GENERATED ALWAYS AS (IF(status = 'approved', effective_from, NULL)) STORED,
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  CONSTRAINT fk_policy_versions_resolution_id FOREIGN KEY (resolution_id) REFERENCES resolutions (id),
  UNIQUE KEY uq_policy_versions_public (public_id),
  CONSTRAINT fk_policy_versions_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_policy_versions_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_policy_versions_status (status),
  CONSTRAINT fk_policy_versions_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_policy_versions_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_policy_versions_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by)),
  UNIQUE KEY uq_policy_from (approved_from),
  CONSTRAINT ck_policy_amounts CHECK (ordinary_amount >= 0 AND receiver_amount >= 0 AND nonreceiver_amount >= 0 AND membership_fee >= 0 AND late_fine >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE minutes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  meeting_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  revision SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  discussion MEDIUMTEXT NOT NULL,
  next_meeting VARCHAR(300) NOT NULL DEFAULT '',
  published TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('draft','submitted','approved','rejected','reversed','superseded') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  CONSTRAINT fk_minutes_meeting_id FOREIGN KEY (meeting_id) REFERENCES meetings (id),
  UNIQUE KEY uq_minutes_public (public_id),
  CONSTRAINT fk_minutes_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_minutes_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_minutes_status (status),
  CONSTRAINT fk_minutes_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_minutes_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_minutes_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by)),
  UNIQUE KEY uq_minutes_revision (meeting_id, revision),
  FULLTEXT KEY ft_minutes (title, discussion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE action_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  meeting_id BIGINT UNSIGNED NULL,
  resolution_id BIGINT UNSIGNED NULL,
  assigned_user_id BIGINT UNSIGNED NULL,
  description VARCHAR(500) NOT NULL,
  due_date DATE NULL,
  state ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
  completion_note VARCHAR(500) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  CONSTRAINT fk_action_items_meeting_id FOREIGN KEY (meeting_id) REFERENCES meetings (id),
  CONSTRAINT fk_action_items_resolution_id FOREIGN KEY (resolution_id) REFERENCES resolutions (id),
  CONSTRAINT fk_action_items_assigned_user_id FOREIGN KEY (assigned_user_id) REFERENCES users (id),
  UNIQUE KEY uq_action_items_public (public_id),
  CONSTRAINT fk_action_items_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_action_items_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_actions_state (state, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE activities (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  responsible_user_id BIGINT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  activity_type ENUM('visit','meeting','orientation','social','training','other') NOT NULL,
  activity_date DATE NOT NULL,
  location VARCHAR(200) NOT NULL DEFAULT '',
  notes TEXT NULL,
  visibility ENUM('officers','members') NOT NULL DEFAULT 'officers',
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  CONSTRAINT fk_activities_responsible_user_id FOREIGN KEY (responsible_user_id) REFERENCES users (id),
  UNIQUE KEY uq_activities_public (public_id),
  CONSTRAINT fk_activities_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_activities_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_activities_date (activity_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE activity_participants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  activity_id BIGINT UNSIGNED NOT NULL,
  member_id BIGINT UNSIGNED NOT NULL,
  participation ENUM('attended','apology') NOT NULL DEFAULT 'attended',
  CONSTRAINT fk_activity_participants_activity_id FOREIGN KEY (activity_id) REFERENCES activities (id),
  CONSTRAINT fk_activity_participants_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  UNIQUE KEY uq_participant (activity_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE approvals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  decision ENUM('submitted','withdrawn','approved','rejected') NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  entity_version INT UNSIGNED NOT NULL,
  decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_approvals_actor_id FOREIGN KEY (actor_id) REFERENCES users (id),
  KEY ix_approvals_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  notification_type VARCHAR(40) NOT NULL,
  message VARCHAR(300) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_public_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  CONSTRAINT fk_notifications_user_id FOREIGN KEY (user_id) REFERENCES users (id),
  KEY ix_notifications_user (user_id, read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE idempotency_keys (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  operation VARCHAR(60) NOT NULL,
  request_hash CHAR(64) NOT NULL,
  result_public_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_idempotency_keys_user_id FOREIGN KEY (user_id) REFERENCES users (id),
  UNIQUE KEY uq_idempotency (user_id, idempotency_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO permissions (code, module, description) VALUES
('own.view', 'Members', 'See their own records and what is published to members'),
('members.view', 'Members', 'See the member register and every member record'),
('members.prepare', 'Members', 'Add members and prepare membership changes'),
('governance.view', 'Meetings', 'See meetings, minutes, resolutions and policies, including drafts'),
('governance.prepare', 'Meetings', 'Prepare meetings, attendance, minutes, resolutions, policies and activities'),
('governance.approve', 'Meetings', 'Approve meetings, minutes, resolutions, policies and membership changes'),
('governance.publish', 'Meetings', 'Publish approved minutes and resolutions to members');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON
     (r.code = 'chairman' AND p.code IN ('own.view', 'members.view', 'governance.view', 'governance.approve', 'governance.publish'))
  OR (r.code = 'treasurer' AND p.code IN ('own.view', 'members.view', 'governance.view'))
  OR (r.code = 'secretary' AND p.code IN ('own.view', 'members.view', 'members.prepare', 'governance.view', 'governance.prepare'))
  OR (r.code = 'member' AND p.code IN ('own.view'))
  OR (r.code = 'auditor' AND p.code IN ('members.view', 'governance.view'));
