
<?php
require_once __DIR__ . '/../config/connect.php';

// Set timezone to avoid time issues
date_default_timezone_set('Asia/Manila'); // Change to your timezone

// Function to automatically update election status based on dates
function updateElectionStatus($pdo) {
    $now = date('Y-m-d H:i:s');
    
    // Update elections that should be active (current time between start and end)
    $stmt = $pdo->prepare("
        UPDATE election 
        SET status = 'active' 
        WHERE start_at <= ? AND end_at >= ? AND status != 'active'
    ");
    $stmt->execute([$now, $now]);
    
    // Update elections that should be inactive (current time after end)
    $stmt = $pdo->prepare("
        UPDATE election 
        SET status = 'inactive' 
        WHERE end_at < ? AND status = 'active'
    ");
    $stmt->execute([$now]);
}

// Update election status automatically
updateElectionStatus($pdo);

// Handle Add Election form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_election'])) {
    $name = $_POST['election_name'];
    $start_at = $_POST['start_at'];
    $end_at = $_POST['end_at'];
    $user_id = $_POST['user_id'];

    // Determine initial status based on dates
    $now = date('Y-m-d H:i:s');
    
    // For new elections, always set as 'inactive' (which will display as 'upcoming' if start date is in future)
    // The automatic status update will change it to 'active' when the time comes
    $status = 'inactive';

    try {
        $stmt = $pdo->prepare("INSERT INTO election (name, start_at, end_at, status, user_id) 
                               VALUES (:name, :start_at, :end_at, :status, :user_id)");
        $stmt->execute([
            'name' => $name,
            'start_at' => $start_at,
            'end_at' => $end_at,
            'status' => $status,
            'user_id' => $user_id
        ]);
        echo "<div class='alert success'><i class='fas fa-check-circle'></i> Election added successfully!</div>";
    } catch (PDOException $e) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error adding election: " . $e->getMessage() . "</div>";
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM election WHERE election_id = :id");
        $stmt->execute(['id' => $id]);
        echo "<div class='alert success'><i class='fas fa-trash'></i> Election deleted successfully!</div>";
    } catch (PDOException $e) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error deleting election!</div>";
    }
}

// Handle Status Update - Only for manual override if needed
if (isset($_GET['toggle_status'])) {
    $id = $_GET['toggle_status'];
    try {
        // Get current status
        $stmt = $pdo->prepare("SELECT status FROM election WHERE election_id = :id");
        $stmt->execute(['id' => $id]);
        $current_status = $stmt->fetchColumn();
        
        // Toggle status
        $new_status = ($current_status == 'active') ? 'inactive' : 'active';
        
        $stmt = $pdo->prepare("UPDATE election SET status = :status WHERE election_id = :id");
        $stmt->execute(['status' => $new_status, 'id' => $id]);
        
        echo "<div class='alert success'><i class='fas fa-sync-alt'></i> Election status manually updated! Note: Status will auto-update based on dates.</div>";
    } catch (PDOException $e) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error updating election status!</div>";
    }
}

// Handle Start Election Immediately
if (isset($_GET['start_immediately'])) {
    $id = $_GET['start_immediately'];
    try {
        $now = date('Y-m-d H:i:s');
        
        // Get the election to check if it's upcoming
        $stmt = $pdo->prepare("SELECT start_at, end_at FROM election WHERE election_id = :id");
        $stmt->execute(['id' => $id]);
        $election = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($election) {
            $end_time = strtotime($election['end_at']);
            $current_time = time();
            
            // Only allow starting immediately if the election hasn't ended yet
            if ($current_time < $end_time) {
                // Update the election to start now and set as active
                $stmt = $pdo->prepare("UPDATE election SET start_at = :start_at, status = 'active' WHERE election_id = :id");
                $stmt->execute([
                    'start_at' => $now,
                    'id' => $id
                ]);
                
                echo "<div class='alert success'><i class='fas fa-play-circle'></i> Election started immediately and is now active!</div>";
            } else {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Cannot start election - it has already ended.</div>";
            }
        }
    } catch (PDOException $e) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error starting election: " . $e->getMessage() . "</div>";
    }
}

// Fetch all elections
$stmt = $pdo->query("SELECT election_id, name, start_at, end_at, status, user_id 
                     FROM election 
                     ORDER BY start_at DESC");
$elections = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count elections by status - USING THE SAME LOGIC AS AUTO-UPDATE FUNCTION
$total_elections = count($elections);
$active_elections = 0;
$upcoming_elections = 0;
$completed_elections = 0;

foreach ($elections as $election) {
    $now = date('Y-m-d H:i:s');
    $start = $election['start_at'];
    $end = $election['end_at'];
    
    // Use the exact same logic as the auto-update function
    if ($now >= $start && $now <= $end) {
        $active_elections++;
    } elseif ($now < $start) {
        $upcoming_elections++;
    } else {
        $completed_elections++;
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

        /* Auto Status Info */
        .auto-status-info {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
            padding: 16px 20px;
            border-radius: 12px;
            margin: 0 32px 24px 32px;
            border-left: 4px solid #1e40af;
            font-size: 14px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .auto-status-info i {
            margin-right: 8px;
            font-size: 16px;
        }

        /* Header */
        .page-header {
            background: #1e40af;
            padding: 24px 32px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(30, 64, 175, 0.3);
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
            color: #93c5fd;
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
            border-left: 4px solid #1e40af;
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
        }

        .stat-icon.total {
            background: #1e40af;
        }
        .stat-icon.active {
            background: #059669;
        }
        .stat-icon.upcoming {
            background: #d97706;
        }
        .stat-icon.completed {
            background: #6b7280;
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
            background: #1e40af;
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
            color: #1e40af;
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
            color: #1e40af;
            font-size: 16px;
        }

        input[type="text"],
        input[type="datetime-local"],
        input[type="number"],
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
            border-color: #1e40af;
            outline: none;
            box-shadow: 0 0 0 4px rgba(30, 64, 175, 0.1);
            background: #fff;
        }

        .submit-btn {
            width: 100%;
            padding: 16px 32px;
            background: #1e40af;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.4);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.5);
            background: #1e3a8a;
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        /* Date Input with Save Button */
        .date-input-group {
            position: relative;
        }

        .date-save-btn {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            background: #10b981;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: none;
            align-items: center;
            gap: 4px;
        }

        .date-save-btn:hover {
            background: #059669;
            transform: translateY(-50%) scale(1.05);
        }

        .date-save-btn.show {
            display: flex;
        }

        /* Elections Grid */
        .elections-section {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow: hidden;
            margin: 0 32px 32px 32px;
        }

        .elections-header {
            padding: 24px 32px;
            background: #1e40af;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .elections-title {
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

        .elections-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 24px;
            padding: 32px;
        }

        .election-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 24px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .election-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .election-card.active::before {
            background: #059669;
        }
        .election-card.upcoming::before {
            background: #d97706;
        }
        .election-card.completed::before {
            background: #6b7280;
        }

        .election-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            border-color: #1e40af;
        }

        .election-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .election-title {
            font-size: 18px;
            color: #1f2937;
            font-weight: 700;
        }

        .election-status {
            display: inline-block;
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
        .status-upcoming {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
        }
        .status-completed {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            color: #374151;
        }

        .election-details {
            margin-bottom: 20px;
        }

        .election-detail {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
            color: #6b7280;
            font-size: 14px;
        }

        .election-detail i {
            width: 16px;
            color: #1e40af;
        }

        .election-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            padding-top: 16px;
            border-top: 1px solid #f3f4f6;
        }

        .election-actions.three-buttons {
            grid-template-columns: 1fr 1fr;
        }

        .election-actions.three-buttons .action-btn:last-child {
            grid-column: 1 / -1;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
            text-align: center;
            white-space: nowrap;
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

        .action-btn.toggle {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            color: #166534;
        }

        .action-btn.toggle:hover {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(34, 197, 94, 0.3);
        }

        .action-btn.start-now {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            color: #166534;
        }

        .action-btn.start-now:hover {
            background: linear-gradient(135deg, #bbf7d0 0%, #86efac 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(34, 197, 94, 0.3);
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

            .elections-header {
                flex-direction: column;
                align-items: stretch;
            }

            #searchInput {
                width: 100%;
            }

            .elections-grid {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .stats-grid,
            .form-card,
            .elections-section,
            .auto-status-info {
                margin-left: 20px;
                margin-right: 20px;
            }

            .date-save-btn {
                position: static;
                transform: none;
                margin-top: 8px;
                width: 100%;
            }

            .election-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-vote-yea"></i> Election Management</h1>
            <a href="admin_index.php?page=home" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <!-- Auto Status Info -->
        <div class="auto-status-info">
            <i class="fas fa-info-circle"></i>
            <strong>Automatic Status Update:</strong> Election status automatically changes to "active" when current date is between start and end dates, and "completed" after end date. New elections are "upcoming" until they start.
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-vote-yea"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_elections ?></h3>
                    <p>Total Elections</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon active">
                    <i class="fas fa-play-circle"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $active_elections ?></h3>
                    <p>Active Elections</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon upcoming">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $upcoming_elections ?></h3>
                    <p>Upcoming Elections</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon completed">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $completed_elections ?></h3>
                    <p>Completed Elections</p>
                </div>
            </div>
        </div>

        <!-- Add Election Form -->
        <form class="form-card" method="POST">
            <h2><i class="fas fa-plus-circle"></i> Create New Election</h2>
            
            <div class="form-grid">
                <div class="form-group full-width">
                    <label><i class="fas fa-vote-yea"></i> Election Name</label>
                    <input type="text" name="election_name" placeholder="Enter election name" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-calendar-alt"></i> Start Date & Time</label>
                    <div class="date-input-group">
                        <input type="datetime-local" name="start_at" id="start_at" required>
                        <button type="button" class="date-save-btn" id="saveStartBtn">
                            <i class="fas fa-check"></i> Save
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-calendar-times"></i> End Date & Time</label>
                    <div class="date-input-group">
                        <input type="datetime-local" name="end_at" id="end_at" required>
                        <button type="button" class="date-save-btn" id="saveEndBtn">
                            <i class="fas fa-check"></i> Save
                        </button>
                    </div>
                </div>

                <!-- Removed manual status selection since it's now automatic -->
                <div class="form-group">
                    <label><i class="fas fa-user"></i> User ID</label>
                    <input type="text" name="user_id" placeholder="Enter user ID" required>
                </div>
            </div>

            <button type="submit" name="add_election" class="submit-btn">
                <i class="fas fa-plus-circle"></i>
                Create Election
            </button>
        </form>

        <!-- Elections Grid -->
        <div class="elections-section">
            <div class="elections-header">
                <div class="elections-title">
                    <i class="fas fa-list"></i>
                    All Elections
                </div>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search elections...">
                </div>
            </div>

            <?php if (empty($elections)): ?>
                <div class="empty-state">
                    <i class="fas fa-vote-yea"></i>
                    <p>No elections created yet. Create your first election above!</p>
                </div>
            <?php else: ?>
                <div class="elections-grid" id="electionsGrid">
                    <?php foreach ($elections as $election): 
                        $now = date('Y-m-d H:i:s');
                        $start = $election['start_at'];
                        $end = $election['end_at'];
                        
                        // Use the exact same logic as the auto-update function
                        if ($now >= $start && $now <= $end) {
                            $status_class = "active";
                            $status_text = "Active";
                            $can_start_now = false;
                            $button_count = 3; // Edit, Force Status, Delete
                        } elseif ($now < $start) {
                            $status_class = "upcoming";
                            $status_text = "Upcoming";
                            $can_start_now = true;
                            $button_count = 4; // Edit, Force Status, Start Now, Delete
                        } else {
                            $status_class = "completed";
                            $status_text = "Completed";
                            $can_start_now = false;
                            $button_count = 3; // Edit, Force Status, Delete
                        }
                    ?>
                        <div class="election-card <?= $status_class ?>" data-election-name="<?= strtolower(htmlspecialchars($election['name'])) ?>">
                            <div class="election-header">
                                <div class="election-title"><?= htmlspecialchars($election['name']) ?></div>
                                <span class="election-status status-<?= $status_class ?>"><?= $status_text ?></span>
                            </div>
                            <div class="election-details">
                                <div class="election-detail">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span>Starts: <?= date('M j, Y g:i A', strtotime($election['start_at'])) ?></span>
                                </div>
                                <div class="election-detail">
                                    <i class="fas fa-calendar-times"></i>
                                    <span>Ends: <?= date('M j, Y g:i A', strtotime($election['end_at'])) ?></span>
                                </div>
                                <div class="election-detail">
                                    <i class="fas fa-toggle-on"></i>
                                    <span>DB Status: 
                                        <span style="color: <?= $election['status'] == 'active' ? '#059669' : '#6b7280' ?>; font-weight: 600;">
                                            <?= ucfirst($election['status']) ?>
                                        </span>
                                    </span>
                                </div>
                                <div class="election-detail">
                                    <i class="fas fa-user"></i>
                                    <span>Created by: User #<?= htmlspecialchars($election['user_id']) ?></span>
                                </div>
                            </div>
                            <div class="election-actions <?= $button_count == 3 ? 'three-buttons' : '' ?>">
                                <a href="edit_election.php?id=<?= urlencode($election['election_id']) ?>" class="action-btn edit">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <!-- Manual override option -->
                                <a href="?page=elections&toggle_status=<?= urlencode($election['election_id']) ?>" 
                                   class="action-btn toggle" 
                                   title="Manual override - will auto-update on next page load">
                                    <i class="fas fa-sync-alt"></i> Force Status
                                </a>
                                <!-- Start Election Immediately - Only for upcoming elections -->
                                <?php if ($can_start_now): ?>
                                <a href="?page=elections&start_immediately=<?= urlencode($election['election_id']) ?>" 
                                   onclick="return confirm('Start this election immediately? This will set the start time to now and make it active.')" 
                                   class="action-btn start-now">
                                    <i class="fas fa-play-circle"></i> Start Now
                                </a>
                                <?php endif; ?>
                                <a href="?page=elections&delete=<?= urlencode($election['election_id']) ?>" 
                                   onclick="return confirm('Are you sure you want to delete this election? This action cannot be undone.')" 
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
        // Live search
        const searchInput = document.getElementById('searchInput');
        const electionsGrid = document.getElementById('electionsGrid');

        if (searchInput && electionsGrid) {
            searchInput.addEventListener('keyup', function() {
                const search = this.value.toLowerCase();
                const electionCards = electionsGrid.querySelectorAll('.election-card');

                electionCards.forEach(card => {
                    const name = card.getAttribute('data-election-name');

                    if (name.includes(search)) {
                        card.style.display = '';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        }

        // Set default datetime values to current time and one week from now
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            const oneWeekLater = new Date(now.getTime() + 7 * 24 * 60 * 60 * 1000);
            
            // Format for datetime-local input
            const formatDateTime = (date) => {
                return date.toISOString().slice(0, 16);
            };
            
            const startInput = document.querySelector('input[name="start_at"]');
            const endInput = document.querySelector('input[name="end_at"]');
            
            if (startInput && !startInput.value) {
                startInput.value = formatDateTime(now);
            }
            
            if (endInput && !endInput.value) {
                endInput.value = formatDateTime(oneWeekLater);
            }

            // Show save buttons when date inputs change
            const startAtInput = document.getElementById('start_at');
            const endAtInput = document.getElementById('end_at');
            const saveStartBtn = document.getElementById('saveStartBtn');
            const saveEndBtn = document.getElementById('saveEndBtn');

            startAtInput.addEventListener('input', function() {
                saveStartBtn.classList.add('show');
            });

            endAtInput.addEventListener('input', function() {
                saveEndBtn.classList.add('show');
            });

            // Save button functionality
            saveStartBtn.addEventListener('click', function() {
                this.classList.remove('show');
                showNotification('Start date saved successfully!', 'success');
            });

            saveEndBtn.addEventListener('click', function() {
                this.classList.remove('show');
                showNotification('End date saved successfully!', 'success');
            });
        });

        // Notification function
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `alert ${type === 'success' ? 'success' : 'danger'}`;
            notification.style.position = 'fixed';
            notification.style.top = '20px';
            notification.style.right = '20px';
            notification.style.zIndex = '1000';
            notification.style.maxWidth = '400px';
            notification.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
                ${message}
            `;

            document.body.appendChild(notification);

            // Remove notification after 5 seconds
            setTimeout(() => {
                notification.remove();
            }, 5000);
        }
    </script>
</body>
</html>
