USE sim_kwu;

CREATE TABLE IF NOT EXISTS programs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_programs_name (name),
  INDEX idx_programs_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS organizations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  organization_type VARCHAR(100) NULL,
  address TEXT NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_organizations_name (name),
  INDEX idx_organizations_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  address TEXT NULL,
  city VARCHAR(100) NULL,
  province VARCHAR(100) NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_locations_name (name),
  INDEX idx_locations_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS people (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  nik VARCHAR(20) NULL,
  npwp VARCHAR(25) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  address TEXT NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_people_nik (nik),
  INDEX idx_people_name (full_name),
  INDEX idx_people_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS banks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  code VARCHAR(20) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_banks_code (code),
  INDEX idx_banks_name (name),
  INDEX idx_banks_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS person_bank_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  person_id INT UNSIGNED NOT NULL,
  bank_id INT UNSIGNED NOT NULL,
  account_number VARCHAR(100) NOT NULL,
  account_name VARCHAR(150) NOT NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pba_person (person_id),
  INDEX idx_pba_bank (bank_id),
  INDEX idx_pba_primary (is_primary),
  CONSTRAINT fk_pba_person FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pba_bank FOREIGN KEY (bank_id) REFERENCES banks(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS honorarium_rates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_type ENUM('committee','instructor') NOT NULL,
  program_id INT UNSIGNED NULL,
  jp_min DECIMAL(8,2) NULL,
  jp_max DECIMAL(8,2) NULL,
  unit_rate DECIMAL(15,2) NOT NULL,
  effective_from DATE NOT NULL,
  effective_to DATE NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_rates_role (role_type),
  INDEX idx_rates_program (program_id),
  INDEX idx_rates_effective (effective_from, effective_to),
  INDEX idx_rates_active (is_active),
  CONSTRAINT fk_rates_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO permissions (name, slug) VALUES
  ('Kelola Master Utama', 'master.manage'),
  ('Kelola Rekening Person', 'person_accounts.manage'),
  ('Kelola Master Bank', 'banks.manage'),
  ('Kelola Tarif Honorarium', 'rates.manage'),
  ('Lihat Data Identitas Sensitif', 'people.sensitive.view')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'admin_operasional'
  AND p.slug IN ('master.manage','person_accounts.manage','people.sensitive.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'admin_keuangan'
  AND p.slug IN ('dashboard.view','reports.view','banks.manage','rates.manage','people.sensitive.view');
