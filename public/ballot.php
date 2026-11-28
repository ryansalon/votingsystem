<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

// Handle search filter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$whereClause = '';
$params = [];

if (!empty($search)) {
    $whereClause = "WHERE e.name LIKE :search";
    $params[':search'] = "%$search%";
}

// Pagination setup (use `bp` when embedded in admin/staff shell whose `page` param is non-numeric)
$limit = 10;
$isEmbedded = isset($_GET['page']) && !is_numeric($_GET['page']);
$page = $isEmbedded
    ? max(1, (int)($_GET['bp'] ?? 1))
    : max(1, (int)($_GET['bp'] ?? ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $limit;

// Get total number of ballots for pagination (vote secrecy: no student identity selected)
$countSql = "SELECT COUNT(*) FROM ballot b 
             JOIN election e ON b.election_id = e.election_id 
             $whereClause";
             
$countStmt = $pdo->prepare($countSql);
if (!empty($search)) {
    $countStmt->bindValue(':search', "%$search%");
}
$countStmt->execute();
$totalBallots = (int)$countStmt->fetchColumn();
$totalPages = (int)ceil($totalBallots / $limit);

// Ensure page is within valid range
if ($page > $totalPages && $totalPages > 0) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

// Get anonymized ballot records with pagination (vote secrecy: student_id is never exposed)
$sql = "SELECT b.ballot_id, b.submitted_at, b.signature_hash, 
               e.name AS election_name, e.election_id
        FROM ballot b 
        JOIN election e ON b.election_id = e.election_id 
        $whereClause
        ORDER BY b.submitted_at DESC 
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$ballots = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle export to CSV (vote secrecy: no student_id; CSV formula injection neutralized)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="ballot_records_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Ballot ID', 'Election Name', 'Date Submitted', 'Signature Hash']);
    
    $exportSql = "SELECT b.ballot_id, e.name AS election_name, 
                  b.submitted_at, b.signature_hash
                  FROM ballot b 
                  JOIN election e ON b.election_id = e.election_id 
                  $whereClause
                  ORDER BY b.submitted_at DESC";
    
    $exportStmt = $pdo->prepare($exportSql);
    if (!empty($search)) {
        $exportStmt->bindValue(':search', "%$search%");
    }
    $exportStmt->execute();
    
    while ($row = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            csv_safe_cell($row['ballot_id']),
            csv_safe_cell($row['election_name']),
            csv_safe_cell($row['submitted_at']),
            csv_safe_cell($row['signature_hash']),
        ]);
    }
    fclose($output);
    exit;
}

$dashboardUrl = app_url((($_SESSION['role'] ?? '') === 'admin' ? 'admin/admin_index.php' : 'staff_index.php') . '?page=home');
$resetUrl = $isEmbedded ? '?page=ballot' : app_url('ballot.php');
// Always hit standalone ballot.php for CSV so dashboard HTML never precedes CSV headers
$exportUrl = app_url('ballot.php?export=csv') . (!empty($search) ? '&search=' . urlencode($search) : '');
$pageParamPrefix = $isEmbedded ? '?page=ballot&bp=' : '?bp=';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ballot Records - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            padding: 0;
        }

        .container {
            max-width: 100%;
            margin: 0;
        }

        /* Alerts */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .alert.success {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid #059669;
        }
        .alert.danger {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid #dc2626;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header */
        .page-header {
            background: #0d9488;
            padding: 24px 32px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3);
        }

        .page-header h1 {
            font-size: 28px;
            color: white;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-actions {
            display: flex;
            gap: 16px;
            align-items: center;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            font-size: 14px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .btn-primary {
            background: #0d9488;
            color: #fff;
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.4);
        }

        .btn-success {
            background: #059669;
            color: #fff;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.4);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
            border: 2px solid rgba(255, 255, 255, 0.3);
            backdrop-filter: blur(10px);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.2);
        }

        .btn-primary:hover {
            background: #0f766e;
        }

        .btn-success:hover {
            background: #047857;
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* Search Card */
        .search-card {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            margin-bottom: 32px;
            position: relative;
            overflow: hidden;
            margin: 0 32px 32px 32px;
        }

        .search-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: #0d9488;
        }

        .search-card h3 {
            font-size: 20px;
            color: #1f2937;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .search-form {
            display: grid;
            grid-template-columns: 1fr auto auto;
            gap: 16px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        label {
            font-weight: 600;
            display: block;
            margin-bottom: 8px;
            color: #374151;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        input[type="text"] {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        input[type="text"]:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input[type="text"]:focus {
            border-color: #0d9488;
            outline: none;
            box-shadow: 0 0 0 4px rgba(13, 148, 136, 0.1);
            background: #fff;
        }

        /* Ballot List Card */
        .list-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow: hidden;
            margin-bottom: 32px;
            margin: 0 32px 32px 32px;
        }

        .list-header {
            padding: 24px 32px;
            background: #0d9488;
            color: white;
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .list-header h2 {
            margin: 0;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .ballot-count {
            background: rgba(255,255,255,0.2);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            backdrop-filter: blur(10px);
        }

        .ballot-table {
            width: 100%;
            border-collapse: collapse;
        }

        .ballot-table th {
            background: #f8fafc;
            padding: 20px 16px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .ballot-table td {
            padding: 20px 16px;
            border-bottom: 1px solid #f3f4f6;
            color: #4b5563;
            font-size: 14px;
        }

        .ballot-table tr {
            transition: all 0.3s ease;
        }

        .ballot-table tr:hover {
            background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .signature-hash {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            color: #6b7280;
            word-break: break-all;
            max-width: 200px;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
        }

        .action-btn.info {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
        }

        .action-btn.info:hover {
            background: linear-gradient(135deg, #bfdbfe 0%, #93c5fd 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(59, 130, 246, 0.3);
        }

        .empty-state {
            padding: 80px 20px;
            text-align: center;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }

        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 8px;
            color: #6b7280;
        }

        .empty-state p {
            font-size: 14px;
            color: #9ca3af;
        }

        /* Pagination */
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 24px 32px;
            background: #f8fafc;
            border-top: 1px solid #e5e7eb;
        }

        .pagination-info {
            font-size: 14px;
            color: #6b7280;
            font-weight: 500;
        }

        .pagination {
            display: flex;
            gap: 8px;
            margin: 0;
        }

        .page-item .page-link {
            padding: 8px 16px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            color: #374151;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.2s ease;
        }

        .page-item.active .page-link {
            background: #0d9488;
            border-color: #0d9488;
            color: white;
        }

        .page-item:not(.active) .page-link:hover {
            background: #f3f4f6;
            border-color: #d1d5db;
        }

        .page-item.disabled .page-link {
            color: #9ca3af;
            background: #f9fafb;
            cursor: not-allowed;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .header-actions {
                justify-content: stretch;
            }

            .btn {
                flex: 1;
                justify-content: center;
            }

            .search-form {
                grid-template-columns: 1fr;
            }

            .ballot-table {
                display: block;
                overflow-x: auto;
            }

            .pagination-container {
                flex-direction: column;
                gap: 16px;
                text-align: center;
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }

            .search-card,
            .list-card {
                margin-left: 20px;
                margin-right: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>
                <i class="fas fa-vote-yea"></i>
                Ballot Records
            </h1>
            <div class="header-actions">
                <a href="<?= e($exportUrl) ?>" class="btn btn-success">
                    <i class="fas fa-file-csv"></i>
                    Export CSV
                </a>
                <a href="<?= e($dashboardUrl) ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i>
                    Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Search Card -->
        <div class="search-card">
            <h3><i class="fas fa-search"></i> Search Ballots</h3>
            <form method="GET" class="search-form">
                <?php if ($isEmbedded): ?>
                    <input type="hidden" name="page" value="ballot">
                <?php endif; ?>
                <div class="form-group">
                    <label><i class="fas fa-filter"></i> Search by Election Name</label>
                    <input type="text" name="search" placeholder="Enter election name..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                    Search
                </button>
                <a href="<?= e($resetUrl) ?>" class="btn btn-secondary">
                    <i class="fas fa-redo"></i>
                    Reset
                </a>
            </form>
        </div>

        <!-- Ballot List Card -->
        <div class="list-card">
            <div class="list-header">
                <h2>
                    <i class="fas fa-list"></i>
                    Submitted Ballots
                    <?php if (!empty($search)): ?>
                        <span class="ballot-count">Filtered Results</span>
                    <?php endif; ?>
                </h2>
                <div class="ballot-count">
                    <?php echo count($ballots); ?> of <?php echo $totalBallots; ?> ballots
                </div>
            </div>

            <?php if (count($ballots) > 0): ?>
                <div class="table-responsive">
                    <table class="ballot-table">
                        <thead>
                            <tr>
                                <th>Ballot ID</th>
                                <th>Election Name</th>
                                <th>Date &amp; Time Submitted</th>
                                <th>Signature Hash</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ballots as $ballot): ?>
                                <tr>
                                    <td><strong>#<?php echo htmlspecialchars((string)$ballot['ballot_id']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($ballot['election_name']); ?></td>
                                    <td><?php echo date('M j, Y g:i A', strtotime($ballot['submitted_at'])); ?></td>
                                    <td class="signature-hash"><?php echo htmlspecialchars($ballot['signature_hash']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination-container">
                        <div class="pagination-info">
                            Page <?php echo $page; ?> of <?php echo $totalPages; ?>
                        </div>
                        <nav>
                            <ul class="pagination">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?= e($pageParamPrefix . max(1, $page - 1) . (!empty($search) ? '&search=' . urlencode($search) : '')) ?>">
                                        Previous
                                    </a>
                                </li>
                                
                                <?php 
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?= e($pageParamPrefix . $i . (!empty($search) ? '&search=' . urlencode($search) : '')) ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?= e($pageParamPrefix . min($totalPages, $page + 1) . (!empty($search) ? '&search=' . urlencode($search) : '')) ?>">
                                        Next
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No ballots submitted yet</h3>
                    <p>There are no ballot records to display.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
