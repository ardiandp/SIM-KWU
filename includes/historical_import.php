<?php

declare(strict_types=1);

function historicalImportTypes(): array
{
    return [
        'activity_recap' => 'Rekap Kegiatan',
        'certificates' => 'Link Sertifikat',
        'committees' => 'Data Panitia',
        'instructors' => 'Data Instruktur',
        'vouchers' => 'Sheet Voucher',
    ];
}

function historicalFieldDefinitions(string $moduleType): array
{
    return match ($moduleType) {
        'activity_recap' => [
            'program_code' => ['label' => 'Kode Program', 'required' => true],
            'activity_code' => ['label' => 'Kode Kegiatan', 'required' => true],
            'activity_name' => ['label' => 'Nama Kegiatan', 'required' => true],
            'stage' => ['label' => 'Tahap', 'required' => false],
            'start_date' => ['label' => 'Tanggal Mulai (YYYY-MM-DD)', 'required' => true],
            'end_date' => ['label' => 'Tanggal Selesai (YYYY-MM-DD)', 'required' => true],
            'jp' => ['label' => 'JP', 'required' => false],
            'mak_code' => ['label' => 'MAK', 'required' => false],
            'participant_target' => ['label' => 'Target Peserta', 'required' => false],
        ],
        'certificates' => [
            'activity_code' => ['label' => 'Kode Kegiatan', 'required' => true],
            'organization_name' => ['label' => 'Nama Organisasi (opsional)', 'required' => false],
            'certificate_url' => ['label' => 'URL Sertifikat', 'required' => true],
            'certificate_date' => ['label' => 'Tanggal Sertifikat (YYYY-MM-DD)', 'required' => false],
            'notes' => ['label' => 'Catatan', 'required' => false],
        ],
        'committees' => [
            'activity_code' => ['label' => 'Kode Kegiatan', 'required' => true],
            'full_name' => ['label' => 'Nama Panitia', 'required' => true],
            'nik' => ['label' => 'NIK', 'required' => false],
            'npwp' => ['label' => 'NPWP', 'required' => false],
            'account_number' => ['label' => 'No. Rekening', 'required' => false],
            'role_title' => ['label' => 'Peran Panitia', 'required' => false],
            'jp' => ['label' => 'JP', 'required' => false],
            'quantity' => ['label' => 'Kuantitas', 'required' => false],
            'notes' => ['label' => 'Catatan', 'required' => false],
        ],
        'instructors' => [
            'activity_code' => ['label' => 'Kode Kegiatan', 'required' => true],
            'full_name' => ['label' => 'Nama Instruktur', 'required' => true],
            'nik' => ['label' => 'NIK', 'required' => false],
            'npwp' => ['label' => 'NPWP', 'required' => false],
            'account_number' => ['label' => 'No. Rekening', 'required' => false],
            'jp' => ['label' => 'JP', 'required' => false],
            'start_date' => ['label' => 'Tanggal Mulai (YYYY-MM-DD)', 'required' => false],
            'end_date' => ['label' => 'Tanggal Selesai (YYYY-MM-DD)', 'required' => false],
            'quantity' => ['label' => 'Kuantitas', 'required' => false],
            'notes' => ['label' => 'Catatan', 'required' => false],
        ],
        'vouchers' => [
            'activity_code' => ['label' => 'Kode Kegiatan', 'required' => true],
            'voucher_code' => ['label' => 'Kode Voucher', 'required' => true],
            'class_code' => ['label' => 'Kode Kelas', 'required' => false],
            'participant_name' => ['label' => 'Nama Peserta', 'required' => false],
            'nik' => ['label' => 'NIK Peserta', 'required' => false],
            'account_number' => ['label' => 'No. Rekening', 'required' => false],
            'status' => ['label' => 'Status Voucher', 'required' => false],
        ],
        default => throw new InvalidArgumentException('Jenis import historis tidak valid.'),
    };
}

function detectHistoricalNumericIssue(?string $value, string $fieldLabel): ?string
{
    $v = trim((string) $value);
    if ($v === '') {
        return null;
    }
    if (preg_match('/e\+/i', $v) || preg_match('/[.,]0+$/', $v)) {
        return "{$fieldLabel} terindikasi terformat sebagai angka/notasi ilmiah Excel ({$v}); wajib verifikasi manual.";
    }
    if ($fieldLabel === 'NIK' && preg_match('/^\d+$/', $v) && strlen($v) < 16) {
        return "NIK kurang dari 16 digit ({$v}); kemungkinan kehilangan leading zero atau terpotong.";
    }
    if ($fieldLabel === 'No. Rekening' && preg_match('/^\d+$/', $v) && strlen($v) < 8) {
        return "No. Rekening pendek ({$v}); periksa kemungkinan kehilangan leading zero.";
    }
    return null;
}

function isValidIsoDate(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function stageHistoricalCsvRows(
    PDO $pdo,
    string $filename,
    ?string $sheetName,
    string $moduleType,
    ?string $sourceTotal,
    array $rows,
    ?int $userId
): int {
    if (!array_key_exists($moduleType, historicalImportTypes())) {
        throw new InvalidArgumentException('Jenis import historis tidak valid.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO historical_import_batches
         (source_filename, sheet_name, module_type, uploaded_by, status, total_rows, source_total)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $filename,
        trim((string) $sheetName) ?: null,
        $moduleType,
        $userId,
        'Staging',
        count($rows),
        trim((string) $sourceTotal) ?: null,
    ]);
    $batchId = (int) $pdo->lastInsertId();

    $rowStmt = $pdo->prepare(
        'INSERT INTO historical_import_rows (batch_id, `row_number`, raw_data_json, validation_status)
         VALUES (?, ?, ?, ?)'
    );
    foreach ($rows as $idx => $rawRow) {
        $rowStmt->execute([
            $batchId,
            $idx + 2,
            json_encode(array_values($rawRow), JSON_UNESCAPED_UNICODE),
            'Pending',
        ]);
    }

    return $batchId;
}

function validateAndPreviewHistoricalBatch(
    PDO $pdo,
    int $batchId,
    array $mapping,
    ?string $sourceTotal = null,
    ?string $reconciliationNote = null
): array {
    $stmt = $pdo->prepare('SELECT * FROM historical_import_batches WHERE id = ?');
    $stmt->execute([$batchId]);
    $batch = $stmt->fetch();
    if (!$batch) {
        throw new InvalidArgumentException('Batch import historis tidak ditemukan.');
    }

    $fields = historicalFieldDefinitions($batch['module_type']);
    $rowStmt = $pdo->prepare('SELECT * FROM historical_import_rows WHERE batch_id = ? ORDER BY `row_number`');
    $rowStmt->execute([$batchId]);
    $stagingRows = $rowStmt->fetchAll();

    $updateRow = $pdo->prepare(
        'UPDATE historical_import_rows
         SET mapped_data_json = ?, validation_status = ?, validation_message = ?, warning_message = ?
         WHERE id = ?'
    );

    $actCheck = $pdo->prepare('SELECT id FROM activities WHERE activity_code = ?');
    $progCheck = $pdo->prepare('SELECT id FROM programs WHERE code = ?');
    $voucherCheck = $pdo->prepare('SELECT id FROM vouchers WHERE voucher_code = ?');

    $validCount = 0;
    $errorCount = 0;
    $warningCount = 0;

    foreach ($stagingRows as $row) {
        $raw = json_decode((string) $row['raw_data_json'], true) ?: [];
        $mapped = [];
        $errors = [];
        $warnings = [];

        foreach ($fields as $field => $meta) {
            $colIdx = $mapping[$field] ?? '';
            $val = ($colIdx !== '' && is_numeric($colIdx) && isset($raw[(int) $colIdx]))
                ? trim((string) $raw[(int) $colIdx])
                : '';
            $mapped[$field] = $val;
            if (!empty($meta['required']) && $val === '') {
                $errors[] = $meta['label'] . ' kosong (periksa kemungkinan merged cell Excel).';
            }
        }

        if ($batch['module_type'] === 'activity_recap') {
            if (($mapped['program_code'] ?? '') !== '') {
                $progCheck->execute([$mapped['program_code']]);
                if (!$progCheck->fetch()) {
                    $errors[] = 'Kode program tidak ditemukan: ' . $mapped['program_code'];
                }
            }
            if (($mapped['activity_code'] ?? '') !== '') {
                $actCheck->execute([$mapped['activity_code']]);
                if ($actCheck->fetch()) {
                    $errors[] = 'Kode kegiatan sudah ada: ' . $mapped['activity_code'];
                }
            }
            if (!isValidIsoDate($mapped['start_date'] ?? null) || !isValidIsoDate($mapped['end_date'] ?? null)) {
                $errors[] = 'Format tanggal harus YYYY-MM-DD (nilai ambigu ditolak).';
            } elseif (($mapped['start_date'] ?? '') !== '' && ($mapped['end_date'] ?? '') !== '' && $mapped['end_date'] < $mapped['start_date']) {
                $errors[] = 'Tanggal selesai sebelum tanggal mulai.';
            }
        } else {
            if (($mapped['activity_code'] ?? '') !== '') {
                $actCheck->execute([$mapped['activity_code']]);
                if (!$actCheck->fetch()) {
                    $errors[] = 'Kode kegiatan tidak ditemukan untuk pemetaan: ' . $mapped['activity_code'];
                }
            }
        }

        if ($batch['module_type'] === 'certificates') {
            $url = $mapped['certificate_url'] ?? '';
            if ($url !== '') {
                $parts = parse_url($url);
                if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host'])) {
                    $errors[] = 'URL sertifikat tidak valid.';
                }
            }
            if (!isValidIsoDate($mapped['certificate_date'] ?? null)) {
                $errors[] = 'Tanggal sertifikat harus YYYY-MM-DD.';
            }
        }

        if ($batch['module_type'] === 'instructors') {
            if (!isValidIsoDate($mapped['start_date'] ?? null) || !isValidIsoDate($mapped['end_date'] ?? null)) {
                $errors[] = 'Tanggal mulai/selesai instruktur harus YYYY-MM-DD.';
            }
        }

        if ($batch['module_type'] === 'vouchers') {
            if (($mapped['voucher_code'] ?? '') !== '') {
                $voucherCheck->execute([$mapped['voucher_code']]);
                if ($voucherCheck->fetch()) {
                    $errors[] = 'Kode voucher sudah ada: ' . $mapped['voucher_code'];
                }
            }
            $st = $mapped['status'] ?? '';
            if ($st !== '' && !in_array($st, ['Tersedia', 'Terpakai', 'Dibatalkan'], true)) {
                $errors[] = 'Status voucher tidak valid: ' . $st;
            }
        }

        if (isset($mapped['nik'])) {
            $w = detectHistoricalNumericIssue($mapped['nik'], 'NIK');
            if ($w) {
                $warnings[] = $w;
            }
        }
        if (isset($mapped['account_number'])) {
            $w = detectHistoricalNumericIssue($mapped['account_number'], 'No. Rekening');
            if ($w) {
                $warnings[] = $w;
            }
        }

        if ($errors) {
            $status = 'NeedsReview';
            $errorCount++;
        } else {
            $status = 'Valid';
            $validCount++;
        }
        if ($warnings) {
            $warningCount++;
        }

        $updateRow->execute([
            json_encode($mapped, JSON_UNESCAPED_UNICODE),
            $status,
            $errors ? implode(' ', $errors) : null,
            $warnings ? implode(' ', $warnings) : null,
            $row['id'],
        ]);
    }

    $reconciledTotal = $validCount . ' baris valid dari ' . count($stagingRows) . ' baris';
    $pdo->prepare(
        'UPDATE historical_import_batches
         SET status = ?, valid_rows = ?, error_rows = ?, source_total = ?, reconciled_total = ?, reconciliation_note = ?
         WHERE id = ?'
    )->execute([
        'Preview',
        $validCount,
        $errorCount,
        $sourceTotal !== null && trim($sourceTotal) !== '' ? trim($sourceTotal) : $batch['source_total'],
        $reconciledTotal,
        trim((string) $reconciliationNote) ?: $batch['reconciliation_note'],
        $batchId,
    ]);

    return [
        'total' => count($stagingRows),
        'valid' => $validCount,
        'error' => $errorCount,
        'warnings' => $warningCount,
        'reconciled_total' => $reconciledTotal,
    ];
}

function findOrCreatePersonForHistorical(PDO $pdo, string $fullName, ?string $nik, ?string $npwp, ?string $note): int
{
    $cleanNik = ($nik !== null && preg_match('/^\d{16}$/', $nik)) ? $nik : null;
    if ($cleanNik !== null) {
        $stmt = $pdo->prepare('SELECT id FROM people WHERE nik = ? LIMIT 1');
        $stmt->execute([$cleanNik]);
        $existing = $stmt->fetchColumn();
        if ($existing) {
            return (int) $existing;
        }
    }
    $stmt = $pdo->prepare('SELECT id FROM people WHERE full_name = ? LIMIT 1');
    $stmt->execute([$fullName]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        return (int) $existing;
    }

    $pdo->prepare(
        'INSERT INTO people (full_name, nik, npwp, notes, is_active) VALUES (?, ?, ?, ?, 1)'
    )->execute([$fullName, $cleanNik, $npwp ?: null, $note ?: null]);
    return (int) $pdo->lastInsertId();
}

function commitHistoricalBatch(PDO $pdo, int $batchId, bool $allowPartial, ?int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM historical_import_batches WHERE id = ?');
    $stmt->execute([$batchId]);
    $batch = $stmt->fetch();
    if (!$batch || $batch['status'] !== 'Preview') {
        throw new InvalidArgumentException('Batch harus berada pada tahap Preview sebelum commit.');
    }
    if ((int) $batch['error_rows'] > 0 && !$allowPartial) {
        throw new InvalidArgumentException('Masih ada baris bermasalah. Perbaiki atau aktifkan mode partial agar baris bermasalah tetap di staging.');
    }

    $rowStmt = $pdo->prepare("SELECT * FROM historical_import_rows WHERE batch_id = ? AND validation_status = 'Valid' ORDER BY `row_number`");
    $rowStmt->execute([$batchId]);
    $validRows = $rowStmt->fetchAll();

    $committed = 0;
    foreach ($validRows as $row) {
        $m = json_decode((string) $row['mapped_data_json'], true) ?: [];
        $warnNote = trim((string) ($row['warning_message'] ?? ''));

        if ($batch['module_type'] === 'activity_recap') {
            $progStmt = $pdo->prepare('SELECT id FROM programs WHERE code = ?');
            $progStmt->execute([$m['program_code']]);
            $programId = (int) $progStmt->fetchColumn();
            $pdo->prepare(
                'INSERT INTO activities (program_id, activity_code, stage, activity_name, jp, mak_code, participant_target, start_date, end_date, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $programId,
                $m['activity_code'],
                $m['stage'] !== '' ? $m['stage'] : null,
                $m['activity_name'],
                $m['jp'] !== '' && is_numeric($m['jp']) ? $m['jp'] : null,
                $m['mak_code'] !== '' ? $m['mak_code'] : null,
                $m['participant_target'] !== '' && is_numeric($m['participant_target']) ? (int) $m['participant_target'] : null,
                $m['start_date'],
                $m['end_date'],
                'Selesai',
                $userId,
            ]);
            $committed++;
            continue;
        }

        $actStmt = $pdo->prepare('SELECT id, start_date, end_date FROM activities WHERE activity_code = ?');
        $actStmt->execute([$m['activity_code']]);
        $activity = $actStmt->fetch();
        if (!$activity) {
            continue;
        }
        $activityId = (int) $activity['id'];

        if ($batch['module_type'] === 'certificates') {
            $orgId = null;
            if (($m['organization_name'] ?? '') !== '') {
                $orgStmt = $pdo->prepare('SELECT id FROM organizations WHERE name = ? LIMIT 1');
                $orgStmt->execute([$m['organization_name']]);
                $orgId = $orgStmt->fetchColumn() ?: null;
            }
            $pdo->prepare(
                'INSERT INTO activity_certificates (activity_id, organization_id, certificate_url, certificate_date, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $activityId,
                $orgId ? (int) $orgId : null,
                $m['certificate_url'],
                $m['certificate_date'] !== '' ? $m['certificate_date'] : null,
                $m['notes'] !== '' ? $m['notes'] : null,
                $userId,
            ]);
            $committed++;
        } elseif ($batch['module_type'] === 'committees') {
            $personId = findOrCreatePersonForHistorical(
                $pdo,
                $m['full_name'],
                $m['nik'] ?? null,
                $m['npwp'] ?? null,
                $warnNote !== '' ? $warnNote : null
            );
            $note = trim(($m['notes'] ?? '') . ($warnNote !== '' ? ' [' . $warnNote . ']' : '')) ?: null;
            $pdo->prepare(
                'INSERT IGNORE INTO activity_committees (activity_id, person_id, role_title, jp, quantity, notes)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $activityId,
                $personId,
                $m['role_title'] !== '' ? $m['role_title'] : 'Panitia',
                $m['jp'] !== '' && is_numeric($m['jp']) ? $m['jp'] : null,
                $m['quantity'] !== '' && is_numeric($m['quantity']) ? $m['quantity'] : 1,
                $note,
            ]);
            $committed++;
        } elseif ($batch['module_type'] === 'instructors') {
            $personId = findOrCreatePersonForHistorical(
                $pdo,
                $m['full_name'],
                $m['nik'] ?? null,
                $m['npwp'] ?? null,
                $warnNote !== '' ? $warnNote : null
            );
            $note = trim(($m['notes'] ?? '') . ($warnNote !== '' ? ' [' . $warnNote . ']' : '')) ?: null;
            $pdo->prepare(
                'INSERT INTO activity_instructors (activity_id, person_id, jp, start_date, end_date, quantity, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $activityId,
                $personId,
                $m['jp'] !== '' && is_numeric($m['jp']) ? $m['jp'] : null,
                $m['start_date'] !== '' ? $m['start_date'] : $activity['start_date'],
                $m['end_date'] !== '' ? $m['end_date'] : $activity['end_date'],
                $m['quantity'] !== '' && is_numeric($m['quantity']) ? $m['quantity'] : 1,
                $note,
            ]);
            $committed++;
        } elseif ($batch['module_type'] === 'vouchers') {
            $status = $m['status'] !== '' ? $m['status'] : 'Tersedia';
            $pdo->prepare(
                'INSERT INTO vouchers (activity_id, voucher_code, class_code, status)
                 VALUES (?, ?, ?, ?)'
            )->execute([
                $activityId,
                $m['voucher_code'],
                $m['class_code'] !== '' ? $m['class_code'] : null,
                $status,
            ]);
            $committed++;
        }
    }

    $finalStatus = (int) $batch['error_rows'] > 0 ? 'Partial' : 'Committed';
    $reconciledTotal = $committed . ' baris tersimpan; ' . (int) $batch['error_rows'] . ' baris tetap di staging';
    $pdo->prepare(
        'UPDATE historical_import_batches SET status = ?, reconciled_total = ?, committed_at = NOW() WHERE id = ?'
    )->execute([$finalStatus, $reconciledTotal, $batchId]);

    auditLog($pdo, $userId, 'commit_historical_import', 'historical_import_batch', (string) $batchId, [], [
        'module_type' => $batch['module_type'],
        'committed' => $committed,
        'kept_in_staging' => (int) $batch['error_rows'],
    ]);

    return [
        'committed' => $committed,
        'kept_in_staging' => (int) $batch['error_rows'],
    ];
}
