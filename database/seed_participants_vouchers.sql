USE sim_kwu;

INSERT IGNORE INTO participants
  (activity_id, full_name, nik, phone, email, organization_name_snapshot, address, status)
SELECT
  a.id,
  'Peserta Contoh Satu',
  '0000000000001001',
  '081000001001',
  'peserta1@example.test',
  'Organisasi Pelatihan Contoh',
  'Alamat peserta sintetis satu',
  'Terdaftar'
FROM activities a
WHERE a.activity_code='ACT-DEMO-001';

INSERT IGNORE INTO vouchers
  (activity_id, voucher_code, class_code, participant_id, status)
SELECT
  a.id,
  'VOUCHER-DEMO-001',
  'KLS-DEMO-001',
  p.id,
  'Terpakai'
FROM activities a
JOIN participants p ON p.activity_id=a.id
WHERE a.activity_code='ACT-DEMO-001'
  AND p.full_name='Peserta Contoh Satu';
