USE sim_kwu;

INSERT IGNORE INTO activities
  (program_id, activity_code, stage, activity_name, jp, mak_code, organization_id, location_id, participant_target, start_date, end_date, notes, status)
VALUES
  (
    (SELECT id FROM programs WHERE code='KWU-DEMO-01'),
    'ACT-DEMO-001', 'Tahap 1', 'Kelas Wirausaha Contoh',
    8, 'MAK-DEMO-001',
    (SELECT id FROM organizations WHERE name='Organisasi Pelatihan Contoh'),
    (SELECT id FROM locations WHERE name='Ruangan Pelatihan Contoh'),
    30, '2026-12-10', '2026-12-11', 'Data kegiatan dummy sintetis.', 'Terjadwal'
  );

INSERT IGNORE INTO activity_pics (activity_id, person_id, assignment_notes)
SELECT a.id, p.id, 'PIC dummy sintetis.'
FROM activities a JOIN people p
WHERE a.activity_code='ACT-DEMO-001'
  AND p.full_name='Personel Contoh Satu';
