USE sim_kwu;

CREATE TABLE IF NOT EXISTS activity_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  document_type VARCHAR(50) NOT NULL,
  title VARCHAR(200) NOT NULL,
  url VARCHAR(1000) NOT NULL,
  description TEXT NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_documents_activity (activity_id),
  INDEX idx_activity_documents_type (document_type),
  CONSTRAINT fk_activity_documents_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_documents_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  organization_id INT UNSIGNED NULL,
  certificate_url VARCHAR(1000) NOT NULL,
  certificate_date DATE NULL,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_certificates_activity (activity_id),
  INDEX idx_activity_certificates_org (organization_id),
  CONSTRAINT fk_activity_certificates_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_certificates_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_activity_certificates_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS historical_import_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_filename VARCHAR(255) NOT NULL,
  sheet_name VARCHAR(255) NULL,
  module_type VARCHAR(50) NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Draft',
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
  error_rows INT UNSIGNED NOT NULL DEFAULT 0,
  source_total VARCHAR(255) NULL,
  reconciled_total VARCHAR(255) NULL,
  reconciliation_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  committed_at DATETIME NULL,
  CONSTRAINT fk_historical_batches_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS historical_import_rows (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  `row_number` INT UNSIGNED NOT NULL,
  raw_data_json JSON NOT NULL,
  mapped_data_json JSON NULL,
  validation_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  validation_message VARCHAR(500) NULL,
  warning_message VARCHAR(500) NULL,
  INDEX idx_historical_rows_batch (batch_id, `row_number`),
  CONSTRAINT fk_historical_rows_batch FOREIGN KEY (batch_id) REFERENCES historical_import_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO permissions (name, slug) VALUES
  ('Kelola Dokumen', 'documents.manage'),
  ('Lihat Dokumen', 'documents.view')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='super_admin' AND p.slug IN ('documents.manage','documents.view','reports.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='admin_operasional' AND p.slug IN ('documents.manage','documents.view','reports.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='admin_keuangan' AND p.slug IN ('documents.view','reports.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='viewer' AND p.slug IN ('documents.view','reports.view');
