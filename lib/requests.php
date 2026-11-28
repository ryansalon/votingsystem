<?php
declare(strict_types=1);

/**
 * Shared staff-approval workflow & election overlap checks.
 * Enforces transactions, pending-status locking, table/column whitelisting,
 * business-rule validation on approval, and real `user` table notifications.
 */

const ALLOWED_REQUEST_TABLES = [
    'student'   => 'student_id',
    'candidate' => 'candidate_id',
    'election'  => 'election_id',
    'positions' => 'position_id',
    'party'     => 'party_id',
    'institute' => 'institute_id',
];

function has_overlapping_election(PDO $pdo, string $startAt, string $endAt, ?int $excludeElectionId = null): bool
{
    $sql = "
        SELECT COUNT(*)
        FROM election
        WHERE (
            (start_at <= ? AND end_at >= ?) OR
            (start_at <= ? AND end_at >= ?) OR
            (start_at >= ? AND end_at <= ?)
        )
    ";
    $params = [$startAt, $startAt, $endAt, $endAt, $startAt, $endAt];
    if ($excludeElectionId !== null && $excludeElectionId > 0) {
        $sql .= ' AND election_id != ?';
        $params[] = $excludeElectionId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
}

function submit_pending_request(PDO $pdo, string $action, string $table, $targetId, array $data, $userId): int
{
    if (!in_array($action, ['create', 'update', 'delete'], true)) {
        throw new InvalidArgumentException('Unsupported pending request action.');
    }
    if (!array_key_exists($table, ALLOWED_REQUEST_TABLES)) {
        throw new InvalidArgumentException('Target table not allowed.');
    }
    $stmt = $pdo->prepare("
        INSERT INTO pending_requests
            (action_type, target_table, target_id, request_data, requested_by, status, created_at)
        VALUES
            (:action_type, :target_table, :target_id, :request_data, :requested_by, 'pending', :created_at)
    ");
    $stmt->execute([
        'action_type' => $action,
        'target_table' => $table,
        'target_id' => $targetId === null ? null : (string)$targetId,
        'request_data' => json_encode($data),
        'requested_by' => (int)$userId,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

function create_notification(
    PDO $pdo,
    int $userId,
    string $userType,
    string $title,
    string $message,
    string $type = 'info',
    $relatedId = null,
    ?string $relatedType = null
): bool {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $userType, $title, $message, $type, $relatedId, $relatedType]);
        return true;
    } catch (PDOException $e) {
        error_log('Notification creation error: ' . $e->getMessage());
        return false;
    }
}

function notify_staff_about_request(PDO $pdo, int $requestId, string $action, string $adminNotes = ''): void
{
    try {
        $stmt = $pdo->prepare("
            SELECT pr.*, u.user_id AS staff_user_id, u.username AS staff_name
            FROM pending_requests pr
            LEFT JOIN user u ON pr.requested_by = u.user_id
            WHERE pr.id = ?
        ");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($request && !empty($request['staff_user_id'])) {
            $actionText = $action === 'approved' ? 'approved' : 'rejected';
            $type = $action === 'approved' ? 'success' : 'error';
            $title = "Request {$actionText}";
            $message = "Your {$request['action_type']} request for {$request['target_table']} has been {$actionText}.";
            if ($adminNotes !== '') {
                $message .= " Admin notes: {$adminNotes}";
            }
            create_notification(
                $pdo,
                (int)$request['staff_user_id'],
                'staff',
                $title,
                $message,
                $type,
                $requestId,
                'pending_request'
            );
        }
    } catch (PDOException $e) {
        error_log('Staff notification error: ' . $e->getMessage());
    }
}

function get_allowed_table_columns(PDO $pdo, string $table): array
{
    if (!array_key_exists($table, ALLOWED_REQUEST_TABLES)) {
        return [];
    }
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
        $cols = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['name'])) {
                $cols[] = $row['name'];
            }
        }
        return $cols;
    }
    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function filter_request_columns(PDO $pdo, string $table, array $data): array
{
    if (!array_key_exists($table, ALLOWED_REQUEST_TABLES)) {
        return [];
    }
    $validCols = get_allowed_table_columns($pdo, $table);
    $filtered = [];
    foreach ($data as $col => $val) {
        if (!is_string($col) || !preg_match('/^[a-z_][a-z0-9_]*$/i', $col)) {
            continue;
        }
        if (!in_array($col, $validCols, true)) {
            continue;
        }
        $filtered[$col] = $val;
    }
    return $filtered;
}

function resolve_valid_admin_user_id(PDO $pdo, int $adminId): ?int
{
    $stmt = $pdo->prepare('SELECT user_id FROM user WHERE user_id = ?');
    $stmt->execute([$adminId]);
    $found = $stmt->fetchColumn();
    if ($found !== false) {
        return (int)$found;
    }
    $fallback = $pdo->query('SELECT user_id FROM user ORDER BY user_id ASC LIMIT 1')->fetchColumn();
    return $fallback !== false ? (int)$fallback : null;
}

function validate_request_business_rules(PDO $pdo, string $table, string $action, $targetId, array $data): ?string
{
    if ($table === 'election' && ($action === 'create' || $action === 'update')) {
        $startAt = (string)($data['start_at'] ?? '');
        $endAt = (string)($data['end_at'] ?? '');
        $semester = (string)($data['semester'] ?? '');
        if ($startAt === '' || $endAt === '' || strtotime($endAt) <= strtotime($startAt)) {
            return 'Election end date must be after start date.';
        }
        if ($semester !== '' && !in_array($semester, ['1st', '2nd'], true)) {
            return 'Invalid election semester.';
        }
        $excludeId = ($action === 'update' && $targetId !== null) ? (int)$targetId : null;
        if (has_overlapping_election($pdo, $startAt, $endAt, $excludeId)) {
            return 'Election dates overlap with an existing election.';
        }
    }

    if ($table === 'candidate' && ($action === 'create' || $action === 'update')) {
        $studentId = (string)($data['student_id'] ?? '');
        $electionId = (int)($data['election_id'] ?? 0);
        $positionId = (int)($data['position_id'] ?? 0);
        $partyId = (int)($data['party_id'] ?? 0);
        $excludeCandId = ($action === 'update' && $targetId !== null) ? (int)$targetId : 0;

        if ($studentId !== '' && $electionId > 0) {
            $dupSql = 'SELECT COUNT(*) FROM candidate WHERE student_id = ? AND election_id = ?' . ($excludeCandId > 0 ? ' AND candidate_id != ?' : '');
            $dupParams = $excludeCandId > 0 ? [$studentId, $electionId, $excludeCandId] : [$studentId, $electionId];
            $dup = $pdo->prepare($dupSql);
            $dup->execute($dupParams);
            if ((int)$dup->fetchColumn() > 0) {
                return 'Student is already a candidate in this election.';
            }

            $sStmt = $pdo->prepare('SELECT school_year FROM student WHERE student_id = ?');
            $sStmt->execute([$studentId]);
            $sSy = (string)$sStmt->fetchColumn();

            $eStmt = $pdo->prepare('SELECT school_year FROM election WHERE election_id = ?');
            $eStmt->execute([$electionId]);
            $eSy = (string)$eStmt->fetchColumn();

            if ($sSy === '' || $eSy === '' || $sSy !== $eSy) {
                return 'Student school year does not match election school year.';
            }
        }

        if ($partyId > 0 && $positionId > 0 && $electionId > 0) {
            $pSql = 'SELECT COUNT(*) FROM candidate WHERE party_id = ? AND position_id = ? AND election_id = ?' . ($excludeCandId > 0 ? ' AND candidate_id != ?' : '');
            $pParams = $excludeCandId > 0 ? [$partyId, $positionId, $electionId, $excludeCandId] : [$partyId, $positionId, $electionId];
            $pStmt = $pdo->prepare($pSql);
            $pStmt->execute($pParams);
            if ((int)$pStmt->fetchColumn() > 0) {
                return 'This party already has a candidate for this position in the selected election.';
            }
        }
    }

    return null;
}

/**
 * Atomically approve a pending request inside a database transaction.
 */
function approve_pending_request(PDO $pdo, int $requestId, int $adminId): array
{
    $isMySql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql');
    try {
        $pdo->beginTransaction();

        $sql = 'SELECT * FROM pending_requests WHERE id = ?' . ($isMySql ? ' FOR UPDATE' : '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$request || strtolower((string)$request['status']) !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Request not found or already processed.'];
        }

        $action = (string)$request['action_type'];
        $table = (string)$request['target_table'];
        $targetId = $request['target_id'];

        if (!in_array($action, ['create', 'update', 'delete'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Unsupported request action type.'];
        }
        if (!array_key_exists($table, ALLOWED_REQUEST_TABLES)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Invalid target table.'];
        }

        $pk = ALLOWED_REQUEST_TABLES[$table];
        $rawData = json_decode((string)$request['request_data'], true);
        $data = is_array($rawData) ? $rawData : [];

        if ($action === 'update' && $table === 'candidate' && !empty($data['toggle_approval'])) {
            $toggle = $pdo->prepare('UPDATE candidate SET approved = CASE WHEN approved = 1 THEN 0 ELSE 1 END WHERE candidate_id = ?');
            $toggle->execute([$targetId]);
        } elseif ($action === 'update') {
            $ruleError = validate_request_business_rules($pdo, $table, 'update', $targetId, $data);
            if ($ruleError !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => $ruleError];
            }
            if ($table === 'election') {
                $data['user_id'] = resolve_valid_admin_user_id($pdo, $adminId);
            }
            $filtered = filter_request_columns($pdo, $table, $data);
            if (empty($filtered)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No valid columns to update.'];
            }
            $set = [];
            $params = [];
            foreach ($filtered as $col => $val) {
                $set[] = "`{$col}` = ?";
                $params[] = $val;
            }
            $params[] = $targetId;
            $upd = $pdo->prepare("UPDATE `{$table}` SET " . implode(', ', $set) . " WHERE `{$pk}` = ?");
            $upd->execute($params);
        } elseif ($action === 'create') {
            $ruleError = validate_request_business_rules($pdo, $table, 'create', null, $data);
            if ($ruleError !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => $ruleError];
            }
            if ($table === 'election') {
                $data['user_id'] = resolve_valid_admin_user_id($pdo, $adminId);
            }
            $filtered = filter_request_columns($pdo, $table, $data);
            if (empty($filtered)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No valid columns to insert.'];
            }
            $cols = implode(', ', array_map(static fn($c) => "`{$c}`", array_keys($filtered)));
            $ph = implode(', ', array_fill(0, count($filtered), '?'));
            $ins = $pdo->prepare("INSERT INTO `{$table}` ({$cols}) VALUES ({$ph})");
            $ins->execute(array_values($filtered));
        } elseif ($action === 'delete') {
            $del = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$pk}` = ?");
            $del->execute([$targetId]);
        }

        $mark = $pdo->prepare("
            UPDATE pending_requests
            SET status = 'approved', approved_by = ?, approved_at = ?
            WHERE id = ? AND status = 'pending'
        ");
        $mark->execute([$adminId, date('Y-m-d H:i:s'), $requestId]);
        if ($mark->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Request was already processed concurrently.'];
        }

        $pdo->commit();
        notify_staff_about_request($pdo, $requestId, 'approved');
        return ['ok' => true, 'message' => 'Request approved successfully!'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('approve_pending_request error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Error approving request.'];
    }
}

function reject_pending_request(PDO $pdo, int $requestId, int $adminId): array
{
    try {
        $stmt = $pdo->prepare("
            UPDATE pending_requests
            SET status = 'rejected', approved_by = ?, approved_at = ?
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->execute([$adminId, date('Y-m-d H:i:s'), $requestId]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'error' => 'Request not found or already processed.'];
        }
        notify_staff_about_request($pdo, $requestId, 'rejected');
        return ['ok' => true, 'message' => 'Request rejected successfully!'];
    } catch (Throwable $e) {
        error_log('reject_pending_request error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Error rejecting request.'];
    }
}
