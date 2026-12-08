USE sim_kwu;

CREATE TABLE IF NOT EXISTS participants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  nik VARCHAR(20) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  organization_id INT UNSIGNED NULL,
  organization_name_snapshot VARCHAR(150) NULL,
  address TEXT NULL,
  bank_account_id INT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Terdaftar',
  notes TEXT NULL,
  imported_batch_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_participants_activity_nik (activity_id, nik),
  INDEX idx_participants_activity (activity_id),
  INDEX idx_participants_name (full_name),
  INDEX idx_participants_status (status),
  INDEX idx_participants_org (organization_id),
  CONSTRAINT fk_participants_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_participants_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_participants_bank FOREIGN KEY (bank_account_id) REFERENCES person_bank_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vouchers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  voucher_code VARCHAR(100) NOT NULL,
  class_code VARCHAR(100) NULL,
  participant_id INT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Tersedia',
  imported_batch_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vouchers_code (voucher_code),
  INDEX idx_vouchers_activity (activity_id),
  INDEX idx_vouchers_status (status),
  INDEX idx_vouchers_participant (participant_id),
  CONSTRAINT fk_vouchers_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_vouchers_participant FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS import_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_filename VARCHAR(255) NOT NULL,
  module_type VARCHAR(50) NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Draft',
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
  error_rows INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  committed_at DATETIME NULL,
  CONSTRAINT fk_import_batches_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS import_row_errors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  `row_number` INT UNSIGNED NOT NULL,
  field_name VARCHAR(100) NULL,
  error_message VARCHAR(500) NOT NULL,
  raw_data_json JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_import_errors_batch (batch_id, `row_number`),
  CONSTRAINT fk_import_errors_batch FOREIGN KEY (batch_id) REFERENCES import_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS import_mapping_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  module_type VARCHAR(50) NOT NULL,
  mapping_json JSON NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_import_mapping_name (name, module_type),
  CONSTRAINT fk_import_mapping_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS import_staging_rows (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  `row_number` INT UNSIGNED NOT NULL,
  raw_data_json JSON NOT NULL,
  mapped_data_json JSON NULL,
  validation_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  validation_message VARCHAR(500) NULL,
  INDEX idx_staging_batch (batch_id, `row_number`),
  CONSTRAINT fk_staging_batch FOREIGN KEY (batch_id) REFERENCES import_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO permissions (name, slug) VALUES
  ('Kelola Peserta dan Voucher', 'participants.manage')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='super_admin' AND p.slug='participants.manage';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.slug='admin_operasional' AND p.slug='participants.manage';

ALTER TABLE participants
  ADD CONSTRAINT fk_participants_import_batch
  FOREIGN KEY (imported_batch_id) REFERENCES import_batches(id) ON DELETE SET NULL;

ALTER TABLE vouchers
  ADD CONSTRAINT fk_vouchers_import_batch
  FOREIGN KEY (imported_batch_id) REFERENCES import_batches(id) ON DELETE SET NULL;
