CREATE TABLE import_batches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  source_document_id BIGINT UNSIGNED NOT NULL,
  import_type ENUM('members','meetings','receipts','expenses') NOT NULL,
  title VARCHAR(200) NOT NULL,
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
  CONSTRAINT fk_import_batches_source_document_id FOREIGN KEY (source_document_id) REFERENCES documents (id),
  UNIQUE KEY uq_import_batches_public (public_id),
  CONSTRAINT fk_import_batches_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_import_batches_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  KEY ix_import_batches_status (status),
  CONSTRAINT fk_import_batches_submitted FOREIGN KEY (submitted_by) REFERENCES users (id),
  CONSTRAINT fk_import_batches_approved FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT ck_import_batches_approver CHECK (approved_by IS NULL OR (approved_by <> submitted_by AND approved_by <> created_by))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE import_rows (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  source_row INT UNSIGNED NOT NULL,
  source_page VARCHAR(40) NOT NULL DEFAULT '',
  raw_data TEXT NOT NULL,
  reviewed_data TEXT NOT NULL,
  row_state ENUM('needs_review','verified','excluded') NOT NULL DEFAULT 'needs_review',
  problems TEXT NOT NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  result_public_id CHAR(36) NULL,
  CONSTRAINT fk_import_rows_batch_id FOREIGN KEY (batch_id) REFERENCES import_batches (id),
  UNIQUE KEY uq_import_row (batch_id, source_row),
  CONSTRAINT fk_import_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE backup_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('backup','restore_test') NOT NULL,
  file_name VARCHAR(120) NOT NULL,
  checksum CHAR(64) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  outcome ENUM('ok','failed') NOT NULL,
  details VARCHAR(500) NOT NULL DEFAULT '',
  finished_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_backup_time (kind, finished_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO permissions (code, module, description) VALUES
('imports.view', 'Imports', 'See staged imports'),
('imports.prepare', 'Imports', 'Stage historical spreadsheets and check each row'),
('imports.approve', 'Imports', 'Approve a checked import prepared by someone else');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON
     (r.code = 'chairman' AND p.code IN ('imports.view', 'imports.approve'))
  OR (r.code = 'treasurer' AND p.code IN ('imports.view', 'imports.prepare'))
  OR (r.code = 'secretary' AND p.code IN ('imports.view', 'imports.prepare'))
  OR (r.code = 'auditor' AND p.code IN ('imports.view'));
