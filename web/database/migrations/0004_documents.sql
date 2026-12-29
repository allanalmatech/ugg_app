CREATE TABLE documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  member_id BIGINT UNSIGNED NULL,
  meeting_id BIGINT UNSIGNED NULL,
  doc_code VARCHAR(20) NOT NULL,
  category ENUM('minutes','receipt','bank_statement','unit_trust_statement','contribution_sheet','membership_decision','expense','constitution','activity_picture','other') NOT NULL,
  title VARCHAR(200) NOT NULL,
  document_date DATE NULL,
  visibility ENUM('officers','finance','member','members') NOT NULL,
  source_quality ENUM('official','member_supplied','reconstructed','unverified') NOT NULL DEFAULT 'unverified',
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  row_version INT UNSIGNED NOT NULL DEFAULT 1,
  CONSTRAINT fk_documents_member_id FOREIGN KEY (member_id) REFERENCES members (id),
  CONSTRAINT fk_documents_meeting_id FOREIGN KEY (meeting_id) REFERENCES meetings (id),
  UNIQUE KEY uq_documents_public (public_id),
  CONSTRAINT fk_documents_created FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_documents_updated FOREIGN KEY (updated_by) REFERENCES users (id),
  UNIQUE KEY uq_documents_code (doc_code),
  KEY ix_documents_category (category, document_date),
  FULLTEXT KEY ft_documents (title, notes),
  CONSTRAINT ck_documents_member CHECK (visibility <> 'member' OR member_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE document_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  uploaded_by BIGINT UNSIGNED NOT NULL,
  version SMALLINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_document_versions_document_id FOREIGN KEY (document_id) REFERENCES documents (id),
  CONSTRAINT fk_document_versions_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES users (id),
  UNIQUE KEY uq_document_version (document_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE document_files (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  version_id BIGINT UNSIGNED NOT NULL,
  page_order SMALLINT UNSIGNED NOT NULL,
  storage_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  original_filename VARCHAR(200) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CONSTRAINT fk_document_files_version_id FOREIGN KEY (version_id) REFERENCES document_versions (id),
  UNIQUE KEY uq_file_order (version_id, page_order),
  UNIQUE KEY uq_file_storage (storage_key),
  KEY ix_file_sha (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE document_links (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_document_links_document_id FOREIGN KEY (document_id) REFERENCES documents (id),
  CONSTRAINT fk_document_links_created_by FOREIGN KEY (created_by) REFERENCES users (id),
  UNIQUE KEY uq_document_link (document_id, entity_type, entity_id),
  KEY ix_link_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE document_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  note_text VARCHAR(1000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_document_notes_document_id FOREIGN KEY (document_id) REFERENCES documents (id),
  CONSTRAINT fk_document_notes_author_id FOREIGN KEY (author_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE ocr_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  version_id BIGINT UNSIGNED NOT NULL,
  state ENUM('queued','processing','needs_review','reviewed','failed') NOT NULL DEFAULT 'queued',
  engine VARCHAR(80) NOT NULL DEFAULT '',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_until DATETIME NULL,
  error_code VARCHAR(60) NOT NULL DEFAULT '',
  finished_at DATETIME NULL,
  CONSTRAINT fk_ocr_jobs_version_id FOREIGN KEY (version_id) REFERENCES document_versions (id),
  UNIQUE KEY uq_ocr_version (version_id),
  KEY ix_ocr_state (state, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE ocr_pages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id BIGINT UNSIGNED NOT NULL,
  page_number SMALLINT UNSIGNED NOT NULL,
  raw_text MEDIUMTEXT NOT NULL,
  confidence DECIMAL(5,2) NULL,
  page_status ENUM('read','unreadable','failed') NOT NULL,
  CONSTRAINT fk_ocr_pages_job_id FOREIGN KEY (job_id) REFERENCES ocr_jobs (id),
  UNIQUE KEY uq_ocr_page (job_id, page_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE transcription_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  version_id BIGINT UNSIGNED NOT NULL,
  editor_id BIGINT UNSIGNED NOT NULL,
  approved_by BIGINT UNSIGNED NULL,
  revision SMALLINT UNSIGNED NOT NULL,
  transcription MEDIUMTEXT NOT NULL,
  state ENUM('draft','approved','superseded') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME NULL,
  CONSTRAINT fk_transcription_versions_document_id FOREIGN KEY (document_id) REFERENCES documents (id),
  CONSTRAINT fk_transcription_versions_version_id FOREIGN KEY (version_id) REFERENCES document_versions (id),
  CONSTRAINT fk_transcription_versions_editor_id FOREIGN KEY (editor_id) REFERENCES users (id),
  CONSTRAINT fk_transcription_versions_approved_by FOREIGN KEY (approved_by) REFERENCES users (id),
  UNIQUE KEY uq_transcription (document_id, revision),
  FULLTEXT KEY ft_transcription (transcription)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO permissions (code, module, description) VALUES
('documents.view', 'Documents', 'See documents shared with officers'),
('documents.upload', 'Documents', 'Upload documents, new versions and notes'),
('documents.review', 'Documents', 'Check and approve text read from documents');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON
     (r.code = 'chairman' AND p.code IN ('documents.view', 'documents.upload'))
  OR (r.code = 'treasurer' AND p.code IN ('documents.view', 'documents.upload'))
  OR (r.code = 'secretary' AND p.code IN ('documents.view', 'documents.upload', 'documents.review'))
  OR (r.code = 'auditor' AND p.code IN ('documents.view'));
