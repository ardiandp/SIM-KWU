USE sim_kwu;

INSERT IGNORE INTO honorarium_rates
  (role_type, calculation_basis, program_id, jp_min, jp_max, unit_rate, effective_from, effective_to, notes, is_active)
SELECT
  'instructor', 'per_jp', p.id, 1.00, 100.00, 150000.00, '2026-01-01', NULL, 'Tarif sintetis instruktur per JP.', 1
FROM programs p
WHERE p.code = 'KWU-DEMO-01'
  AND NOT EXISTS (
    SELECT 1 FROM honorarium_rates r
    WHERE r.role_type = 'instructor' AND r.program_id = p.id AND r.effective_from = '2026-01-01'
  );

INSERT IGNORE INTO honorarium_rates
  (role_type, calculation_basis, program_id, jp_min, jp_max, unit_rate, effective_from, effective_to, notes, is_active)
SELECT
  'committee', 'per_day', NULL, NULL, NULL, 100000.00, '2026-01-01', NULL, 'Tarif sintetis panitia per hari.', 1
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM honorarium_rates r
  WHERE r.role_type = 'committee' AND r.program_id IS NULL AND r.effective_from = '2026-01-01'
);

INSERT IGNORE INTO activity_committees
  (activity_id, person_id, role_title, jp, quantity, notes)
SELECT a.id, p.id, 'Koordinator Kelas', 8.00, 1.00, 'Penugasan panitia sintetis.'
FROM activities a JOIN people p
WHERE a.activity_code = 'ACT-DEMO-001'
  AND p.full_name = 'Personel Contoh Satu';

INSERT IGNORE INTO activity_instructors
  (activity_id, person_id, jp, start_date, end_date, organization_id, quantity, notes)
SELECT a.id, p.id, 8.00, a.start_date, a.end_date, a.organization_id, 1.00, 'Penugasan instruktur sintetis.'
FROM activities a JOIN people p
WHERE a.activity_code = 'ACT-DEMO-001'
  AND p.full_name = 'Personel Contoh Dua'
  AND NOT EXISTS (
    SELECT 1 FROM activity_instructors ai
    WHERE ai.activity_id = a.id AND ai.person_id = p.id
  );
