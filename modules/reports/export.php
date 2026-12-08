<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/reports.php';

requirePermission('reports.view');

$pdo = databaseConnection();
$types = reportTypes();
$type = (string) ($_GET['type'] ?? 'activities');
authorizeReportType($type);
if (!array_key_exists($type, $types)) {
    $type = 'activities';
}

$filters = [
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'activity_id' => filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT) ?: null,
    'organization_id' => filter_input(INPUT_GET, 'organization_id', FILTER_VALIDATE_INT) ?: null,
    'status' => trim((string) ($_GET['status'] ?? '')),
];

$result = fetchReportData($pdo, $type, $filters);
$rows = $result['rows'];
$summary = $result['summary'];

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $type . '-report.csv"');
echo "\xEF\xBB\xBF";
$out = fopen('php://output', 'w');

if ($rows) {
    fputcsv($out, array_keys($rows[0]), ',', '"', '\\');
    foreach ($rows as $r) {
        fputcsv($out, array_values($r), ',', '"', '\\');
    }
    if ($type === 'honorarium' && $summary) {
        fputcsv($out, [
            'TOTAL', '', '', '', '',
            number_format((float) $summary['gross'], 2, '.', ''),
            number_format((float) $summary['tax'], 2, '.', ''),
            number_format((float) $summary['net'], 2, '.', ''),
            '', '',
        ], ',', '"', '\\');
    }
} else {
    fputcsv($out, ['Tidak ada data'], ',', '"', '\\');
}
fclose($out);
