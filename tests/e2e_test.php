<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/honorarium.php';
require_once dirname(__DIR__) . '/includes/reports.php';
require_once dirname(__DIR__) . '/includes/historical_import.php';
require_once dirname(__DIR__) . '/includes/permissions.php';

function assertE2E(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('E2E gagal: ' . $message);
    }
}

// Simulasikan session Super Admin untuk verifikasi akses penuh laporan
$_SESSION['permissions'] = [
    'dashboard.view', 'programs.manage', 'master.manage', 'activities.manage',
    'participants.manage', 'honorarium.view', 'honorarium.manage',
    'documents.view', 'documents.manage', 'reports.view', 'people.sensitive.view',
];

$pdo = databaseConnection();
$pdo->beginTransaction();

try {
    // 1. Buat Program -> Kegiatan
    $pdo->prepare('INSERT INTO programs (code, name, description, is_active) VALUES (?, ?, ?, 1)')
        ->execute(['KWU-E2E-01', 'Program Uji End-to-End', 'Program sintetis E2E']);
    $programId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO activities (program_id, activity_code, stage, activity_name, jp, mak_code, participant_target, start_date, end_date, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$programId, 'ACT-E2E-001', 'Tahap Uji', 'Kelas E2E Sintetis', 10.00, 'MAK-E2E', 20, '2026-12-20', '2026-12-21', 'Berlangsung']);
    $activityId = (int) $pdo->lastInsertId();

    // 2. Buat Person + Tarif + Assign PIC, Panitia, Instruktur
    $pdo->prepare('INSERT INTO people (full_name, nik, npwp, is_active) VALUES (?, ?, ?, 1)')
        ->execute(['Personel Uji E2E', '0000000000009999', '000000000009999']);
    $personId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO honorarium_rates (role_type, calculation_basis, program_id, unit_rate, effective_from, is_active)
         VALUES (?, ?, ?, ?, ?, 1)'
    )->execute(['instructor', 'per_jp', $programId, 125000.00, '2026-01-01']);

    $pdo->prepare('INSERT INTO activity_pics (activity_id, person_id, assignment_notes) VALUES (?, ?, ?)')
        ->execute([$activityId, $personId, 'PIC E2E']);
    $pdo->prepare('INSERT INTO activity_committees (activity_id, person_id, role_title, jp, quantity) VALUES (?, ?, ?, ?, ?)')
        ->execute([$activityId, $personId, 'Sekretaris', 10.00, 1.00]);
    $pdo->prepare('INSERT INTO activity_instructors (activity_id, person_id, jp, start_date, end_date, quantity) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$activityId, $personId, 10.00, '2026-12-20', '2026-12-21', 1.00]);

    // 3. Input Peserta + Generate Voucher + Hubungkan
    $pdo->prepare('INSERT INTO participants (activity_id, full_name, nik, status) VALUES (?, ?, ?, ?)')
        ->execute([$activityId, 'Peserta Uji E2E', '0000000000008888', 'Terdaftar']);
    $participantId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO vouchers (activity_id, voucher_code, class_code, participant_id, status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$activityId, 'E2E-VCH-0001', 'KLS-E2E', $participantId, 'Terpakai']);

    // 4. Generate Honorarium -> Penyesuaian Manual PPh 21 -> Ubah Status
    $gen = generateActivityHonorariums($pdo, $activityId, null);
    assertE2E($gen['created'] === 2, 'Generate honorarium harus menghasilkan 2 transaksi.');

    $txStmt = $pdo->prepare("SELECT id, gross_amount FROM honorarium_transactions WHERE activity_id = ? AND role_type = 'instructor'");
    $txStmt->execute([$activityId]);
    $insTx = $txStmt->fetch();
    assertE2E($insTx && $insTx['gross_amount'] === '1250000.00', 'Bruto instruktur E2E harus 10 JP x 125.000 = 1.250.000.');

    adjustHonorariumTransaction($pdo, (int) $insTx['id'], [
        'calculation_method' => 'per_jp',
        'days' => '2',
        'jp' => '10',
        'quantity' => '1',
        'unit_rate' => '125000',
        'tax_amount' => '25000',
        'tax_verified_manual' => '1',
        'tax_notes' => 'Verifikasi manual E2E',
        'reason' => 'Verifikasi pajak E2E',
    ], null);
    changeHonorariumStatus($pdo, (int) $insTx['id'], 'Sudah Diajukan', 'SIKU-E2E-001', 'Pengajuan uji E2E', null);

    // 5. Simpan Dokumen & Sertifikat
    $pdo->prepare('INSERT INTO activity_documents (activity_id, document_type, title, url) VALUES (?, ?, ?, ?)')
        ->execute([$activityId, 'report', 'Laporan Kegiatan E2E', 'https://example.test/e2e/laporan']);
    $pdo->prepare('INSERT INTO activity_certificates (activity_id, certificate_url, certificate_date) VALUES (?, ?, ?)')
        ->execute([$activityId, 'https://example.test/e2e/sertifikat', '2026-12-21']);

    // 6. Verifikasi seluruh 7 laporan & konsistensi total dengan sumber
    $filters = ['activity_id' => $activityId];
    foreach (['activities', 'schedule', 'participants', 'vouchers', 'assignments', 'honorarium', 'documents'] as $repType) {
        $rep = fetchReportData($pdo, $repType, $filters);
        assertE2E(count($rep['rows']) >= 1, "Laporan {$repType} harus memiliki baris untuk kegiatan E2E.");
    }

    $honRep = fetchReportData($pdo, 'honorarium', $filters);
    $docRep = fetchReportData($pdo, 'documents', $filters);
    assertE2E((int) $docRep['rows'][0]['document_count'] === 1, 'Jumlah dokumen pada laporan harus 1.');
    assertE2E((int) $docRep['rows'][0]['certificate_count'] === 1, 'Jumlah sertifikat pada laporan harus 1.');

    $srcSumStmt = $pdo->prepare('SELECT COALESCE(SUM(gross_amount),0) AS g, COALESCE(SUM(tax_amount),0) AS t, COALESCE(SUM(net_amount),0) AS n FROM honorarium_transactions WHERE activity_id = ? AND is_archived = 0');
    $srcSumStmt->execute([$activityId]);
    $srcSum = $srcSumStmt->fetch();
    assertE2E((float) $honRep['summary']['gross'] === (float) $srcSum['g'], 'Total bruto laporan harus sama dengan transaksi sumber.');
    assertE2E((float) $honRep['summary']['tax'] === (float) $srcSum['t'], 'Total pajak laporan harus sama dengan transaksi sumber.');
    assertE2E((float) $honRep['summary']['net'] === (float) $srcSum['n'], 'Total net laporan harus sama dengan transaksi sumber.');

    // 7. Uji masking NIK untuk Viewer (tanpa people.sensitive.view)
    $_SESSION['permissions'] = ['reports.view', 'honorarium.view', 'documents.view'];
    $viewerPart = fetchReportData($pdo, 'participants', $filters);
    assertE2E($viewerPart['rows'][0]['nik'] === '***', 'NIK peserta harus dimasking bagi role tanpa people.sensitive.view.');

    // 8. Uji Import Historis: merged-cell kosong + nomor rekening kehilangan leading zero/notasi ilmiah + rekonsiliasi
    $histRows = [
        ['ACT-E2E-001', 'Instruktur Historis Valid', '0000000000007777', '1.23E+15', '8', '2026-12-20', '2026-12-21'],
        ['', 'Baris Merged Kosong', '12345', '00123', '4', '2026-12-20', '2026-12-21'],
    ];
    $batchId = stageHistoricalCsvRows($pdo, 'instruktur_historis.csv', 'Sheet Instruktur', 'instructors', '2 baris workbook', $histRows, null);
    $preview = validateAndPreviewHistoricalBatch($pdo, $batchId, [
        'activity_code' => 0,
        'full_name' => 1,
        'nik' => 2,
        'account_number' => 3,
        'jp' => 4,
        'start_date' => 5,
        'end_date' => 6,
    ], '2 baris workbook', 'Uji rekonsiliasi E2E');

    assertE2E($preview['valid'] === 1 && $preview['error'] === 1, 'Preview historis harus memisahkan 1 baris valid dan 1 baris bermasalah di staging.');
    assertE2E($preview['warnings'] === 2, 'Peringatan format numerik/notasi ilmiah/leading zero harus terdeteksi pada kedua baris.');

    $commit = commitHistoricalBatch($pdo, $batchId, true, null);
    assertE2E($commit['committed'] === 1 && $commit['kept_in_staging'] === 1, 'Commit parsial harus menyimpan 1 baris valid dan menahan 1 baris di staging.');

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

echo "End-to-End & Regression test Fase 1-6 lulus seluruh skenario.\n";
