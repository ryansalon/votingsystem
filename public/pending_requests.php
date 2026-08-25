<?php
// Start session / hardened bootstrap
require_once __DIR__ . '/../config/bootstrap.php';

require_role(['admin']);

// Function to create notifications
function createNotification($user_id, $user_type, $title, $message, $type = 'info', $related_id = null, $related_type = null) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $user_type, $title, $message, $type, $related_id, $related_type]);
        return true;
    } catch (PDOException $e) {
        error_log("Notification creation error: " . $e->getMessage());
        return false;
    }
}

// Function to send notification to staff when request is processed
function notifyStaffAboutRequest($request_id, $action, $admin_notes = '') {
    global $pdo;
    
    try {
        // Get request details
        $stmt = $pdo->prepare("
            SELECT pr.*, s.staff_id, s.username as staff_name
            FROM pending_requests pr 
            LEFT JOIN staff s ON pr.requested_by = s.staff_id 
            WHERE pr.id = ?
        ");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($request && $request['staff_id']) {
            $action_text = $action === 'approved' ? 'approved' : 'rejected';
            $type = $action === 'approved' ? 'success' : 'error';
            
            $title = "Request {$action_text}";
            $message = "Your {$request['action_type']} request for {$request['target_table']} has been {$action_text}.";
            
            if (!empty($admin_notes)) {
                $message .= " Admin notes: {$admin_notes}";
            }
            
            createNotification(
                $request['staff_id'], 
                'staff', 
                $title, 
                $message, 
                $type,
                $request_id,
                'pending_request'
            );
        }
    } catch (PDOException $e) {
        error_log("Staff notification error: " . $e->getMessage());
    }
}

// Function to create admin notification when staff submits request
function notifyAdminAboutNewRequest($request_id) {
    global $pdo;
    
    try {
        // Get request details
        $stmt = $pdo->prepare("
            SELECT pr.*, s.username as staff_username
            FROM pending_requests pr 
            LEFT JOIN staff s ON pr.requested_by = s.staff_id 
            WHERE pr.id = ?
        ");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($request) {
            $title = "New Approval Request";
            $message = "Staff member {$request['staff_username']} submitted a {$request['action_type']} request for {$request['target_table']}.";
            
            // Create notification for all admins (user_id = 0 means all admins)
            createNotification(
                0, 
                'admin', 
                $title, 
                $message, 
                'info',
                $request_id,
                'pending_request'
            );
        }
    } catch (PDOException $e) {
        error_log("Admin notification error: " . $e->getMessage());
    }
}

// Handle approval/rejection actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['approve_request'])) {
        $request_id = $_POST['request_id'];
        approveRequest($request_id, $pdo);
    } elseif (isset($_POST['reject_request'])) {
        $request_id = $_POST['request_id'];
        rejectRequest($request_id, $pdo);
    } elseif (isset($_POST['bulk_action'])) {
        handleBulkAction($_POST, $pdo);
    }
}

// Function to approve a request
function approveRequest($request_id, $pdo) {
    try {
        // Get the request details
        $stmt = $pdo->prepare("SELECT * FROM pending_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($request) {
            $request_data = json_decode($request['request_data'], true);
            
            // Apply the changes based on action_type
            switch ($request['action_type']) {
                case 'update':
                    applyUpdate($request['target_table'], $request['target_id'], $request_data, $pdo);
                    break;
                case 'create':
                    applyCreate($request['target_table'], $request_data, $pdo);
                    break;
                case 'delete':
                    applyDelete($request['target_table'], $request['target_id'], $pdo);
                    break;
            }
            
            // Update request status
            $update_stmt = $pdo->prepare("
                UPDATE pending_requests 
                SET status = 'approved', 
                    approved_by = ?, 
                    approved_at = NOW() 
                WHERE id = ?
            ");
            $update_stmt->execute([$_SESSION['admin_id'], $request_id]);
            
            // ✅ Send notification to staff
            notifyStaffAboutRequest($request_id, 'approved');
            
            $_SESSION['success_message'] = "Request approved successfully!";
        }
    } catch (Exception $e) {
        error_log("Approve request error: " . $e->getMessage());
        $_SESSION['error_message'] = "Error approving request.";
    }
}

// Function to reject a request
function rejectRequest($request_id, $pdo) {
    try {
        $stmt = $pdo->prepare("
            UPDATE pending_requests 
            SET status = 'rejected', 
                approved_by = ?, 
                approved_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$_SESSION['admin_id'], $request_id]);
        
        // ✅ Send notification to staff
        notifyStaffAboutRequest($request_id, 'rejected');
        
        $_SESSION['success_message'] = "Request rejected successfully!";
    } catch (Exception $e) {
        error_log("Reject request error: " . $e->getMessage());
        $_SESSION['error_message'] = "Error rejecting request.";
    }
}

// Function to handle bulk actions
function handleBulkAction($post_data, $pdo) {
    if (!isset($post_data['selected_requests']) || empty($post_data['selected_requests'])) {
        $_SESSION['error_message'] = "No requests selected!";
        return;
    }
    
    $selected_requests = $post_data['selected_requests'];
    $action = $post_data['bulk_action_type'];
    
    foreach ($selected_requests as $request_id) {
        if ($action === 'approve') {
            approveRequest($request_id, $pdo);
        } elseif ($action === 'reject') {
            rejectRequest($request_id, $pdo);
        }
    }
}

// Helper functions to apply changes
//
// SECURITY: $table / $column values come from stored JSON request_data and are
// interpolated into SQL, so both must be strictly validated:
//   1. Table whitelist (with each table's real primary key).
//   2. Column names must match ^[a-z_][a-z0-9_]*$ AND exist in the target table
//      (verified once per request via INFORMATION_SCHEMA).
$ALLOWED_TABLES = [
    'student'    => 'student_id',
    'candidate'  => 'candidate_id',
    'election'   => 'election_id',
    'positions'  => 'position_id',
    'party'      => 'party_id',
    'institute'  => 'institute_id'
];

function isAllowedTable($table) {
    global $ALLOWED_TABLES;
    return is_string($table) && array_key_exists($table, $ALLOWED_TABLES);
}

function getAllowedPrimaryKey($table) {
    global $ALLOWED_TABLES;
    return $ALLOWED_TABLES[$table] ?? null;
}

/**
 * Validate a column name for a whitelisted table.
 * Returns true only if the name is well-formed and actually exists in the table.
 */
function isAllowedColumn(PDO $pdo, string $table, string $column): bool {
    static $valid_columns = [];

    if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $column)) {
        error_log("pending_requests: rejected malformed column '{$column}' for table '{$table}'");
        return false;
    }

    if (!isset($valid_columns[$table])) {
        $stmt = $pdo->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $stmt->execute([$table]);
        $valid_columns[$table] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    if (!in_array($column, $valid_columns[$table], true)) {
        error_log("pending_requests: rejected unknown column '{$column}' for table '{$table}'");
        return false;
    }

    return true;
}

/** Filter request data down to columns that are safe to interpolate into SQL. */
function filterRequestDataColumns(PDO $pdo, string $table, array $data): array {
    if (!isAllowedTable($table)) {
        error_log("pending_requests: rejected non-whitelisted table '{$table}'");
        return [];
    }
    $filtered = [];
    foreach ($data as $column => $value) {
        if (!is_string($column) || !isAllowedColumn($pdo, $table, $column)) {
            continue;
        }
        $filtered[$column] = $value;
    }
    return $filtered;
}

function applyUpdate($table, $target_id, $data, $pdo) {
    $set_clause = [];
    $params = [];

    if (!isAllowedTable($table)) {
        error_log("pending_requests: applyUpdate rejected non-whitelisted table '{$table}'");
        throw new RuntimeException('Invalid target table.');
    }

    if ($table === 'election') {
        // Ensure user_id points to a valid user record
        $admin_user_id = null;
        if (!empty($_SESSION['admin_id'])) {
            $check = $pdo->prepare("SELECT user_id FROM user WHERE user_id = ?");
            $check->execute([$_SESSION['admin_id']]);
            $admin_user_id = $check->fetchColumn() ?: null;
        }
        if (!$admin_user_id) {
            $admin_user_id = $pdo->query("SELECT user_id FROM user ORDER BY user_id ASC LIMIT 1")->fetchColumn();
        }
        $data['user_id'] = $admin_user_id;
    }

    // Drop any column that is not a real column of the whitelisted table
    $data = filterRequestDataColumns($pdo, $table, is_array($data) ? $data : []);
    if (empty($data)) {
        error_log("pending_requests: applyUpdate has no valid columns for table '{$table}'");
        throw new RuntimeException('No valid columns to update.');
    }

    foreach ($data as $column => $value) {
        $set_clause[] = "`$column` = ?";
        $params[] = $value;
    }
    
    $params[] = $target_id;
    $pk = getAllowedPrimaryKey($table);
    $sql = "UPDATE `$table` SET " . implode(', ', $set_clause) . " WHERE `$pk` = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

function applyCreate($table, $data, $pdo) {
    if (!isAllowedTable($table)) {
        error_log("pending_requests: applyCreate rejected non-whitelisted table '{$table}'");
        throw new RuntimeException('Invalid target table.');
    }

    // Ensure election.user_id uses a valid user table id BEFORE building columns/placeholders
    if ($table === 'election') {
        // If current admin exists in user table, use that; otherwise fallback to first user id
        $admin_user_id = null;
        if (!empty($_SESSION['admin_id'])) {
            $check = $pdo->prepare("SELECT user_id FROM user WHERE user_id = ?");
            $check->execute([$_SESSION['admin_id']]);
            $admin_user_id = $check->fetchColumn() ?: null;
        }
        if (!$admin_user_id) {
            $admin_user_id = $pdo->query("SELECT user_id FROM user ORDER BY user_id ASC LIMIT 1")->fetchColumn();
        }
        $data['user_id'] = $admin_user_id;
    }

    // Drop any column that is not a real column of the whitelisted table
    $data = filterRequestDataColumns($pdo, $table, is_array($data) ? $data : []);
    if (empty($data)) {
        error_log("pending_requests: applyCreate has no valid columns for table '{$table}'");
        throw new RuntimeException('No valid columns to insert.');
    }

    $columns = implode(', ', array_map(function ($c) { return "`$c`"; }, array_keys($data)));
    $placeholders = implode(', ', array_fill(0, count($data), '?'));
    
    $sql = "INSERT INTO `$table` ($columns) VALUES ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($data));
}

function applyDelete($table, $target_id, $pdo) {
    if (!isAllowedTable($table)) {
        error_log("pending_requests: applyDelete rejected non-whitelisted table '{$table}'");
        throw new RuntimeException('Invalid target table.');
    }
    $primary_key = getAllowedPrimaryKey($table);
    $sql = "DELETE FROM `$table` WHERE `$primary_key` = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$target_id]);
}

function getPrimaryKey($table) {
    $primary_keys = [
        'student' => 'student_id',
        'candidate' => 'candidate_id',
        'election' => 'election_id',
        'positions' => 'position_id',
        'party' => 'party_id',
        'institute' => 'institute_id'
    ];
    
    return $primary_keys[$table] ?? 'id';
}

// ✅ Enhanced function to format student data for better display
function formatStudentData($request_data, $target_table) {
    if ($target_table === 'student') {
        $data = json_decode($request_data, true);
        $formatted = "";
        foreach ($data as $key => $value) {
            if ($key !== 'password_hash') { // Don't show password
                $formatted .= "<strong>" . ucfirst(str_replace('_', ' ', $key)) . ":</strong> " . 
                            htmlspecialchars($value) . "<br>";
            }
        }
        return $formatted;
    }
    return json_encode(json_decode($request_data, true), JSON_PRETTY_PRINT);
}

// Fetch pending requests
try {
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? 'pending';
    $type = $_GET['type'] ?? '';
    
    // Build the main query
    $query = "
        SELECT pr.* 
        FROM pending_requests pr
        WHERE 1=1
    ";
    
    $params = [];
    
    if ($status === 'pending') {
        $query .= " AND LOWER(pr.status) = 'pending'";
    } elseif ($status === 'processed') {
        $query .= " AND LOWER(pr.status) IN ('approved', 'rejected')";
    }
    
    if (!empty($type)) {
        $query .= " AND pr.action_type = ?";
        $params[] = $type;
    }
    
    if (!empty($search)) {
        $query .= " AND (pr.target_table LIKE ? OR pr.target_id LIKE ? OR pr.request_data LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $query .= " ORDER BY pr.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $pending_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get counts for filters
    $pending_count = $pdo->query("SELECT COUNT(*) FROM pending_requests WHERE LOWER(status) = 'pending'")->fetchColumn();
    $processed_count = $pdo->query("SELECT COUNT(*) FROM pending_requests WHERE LOWER(status) IN ('approved', 'rejected')")->fetchColumn();
    
} catch (PDOException $e) {
    // If there's an error, set empty values
    $pending_requests = [];
    $pending_count = 0;
    $processed_count = 0;
    $error_message = $e->getMessage();
}

// Helper functions for badge colors
function getActionBadgeColor($action) {
    switch ($action) {
        case 'create': return 'success';
        case 'update': return 'warning';
        case 'delete': return 'danger';
        default: return 'secondary';
    }
}

function getStatusBadgeColor($status) {
    switch ($status) {
        case 'pending': return 'warning';
        case 'approved': return 'success';
        case 'rejected': return 'danger';
        default: return 'secondary';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* [Keep all your existing CSS styles exactly as they were] */
        .dashboard-header {
            margin-bottom: 32px;
            animation: fadeInDown 0.6s ease;
        }

        .dashboard-header h1 {
            font-size: 32px;
            color: #1e293b;
            font-weight: 700;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .dashboard-header p {
            font-size: 16px;
            color: #64748b;
        }

        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            border: 1px solid;
            font-weight: 500;
        }

        .alert-success {
            background: #f0fdf4;
            border-color: #bbf7d0;
            color: #166534;
        }

        .alert-danger {
            background: #fef2f2;
            border-color: #fecaca;
            color: #dc2626;
        }

        .card {
            background: white;
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e2e8f0;
            margin-bottom: 24px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
        }

        .form-select, .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .form-select:focus, .form-control:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            justify-content: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .btn-outline {
            background: transparent;
            border: 2px solid #e2e8f0;
            color: #64748b;
        }

        .btn-outline:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .btn-sm {
            padding: 8px 12px;
            font-size: 12px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .bg-success { background: #dcfce7; color: #166534; }
        .bg-warning { background: #fef3c7; color: #92400e; }
        .bg-danger { background: #fee2e2; color: #991b1b; }
        .bg-secondary { background: #f1f5f9; color: #475569; }

        .table-responsive {
            overflow-x: auto;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
        }

        .table th {
            background: #f8fafc;
            padding: 16px 12px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
            border-bottom: 2px solid #e2e8f0;
        }

        body {
            color: #0f172a;
        }

        .table td {
            padding: 16px 12px;
            border-bottom: 1px solid #f1f5f9;
            color: #0f172a;
            font-size: 14px;
            font-weight: 600;
        }

        .table tbody tr:hover {
            background: #f8fafc;
        }

        .checkbox {
            width: 18px;
            height: 18px;
            border: 2px solid #d1d5db;
            border-radius: 4px;
            cursor: pointer;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        .empty-state h4 {
            font-size: 18px;
            margin-bottom: 8px;
            color: #6b7280;
        }

        .empty-state p {
            font-size: 14px;
            margin: 0;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 10000;
            align-items: center;
            justify-content: center;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }

        .modal-header {
            padding: 24px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-header h5 {
            margin: 0;
            font-size: 20px;
            color: #1e293b;
            flex: 1;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #64748b;
            padding: 4px;
        }

        .modal-close:hover {
            color: #374151;
        }

        .modal-body {
            padding: 24px;
            max-height: 400px;
            overflow-y: auto;
        }

        .modal-footer {
            padding: 24px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 12px;
        }

        .json-display {
            background: #1e293b;
            color: #e2e8f0;
            padding: 20px;
            border-radius: 8px;
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            font-size: 13px;
            line-height: 1.5;
            overflow-x: auto;
            max-height: 300px;
        }

        /* ✅ Enhanced formatted data display */
        .formatted-data {
            background: #f8fafc;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            max-height: 300px;
            overflow-y: auto;
        }

        .formatted-data p {
            margin: 8px 0;
            padding: 4px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .formatted-data strong {
            color: #374151;
            display: inline-block;
            width: 150px;
        }

        .bulk-actions {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .bulk-actions select {
            flex: 1;
            max-width: 200px;
        }

        .bulk-actions .btn {
            min-width: 120px;
        }

        .text-muted, td small, td .badge {
            color: #111827 !important;
            font-size: 12px;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .bulk-actions select {
                max-width: none;
            }
            
            .table-responsive {
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-header">
        <h1><i class="fas fa-clock"></i> Pending Requests</h1>
        <p>Review and manage staff change requests</p>
    </div>

    <!-- Flash Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?= $_SESSION['success_message'] ?>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?= $_SESSION['error_message'] ?>
            <?php unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <!-- Filters and Search -->
    <div class="card">
        <div class="form-grid">
            <form method="GET" style="display: contents;">
                <input type="hidden" name="page" value="pending_requests">
                
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" onchange="this.form.submit()">
                        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending (<?= $pending_count ?>)</option>
                        <option value="processed" <?= $status === 'processed' ? 'selected' : '' ?>>Processed (<?= $processed_count ?>)</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Action Type</label>
                    <select name="type" class="form-select" onchange="this.form.submit()">
                        <option value="">All Types</option>
                        <option value="create" <?= $type === 'create' ? 'selected' : '' ?>>Create</option>
                        <option value="update" <?= $type === 'update' ? 'selected' : '' ?>>Update</option>
                        <option value="delete" <?= $type === 'delete' ? 'selected' : '' ?>>Delete</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Search table or requester..." value="<?= htmlspecialchars($search) ?>">
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Actions -->
    <?php if ($status === 'pending' && count($pending_requests) > 0): ?>
    <div class="bulk-actions">
        <select name="bulk_action_type" class="form-select" form="bulkActionForm" required>
            <option value="">Bulk Actions</option>
            <option value="approve">Approve Selected</option>
            <option value="reject">Reject Selected</option>
        </select>
        <button type="submit" name="bulk_action" class="btn btn-primary" form="bulkActionForm" onclick="return confirmBulkAction()">
            <i class="fas fa-play"></i> Apply
        </button>
        <span class="text-muted">Select requests using checkboxes below</span>
    </div>
    <?php endif; ?>

    <!-- Requests Table -->
    <div class="card">
        <?php if (count($pending_requests) > 0): ?>
            <form method="POST" id="bulkActionForm">
                <?= csrf_field() ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <?php if ($status === 'pending'): ?>
                                <th width="30">
                                    <input type="checkbox" id="selectAll" class="checkbox">
                                </th>
                                <?php endif; ?>
                                <th>ID</th>
                                <th>Requested By</th>
                                <th>Action</th>
                                <th>Target Table</th>
                                <th>Target ID</th>
                                <th>Request Data</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_requests as $request): ?>
                            <tr>
                                <?php if ($status === 'pending'): ?>
                                <td>
                                    <input type="checkbox" name="selected_requests[]" value="<?= $request['id'] ?>" class="checkbox" form="bulkActionForm">
                                </td>
                                <?php endif; ?>
                                <td>#<?= $request['id'] ?></td>
                                <td>
                                    <strong>Staff ID: <?= $request['requested_by'] ?></strong>
                                </td>
                                <td>
                                    <span class="badge bg-<?= getActionBadgeColor($request['action_type']) ?>">
                                        <?= ucfirst($request['action_type']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?= $request['target_table'] ?></span>
                                </td>
                                <td><?= $request['target_id'] ?: 'N/A' ?></td>
                                <td>
                                    <button type="button" class="btn btn-outline btn-sm" 
                                            onclick="viewRequestData(<?= htmlspecialchars(json_encode($request)) ?>)">
                                        <i class="fas fa-eye"></i> View Data
                                    </button>
                                </td>
                                <td>
                                    <span class="badge bg-<?= getStatusBadgeColor($request['status']) ?>">
                                        <?= ucfirst($request['status']) ?>
                                    </span>
                                    <?php if ($request['status'] !== 'pending'): ?>
                                        <br>
                                        <small>By: Admin <?= $request['approved_by'] ?? '' ?></small>
                                        <br>
                                        <small><?= date('M j, Y g:i A', strtotime($request['approved_at'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('M j, Y g:i A', strtotime($request['created_at'])) ?></td>
                                <td>
                                    <?php if ($request['status'] === 'pending'): ?>
                                    <div style="display: flex; gap: 4px;">
                                        <form method="POST" style="display: inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                                            <button type="submit" name="approve_request" class="btn btn-success btn-sm" 
                                                    onclick="return confirm('Are you sure you want to approve this request?')">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <form method="POST" style="display: inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                                            <button type="submit" name="reject_request" class="btn btn-danger btn-sm"
                                                    onclick="return confirm('Are you sure you want to reject this request?')">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    </div>
                                    <?php else: ?>
                                    <span class="text-muted">Processed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h4>No requests found</h4>
                <p>
                    <?= $status === 'pending' ? 'No pending requests at the moment.' : 'No processed requests found.' ?>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Request Data Modal -->
    <div class="modal" id="requestDataModal">
        <div class="modal-content">
            <div class="modal-header">
                <h5>Request Details</h5>
                <button type="button" class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="requestDataContent"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Close</button>
            </div>
        </div>
    </div>

    <script>
    function viewRequestData(request) {
        const requestData = JSON.parse(request.request_data);
        let content;
        
        // Enhanced display for student data
        if (request.target_table === 'student') {
            content = '<div class="formatted-data">';
            for (const [key, value] of Object.entries(requestData)) {
                if (key !== 'password_hash') { // Don't show password
                    const formattedKey = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                    content += `<p><strong>${formattedKey}:</strong> ${value}</p>`;
                }
            }
            content += '</div>';
        } else {
            content = `<div class="json-display">${JSON.stringify(requestData, null, 2)}</div>`;
        }
        
        document.getElementById('requestDataContent').innerHTML = content;
        document.getElementById('requestDataModal').classList.add('show');
    }

    function closeModal() {
        document.getElementById('requestDataModal').classList.remove('show');
    }

    function confirmBulkAction() {
        const selectedCount = document.querySelectorAll('input[name="selected_requests[]"]:checked').length;
        const actionType = document.querySelector('select[name="bulk_action_type"]').value;
        
        if (selectedCount === 0) {
            alert('Please select at least one request.');
            return false;
        }
        
        if (!actionType) {
            alert('Please select a bulk action.');
            return false;
        }
        
        return confirm(`Are you sure you want to ${actionType} ${selectedCount} request(s)?`);
    }

    // Select all checkboxes
    document.addEventListener('DOMContentLoaded', function() {
        const selectAll = document.getElementById('selectAll');
        if (selectAll) {
            selectAll.addEventListener('change', function() {
                const checkboxes = document.querySelectorAll('input[name="selected_requests[]"]');
                checkboxes.forEach(checkbox => {
                    checkbox.checked = selectAll.checked;
                });
            });
        }
        
        // Close modal when clicking outside
        document.getElementById('requestDataModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    });
    </script>
</body>
</html>
