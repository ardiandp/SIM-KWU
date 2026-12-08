<?php

declare(strict_types=1);

function honorariumStatuses(): array
{
    return [
        'Draft',
        'Diperiksa',
        'Proses Pengajuan',
        'Sudah Diajukan',
        'Selesai',
        'Ditolak/Dikembalikan',
    ];
}

function honorariumCalculationMethods(): array
{
    return [
        'per_jp' => 'Per JP (JP × Tarif × Kuantitas)',
        'per_day' => 'Per Hari (Hari × Tarif × Kuantitas)',
        'per_activity' => 'Per Kegiatan (Tarif × Kuantitas)',
        'manual' => 'Manual (Input Langsung)',
    ];
}

function honorariumRoleTypes(): array
{
    return [
        'committee' => 'Panitia',
        'instructor' => 'Instruktur',
    ];
}

function formatRupiah(float|string|null $amount): string
{
    return 'Rp ' . number_format((float) ($amount ?? 0), 2, ',', '.');
}

function calculateInclusiveDays(?string $startDate, ?string $endDate): float
{
    if (!$startDate || !$endDate) {
        return 1.0;
    }
    $start = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
    $end = DateTimeImmutable::createFromFormat('Y-m-d', $endDate);
    if (!$start || !$end || $start->format('Y-m-d') !== $startDate || $end->format('Y-m-d') !== $endDate) {
        throw new InvalidArgumentException('Format tanggal perhitungan hari tidak valid.');
    }
    if ($end < $start) {
        throw new InvalidArgumentException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
    }
    return (float) ($start->diff($end)->days + 1);
}

function calculateGrossAmount(
    string $method,
    float $jp,
    float $days,
    float $quantity,
    float $unitRate,
    ?float $manualGross = null
): float {
    if ($jp < 0 || $days < 0 || $quantity < 0 || $unitRate < 0) {
        throw new InvalidArgumentException('JP, hari, kuantitas, dan tarif satuan tidak boleh negatif.');
    }
    return match ($method) {
        'per_jp' => round($jp * $unitRate * $quantity, 2),
        'per_day' => round($days * $unitRate * $quantity, 2),
        'per_activity' => round($unitRate * $quantity, 2),
        'manual' => round(max(0.0, (float) ($manualGross ?? 0.0)), 2),
        default => throw new InvalidArgumentException('Metode perhitungan honorarium tidak valid.'),
    };
}

function calculateNetAmount(
    float $grossAmount,
    float $taxAmount,
    bool $allowNegativeNet = false,
    string $reason = ''
): float {
    if ($grossAmount < 0 || $taxAmount < 0) {
        throw new InvalidArgumentException('Nilai bruto dan potongan pajak tidak boleh negatif.');
    }
    $net = round($grossAmount - $taxAmount, 2);
    if ($net < 0 && (!$allowNegativeNet || trim($reason) === '')) {
        throw new InvalidArgumentException('Nilai net tidak boleh negatif tanpa persetujuan dan alasan khusus.');
    }
    return $net;
}

function findApplicableHonorariumRate(
    PDO $pdo,
    string $roleType,
    ?int $programId,
    float $jp,
    string $referenceDate
): ?array {
    $stmt = $pdo->prepare(
        'SELECT *
         FROM honorarium_rates
         WHERE is_active = 1
           AND role_type = ?
           AND effective_from <= ?
           AND (effective_to IS NULL OR effective_to >= ?)
           AND (program_id = ? OR program_id IS NULL)
           AND (jp_min IS NULL OR jp_min <= ?)
           AND (jp_max IS NULL OR jp_max >= ?)
         ORDER BY (program_id IS NOT NULL) DESC, effective_from DESC, id DESC
         LIMIT 1'
    );
    $stmt->execute([$roleType, $referenceDate, $referenceDate, $programId, $jp, $jp]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function createHonorariumTransaction(PDO $pdo, array $data, ?int $userId, string $historyNote = 'Transaksi dibuat.'): int
{
    $columns = array_keys($data);
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $stmt = $pdo->prepare(
        'INSERT INTO honorarium_transactions (' . implode(',', $columns) . ', created_by)
         VALUES (' . $placeholders . ', ?)'
    );
    $stmt->execute([...array_values($data), $userId]);
    $txId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO honorarium_status_histories
         (transaction_id, old_status, new_status, reference_no, notes, changed_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $txId,
        null,
        $data['status'] ?? 'Draft',
        $data['submitted_reference'] ?? null,
        $historyNote,
        $userId,
    ]);

    auditLog($pdo, $userId, 'create', 'honorarium_transaction', (string) $txId, [], $data);
    return $txId;
}

function generateActivityHonorariums(PDO $pdo, int $activityId, ?int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM activities WHERE id = ?');
    $stmt->execute([$activityId]);
    $activity = $stmt->fetch();
    if (!$activity) {
        throw new InvalidArgumentException('Kegiatan tidak ditemukan.');
    }
    if ($activity['status'] === 'Dibatalkan') {
        throw new InvalidArgumentException('Kegiatan berstatus Dibatalkan tidak dapat dibuatkan honorarium otomatis.');
    }

    $commStmt = $pdo->prepare('SELECT * FROM activity_committees WHERE activity_id = ? ORDER BY id');
    $commStmt->execute([$activityId]);
    $committees = $commStmt->fetchAll();

    $insStmt = $pdo->prepare('SELECT * FROM activity_instructors WHERE activity_id = ? ORDER BY id');
    $insStmt->execute([$activityId]);
    $instructors = $insStmt->fetchAll();

    $assignments = [];
    foreach ($committees as $row) {
        $assignments[] = [
            'role_type' => 'committee',
            'source_type' => 'committee',
            'source_id' => (int) $row['id'],
            'person_id' => (int) $row['person_id'],
            'jp' => (float) ($row['jp'] ?? $activity['jp'] ?? 0),
            'quantity' => (float) ($row['quantity'] ?? 1),
            'start_date' => $activity['start_date'],
            'end_date' => $activity['end_date'],
            'notes' => trim((string) ($row['role_title'] ?? '')) !== ''
                ? 'Peran panitia: ' . $row['role_title']
                : ($row['notes'] ?? null),
        ];
    }
    foreach ($instructors as $row) {
        $assignments[] = [
            'role_type' => 'instructor',
            'source_type' => 'instructor',
            'source_id' => (int) $row['id'],
            'person_id' => (int) $row['person_id'],
            'jp' => (float) ($row['jp'] ?? $activity['jp'] ?? 0),
            'quantity' => (float) ($row['quantity'] ?? 1),
            'start_date' => $row['start_date'] ?: $activity['start_date'],
            'end_date' => $row['end_date'] ?: $activity['end_date'],
            'notes' => $row['notes'] ?? null,
        ];
    }

    $created = 0;
    $skipped = 0;
    $missingRate = 0;
    $checkStmt = $pdo->prepare(
        'SELECT id FROM honorarium_transactions WHERE source_assignment_type = ? AND source_assignment_id = ?'
    );

    foreach ($assignments as $item) {
        $checkStmt->execute([$item['source_type'], $item['source_id']]);
        if ($checkStmt->fetch()) {
            $skipped++;
            continue;
        }

        $days = calculateInclusiveDays($item['start_date'], $item['end_date']);
        $rate = findApplicableHonorariumRate(
            $pdo,
            $item['role_type'],
            (int) $activity['program_id'],
            $item['jp'],
            $item['start_date']
        );

        if ($rate) {
            $rateId = (int) $rate['id'];
            $unitRate = (float) $rate['unit_rate'];
            $method = (string) ($rate['calculation_basis'] ?: 'per_jp');
            $notes = $item['notes'];
        } else {
            $rateId = null;
            $unitRate = 0.0;
            $method = 'manual';
            $missingRate++;
            $prefix = 'Tarif master belum tersedia; perlu penyesuaian manual.';
            $notes = $item['notes'] ? $prefix . ' ' . $item['notes'] : $prefix;
        }

        $gross = calculateGrossAmount($method, $item['jp'], $days, $item['quantity'], $unitRate, 0.0);
        $net = calculateNetAmount($gross, 0.0);

        createHonorariumTransaction($pdo, [
            'activity_id' => $activityId,
            'person_id' => $item['person_id'],
            'role_type' => $item['role_type'],
            'source_assignment_type' => $item['source_type'],
            'source_assignment_id' => $item['source_id'],
            'rate_id' => $rateId,
            'days' => number_format($days, 2, '.', ''),
            'jp' => number_format($item['jp'], 2, '.', ''),
            'quantity' => number_format($item['quantity'], 2, '.', ''),
            'unit_rate' => number_format($unitRate, 2, '.', ''),
            'gross_amount' => number_format($gross, 2, '.', ''),
            'tax_amount' => '0.00',
            'tax_verified_manual' => 0,
            'tax_notes' => 'Menunggu verifikasi manual Admin Keuangan',
            'net_amount' => number_format($net, 2, '.', ''),
            'calculation_method' => $method,
            'status' => 'Draft',
            'submitted_reference' => null,
            'notes' => $notes,
        ], $userId, 'Dibuat otomatis dari penugasan kegiatan.');

        $created++;
    }

    return [
        'created' => $created,
        'skipped' => $skipped,
        'missing_rate' => $missingRate,
    ];
}

function adjustHonorariumTransaction(PDO $pdo, int $transactionId, array $input, ?int $userId): void
{
    $stmt = $pdo->prepare('SELECT * FROM honorarium_transactions WHERE id = ? AND is_archived = 0');
    $stmt->execute([$transactionId]);
    $old = $stmt->fetch();
    if (!$old) {
        throw new InvalidArgumentException('Transaksi honorarium tidak ditemukan atau sudah diarsipkan.');
    }

    $reason = trim((string) ($input['reason'] ?? ''));
    if ($reason === '') {
        throw new InvalidArgumentException('Alasan penyesuaian wajib diisi.');
    }

    $method = (string) ($input['calculation_method'] ?? $old['calculation_method']);
    if (!array_key_exists($method, honorariumCalculationMethods())) {
        throw new InvalidArgumentException('Metode perhitungan tidak valid.');
    }

    foreach (['days', 'jp', 'quantity', 'unit_rate', 'tax_amount'] as $numField) {
        $raw = trim((string) ($input[$numField] ?? $old[$numField]));
        if ($raw === '' || !is_numeric($raw)) {
            throw new InvalidArgumentException('Nilai ' . $numField . ' harus berupa angka.');
        }
    }

    $days = round((float) $input['days'], 2);
    $jp = round((float) $input['jp'], 2);
    $quantity = round((float) $input['quantity'], 2);
    $unitRate = round((float) $input['unit_rate'], 2);
    $taxAmount = round((float) $input['tax_amount'], 2);
    $taxVerified = !empty($input['tax_verified_manual']) ? 1 : 0;
    $taxNotes = trim((string) ($input['tax_notes'] ?? '')) ?: null;
    $notes = trim((string) ($input['notes'] ?? '')) ?: null;
    $allowNegativeNet = !empty($input['allow_negative_net']);

    $manualGross = null;
    if ($method === 'manual') {
        $rawGross = trim((string) ($input['gross_amount'] ?? $old['gross_amount']));
        if ($rawGross === '' || !is_numeric($rawGross)) {
            throw new InvalidArgumentException('Nilai bruto manual harus berupa angka.');
        }
        $manualGross = round((float) $rawGross, 2);
    }

    $grossAmount = calculateGrossAmount($method, $jp, $days, $quantity, $unitRate, $manualGross);
    $netAmount = calculateNetAmount($grossAmount, $taxAmount, $allowNegativeNet, $reason);

    $newData = [
        'calculation_method' => $method,
        'days' => number_format($days, 2, '.', ''),
        'jp' => number_format($jp, 2, '.', ''),
        'quantity' => number_format($quantity, 2, '.', ''),
        'unit_rate' => number_format($unitRate, 2, '.', ''),
        'gross_amount' => number_format($grossAmount, 2, '.', ''),
        'tax_amount' => number_format($taxAmount, 2, '.', ''),
        'tax_verified_manual' => $taxVerified,
        'tax_notes' => $taxNotes,
        'net_amount' => number_format($netAmount, 2, '.', ''),
        'notes' => $notes,
    ];

    $trackedFields = [
        'calculation_method', 'days', 'jp', 'quantity', 'unit_rate',
        'gross_amount', 'tax_amount', 'tax_verified_manual', 'tax_notes', 'net_amount', 'notes',
    ];

    $adjStmt = $pdo->prepare(
        'INSERT INTO honorarium_adjustments (transaction_id, field_name, old_value, new_value, reason, adjusted_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $changedCount = 0;
    foreach ($trackedFields as $field) {
        $oldVal = $old[$field] === null ? null : (string) $old[$field];
        $newVal = $newData[$field] === null ? null : (string) $newData[$field];
        if ($oldVal !== $newVal) {
            $adjStmt->execute([$transactionId, $field, $oldVal, $newVal, $reason, $userId]);
            $changedCount++;
        }
    }

    if ($changedCount === 0) {
        throw new InvalidArgumentException('Tidak ada perubahan nilai untuk disimpan.');
    }

    $sets = implode(', ', array_map(fn(string $c) => $c . ' = ?', array_keys($newData)));
    $pdo->prepare('UPDATE honorarium_transactions SET ' . $sets . ' WHERE id = ?')
        ->execute([...array_values($newData), $transactionId]);

    auditLog($pdo, $userId, 'adjust', 'honorarium_transaction', (string) $transactionId, $old, [
        'changes' => $newData,
        'reason' => $reason,
    ]);
}

function changeHonorariumStatus(
    PDO $pdo,
    int $transactionId,
    string $newStatus,
    ?string $referenceNo,
    ?string $notes,
    ?int $userId
): void {
    if (!in_array($newStatus, honorariumStatuses(), true)) {
        throw new InvalidArgumentException('Status pengajuan tidak valid.');
    }
    $stmt = $pdo->prepare('SELECT * FROM honorarium_transactions WHERE id = ? AND is_archived = 0');
    $stmt->execute([$transactionId]);
    $old = $stmt->fetch();
    if (!$old) {
        throw new InvalidArgumentException('Transaksi honorarium tidak ditemukan atau sudah diarsipkan.');
    }

    $cleanRef = trim((string) $referenceNo) ?: null;
    $cleanNotes = trim((string) $notes) ?: null;
    if ($old['status'] === $newStatus && ($old['submitted_reference'] ?? null) === $cleanRef && $cleanNotes === null) {
        throw new InvalidArgumentException('Pilih status baru, perbarui referensi, atau isi catatan status.');
    }

    $pdo->prepare('UPDATE honorarium_transactions SET status = ?, submitted_reference = ? WHERE id = ?')
        ->execute([$newStatus, $cleanRef, $transactionId]);

    $pdo->prepare(
        'INSERT INTO honorarium_status_histories
         (transaction_id, old_status, new_status, reference_no, notes, changed_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $transactionId,
        $old['status'],
        $newStatus,
        $cleanRef,
        $cleanNotes,
        $userId,
    ]);

    auditLog($pdo, $userId, 'change_status', 'honorarium_transaction', (string) $transactionId, [
        'status' => $old['status'],
        'submitted_reference' => $old['submitted_reference'],
    ], [
        'status' => $newStatus,
        'submitted_reference' => $cleanRef,
        'notes' => $cleanNotes,
    ]);
}

function buildHonorariumFilterParts(array $filters): array
{
    $where = [];
    $params = [];

    if (empty($filters['show_archived'])) {
        $where[] = 't.is_archived = 0';
    }
    if (!empty($filters['activity_id'])) {
        $where[] = 't.activity_id = ?';
        $params[] = (int) $filters['activity_id'];
    }
    if (!empty($filters['person_id'])) {
        $where[] = 't.person_id = ?';
        $params[] = (int) $filters['person_id'];
    }
    if (!empty($filters['role_type']) && array_key_exists($filters['role_type'], honorariumRoleTypes())) {
        $where[] = 't.role_type = ?';
        $params[] = $filters['role_type'];
    }
    if (!empty($filters['status']) && in_array($filters['status'], honorariumStatuses(), true)) {
        $where[] = 't.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['from'])) {
        $where[] = 'a.end_date >= ?';
        $params[] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $where[] = 'a.start_date <= ?';
        $params[] = $filters['to'];
    }
    if (!empty($filters['q'])) {
        $q = '%' . $filters['q'] . '%';
        $where[] = '(a.activity_code LIKE ? OR a.activity_name LIKE ? OR p.full_name LIKE ? OR COALESCE(t.submitted_reference, "") LIKE ?)';
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
    }

    return [
        'where_sql' => $where ? ' WHERE ' . implode(' AND ', $where) : '',
        'params' => $params,
    ];
}

function requireHonorariumViewPermission(): void
{
    requireLogin();
    if (!hasPermission('honorarium.view') && !hasPermission('honorarium.manage')) {
        http_response_code(403);
        require __DIR__ . '/../modules/errors/403.php';
        exit;
    }
}

