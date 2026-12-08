USE sim_kwu;

ALTER TABLE honorarium_rates
  ADD COLUMN calculation_basis ENUM('per_jp','per_day','per_activity') NOT NULL DEFAULT 'per_jp' AFTER role_type;

CREATE TABLE IF NOT EXISTS honorarium_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  role_type ENUM('committee','instructor') NOT NULL,
  source_assignment_type ENUM('committee','instructor','manual') NOT NULL DEFAULT 'manual',
  source_assignment_id INT UNSIGNED NULL,
  rate_id INT UNSIGNED NULL,
  days DECIMAL(8,2) NOT NULL DEFAULT 1.00,
  jp DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  quantity DECIMAL(8,2) NOT NULL DEFAULT 1.00,
  unit_rate DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  gross_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  tax_verified_manual TINYINT(1) NOT NULL DEFAULT 0,
  tax_notes VARCHAR(255) NULL,
  net_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  calculation_method ENUM('per_jp','per_day','per_activity','manual') NOT NULL DEFAULT 'per_jp',
  status VARCHAR(30) NOT NULL DEFAULT 'Draft',
  submitted_reference VARCHAR(150) NULL,
  notes TEXT NULL,
  is_archived TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hon_source (source_assignment_type, source_assignment_id),
  INDEX idx_hon_activity (activity_id),
  INDEX idx_hon_person (person_id),
  INDEX idx_hon_role (role_type),
  INDEX idx_hon_status (status),
  INDEX idx_hon_archived (is_archived),
  CONSTRAINT fk_hon_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
  CONSTRAINT fk_hon_person FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE RESTRICT,
  CONSTRAINT fk_hon_rate FOREIGN KEY (rate_id) REFERENCES honorarium_rates(id) ON DELETE SET NULL,
  CONSTRAINT fk_hon_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS honorarium_adjustments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  field_name VARCHAR(50) NOT NULL,
  old_value VARCHAR(255) NULL,
  new_value VARCHAR(255) NULL,
  reason TEXT NOT NULL,
  adjusted_by INT UNSIGNED NULL,
  adjusted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hadj_tx (transaction_id),
  CONSTRAINT fk_hadj_tx FOREIGN KEY (transaction_id) REFERENCES honorarium_transactions(id) ON DELETE CASCADE,
  CONSTRAINT fk_hadj_user FOREIGN KEY (adjusted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS honorarium_status_histories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  reference_no VARCHAR(150) NULL,
  notes TEXT NULL,
  changed_by INT UNSIGNED NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hstat_tx (transaction_id),
  CONSTRAINT fk_hstat_tx FOREIGN KEY (transaction_id) REFERENCES honorarium_transactions(id) ON DELETE CASCADE,
  CONSTRAINT fk_hstat_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO permissions (name, slug) VALUES
  ('Lihat Honorarium', 'honorarium.view'),
  ('Kelola Honorarium', 'honorarium.manage')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'super_admin' AND p.slug IN ('honorarium.view', 'honorarium.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'admin_keuangan' AND p.slug IN ('honorarium.view', 'honorarium.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'viewer' AND p.slug = 'honorarium.view';
