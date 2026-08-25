<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

$current_user_role = $_SESSION['role'] ?? null;
$current_user_id = null;
if ($current_user_role === 'admin' && isset($_SESSION['admin_id'])) {
    $current_user_id = $_SESSION['admin_id'];
} elseif ($current_user_role === 'staff' && isset($_SESSION['staff_id'])) {
    $current_user_id = $_SESSION['staff_id'];
}

function submitPendingRequest(PDO $pdo, $action, $table, $targetId, array $data, $userId) {
    $stmt = $pdo->prepare("INSERT INTO pending_requests (action_type, target_table, target_id, request_data, requested_by, status, created_at) VALUES (:action_type, :target_table, :target_id, :request_data, :requested_by, 'pending', NOW())");
    $stmt->execute([
        'action_type' => $action,
        'target_table' => $table,
        'target_id' => $targetId,
        'request_data' => json_encode($data),
        'requested_by' => $userId
    ]);
}

// Handle Add Party form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_party'])) {
    verify_csrf();
    $name          = $_POST['party_name'];
    $acronym       = $_POST['acronym'];
    $platform_text = $_POST['platform_text'];

    try {
        if ($current_user_role === 'staff') {
            $data = [
                'party_name' => $name,
                'acronym' => $acronym,
                'platform_text' => $platform_text
            ];
            submitPendingRequest($pdo, 'create', 'party', null, $data, $current_user_id);
            echo "<div class='alert success'><i class='fas fa-clock'></i> Party add request submitted for admin approval.</div>";
        } else {
            $stmt = $pdo->prepare("INSERT INTO party (name, acronym, platform_text) 
                                   VALUES (:name, :acronym, :platform_text)");
            $stmt->execute([
                'name'          => $name,
                'acronym'       => $acronym,
                'platform_text' => $platform_text
            ]);
            echo "<div class='alert success'><i class='fas fa-check-circle'></i> Party added successfully!</div>";
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Party name or acronym already exists!</div>";
        } else {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error adding party!</div>";
        }
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    verify_csrf();
    $id = $_GET['delete'];
    try {
        if ($current_user_role === 'staff') {
            submitPendingRequest($pdo, 'delete', 'party', $id, [], $current_user_id);
            echo "<div class='alert success'><i class='fas fa-clock'></i> Party deletion request submitted for admin approval.</div>";
        } else {
            $stmt = $pdo->prepare("DELETE FROM party WHERE party_id = :id");
            $stmt->execute(['id' => $id]);
            echo "<div class='alert success'><i class='fas fa-trash'></i> Party deleted successfully!</div>";
        }
    } catch (PDOException $e) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error deleting party!</div>";
    }
}

// Fetch all parties
$stmt = $pdo->query("SELECT party_id, party_name, acronym, platform_text 
                     FROM party 
                     ORDER BY party_name ASC");
$parties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count parties
$total_parties = count($parties);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
            background: #dc2626;
            padding: 24px 32px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .page-header h1 {
            font-size: 28px;
            color: white;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: #fecaca;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            backdrop-filter: blur(10px);
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(255, 255, 255, 0.2);
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
            padding: 0 32px;
        }

        .stat-card {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.3s ease;
            border-left: 4px solid #dc2626;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            background: #dc2626;
        }

        .stat-content h3 {
            font-size: 28px;
            color: #1f2937;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .stat-content p {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
        }

        /* Form Card */
        .form-card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            margin-bottom: 40px;
            position: relative;
            overflow: hidden;
            margin: 0 32px 40px 32px;
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: #dc2626;
        }

        .form-card h2 {
            font-size: 24px;
            color: #1f2937;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .form-card h2 i {
            color: #dc2626;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            margin-bottom: 24px;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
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

        label i {
            color: #dc2626;
            font-size: 16px;
        }

        input[type="text"],
        textarea {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        textarea {
            min-height: 140px;
            resize: vertical;
            line-height: 1.6;
        }

        input:hover, textarea:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus, textarea:focus {
            border-color: #dc2626;
            outline: none;
            box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1);
            background: #fff;
        }

        .char-counter {
            font-size: 12px;
            color: #6b7280;
            text-align: right;
            margin-top: 4px;
        }

        .submit-btn {
            width: 100%;
            padding: 16px 32px;
            background: #dc2626;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.4);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(220, 38, 38, 0.5);
            background: #b91c1c;
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        /* Parties Grid */
        .parties-section {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow: hidden;
            margin: 0 32px 32px 32px;
        }

        .parties-header {
            padding: 24px 32px;
            background: #dc2626;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .parties-title {
            font-size: 20px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .search-box {
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
        }

        #searchInput {
            padding: 10px 14px 10px 40px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            width: 250px;
            background: white;
        }

        .parties-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 24px;
            padding: 32px;
        }

        .party-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 24px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .party-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: #dc2626;
        }

        .party-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            border-color: #dc2626;
        }

        .party-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .party-icon {
            width: 60px;
            height: 60px;
            background: #dc2626;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 700;
            color: white;
            flex-shrink: 0;
        }

        .party-info h3 {
            font-size: 18px;
            color: #1f2937;
            margin-bottom: 4px;
            font-weight: 700;
        }

        .party-acronym {
            display: inline-block;
            padding: 4px 10px;
            background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
            color: #991b1b;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .party-platform {
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 16px;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .party-actions {
            display: flex;
            gap: 8px;
            padding-top: 16px;
            border-top: 1px solid #f3f4f6;
        }

        .action-btn {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .action-btn.edit {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
        }

        .action-btn.edit:hover {
            background: linear-gradient(135deg, #bfdbfe 0%, #93c5fd 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(59, 130, 246, 0.3);
        }

        .action-btn.delete {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
        }

        .action-btn.delete:hover {
            background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220, 38, 38, 0.3);
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .parties-header {
                flex-direction: column;
                align-items: stretch;
            }

            #searchInput {
                width: 100%;
            }

            .parties-grid {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .stats-grid,
            .form-card,
            .parties-section {
                margin-left: 20px;
                margin-right: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-flag"></i> Party Management</h1>
            <a href="admin_index.php?page=home" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-flag"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_parties ?></h3>
                    <p>Total Parties</p>
                </div>
            </div>
        </div>

        <!-- Add Party Form -->
        <form class="form-card" method="POST">
            <?= csrf_field() ?>
            <h2><i class="fas fa-plus-circle"></i> Add New Party</h2>
            <?php if ($current_user_role === 'staff'): ?>
            <div style="background:#f0f4ff;border:1px solid #c7d2fe;color:#1e3a8a;padding:12px 14px;border-radius:10px;font-weight:600;margin-bottom:16px;display:flex;gap:10px;align-items:flex-start;">
                <i class="fas fa-info-circle" style="margin-top:2px;"></i>
                <span>As a staff member, your party creation requests will be submitted for admin approval. The party will not be added until an admin approves.</span>
            </div>
            <?php endif; ?>
            
            <div class="form-grid">
                <div class="form-group">
                    <label><i class="fas fa-flag"></i> Party Name</label>
                    <input type="text" name="party_name" placeholder="Enter party name" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-font"></i> Acronym</label>
                    <input type="text" name="acronym" placeholder="e.g., DEM, REP" style="text-transform: uppercase;" required>
                </div>

                <div class="form-group full-width">
                    <label><i class="fas fa-file-alt"></i> Party Platform</label>
                    <textarea name="platform_text" id="platform_text" placeholder="Enter the party's platform, mission, and vision..." required></textarea>
                    <div class="char-counter">
                        <span id="charCount">0</span> characters
                    </div>
                </div>
            </div>

            <button type="submit" name="add_party" class="submit-btn">
                <i class="fas fa-plus-circle"></i>
                Add Party
            </button>
        </form>

        <!-- Parties Grid -->
        <div class="parties-section">
            <div class="parties-header">
                <div class="parties-title">
                    <i class="fas fa-list"></i>
                    All Parties
                </div>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search parties...">
                </div>
            </div>

            <?php if (empty($parties)): ?>
                <div class="empty-state">
                    <i class="fas fa-flag"></i>
                    <p>No parties registered yet. Add your first party above!</p>
                </div>
            <?php else: ?>
                <div class="parties-grid" id="partiesGrid">
                    <?php foreach ($parties as $party): ?>
                        <div class="party-card" data-party-name="<?= strtolower(htmlspecialchars($party['party_name'])) ?>" data-party-acronym="<?= strtolower(htmlspecialchars($party['acronym'])) ?>">
                            <div class="party-header">
                                <div class="party-icon">
                                    <?= strtoupper(substr($party['acronym'], 0, 3)) ?>
                                </div>
                                <div class="party-info">
                                    <h3><?= htmlspecialchars($party['party_name']) ?></h3>
                                    <span class="party-acronym"><?= htmlspecialchars($party['acronym']) ?></span>
                                </div>
                            </div>
                            <div class="party-platform">
                                <?= nl2br(htmlspecialchars($party['platform_text'])) ?>
                            </div>
                            <div class="party-actions">
                                <a href="edit_party.php?id=<?= urlencode($party['party_id']) ?>" class="action-btn edit">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <a href="?page=parties&delete=<?= urlencode($party['party_id']) ?>&csrf_token=<?= csrf_token() ?>" 
                                   onclick="return confirm('Are you sure you want to delete this party? This may affect candidates associated with it.')" 
                                   class="action-btn delete">
                                    <i class="fas fa-trash"></i> Delete
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Character counter
        const platformText = document.getElementById('platform_text');
        const charCount = document.getElementById('charCount');

        platformText.addEventListener('input', function() {
            charCount.textContent = this.value.length;
        });

        // Acronym auto-uppercase
        const acronymInput = document.querySelector('input[name="acronym"]');
        acronymInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });

        // Live search
        const searchInput = document.getElementById('searchInput');
        const partiesGrid = document.getElementById('partiesGrid');

        if (searchInput && partiesGrid) {
            searchInput.addEventListener('keyup', function() {
                const search = this.value.toLowerCase();
                const partyCards = partiesGrid.querySelectorAll('.party-card');

                partyCards.forEach(card => {
                    const name = card.getAttribute('data-party-name');
                    const acronym = card.getAttribute('data-party-acronym');

                    if (name.includes(search) || acronym.includes(search)) {
                        card.style.display = '';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        }
    </script>
</body>
</html>
