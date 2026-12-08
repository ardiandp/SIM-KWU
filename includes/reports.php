<?php

declare(strict_types=1);

function reportTypes(): array
{
    $types = [
        'activities' => 'Program dan Kegiatan',
        'schedule' => 'Jadwal dan Lokasi',
        'participants' => 'Peserta',
        'vouchers' => 'Voucher',
        'assignments' => 'PIC, Panitia, Instruktur',
        'documents' => 'Kelengkapan Dokumen',
    ];
    if (hasPermission('honorarium.view') || hasPermission('honorarium.manage')) {
        $types['honorarium'] = 'Honorarium';
    }
    return $types;
}

function authorizeReportType(string $type): void
{
    if ($type === 'honorarium' && !hasPermission('honorarium.view') && !hasPermission('honorarium.manage')) {
        http_response_code(403);
        require __DIR__ . '/../modules/errors/403.php';
        exit;
    }
}

function fetchReportData(PDO $pdo, string $type, array $filters): array
{
    $from = trim((string) ($filters['from'] ?? ''));
    $to = trim((string) ($filters['to'] ?? ''));
    $activityId = !empty($filters['activity_id']) ? (int) $filters['activity_id'] : null;
    $organizationId = !empty($filters['organization_id']) ? (int) $filters['organization_id'] : null;
    $status = trim((string) ($filters['status'] ?? ''));
    $canViewSensitive = hasPermission('people.sensitive.view');

    $actWhere = [];
    $actParams = [];
    if ($from !== '') {
        $actWhere[] = 'a.end_date >= ?';
        $actParams[] = $from;
    }
    if ($to !== '') {
        $actWhere[] = 'a.start_date <= ?';
        $actParams[] = $to;
    }
    if ($activityId) {
        $actWhere[] = 'a.id = ?';
        $actParams[] = $activityId;
    }
    if ($organizationId) {
        $actWhere[] = '(a.organization_id = ? OR EXISTS(SELECT 1 FROM participants p WHERE p.activity_id = a.id AND p.organization_id = ?))';
        $actParams[] = $organizationId;
        $actParams[] = $organizationId;
    }
    if ($status !== '') {
        $actWhere[] = 'a.status = ?';
        $actParams[] = $status;
    }
    $actWhereSql = $actWhere ? ' WHERE ' . implode(' AND ', $actWhere) : '';

    $summary = [];
    $rows = [];

    switch ($type) {
        case 'schedule':
            $stmt = $pdo->prepare(
                'SELECT a.activity_code, a.activity_name, a.start_date, a.end_date, a.status,
                        l.name AS location_name, l.city, l.province, o.name AS organization_name
                 FROM activities a
                 LEFT JOIN locations l ON l.id = a.location_id
                 LEFT JOIN organizations o ON o.id = a.organization_id'
                . $actWhereSql .
                ' ORDER BY a.start_date ASC, a.activity_code ASC'
            );
            $stmt->execute($actParams);
            $rows = $stmt->fetchAll();
            break;

        case 'participants':
            $w = [];
            $p = [];
            if ($activityId) {
                $w[] = 'a.id = ?';
                $p[] = $activityId;
            }
            if ($organizationId) {
                $w[] = 'p.organization_id = ?';
                $p[] = $organizationId;
            }
            if ($from !== '') {
                $w[] = 'a.end_date >= ?';
                $p[] = $from;
            }
            if ($to !== '') {
                $w[] = 'a.start_date <= ?';
                $p[] = $to;
            }
            if ($status !== '') {
                $w[] = 'p.status = ?';
                $p[] = $status;
            }
            $sql = 'SELECT a.activity_code, a.activity_name, p.full_name, p.nik, p.status,
                           COALESCE(o.name, p.organization_name_snapshot) AS organization_name,
                           (SELECT v.voucher_code FROM vouchers v WHERE v.participant_id = p.id ORDER BY v.id LIMIT 1) AS voucher_code
                    FROM participants p
                    JOIN activities a ON a.id = p.activity_id
                    LEFT JOIN organizations o ON o.id = p.organization_id'
                . ($w ? ' WHERE ' . implode(' AND ', $w) : '') .
                ' ORDER BY a.activity_code ASC, p.full_name ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($p);
            $rows = $stmt->fetchAll();
            if (!$canViewSensitive) {
                foreach ($rows as &$r) {
                    if ($r['nik'] !== null && $r['nik'] !== '') {
                        $r['nik'] = '***';
                    }
                }
                unset($r);
            }
            break;

        case 'vouchers':
            $w = [];
            $p = [];
            if ($activityId) {
                $w[] = 'a.id = ?';
                $p[] = $activityId;
            }
            if ($from !== '') {
                $w[] = 'a.end_date >= ?';
                $p[] = $from;
            }
            if ($to !== '') {
                $w[] = 'a.start_date <= ?';
                $p[] = $to;
            }
            if ($status !== '') {
                $w[] = 'v.status = ?';
                $p[] = $status;
            }
            $whereSql = $w ? ' WHERE ' . implode(' AND ', $w) : '';
            $stmt = $pdo->prepare(
                'SELECT a.activity_code, a.activity_name, v.voucher_code, v.class_code, v.status,
                        p.full_name AS participant_name
                 FROM vouchers v
                 JOIN activities a ON a.id = v.activity_id
                 LEFT JOIN participants p ON p.id = v.participant_id'
                . $whereSql .
                ' ORDER BY a.activity_code ASC, v.voucher_code ASC'
            );
            $stmt->execute($p);
            $rows = $stmt->fetchAll();

            $sumStmt = $pdo->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN v.status = 'Tersedia' THEN 1 ELSE 0 END) AS tersedia,
                        SUM(CASE WHEN v.status = 'Terpakai' THEN 1 ELSE 0 END) AS terpakai,
                        SUM(CASE WHEN v.status = 'Dibatalkan' THEN 1 ELSE 0 END) AS dibatalkan
                 FROM vouchers v
                 JOIN activities a ON a.id = v.activity_id" . $whereSql
            );
            $sumStmt->execute($p);
            $summary = $sumStmt->fetch() ?: [];
            break;

        case 'assignments':
            $w = [];
            $p = [];
            if ($activityId) {
                $w[] = 'a.id = ?';
                $p[] = $activityId;
            }
            if ($from !== '') {
                $w[] = 'a.end_date >= ?';
                $p[] = $from;
            }
            if ($to !== '') {
                $w[] = 'a.start_date <= ?';
                $p[] = $to;
            }
            $wSql = $w ? ' WHERE ' . implode(' AND ', $w) : '';
            $allParams = array_merge($p, $p, $p);
            $sql = "SELECT a.activity_code, a.activity_name, p.full_name, 'PIC' AS role_name, ap.assignment_notes AS notes
                    FROM activity_pics ap JOIN activities a ON a.id = ap.activity_id JOIN people p ON p.id = ap.person_id{$wSql}
                    UNION ALL
                    SELECT a.activity_code, a.activity_name, p.full_name, 'Panitia' AS role_name, c.role_title AS notes
                    FROM activity_committees c JOIN activities a ON a.id = c.activity_id JOIN people p ON p.id = c.person_id{$wSql}
                    UNION ALL
                    SELECT a.activity_code, a.activity_name, p.full_name, 'Instruktur' AS role_name, i.notes AS notes
                    FROM activity_instructors i JOIN activities a ON a.id = i.activity_id JOIN people p ON p.id = i.person_id{$wSql}
                    ORDER BY activity_code ASC, role_name ASC, full_name ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($allParams);
            $rows = $stmt->fetchAll();
            break;

        case 'honorarium':
            $hw = ['t.is_archived = 0'];
            $hp = [];
            if ($from !== '') {
                $hw[] = 'a.end_date >= ?';
                $hp[] = $from;
            }
            if ($to !== '') {
                $hw[] = 'a.start_date <= ?';
                $hp[] = $to;
            }
            if ($activityId) {
                $hw[] = 't.activity_id = ?';
                $hp[] = $activityId;
            }
            if ($status !== '') {
                $hw[] = 't.status = ?';
                $hp[] = $status;
            }
            $hWhereSql = ' WHERE ' . implode(' AND ', $hw);
            $stmt = $pdo->prepare(
                'SELECT a.activity_code, a.activity_name, p.full_name, t.role_type,
                        t.calculation_method, t.gross_amount, t.tax_amount, t.net_amount,
                        t.status, t.submitted_reference
                 FROM honorarium_transactions t
                 JOIN activities a ON a.id = t.activity_id
                 JOIN people p ON p.id = t.person_id'
                . $hWhereSql .
                ' ORDER BY a.activity_code ASC, p.full_name ASC'
            );
            $stmt->execute($hp);
            $rows = $stmt->fetchAll();

            $sumStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(t.gross_amount), 0) AS gross,
                        COALESCE(SUM(t.tax_amount), 0) AS tax,
                        COALESCE(SUM(t.net_amount), 0) AS net
                 FROM honorarium_transactions t
                 JOIN activities a ON a.id = t.activity_id' . $hWhereSql
            );
            $sumStmt->execute($hp);
            $tot = $sumStmt->fetch();
            $summary = [
                'gross' => (float) ($tot['gross'] ?? 0),
                'tax' => (float) ($tot['tax'] ?? 0),
                'net' => (float) ($tot['net'] ?? 0),
            ];
            break;

        case 'documents':
            $stmt = $pdo->prepare(
                'SELECT a.activity_code, a.activity_name, a.status,
                        (SELECT COUNT(*) FROM activity_documents d WHERE d.activity_id = a.id) AS document_count,
                        (SELECT COUNT(*) FROM activity_certificates c WHERE c.activity_id = a.id) AS certificate_count
                 FROM activities a' . $actWhereSql . ' ORDER BY a.activity_code ASC'
            );
            $stmt->execute($actParams);
            $rows = $stmt->fetchAll();
            break;

        default:
            $stmt = $pdo->prepare(
                'SELECT pr.name AS program_name, a.activity_code, a.activity_name, a.stage,
                        a.start_date, a.end_date, a.status,
                        o.name AS organization_name, l.name AS location_name, a.participant_target
                 FROM activities a
                 JOIN programs pr ON pr.id = a.program_id
                 LEFT JOIN organizations o ON o.id = a.organization_id
                 LEFT JOIN locations l ON l.id = a.location_id'
                . $actWhereSql .
                ' ORDER BY a.start_date DESC, a.activity_code ASC'
            );
            $stmt->execute($actParams);
            $rows = $stmt->fetchAll();
            break;
    }

    return ['rows' => $rows, 'summary' => $summary];
}
