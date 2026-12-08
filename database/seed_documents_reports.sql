USE sim_kwu;

INSERT IGNORE INTO activity_documents
  (activity_id, document_type, title, url, description)
SELECT id, 'certificate', 'Sertifikat Contoh',
       'https://example.test/sertifikat/contoh',
       'Tautan sintetis untuk pengujian Fase 6.'
FROM activities
WHERE activity_code='ACT-DEMO-001';

INSERT IGNORE INTO activity_certificates
  (activity_id, organization_id, certificate_url, certificate_date, notes)
SELECT a.id, a.organization_id,
       'https://example.test/sertifikat/kegiatan-contoh',
       '2026-12-11',
       'Data sertifikat dummy sintetis.'
FROM activities a
WHERE a.activity_code='ACT-DEMO-001';
