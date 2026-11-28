<?php
// Start session / hardened bootstrap
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/requests.php';

require_role(['admin']);

// Handle approval/rejection actions (POST-only with CSRF, transactional via lib/requests.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if (isset($_POST['approve_request'])) {
        $result = approve_pending_request($pdo, (int)($_POST['request_id'] ?? 0), $adminId);
        if ($result['ok']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['error'];
        }
    } elseif (isset($_POST['reject_request'])) {
        $result = reject_pending_request($pdo, (int)($_POST['request_id'] ?? 0), $adminId);
        if ($result['ok']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['error'];
        }
    } elseif (isset($_POST['bulk_action'])) {
        $selected = $_POST['selected_requests'] ?? [];
        $bulkType = $_POST['bulk_action_type'] ?? '';
        if (!is_array($selected) || empty($selected)) {
            $_SESSION['error_message'] = 'No requests selected!';
        } else {
            $okCount = 0;
            $errors = [];
            foreach ($selected as $reqId) {
                $res = $bulkType === 'approve'
                    ? approve_pending_request($pdo, (int)$reqId, $adminId)
                    : ($bulkType === 'reject' ? reject_pending_request($pdo, (int)$reqId, $adminId) : ['ok' => false, 'error' => 'Invalid bulk action.']);
                if ($res['ok']) {
                    $okCount++;
                } else {
                    $errors[] = '#' . (int)$reqId . ': ' . ($res['error'] ?? 'Failed');
                }
            }
            if ($okCount > 0) {
                $_SESSION['success_message'] = "{$okCount} request(s) processed successfully.";
            }
            if (!empty($errors)) {
                $_SESSION['error_message'] = implode(' | ', $errors);
            }
        }
    }
}

// Fetch pending requests with requester & approver usernames from `user` table
try {
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? 'pending';
    $type = $_GET['type'] ?? '';
    
    $query = "
        SELECT pr.*,
               req.username AS requester_username,
               app.username AS approver_username
        FROM pending_requests pr
        LEFT JOIN user req ON pr.requested_by = req.user_id
        LEFT JOIN user app ON pr.approved_by = app.user_id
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
        $query .= " AND (pr.target_table LIKE ? OR pr.target_id LIKE ? OR pr.request_data LIKE ? OR req.username LIKE ?)";
        $params[] = "%$search%";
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
            <?= e($_SESSION['success_message']) ?>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?= e($_SESSION['error_message']) ?>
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
            <!-- Standalone bulk form so per-row Approve/Reject forms are NOT nested -->
            <form method="POST" id="bulkActionForm">
                <?= csrf_field() ?>
            </form>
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
                                <input type="checkbox" name="selected_requests[]" value="<?= (int)$request['id'] ?>" class="checkbox" form="bulkActionForm">
                            </td>
                            <?php endif; ?>
                            <td>#<?= (int)$request['id'] ?></td>
                            <td>
                                <strong><?= e($request['requester_username'] ?: ('Staff #' . $request['requested_by'])) ?></strong>
                            </td>
                            <td>
                                <span class="badge bg-<?= e(getActionBadgeColor($request['action_type'])) ?>">
                                    <?= e(ucfirst($request['action_type'])) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-secondary"><?= e($request['target_table']) ?></span>
                            </td>
                            <td><?= e($request['target_id'] ?: 'N/A') ?></td>
                            <td>
                                <button type="button" class="btn btn-outline btn-sm" 
                                        data-request="<?= e(json_encode($request)) ?>"
                                        onclick="viewRequestData(JSON.parse(this.getAttribute('data-request')))">
                                    <i class="fas fa-eye"></i> View Data
                                </button>
                            </td>
                            <td>
                                <span class="badge bg-<?= e(getStatusBadgeColor($request['status'])) ?>">
                                    <?= e(ucfirst($request['status'])) ?>
                                </span>
                                <?php if ($request['status'] !== 'pending'): ?>
                                    <br>
                                    <small>By: <?= e($request['approver_username'] ?: ('Admin #' . ($request['approved_by'] ?? ''))) ?></small>
                                    <br>
                                    <small><?= !empty($request['approved_at']) ? date('M j, Y g:i A', strtotime($request['approved_at'])) : '' ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= date('M j, Y g:i A', strtotime($request['created_at'])) ?></td>
                            <td>
                                <?php if ($request['status'] === 'pending'): ?>
                                <div style="display: flex; gap: 4px;">
                                    <form method="POST" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
                                        <button type="submit" name="approve_request" class="btn btn-success btn-sm" 
                                                onclick="return confirm('Are you sure you want to approve this request?')">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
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
    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function viewRequestData(request) {
        let requestData = {};
        try {
            requestData = JSON.parse(request.request_data || '{}') || {};
        } catch (err) {
            requestData = {};
        }
        let content;
        
        // Enhanced display for student data (all values safely HTML-escaped)
        if (request.target_table === 'student') {
            content = '<div class="formatted-data">';
            for (const [key, value] of Object.entries(requestData)) {
                if (key !== 'password_hash') {
                    const formattedKey = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                    content += `<p><strong>${escapeHtml(formattedKey)}:</strong> ${escapeHtml(value)}</p>`;
                }
            }
            content += '</div>';
        } else {
            const sanitized = Object.fromEntries(
                Object.entries(requestData).filter(([k]) => k !== 'password_hash')
            );
            content = `<div class="json-display">${escapeHtml(JSON.stringify(sanitized, null, 2))}</div>`;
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
