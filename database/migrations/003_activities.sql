USE sim_kwu;

CREATE TABLE IF NOT EXISTS activities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  program_id INT UNSIGNED NOT NULL,
  activity_code VARCHAR(50) NOT NULL,
  stage VARCHAR(100) NULL,
  activity_name VARCHAR(200) NOT NULL,
  jp DECIMAL(8,2) NULL,
  mak_code VARCHAR(100) NULL,
  organization_id INT UNSIGNED NULL,
  location_id INT UNSIGNED NULL,
  participant_target INT UNSIGNED NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  notes TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Draft',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_activities_code (activity_code),
  INDEX idx_activities_program (program_id),
  INDEX idx_activities_org (organization_id),
  INDEX idx_activities_location (location_id),
  INDEX idx_activities_dates (start_date, end_date),
  INDEX idx_activities_status (status),
  CONSTRAINT fk_activities_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE RESTRICT,
  CONSTRAINT fk_activities_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_activities_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_activities_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_pics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  assignment_notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_activity_pic (activity_id, person_id),
  INDEX idx_activity_pics_person (person_id),
  CONSTRAINT fk_activity_pics_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_pics_person FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_committees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  role_title VARCHAR(150) NULL,
  jp DECIMAL(8,2) NULL,
  quantity DECIMAL(8,2) NULL,
  rate_snapshot DECIMAL(15,2) NULL,
  gross_amount DECIMAL(15,2) NULL,
  tax_amount DECIMAL(15,2) NULL,
  net_amount DECIMAL(15,2) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_activity_committee (activity_id, person_id, role_title),
  INDEX idx_activity_committees_person (person_id),
  CONSTRAINT fk_activity_committees_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_committees_person FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_instructors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  jp DECIMAL(8,2) NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  organization_id INT UNSIGNED NULL,
  quantity DECIMAL(8,2) NULL,
  rate_snapshot DECIMAL(15,2) NULL,
  gross_amount DECIMAL(15,2) NULL,
  tax_amount DECIMAL(15,2) NULL,
  net_amount DECIMAL(15,2) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_instructors_person (person_id),
  INDEX idx_activity_instructors_dates (start_date, end_date),
  CONSTRAINT fk_activity_instructors_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_instructors_person FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE RESTRICT,
  CONSTRAINT fk_activity_instructors_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO permissions (name, slug) VALUES
  ('Kelola Kegiatan', 'activities.manage')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'admin_operasional' AND p.slug = 'activities.manage';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug = 'super_admin' AND p.slug = 'activities.manage';
