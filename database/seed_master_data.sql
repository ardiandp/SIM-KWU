USE sim_kwu;

INSERT IGNORE INTO programs (code, name, description, is_active) VALUES
  ('KWU-DEMO-01', 'Pelatihan Kewirausahaan Dasar', 'Program sintetis untuk pengujian fondasi data.', 1),
  ('KWU-DEMO-02', 'Pelatihan Pemasaran Digital', 'Program sintetis untuk simulasi master data.', 1);

INSERT IGNORE INTO organizations (name, organization_type, address, phone, email, notes, is_active) VALUES
  ('Organisasi Pelatihan Contoh', 'Instansi Mitra', 'Alamat sintetis 1', '02100000001', 'mitra@example.test', 'Data dummy sintetis.', 1),
  ('Komunitas Contoh', 'Komunitas', 'Alamat sintetis 2', '02100000002', 'komunitas@example.test', 'Data dummy sintetis.', 1);

INSERT IGNORE INTO locations (name, address, city, province, notes, is_active) VALUES
  ('Ruangan Pelatihan Contoh', 'Gedung Simulasi lantai 1', 'Bekasi', 'Jawa Barat', 'Lokasi dummy sintetis.', 1),
  ('Aula Contoh', 'Kompleks Pelatihan Simulasi', 'Bekasi', 'Jawa Barat', 'Lokasi dummy sintetis.', 1);

INSERT IGNORE INTO people (full_name, nik, npwp, phone, email, address, notes, is_active) VALUES
  ('Personel Contoh Satu', '0000000000000001', '000000000000001', '080000000001', 'person1@example.test', 'Alamat sintetis satu', 'Identitas dummy.', 1),
  ('Personel Contoh Dua', '0000000000000002', '000000000000002', '080000000002', 'person2@example.test', 'Alamat sintetis dua', 'Identitas dummy.', 1);

INSERT IGNORE INTO banks (name, code, is_active) VALUES
  ('Bank Contoh', 'BCA', 1),
  ('Bank Simulasi', 'SIM', 1);
