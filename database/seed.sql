USE sim_kwu;

INSERT INTO roles (name, slug) VALUES
  ('Super Admin', 'super_admin'),
  ('Admin Operasional', 'admin_operasional'),
  ('Admin Keuangan', 'admin_keuangan'),
  ('Viewer/Pimpinan', 'viewer')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO permissions (name, slug) VALUES
  ('Lihat Dashboard', 'dashboard.view'),
  ('Kelola Pengguna', 'users.manage'),
  ('Kelola Master Data', 'master.manage'),
  ('Kelola Program dan Kegiatan', 'program.manage'),
  ('Kelola Peserta dan Voucher', 'participants.manage'),
  ('Kelola Honorarium', 'honorarium.manage'),
  ('Lihat Laporan', 'reports.view')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'super_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('dashboard.view','program.manage','participants.manage','reports.view')
WHERE r.slug = 'admin_operasional';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('dashboard.view','honorarium.manage','reports.view')
WHERE r.slug = 'admin_keuangan';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('dashboard.view','reports.view')
WHERE r.slug = 'viewer';

INSERT INTO permissions (name, slug) VALUES
  ('Kelola Master Utama', 'master.manage'),
  ('Kelola Rekening Person', 'person_accounts.manage'),
  ('Kelola Master Bank', 'banks.manage'),
  ('Kelola Tarif Honorarium', 'rates.manage'),
  ('Lihat Data Identitas Sensitif', 'people.sensitive.view')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('master.manage','person_accounts.manage','people.sensitive.view')
WHERE r.slug = 'admin_operasional';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('banks.manage','rates.manage','people.sensitive.view')
WHERE r.slug = 'admin_keuangan';

INSERT IGNORE INTO users
  (name, username, email, password_hash, role_id, is_active)
VALUES
  (
    'Super Admin Awal',
    'admin',
    'admin@localhost',
    'NOT_CONFIGURED',
    (SELECT id FROM roles WHERE slug = 'super_admin'),
    0
  );

