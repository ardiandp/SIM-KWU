<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/honorarium.php';

requireHonorariumViewPermission();

$pdo = databaseConnection();
$canViewSensitive = hasPermission('people.sensitive.view');
$roleTypes = honorariumRoleTypes();

$filters = [
    'activity_id' => filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT) ?: null,
    'person_id' => filter_input(INPUT_GET, 'person_id', FILTER_VALIDATE_INT) ?: null,
    'role_type' => trim((string) ($_GET['role_type'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'q' => trim((string) ($_GET['q'] ?? '')),
    'show_archived' => !empty($_GET['show_archived']) ? 1 : 0,
];

$filterParts = buildHonorariumFilterParts($filters);

$stmt = $pdo->prepare(
    'SELECT t.*, a.activity_code, a.activity_name, a.start_date, a.end_date, a.mak_code,
            p.full_name, p.nik, p.npwp,
            (SELECT b.name FROM person_bank_accounts pba JOIN banks b ON b.id = pba.bank_id
             WHERE pba.person_id = p.id AND pba.is_active = 1
             ORDER BY pba.is_primary DESC, pba.id ASC LIMIT 1) AS bank_name,
            (SELECT pba.account_number FROM person_bank_accounts pba
             WHERE pba.person_id = p.id AND pba.is_active = 1
             ORDER BY pba.is_primary DESC, pba.id ASC LIMIT 1) AS account_number,
            (SELECT pba.account_name FROM person_bank_accounts pba
             WHERE pba.person_id = p.id AND pba.is_active = 1
             ORDER BY pba.is_primary DESC, pba.id ASC LIMIT 1) AS account_name
     FROM honorarium_transactions t
     JOIN activities a ON a.id = t.activity_id
     JOIN people p ON p.id = t.person_id'
    . $filterParts['where_sql'] .
    ' ORDER BY a.start_date DESC, a.activity_code ASC, p.full_name ASC'
);
$stmt->execute($filterParts['params']);
$rows = $stmt->fetchAll();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="honorarium_rekap.csv"');
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, [
    'ID', 'Kode Kegiatan', 'Nama Kegiatan', 'Tanggal Mulai', 'Tanggal Selesai', 'MAK',
    'Nama Person', 'NIK', 'NPWP', 'Bank', 'No Rekening', 'Nama Rekening',
    'Peran', 'Metode', 'Hari', 'JP', 'Kuantitas', 'Tarif Satuan',
    'Bruto', 'PPh 21 (Manual)', 'Verifikasi Pajak', 'Net Diterima',
    'Status', 'No Referensi', 'Catatan'
], ',', '"', '\\');

$totalGross = 0.0;
$totalTax = 0.0;
$totalNet = 0.0;

foreach ($rows as $r) {
    $gross = (float) $r['gross_amount'];
    $tax = (float) $r['tax_amount'];
    $net = (float) $r['net_amount'];
    $totalGross += $gross;
    $totalTax += $tax;
    $totalNet += $net;

    fputcsv($out, [
        $r['id'],
        $r['activity_code'],
        $r['activity_name'],
        $r['start_date'],
        $r['end_date'],
        $r['mak_code'] ?? '',
        $r['full_name'],
        $canViewSensitive ? ($r['nik'] ?? '') : '***',
        $canViewSensitive ? ($r['npwp'] ?? '') : '***',
        $r['bank_name'] ?? '',
        $canViewSensitive ? ($r['account_number'] ?? '') : '***',
        $r['account_name'] ?? '',
        $roleTypes[$r['role_type']] ?? $r['role_type'],
        $r['calculation_method'],
        $r['days'],
        $r['jp'],
        $r['quantity'],
        $r['unit_rate'],
        number_format($gross, 2, '.', ''),
        number_format($tax, 2, '.', ''),
        $r['tax_verified_manual'] ? 'Verifikasi Manual' : 'Belum Verifikasi',
        number_format($net, 2, '.', ''),
        $r['status'],
        $r['submitted_reference'] ?? '',
        $r['notes'] ?? '',
    ], ',', '"', '\\');
}

fputcsv($out, [
    '', '', '', '', '', '',
    'TOTAL', '', '', '', '', '',
    '', '', '', '', '', '',
    number_format($totalGross, 2, '.', ''),
    number_format($totalTax, 2, '.', ''),
    '',
    number_format($totalNet, 2, '.', ''),
    '', '', ''
], ',', '"', '\\');

fclose($out);
