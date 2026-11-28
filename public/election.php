<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/requests.php';
require_once __DIR__ . '/../lib/registry.php';

require_role(['admin', 'staff']);

// Determine user role
$current_user_role = current_user_role();
$current_user_id = null;
if ($current_user_role === 'admin' && isset($_SESSION['admin_id'])) {
    $current_user_id = $_SESSION['admin_id'];
} elseif ($current_user_role === 'staff' && isset($_SESSION['staff_id'])) {
    $current_user_id = $_SESSION['staff_id'];
}
$dashboardUrl = app_url(($current_user_role === 'admin' ? 'admin/admin_index.php' : 'staff_index.php') . '?page=home');

// Generate school year options for dropdown
function generateSchoolYearOptions($current_year = null) {
    $options = [];
    $current_year = $current_year ?: date('Y');
    
    for ($i = -2; $i <= 3; $i++) {
        $year = $current_year + $i;
        $school_year = ($year - 1) . '-' . $year;
        $options[] = $school_year;
    }
    
    return $options;
}

// Handle success message from redirect
if (isset($_GET['added'])) {
    $added_id = (int)$_GET['added'];
    try {
        $stmt = $pdo->prepare("SELECT name FROM election WHERE election_id = ?");
        $stmt->execute([$added_id]);
        $election_name = $stmt->fetchColumn();

        if ($election_name) {
            echo "<div class='alert success'><i class='fas fa-check-circle'></i> Election '" . e($election_name) . "' added successfully! (ID: {$added_id})</div>";
        }
    } catch (PDOException $e) {
        // Fallback message
        echo "<div class='alert success'><i class='fas fa-check-circle'></i> Election added successfully! (ID: {$added_id})</div>";
    }
}

// Handle Edit Election form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_election'])) {
    verify_csrf();
    $election_id = $_POST['election_id'];
    $name = trim($_POST['election_name']);
    $start_at = $_POST['start_at'];
    $end_at = $_POST['end_at'];
    $school_year = $_POST['school_year']; // âœ… Added school year
    $semester = $_POST['semester'] ?? ''; // âœ… Added semester
    $valid_semesters = ['1st', '2nd'];

    // Validate inputs
    if (empty($name) || empty($start_at) || empty($end_at) || empty($school_year) || empty($semester)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Please fill in all required fields!</div>";
    } elseif (!in_array($semester, $valid_semesters, true)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Invalid semester selected!</div>";
    } else {
        // Validate dates
        $start_timestamp = strtotime($start_at);
        $end_timestamp = strtotime($end_at);
        
        if ($end_timestamp <= $start_timestamp) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> End date must be after start date!</div>";
        } else {
            // Check for overlapping elections (excluding current election)
            if (has_overlapping_election($pdo, $start_at, $end_at, (int)$election_id)) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Another election already exists during the selected date and time range! Please choose a different time period.</div>";
            } else {
                try {
                    // Staff: send approval request instead of immediate update
                    if ($current_user_role === 'staff') {
                        $data = [
                            'name' => $name,
                            'start_at' => $start_at,
                            'end_at' => $end_at,
                            'school_year' => $school_year,
                            'semester' => $semester
                        ];
                        submit_pending_request($pdo, 'update', 'election', $election_id, $data, $current_user_id);
                        echo "<div class='alert success'><i class='fas fa-clock'></i> Election update request submitted for admin approval.</div>";
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE election 
                            SET name = :name, 
                                start_at = :start_at, 
                                end_at = :end_at,
                                school_year = :school_year,
                                semester = :semester
                            WHERE election_id = :election_id
                        ");
                        $stmt->execute([
                            'name' => $name,
                            'start_at' => $start_at,
                            'end_at' => $end_at,
                            'school_year' => $school_year,
                            'semester' => $semester,
                            'election_id' => $election_id
                        ]);
                        
                        echo "<div class='alert success'><i class='fas fa-check-circle'></i> Election updated successfully!</div>";
                    }
                } catch (PDOException $e) {
                    error_log("Update election error: " . $e->getMessage());
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
                }
            }
        }
        }
    }

// Handle Add Election form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_election'])) {
    verify_csrf();
    $name = trim($_POST['election_name']);
    $start_at = $_POST['start_at'];
    $end_at = $_POST['end_at'];
    $school_year = $_POST['school_year'];
    $semester = $_POST['semester'] ?? '';
    
    // Validate inputs
    if (empty($name) || empty($start_at) || empty($end_at) || empty($school_year) || empty($semester)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Please fill in all required fields!</div>";
    } else {
        $valid_semesters = ['1st', '2nd'];
        if (!in_array($semester, $valid_semesters, true)) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Invalid semester selected!</div>";
        } else {
            // Validate dates
            $start_timestamp = strtotime($start_at);
            $end_timestamp = strtotime($end_at);
            $now_timestamp = time();
            
            if ($end_timestamp <= $start_timestamp) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> End date must be after start date!</div>";
            } elseif ($start_timestamp < $now_timestamp) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Start date cannot be in the past!</div>";
            } elseif (has_overlapping_election($pdo, $start_at, $end_at)) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Another election already exists during the selected date and time range! Please choose a different time period.</div>";
            } else {
                try {
                    if ($current_user_role === 'staff') {
                        $data = [
                            'name' => $name,
                            'start_at' => $start_at,
                            'end_at' => $end_at,
                            'status' => 'inactive',
                            'school_year' => $school_year,
                            'semester' => $semester
                        ];
                        submit_pending_request($pdo, 'create', 'election', null, $data, $current_user_id);
                        echo "<div class='alert success'><i class='fas fa-clock'></i> Election creation request submitted for admin approval.</div>";
                    } else {
                        $user_id = $_SESSION['admin_id'] ?? null;
                        if (!$user_id) {
                            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error: Admin not logged in!</div>";
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO election (name, start_at, end_at, status, user_id, school_year, semester) 
                                                   VALUES (:name, :start_at, :end_at, 'inactive', :user_id, :school_year, :semester)");
                            $stmt->execute([
                                'name' => $name,
                                'start_at' => $start_at,
                                'end_at' => $end_at,
                                'user_id' => $user_id,
                                'school_year' => $school_year,
                                'semester' => $semester
                            ]);
                            
                            $election_id = (int)$pdo->lastInsertId();
                            ensureRegistryDocument($pdo, $school_year, $semester);
                            echo "<script>window.location.href = '?page=elections&added=" . $election_id . "';</script>";
                            exit;
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Add election error: " . $e->getMessage());
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
                }
            }
        }
    }
}

// Handle Delete with related records check (POST-only with CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_election_id'])) {
    verify_csrf();
    $id = (int)$_POST['delete_election_id'];
    $admin_username = $_SESSION['admin_username'] ?? 'Unknown Admin';
    
    try {
        $stmt = $pdo->prepare("SELECT name FROM election WHERE election_id = :id");
        $stmt->execute(['id' => $id]);
        $election_name = $stmt->fetchColumn();
        
        if (!$election_name) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Election not found!</div>";
        } else {
            if ($current_user_role === 'staff') {
                submit_pending_request($pdo, 'delete', 'election', $id, ['name' => $election_name], $current_user_id);
                echo "<div class='alert success'><i class='fas fa-clock'></i> Election deletion request submitted for admin approval.</div>";
            } else {
                $check_candidates = $pdo->prepare("SELECT COUNT(*) FROM candidate WHERE election_id = :id");
                $check_candidates->execute(['id' => $id]);
                $candidate_count = (int)$check_candidates->fetchColumn();
                
                $check_ballots = $pdo->prepare("SELECT COUNT(*) FROM ballot WHERE election_id = :id");
                $check_ballots->execute(['id' => $id]);
                $ballot_count = (int)$check_ballots->fetchColumn();
                
                if ($candidate_count > 0 || $ballot_count > 0) {
                    echo "<div class='alert danger' style='flex-direction:column; align-items:flex-start;'>"
                        . "<div><i class='fas fa-exclamation-triangle'></i> <strong>Cannot delete election:</strong> This election has {$candidate_count} candidate(s) and {$ballot_count} ballot(s) associated with it.</div>"
                        . "<div style='display: flex; gap: 10px; margin-top: 10px;'>"
                        . "<form method='POST' style='display:inline;' onsubmit=\"return confirm('Are you sure? This will permanently delete ALL votes, ballots, and candidates associated with this election!');\">"
                        . csrf_field()
                        . "<input type='hidden' name='force_delete_election_id' value='{$id}'>"
                        . "<button type='submit' style='background: #dc2626; color: white; padding: 8px 16px; border-radius: 6px; border:none; cursor:pointer; font-weight: 600;'><i class='fas fa-trash'></i> Delete Everything</button>"
                        . "</form>"
                        . "<a href='?page=elections' style='background: #6b7280; color: white; padding: 8px 16px; border-radius: 6px; text-decoration: none; font-weight: 600;'><i class='fas fa-times'></i> Cancel</a>"
                        . "</div></div>";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM election WHERE election_id = :id");
                    $stmt->execute(['id' => $id]);
                    echo "<div class='alert success'><i class='fas fa-trash'></i> Election '" . e($election_name) . "' deleted successfully by " . e($admin_username) . "!</div>";
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Delete election error: " . $e->getMessage());
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
    }
}

// Handle Force Delete (Admin-only, POST-only with CSRF, cleans up votes -> ballots -> candidates -> election)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['force_delete_election_id'])) {
    verify_csrf();
    $id = (int)$_POST['force_delete_election_id'];
    $admin_username = $_SESSION['admin_username'] ?? 'Unknown Admin';

    if ($current_user_role !== 'admin') {
        echo "<div class='alert danger'><i class='fas fa-lock'></i> Only administrators can force-delete an election with existing records.</div>";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT name FROM election WHERE election_id = :id");
            $stmt->execute(['id' => $id]);
            $election_name = $stmt->fetchColumn();
            
            $pdo->beginTransaction();
            
            $delete_votes = $pdo->prepare("DELETE FROM vote WHERE ballot_id IN (SELECT ballot_id FROM ballot WHERE election_id = :id)");
            $delete_votes->execute(['id' => $id]);

            $delete_ballots = $pdo->prepare("DELETE FROM ballot WHERE election_id = :id");
            $delete_ballots->execute(['id' => $id]);

            $delete_candidates = $pdo->prepare("DELETE FROM candidate WHERE election_id = :id");
            $delete_candidates->execute(['id' => $id]);
            
            $delete_election = $pdo->prepare("DELETE FROM election WHERE election_id = :id");
            $delete_election->execute(['id' => $id]);
            
            $pdo->commit();
            
            echo "<div class='alert success'><i class='fas fa-trash'></i> Election '" . e((string)$election_name) . "' and all related records deleted successfully by " . e($admin_username) . "!</div>";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Force delete election error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
        }
    }
}

// Handle Start Election Immediately (Admin-only, POST-only with CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_immediately_id'])) {
    verify_csrf();
    if ($current_user_role !== 'admin') {
        echo "<div class='alert danger'><i class='fas fa-lock'></i> Only administrators can start elections immediately.</div>";
    } else {
        $id = (int)$_POST['start_immediately_id'];
        $admin_username = $_SESSION['admin_username'] ?? 'Unknown Admin';
        try {
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("SELECT start_at, end_at, name FROM election WHERE election_id = :id");
            $stmt->execute(['id' => $id]);
            $election = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($election) {
                $end_time = strtotime($election['end_at']);
                if (time() < $end_time) {
                    if (has_overlapping_election($pdo, $now, $election['end_at'], $id)) {
                        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Cannot start election immediately - another election already exists during this time period!</div>";
                    } else {
                        $stmt = $pdo->prepare("UPDATE election SET start_at = :start_at WHERE election_id = :id");
                        $stmt->execute(['start_at' => $now, 'id' => $id]);
                        echo "<div class='alert success'><i class='fas fa-play-circle'></i> Election '" . e($election['name']) . "' started immediately by " . e($admin_username) . " and is now active!</div>";
                    }
                } else {
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Cannot start election - it has already ended.</div>";
                }
            }
        } catch (PDOException $e) {
            error_log("Start election error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
        }
    }
}

// Handle End Election Immediately (Admin-only, POST-only with CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['end_immediately_id'])) {
    verify_csrf();
    if ($current_user_role !== 'admin') {
        echo "<div class='alert danger'><i class='fas fa-lock'></i> Only administrators can end elections immediately.</div>";
    } else {
        $id = (int)$_POST['end_immediately_id'];
        $admin_username = $_SESSION['admin_username'] ?? 'Unknown Admin';
        try {
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("SELECT start_at, end_at, name FROM election WHERE election_id = :id");
            $stmt->execute(['id' => $id]);
            $election = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($election) {
                if (time() < strtotime($election['start_at'])) {
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Cannot end election - it has not started yet.</div>";
                } else {
                    $stmt = $pdo->prepare("UPDATE election SET end_at = :end_at WHERE election_id = :id");
                    $stmt->execute(['end_at' => $now, 'id' => $id]);
                    echo "<div class='alert success'><i class='fas fa-stop-circle'></i> Election '" . e($election['name']) . "' was ended immediately by " . e($admin_username) . ".</div>";
                }
            }
        } catch (PDOException $e) {
            error_log("End election error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
        }
    }
}

// Check if we're in edit mode - WITH FIXED VALIDATION
$edit_mode = false;
$editing_election = null;

if (isset($_GET['edit']) && !isset($_POST['add_election']) && !isset($_POST['edit_election'])) {
    $edit_mode = true;
    $election_id = $_GET['edit'];
    
    // Validate election ID
    if (!is_numeric($election_id) || $election_id <= 0) {
        $edit_mode = false;
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Invalid election ID!</div>";
    } else {
        // Get election data for editing
        try {
            $stmt = $pdo->prepare("
                SELECT election_id, name, start_at, end_at, user_id, school_year, semester
                FROM election 
                WHERE election_id = ?
            ");
            $stmt->execute([$election_id]);
            $editing_election = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$editing_election) {
                $edit_mode = false;
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Election not found!</div>";
            }
        } catch (PDOException $e) {
            $edit_mode = false;
            error_log("Edit election error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Error loading election data!</div>";
        }
    }
}

// Fetch all elections with user (admin) username from user table
try {
    $stmt = $pdo->query("
        SELECT e.election_id, e.name, e.start_at, e.end_at, e.user_id, e.school_year, e.semester, u.username as admin_username
        FROM election e 
        LEFT JOIN user u ON e.user_id = u.user_id
        ORDER BY e.start_at DESC
    ");
    $elections = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Fallback if there's an error with the query
    error_log("Elections query error: " . $e->getMessage());
    $stmt = $pdo->query("
        SELECT election_id, name, start_at, end_at, user_id, school_year, semester
        FROM election 
        ORDER BY start_at DESC
    ");
    $elections = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Add admin_username field to each election for consistent structure
    foreach ($elections as &$election) {
        $election['admin_username'] = $_SESSION['admin_username'] ?? 'Admin #' . $election['user_id'];
    }
}

// âœ… Generate school year options
$school_year_options = generateSchoolYearOptions();

// Count elections by status - USING TIME-BASED LOGIC ONLY
$total_elections = count($elections);
$active_elections = 0;
$upcoming_elections = 0;
$completed_elections = 0;

$now = date('Y-m-d H:i:s');

foreach ($elections as $election) {
    $start = $election['start_at'];
    $end = $election['end_at'];
    
    // Use proper date comparison for time-based status
    if ($now >= $start && $now <= $end) {
        $active_elections++;
    } elseif ($now < $start) {
        $upcoming_elections++;
    } else {
        $completed_elections++;
    }
}

// Load core positions (including new governor roles) for quick display
$positions_for_display = [];
try {
    $positions_for_display = $pdo->query("
        SELECT position_name, seats, sort_order
        FROM positions
        WHERE position_name IN ('President', 'Vice President', 'Governor', 'Vice Governor', 'Senator')
        ORDER BY sort_order ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Positions display query failed: ' . $e->getMessage());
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
        .alert.info {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
            border-left: 4px solid #3b82f6;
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

        .time-info {
            margin-top: 8px;
            font-size: 12px;
            color: #6b7280;
            text-align: center;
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

        .cancel-btn {
            width: 100%;
            padding: 16px 32px;
            background: #6b7280;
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

        .action-btn.start-now {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            color: #166534;
        }

        .action-btn.start-now:hover {
            background: linear-gradient(135deg, #bbf7d0 0%, #86efac 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(34, 197, 94, 0.3);
        }

        .action-btn.end-now {
            background: linear-gradient(135deg, #fee2e2 0%, #fecdd3 100%);
            color: #b91c1c;
        }

        .action-btn.end-now:hover {
            background: linear-gradient(135deg, #fecaca 0%, #fda4af 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(239, 68, 68, 0.3);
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

        /* Edit Form Styles */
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

        /* School Year Badge */
        .school-year-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0369a1;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #7dd3fc;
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

            .button-group {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-vote-yea"></i> Election Management</h1>
            <a href="<?= e($dashboardUrl) ?>" class="back-btn">
                <i class='fas fa-arrow-left'></i> Back to Dashboard
            </a>
        </div>

        <!-- Auto Status Info -->
        <div class="auto-status-info">
            <i class="fas fa-info-circle"></i>
            <strong>Time-Based Status System:</strong> Election status is automatically determined by current time relative to start and end dates. No manual status management needed!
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

        <?php if ($edit_mode && $editing_election): ?>
            <!-- Edit Election Form -->
            <form class="form-card" method="POST">
                <?= csrf_field() ?>
                <h2><i class="fas fa-edit"></i> Edit Election</h2>
                
                <input type="hidden" name="election_id" value="<?= $editing_election['election_id'] ?>">

                <!-- Election Info Preview -->
                <div class="info-preview">
                    <h3><i class="fas fa-info-circle"></i> Current Election Information</h3>
                    <div class="preview-grid">
                        <div class="preview-item">
                            <i class="fas fa-vote-yea"></i>
                            <span><strong>Election ID:</strong> #<?= htmlspecialchars($editing_election['election_id']) ?></span>
                        </div>
                        <div class="preview-item">
                            <i class="fas fa-calendar-alt"></i>
                            <span><strong>Start:</strong> <?= date('M j, Y g:i A', strtotime($editing_election['start_at'])) ?></span>
                        </div>
                        <div class="preview-item">
                            <i class="fas fa-calendar-times"></i>
                            <span><strong>End:</strong> <?= date('M j, Y g:i A', strtotime($editing_election['end_at'])) ?></span>
                        </div>
                        <div class="preview-item">
                            <i class="fas fa-user"></i>
                            <span><strong>Created by User ID:</strong> <?= htmlspecialchars($editing_election['user_id']) ?></span>
                        </div>
                        <div class="preview-item">
                            <i class="fas fa-calendar"></i>
                            <span><strong>School Year:</strong> <?= htmlspecialchars($editing_election['school_year']) ?></span>
                        </div>
                        <div class="preview-item">
                            <i class="fas fa-book-open"></i>
                            <span><strong>Semester:</strong> <?= htmlspecialchars($editing_election['semester'] ?? 'N/A') ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label><i class="fas fa-vote-yea"></i> Election Name</label>
                        <input type="text" name="election_name" placeholder="Enter election name" 
                               value="<?= htmlspecialchars($editing_election['name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar-alt"></i> Start Date & Time</label>
                        <input type="datetime-local" name="start_at" 
                               value="<?= date('Y-m-d\TH:i', strtotime($editing_election['start_at'])) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar-times"></i> End Date & Time</label>
                        <input type="datetime-local" name="end_at" 
                               value="<?= date('Y-m-d\TH:i', strtotime($editing_election['end_at'])) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar"></i> School Year</label>
                        <select name="school_year" required>
                            <option value="">-- Select School Year --</option>
                            <?php foreach ($school_year_options as $year): ?>
                                <option value="<?= htmlspecialchars($year) ?>" 
                                    <?= $editing_election['school_year'] == $year ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($year) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-book-open"></i> Semester</label>
                        <select name="semester" required>
                            <option value="">-- Select Semester --</option>
                            <option value="1st" <?= ($editing_election['semester'] ?? '') === '1st' ? 'selected' : '' ?>>1st Semester</option>
                            <option value="2nd" <?= ($editing_election['semester'] ?? '') === '2nd' ? 'selected' : '' ?>>2nd Semester</option>
                        </select>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" name="edit_election" class="submit-btn">
                        <i class="fas fa-save"></i>
                        Update Election
                    </button>
                    <a href="?page=elections" class="cancel-btn">
                        <i class="fas fa-times"></i>
                        Cancel
                    </a>
                </div>
            </form>
        <?php else: ?>
            <!-- Add Election Form -->
            <form class="form-card" method="POST">
                <?= csrf_field() ?>
                <h2><i class="fas fa-plus-circle"></i> Create New Election</h2>
                <?php if ($current_user_role === 'staff'): ?>
                    <div style="background:#f0f4ff;border:1px solid #c7d2fe;color:#1e3a8a;padding:12px 14px;border-radius:10px;font-weight:600;margin-bottom:16px;display:flex;gap:10px;align-items:flex-start;">
                        <i class="fas fa-info-circle" style="margin-top:2px;"></i>
                        <span>As a staff member, your election creation or edits will be submitted for admin approval. The election will only be created or updated after an admin approves.</span>
                    </div>
                <?php endif; ?>
                
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label><i class="fas fa-vote-yea"></i> Election Name</label>
                        <input type="text" name="election_name" placeholder="Enter election name" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar-alt"></i> Start Date &amp; Time</label>
                        <input type="datetime-local" name="start_at" id="start_at" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar-times"></i> End Date &amp; Time</label>
                        <input type="datetime-local" name="end_at" id="end_at" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-calendar"></i> School Year</label>
                        <select name="school_year" required>
                            <option value="">-- Select School Year --</option>
                            <?php foreach ($school_year_options as $year): ?>
                                <option value="<?= htmlspecialchars($year) ?>" <?= $year === '2025-2026' ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($year) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-book-open"></i> Semester</label>
                        <select name="semester" required>
                            <option value="">-- Select Semester --</option>
                            <option value="1st">1st Semester</option>
                            <option value="2nd">2nd Semester</option>
                        </select>
                    </div>
                </div>

                <button type="submit" name="add_election" class="submit-btn">
                    <i class="fas fa-plus-circle"></i>
                    Create Election
                </button>
            </form>
        <?php endif; ?>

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
                        $can_end_now = false;
                        
                        // Use proper date comparison for status detection
                        if ($now >= $start && $now <= $end) {
                            $status_class = "active";
                            $status_text = "Active";
                            $can_start_now = false;
                            $can_end_now = true;
                            $button_count = 3; // Edit, End Now, Delete
                        } elseif ($now < $start) {
                            $status_class = "upcoming";
                            $status_text = "Upcoming";
                            $can_start_now = true;
                            $button_count = 3; // Edit, Start Now, Delete
                        } else {
                            $status_class = "completed";
                            $status_text = "Completed";
                            $can_start_now = false;
                            $button_count = 2; // Edit, Delete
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
                                    <i class="fas fa-calendar"></i>
                                    <span>School Year: <span class="school-year-badge"><?= htmlspecialchars($election['school_year']) ?></span></span>
                                </div>
                                <div class="election-detail">
                                    <i class="fas fa-book-open"></i>
                                    <span>Semester: <span class="school-year-badge"><?= htmlspecialchars($election['semester'] ?? 'N/A') ?></span></span>
                                </div>
                                <div class="election-detail">
                                    <i class="fas fa-user"></i>
                                    <span>Created by: <?= htmlspecialchars($election['admin_username'] ?? 'Admin #' . $election['user_id']) ?></span>
                                </div>
                            </div>
                            <div class="election-actions <?= ($current_user_role === 'admin' && $button_count === 3) ? 'three-buttons' : '' ?>">
                                <a href="?page=elections&edit=<?= urlencode((string)$election['election_id']) ?>" class="action-btn edit">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <!-- Start Election Immediately - Admin only, upcoming elections -->
                                <?php if ($current_user_role === 'admin' && $can_start_now): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Start this election immediately? This will set the start time to now.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="start_immediately_id" value="<?= (int)$election['election_id'] ?>">
                                    <button type="submit" class="action-btn start-now" style="width:100%; border:none; cursor:pointer;">
                                        <i class="fas fa-play-circle"></i> Start Now
                                    </button>
                                </form>
                                <?php endif; ?>
                                <!-- End Election Immediately - Admin only, active elections -->
                                <?php if ($current_user_role === 'admin' && $can_end_now): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('End this election now? This will set the end time to now.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="end_immediately_id" value="<?= (int)$election['election_id'] ?>">
                                    <button type="submit" class="action-btn end-now" style="width:100%; border:none; cursor:pointer;">
                                        <i class="fas fa-stop-circle"></i> End Now
                                    </button>
                                </form>
                                <?php endif; ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this election? This action cannot be undone.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="delete_election_id" value="<?= (int)$election['election_id'] ?>">
                                    <button type="submit" class="action-btn delete" style="width:100%; border:none; cursor:pointer;">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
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

        // Set default datetime values in local time (current + 1 hour and 1 week later)
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date(Date.now() + 60 * 60 * 1000);
            const oneWeekLater = new Date(now.getTime() + 7 * 24 * 60 * 60 * 1000);
            
            const formatLocalDateTime = (date) => {
                const pad = (n) => String(n).padStart(2, '0');
                return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
            };
            
            const startInput = document.querySelector('input[name="start_at"]');
            const endInput = document.querySelector('input[name="end_at"]');
            
            if (startInput && !startInput.value && !<?= $edit_mode ? 'true' : 'false' ?>) {
                startInput.value = formatLocalDateTime(now);
            }
            
            if (endInput && !endInput.value && !<?= $edit_mode ? 'true' : 'false' ?>) {
                endInput.value = formatLocalDateTime(oneWeekLater);
            }
        });

        // Form validation for edit form
        const editForm = document.querySelector('form[method="POST"]');
        if (editForm) {
            editForm.addEventListener('submit', function(e) {
                const startAtInput = this.querySelector('input[name="start_at"]');
                const endAtInput = this.querySelector('input[name="end_at"]');
                
                if (startAtInput && endAtInput) {
                    const startAt = new Date(startAtInput.value);
                    const endAt = new Date(endAtInput.value);
                    
                    if (endAt <= startAt) {
                        e.preventDefault();
                        alert('End date must be after start date.');
                        return false;
                    }

                    const electionName = this.querySelector('input[name="election_name"]').value.trim();
                    if (electionName.length < 3) {
                        e.preventDefault();
                        alert('Election name must be at least 3 characters long.');
                        return false;
                    }
                }
            });
        }

        // Real-time date validation for edit form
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
    </script>
</body>
</html>
