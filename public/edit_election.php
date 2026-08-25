<?php
require_once __DIR__ . '/../config/bootstrap.php';

require_role(['admin', 'staff']);

// Fix any NULL status values in the database
try {
    $fix_stmt = $pdo->prepare("UPDATE election SET status = 'inactive' WHERE status IS NULL");
    $fix_stmt->execute();
    $fixed_count = $fix_stmt->rowCount();
    if ($fixed_count > 0) {
        error_log("Fixed {$fixed_count} elections with NULL status");
    }
} catch (PDOException $e) {
    error_log("Fix NULL status error: " . $e->getMessage());
}

// Function to check for overlapping elections
function hasOverlappingElection($pdo, $start_at, $end_at, $exclude_election_id = null) {
    try {
        $sql = "
            SELECT COUNT(*) 
            FROM election 
            WHERE (
                (start_at <= ? AND end_at >= ?) OR  -- New election starts during existing election
                (start_at <= ? AND end_at >= ?) OR  -- New election ends during existing election
                (start_at >= ? AND end_at <= ?)     -- New election completely within existing election
            )
        ";
        
        $params = [$start_at, $start_at, $end_at, $end_at, $start_at, $end_at];
        
        if ($exclude_election_id) {
            $sql .= " AND election_id != ?";
            $params[] = $exclude_election_id;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        error_log("Check overlapping election error: " . $e->getMessage());
        return false;
    }
}

// Handle Edit Election form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_election'])) {
    verify_csrf();
    $election_id = $_POST['election_id'];
    $name = trim($_POST['election_name']);
    $start_at = $_POST['start_at'];
    $end_at = $_POST['end_at'];
    $status = $_POST['status'];
    
    $admin_username = $_SESSION['admin_username'] ?? 'Unknown Admin';

    // Validate inputs
    if (empty($name) || empty($start_at) || empty($end_at)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Please fill in all required fields!</div>";
    } else {
        // Validate dates
        $start_timestamp = strtotime($start_at);
        $end_timestamp = strtotime($end_at);
        
        if ($end_timestamp <= $start_timestamp) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> End date must be after start date!</div>";
        } else {
            // Check for overlapping elections (excluding current election)
            if (hasOverlappingElection($pdo, $start_at, $end_at, $election_id)) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Another election already exists during the selected date and time range! Please choose a different time period.</div>";
            } else {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE election 
                        SET name = :name, 
                            start_at = :start_at, 
                            end_at = :end_at, 
                            status = :status
                        WHERE election_id = :election_id
                    ");
                    $stmt->execute([
                        'name' => $name,
                        'start_at' => $start_at,
                        'end_at' => $end_at,
                        'status' => $status,
                        'election_id' => $election_id
                    ]);

                    echo "<div class='alert success'><i class='fas fa-check-circle'></i> Election updated successfully by {$admin_username}!</div>";
                    
                    // Refresh election data after successful update
                    $stmt = $pdo->prepare("
                        SELECT election_id, name, start_at, end_at, status, user_id
                        FROM election 
                        WHERE election_id = ?
                    ");
                    $stmt->execute([$election_id]);
                    $election = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                } catch (PDOException $e) {
                    error_log("Update election error: " . $e->getMessage());
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
                }
            }
        }
    }
}

// Get election data for editing
$election = null;
if (isset($_GET['id'])) {
    $election_id = $_GET['id'];
    
    // Validate election ID
    if (!is_numeric($election_id) || $election_id <= 0) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Invalid election ID!</div>";
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT election_id, name, start_at, end_at, status, user_id
                FROM election 
                WHERE election_id = ?
            ");
            $stmt->execute([$election_id]);
            $election = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // If status is NULL, set a default value for display
            if ($election && $election['status'] === null) {
                $election['status'] = 'inactive';
            }
            
            if (!$election) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Election not found!</div>";
            }
        } catch (PDOException $e) {
            error_log("Edit election error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error loading election data!</div>";
        }
    }
} else {
    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> No election ID specified!</div>";
}

// Don't redirect immediately, show error message first
if (!$election) {
    echo "<script>setTimeout(function() { window.location.href = 'admin_index.php?page=elections&error=not_found'; }, 3000);</script>";
}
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 30px 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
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
        .alert.warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border-left: 4px solid #d97706;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header */
        .page-header {
            background: white;
            padding: 24px 32px;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .page-header h1 {
            font-size: 28px;
            color: #1f2937;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: #667eea;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(102, 126, 234, 0.5);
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
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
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
            color: #667eea;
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
            color: #667eea;
            font-size: 16px;
        }

        input[type="text"],
        input[type="datetime-local"],
        select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        input:hover, select:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus, select:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            background: #fff;
        }

        .submit-btn {
            width: 100%;
            padding: 16px 32px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.5);
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        .cancel-btn {
            width: 100%;
            padding: 16px 32px;
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
            transition: all 0.3s ease;
            margin-top: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }

        .cancel-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(107, 114, 128, 0.5);
        }

        .button-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        /* Election Info Preview */
        .info-preview {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            border-left: 6px solid #0ea5e9;
        }

        .info-preview h3 {
            font-size: 18px;
            font-weight: 700;
            color: #0369a1;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .preview-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #475569;
            font-size: 14px;
        }

        .preview-item strong {
            color: #1e40af;
            font-weight: 600;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
        }
        .status-inactive {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            color: #374151;
        }

        /* Duplicate Warning */
        .duplicate-warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 2px solid #d97706;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #92400e;
            font-weight: 500;
        }

        .duplicate-warning i {
            color: #d97706;
            font-size: 18px;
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

            .button-group {
                grid-template-columns: 1fr;
            }

            .preview-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-edit"></i> Edit Election</h1>
            <a href="admin_index.php?page=elections" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Elections
            </a>
        </div>

        <!-- Duplicate Election Warning -->
        <div class="duplicate-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>Important:</strong> The system will prevent duplicate elections. 
                You cannot schedule an election that overlaps with existing election dates and times.
            </div>
        </div>

        <?php if ($election): ?>
        <form class="form-card" method="POST" id="editElectionForm">
            <?= csrf_field() ?>
            <h2><i class="fas fa-edit"></i> Edit Election Information</h2>
            
            <input type="hidden" name="election_id" value="<?= $election['election_id'] ?>">

            <!-- Election Info Preview -->
            <div class="info-preview">
                <h3><i class="fas fa-info-circle"></i> Current Election Information</h3>
                <div class="preview-grid">
                    <div class="preview-item">
                        <i class="fas fa-vote-yea"></i>
                        <span><strong>Election ID:</strong> #<?= htmlspecialchars($election['election_id']) ?></span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span><strong>Start:</strong> <?= date('M j, Y g:i A', strtotime($election['start_at'])) ?></span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-calendar-times"></i>
                        <span><strong>End:</strong> <?= date('M j, Y g:i A', strtotime($election['end_at'])) ?></span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-toggle-on"></i>
                        <span><strong>Status:</strong> 
                            <span class="status-badge status-<?= $election['status'] ?>">
                                <?= ucfirst($election['status']) ?>
                            </span>
                        </span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-user"></i>
                        <span><strong>Created by User ID:</strong> <?= htmlspecialchars($election['user_id']) ?></span>
                    </div>
                </div>
            </div>
            
            <div class="form-grid">
                <div class="form-group full-width">
                    <label><i class="fas fa-vote-yea"></i> Election Name</label>
                    <input type="text" name="election_name" placeholder="Enter election name" 
                           value="<?= htmlspecialchars($election['name']) ?>" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-calendar-alt"></i> Start Date & Time</label>
                    <input type="datetime-local" name="start_at" id="start_at"
                           value="<?= date('Y-m-d\TH:i', strtotime($election['start_at'])) ?>" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-calendar-times"></i> End Date & Time</label>
                    <input type="datetime-local" name="end_at" id="end_at"
                           value="<?= date('Y-m-d\TH:i', strtotime($election['end_at'])) ?>" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-toggle-on"></i> Status</label>
                    <select name="status" required>
                        <option value="active" <?= $election['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $election['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="button-group">
                <button type="submit" name="edit_election" class="submit-btn" id="submitBtn">
                    <i class="fas fa-save"></i>
                    Update Election
                </button>
                <a href="admin_index.php?page=elections" class="cancel-btn">
                    <i class="fas fa-times"></i>
                    Cancel
                </a>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <script>
        // Form validation
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const startAt = new Date(document.querySelector('input[name="start_at"]').value);
            const endAt = new Date(document.querySelector('input[name="end_at"]').value);
            
            if (endAt <= startAt) {
                e.preventDefault();
                alert('End date must be after start date.');
                return false;
            }

            const electionName = document.querySelector('input[name="election_name"]').value.trim();
            if (electionName.length < 3) {
                e.preventDefault();
                alert('Election name must be at least 3 characters long.');
                return false;
            }
        });

        // Real-time date validation
        const startInput = document.querySelector('input[name="start_at"]');
        const endInput = document.querySelector('input[name="end_at"]');

        if (startInput && endInput) {
            startInput.addEventListener('change', function() {
                const startDate = new Date(this.value);
                const endDate = new Date(endInput.value);
                
                if (endDate <= startDate) {
                    endInput.value = '';
                    alert('Please select an end date after the start date.');
                }
            });

            endInput.addEventListener('change', function() {
                const startDate = new Date(startInput.value);
                const endDate = new Date(this.value);
                
                if (endDate <= startDate) {
                    this.value = '';
                    alert('End date must be after start date.');
                }
            });
        }

        // Check for duplicate elections before form submission (optional enhancement)
        document.getElementById('editElectionForm')?.addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking for duplicates...';
            
            // Small delay to show the loading state
            setTimeout(() => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-save"></i> Update Election';
            }, 1000);
        });

        // Show current time in local timezone for reference
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            console.log('Current server time (local):', now.toLocaleString());
            
            // Update form values if election data was refreshed after successful update
            <?php if ($election && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_election'])): ?>
                // Scroll to top to show success message
                window.scrollTo(0, 0);
            <?php endif; ?>
        });
    </script>
</body>
</html>
