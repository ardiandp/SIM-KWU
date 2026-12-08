<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/honorarium.php';
require_once dirname(__DIR__) . '/includes/permissions.php';

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' (expected: ' . var_export($expected, true) . ', actual: ' . var_export($actual, true) . ')');
    }
}

// 1. Unit test rumus hari & pembulatan
assertSameValue(1.0, calculateInclusiveDays('2026-12-10', '2026-12-10'), 'Durasi 1 hari harus bernilai 1.0.');
assertSameValue(2.0, calculateInclusiveDays('2026-12-10', '2026-12-11'), 'Durasi 10-11 Des harus bernilai 2.0.');

// 2. Unit test metode perhitungan bruto & pembulatan
assertSameValue(1200000.0, calculateGrossAmount('per_jp', 8.0, 2.0, 1.0, 150000.0), 'Rumus per_jp gagal.');
assertSameValue(200000.0, calculateGrossAmount('per_day', 8.0, 2.0, 1.0, 100000.0), 'Rumus per_day gagal.');
assertSameValue(300000.0, calculateGrossAmount('per_activity', 8.0, 2.0, 2.0, 150000.0), 'Rumus per_activity gagal.');
assertSameValue(123.46, calculateGrossAmount('per_jp', 1.234, 1.0, 1.0, 100.05), 'Pembulatan 2 desimal gagal.');
assertSameValue(550000.0, calculateGrossAmount('manual', 0.0, 0.0, 1.0, 0.0, 550000.0), 'Rumus manual gagal.');

// 3. Unit test perhitungan net & penolakan net negatif tanpa alasan
assertSameValue(1140000.0, calculateNetAmount(1200000.0, 60000.0), 'Perhitungan net gagal.');

$negativeBlocked = false;
try {
    calculateNetAmount(100000.0, 150000.0, false, '');
} catch (InvalidArgumentException) {
    $negativeBlocked = true;
}
assertSameValue(true, $negativeBlocked, 'Net negatif tanpa persetujuan wajib ditolak.');
assertSameValue(-50000.0, calculateNetAmount(100000.0, 150000.0, true, 'Koreksi lebih bayar sebelumnya'), 'Net negatif dengan alasan harus diizinkan.');

// 4. Functional test DB dalam transaksi yang di-rollback
$pdo = databaseConnection();
$pdo->beginTransaction();

try {
    $activityId = (int) $pdo->query("SELECT id FROM activities WHERE activity_code = 'ACT-DEMO-001'")->fetchColumn();
    if (!$activityId) {
        throw new RuntimeException('Seed kegiatan ACT-DEMO-001 tidak ditemukan.');
    }

    // Bersihkan transaksi existing untuk ACT-DEMO-001 dalam transaksi uji agar hasil deterministik
    $pdo->prepare('DELETE FROM honorarium_transactions WHERE activity_id = ?')->execute([$activityId]);

    $gen1 = generateActivityHonorariums($pdo, $activityId, null);
    if ($gen1['created'] < 2) {
        throw new RuntimeException('Generate harus membuat minimal 2 transaksi (panitia & instruktur).');
    }

    // Generate kedua tidak boleh menduplikasi penugasan yang sama
    $gen2 = generateActivityHonorariums($pdo, $activityId, null);
    assertSameValue(0, $gen2['created'], 'Generate ulang tidak boleh menggandakan transaksi penugasan.');

    $txRows = $pdo->prepare('SELECT * FROM honorarium_transactions WHERE activity_id = ? ORDER BY role_type');
    $txRows->execute([$activityId]);
    $transactions = $txRows->fetchAll();

    $committeeTx = null;
    $instructorTx = null;
    foreach ($transactions as $tx) {
        if ($tx['role_type'] === 'committee') {
            $committeeTx = $tx;
        }
        if ($tx['role_type'] === 'instructor') {
            $instructorTx = $tx;
        }
    }

    if (!$committeeTx || !$instructorTx) {
        throw new RuntimeException('Transaksi panitia dan instruktur wajib terbentuk.');
    }

    assertSameValue('per_day', $committeeTx['calculation_method'], 'Panitia harus memakai basis per_day sesuai seed.');
    assertSameValue('200000.00', $committeeTx['gross_amount'], 'Bruto panitia 2 hari x 100.000 harus 200.000.');
    assertSameValue('per_jp', $instructorTx['calculation_method'], 'Instruktur harus memakai basis per_jp sesuai seed.');
    assertSameValue('1200000.00', $instructorTx['gross_amount'], 'Bruto instruktur 8 JP x 150.000 harus 1.200.000.');

    // Ubah master tarif -> transaksi lama tidak boleh berubah
    if ($instructorTx['rate_id']) {
        $pdo->prepare('UPDATE honorarium_rates SET unit_rate = 999999.00 WHERE id = ?')->execute([$instructorTx['rate_id']]);
    }
    $recheckStmt = $pdo->prepare('SELECT unit_rate, gross_amount FROM honorarium_transactions WHERE id = ?');
    $recheckStmt->execute([$instructorTx['id']]);
    $recheck = $recheckStmt->fetch();
    assertSameValue('150000.00', $recheck['unit_rate'], 'Snapshot tarif transaksi tidak boleh berubah saat master tarif diubah.');
    assertSameValue('1200000.00', $recheck['gross_amount'], 'Bruto transaksi lama tidak boleh berubah saat master tarif diubah.');

    // Penyesuaian tanpa alasan wajib gagal
    $reasonBlocked = false;
    try {
        adjustHonorariumTransaction($pdo, (int) $instructorTx['id'], [
            'calculation_method' => 'per_jp',
            'days' => '2',
            'jp' => '8',
            'quantity' => '1',
            'unit_rate' => '150000',
            'tax_amount' => '30000',
            'reason' => '   ',
        ], null);
    } catch (InvalidArgumentException) {
        $reasonBlocked = true;
    }
    assertSameValue(true, $reasonBlocked, 'Penyesuaian tanpa alasan wajib ditolak.');

    // Penyesuaian valid dengan pajak manual
    adjustHonorariumTransaction($pdo, (int) $instructorTx['id'], [
        'calculation_method' => 'per_jp',
        'days' => '2',
        'jp' => '8',
        'quantity' => '1',
        'unit_rate' => '150000',
        'tax_amount' => '30000',
        'tax_verified_manual' => '1',
        'tax_notes' => 'Verifikasi manual PPh 21 oleh keuangan',
        'notes' => 'Penyesuaian uji',
        'reason' => 'Input PPh 21 terverifikasi manual',
    ], null);

    $afterAdjStmt = $pdo->prepare('SELECT tax_amount, net_amount, tax_verified_manual FROM honorarium_transactions WHERE id = ?');
    $afterAdjStmt->execute([$instructorTx['id']]);
    $afterAdj = $afterAdjStmt->fetch();
    assertSameValue('30000.00', $afterAdj['tax_amount'], 'Tax amount harus tersimpan.');
    assertSameValue('1170000.00', $afterAdj['net_amount'], 'Net amount harus bruto - pajak.');
    assertSameValue(1, (int) $afterAdj['tax_verified_manual'], 'Flag verifikasi manual harus aktif.');

    $adjCountStmt = $pdo->prepare('SELECT COUNT(*) FROM honorarium_adjustments WHERE transaction_id = ?');
    $adjCountStmt->execute([$instructorTx['id']]);
    if ((int) $adjCountStmt->fetchColumn() < 1) {
        throw new RuntimeException('Riwayat penyesuaian wajib tercatat.');
    }

    // Perubahan status & referensi pengajuan
    changeHonorariumStatus($pdo, (int) $instructorTx['id'], 'Sudah Diajukan', 'SIKU-2026-001', 'Diajukan ke keuangan pusat', null);
    $statusStmt = $pdo->prepare('SELECT status, submitted_reference FROM honorarium_transactions WHERE id = ?');
    $statusStmt->execute([$instructorTx['id']]);
    $statusRow = $statusStmt->fetch();
    assertSameValue('Sudah Diajukan', $statusRow['status'], 'Status transaksi harus berubah.');
    assertSameValue('SIKU-2026-001', $statusRow['submitted_reference'], 'Referensi pengajuan harus tersimpan.');

    $histCountStmt = $pdo->prepare('SELECT COUNT(*) FROM honorarium_status_histories WHERE transaction_id = ?');
    $histCountStmt->execute([$instructorTx['id']]);
    if ((int) $histCountStmt->fetchColumn() < 2) {
        throw new RuntimeException('Riwayat status awal + perubahan harus tercatat.');
    }

    // Verifikasi permission viewer vs admin_keuangan
    $viewerRoleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'viewer'")->fetchColumn();
    $viewerPerms = userPermissions($pdo, $viewerRoleId);
    assertSameValue(true, in_array('honorarium.view', $viewerPerms, true), 'Viewer harus memiliki honorarium.view.');
    assertSameValue(false, in_array('honorarium.manage', $viewerPerms, true), 'Viewer tidak boleh memiliki honorarium.manage.');
    assertSameValue(false, in_array('people.sensitive.view', $viewerPerms, true), 'Viewer tidak boleh melihat data sensitif.');

    $financeRoleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'admin_keuangan'")->fetchColumn();
    $financePerms = userPermissions($pdo, $financeRoleId);
    assertSameValue(true, in_array('honorarium.manage', $financePerms, true), 'Admin Keuangan harus memiliki honorarium.manage.');

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

echo "Honorarium unit & functional test lulus: kalkulasi, pembulatan, snapshot tarif, penyesuaian, riwayat status, dan permission valid.\n";
