
<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_student();

$student_id = $_SESSION['student_id'];

// Fetch student info
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, year_level, school_year, semester, institute_name FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];
$student_school_year = $student['school_year'] ?? '';
$student_semester = $student['semester'] ?? '';
$student_institute = $student['institute_name'] ?? '';
$error_message = null;
$allowed_election_ids = [];

// Get election_id from URL
$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

// Get ALL elections (active, upcoming, and past) for the dropdown - restricted to the student's school year & semester
try {
    $election_stmt = $pdo->prepare("
        SELECT * FROM election 
        WHERE school_year = :school_year
        AND semester = :semester
        ORDER BY start_at ASC
    ");
    $election_stmt->execute([
        'school_year' => $student_school_year,
        'semester' => $student_semester
    ]);
    $all_elections = $election_stmt->fetchAll();
    $allowed_election_ids = array_column($all_elections, 'election_id');
    
} catch (PDOException $e) {
    error_log('student_ballot.php: ' . $e->getMessage());
    die("Database error. Please try again later.");
}

// Guard against selecting an election outside the student's semester/year
$error_message = $error_message ?? null;
if ($election_id > 0 && (empty($allowed_election_ids) || !in_array($election_id, $allowed_election_ids, true))) {
    $error_message = "You cannot access this election because it is not for your school year/semester ({$student_school_year} {$student_semester}).";
    $election_id = 0;
}

// If no election_id provided but there are elections, redirect to the first one
if ($election_id == 0 && !empty($all_elections)) {
    header('Location: student_ballot.php?election_id=' . $all_elections[0]['election_id']);
    exit;
}

// Check if the student has already voted in this election
$has_voted = false;
if ($election_id > 0) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as has_voted 
        FROM ballot 
        WHERE election_id = ? AND student_id = ?
    ");
    $stmt->execute([$election_id, $student_id]);
    $result = $stmt->fetch();
    $has_voted = $result['has_voted'] > 0;
}

// Process form submission - ONLY for active elections
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_ballot'])) {
    verify_csrf();
    try {
        if (empty($allowed_election_ids) || !in_array($election_id, $allowed_election_ids, true)) {
            $error_message = "You cannot submit a ballot for an election outside your school year/semester.";
        } else {
            // Start transaction
            $pdo->beginTransaction();

            // Lock the student record to prevent race conditions
            $lock_stmt = $pdo->prepare("SELECT student_id FROM student WHERE student_id = ? FOR UPDATE");
            $lock_stmt->execute([$student_id]);

            // Check AGAIN if student has voted inside the transaction
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM ballot WHERE election_id = ? AND student_id = ?");
            $check_stmt->execute([$election_id, $student_id]);
            if ($check_stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                $error_message = "You have already voted in this election.";
                $has_voted = true; // Update local state
            } else {
                // Check if election is active (current time between start and end)
                $stmt = $pdo->prepare("SELECT name, start_at, end_at FROM election WHERE election_id = ?");
                $stmt->execute([$election_id]);
                $election = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $now = date('Y-m-d H:i:s');
                if ($now < $election['start_at'] || $now > $election['end_at']) {
                    $pdo->rollBack();
                    $error_message = "This election is not currently active. Voting is only allowed during the election period.";
                } else {
                    
                    // Generate signature hash
                    $signature_hash = hash('sha256', $student_id . time());
                    
                    // Insert ballot record
                    $stmt = $pdo->prepare("
                        INSERT INTO ballot (election_id, student_id, submitted_at, signature_hash) 
                        VALUES (?, ?, NOW(), ?)
                    ");
                    $stmt->execute([$election_id, $student_id, $signature_hash]);
                    $ballot_id = $pdo->lastInsertId();
                    
                    // Insert vote records
                    $stmt = $pdo->prepare("
                        INSERT INTO vote (ballot_id, position_id, candidate_id, cast_at) 
                        VALUES (?, ?, ?, NOW())
                    ");
                    
                    // SECURITY: validate every vote server-side. A candidate is only
                    // acceptable if it is approved AND belongs to the posted position
                    // AND belongs to this election.
                    $validate_stmt = $pdo->prepare("
                        SELECT COUNT(*) FROM candidate
                        WHERE candidate_id = ? AND position_id = ? AND election_id = ? AND approved = 1
                    ");
                    $seen_positions = [];
                    $votes_cast = 0;
                    $ballot_error = false;
                    foreach ($_POST['vote'] as $position_id => $candidate_id) {
                        $position_id  = (int)$position_id;
                        $candidate_id = (int)$candidate_id;
                        if ($candidate_id <= 0) {
                            continue;
                        }
                        $validate_stmt->execute([$candidate_id, $position_id, $election_id]);
                        if ((int)$validate_stmt->fetchColumn() === 0) {
                            $pdo->rollBack();
                            $ballot_error = true;
                            $error_message = "Invalid vote detected. Your ballot was not submitted. Please try again.";
                            break;
                        }
                        // Enforce one vote per position
                        if (!isset($seen_positions[$position_id])) {
                            $seen_positions[$position_id] = true;
                            $stmt->execute([$ballot_id, $position_id, $candidate_id]);
                            $votes_cast++;
                        }
                    }
                    if ($votes_cast === 0 && !$ballot_error) {
                        $pdo->rollBack();
                        $ballot_error = true;
                        $error_message = "No valid votes were submitted. Please select at least one candidate.";
                    }

                    if (!$ballot_error) {
                    $pdo->commit();

                    // Build a receipt of selections to show after redirect
                    $selected_candidate_ids = array_values(array_filter($_POST['vote'], function ($val) {
                        return !empty($val);
                    }));

                    if (!empty($selected_candidate_ids)) {
                        $placeholders = implode(',', array_fill(0, count($selected_candidate_ids), '?'));
                        $receipt_stmt = $pdo->prepare("
                            SELECT 
                                c.candidate_id,
                                p.position_name,
                                CONCAT(s.first_name, ' ', IFNULL(s.middle_name, ''), ' ', s.last_name) AS candidate_name,
                                pa.party_name
                            FROM candidate c
                            JOIN positions p ON c.position_id = p.position_id
                            JOIN student s ON c.student_id = s.student_id
                            LEFT JOIN party pa ON c.party_id = pa.party_id
                            WHERE c.candidate_id IN ($placeholders)
                            ORDER BY p.position_name, s.last_name
                        ");
                        $receipt_stmt->execute($selected_candidate_ids);
                        $selections = $receipt_stmt->fetchAll(PDO::FETCH_ASSOC);
                        $positionPriority = function($name) {
                            $n = strtolower(trim($name));
                            if (strpos($n, 'president') === 0) return 1;
                            if (strpos($n, 'vice president') === 0) return 2;
                            if (strpos($n, 'senator') === 0) return 3;
                            if (strpos($n, 'governor') === 0) return 4;
                            if (strpos($n, 'vice governor') === 0) return 5;
                            return 99;
                        };
                        usort($selections, function ($a, $b) use ($positionPriority) {
                            $pa = $positionPriority($a['position_name']);
                            $pb = $positionPriority($b['position_name']);
                            if ($pa !== $pb) {
                                return $pa <=> $pb;
                            }
                            return strcasecmp($a['candidate_name'], $b['candidate_name']);
                        });
                    } else {
                        $selections = [];
                    }

                    $_SESSION['ballot_receipt'] = [
                        'election_id' => $election_id,
                        'election_name' => $election['name'] ?? '',
                        'submitted_at' => date('Y-m-d H:i:s'),
                        'selections' => $selections
                    ];
                    
                    // Redirect to success page
                    header('Location: student_ballot.php?success=1&election_id=' . $election_id);
                    exit;
                    }
                }
            }
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error_message = "An error occurred while submitting your ballot. Please try again.";
    }
}
// Fetch election details
$election = null;
$election_status = ''; // 'upcoming', 'active', 'completed'
if ($election_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM election WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($election) {
        $now = date('Y-m-d H:i:s');
        $start = $election['start_at'];
        $end = $election['end_at'];
        
        // Use the EXACT SAME LOGIC as election.php
        if ($now >= $start && $now <= $end) {
            $election_status = 'active';
        } elseif ($now < $start) {
            $election_status = 'upcoming';
        } else {
            $election_status = 'completed';
        }
    }
}

// Fetch positions for the selected election
$positions = [];
if ($election_id > 0) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT p.position_id, p.position_name 
        FROM positions p
        JOIN candidate c ON p.position_id = c.position_id
        JOIN student s ON c.student_id = s.student_id
        WHERE c.election_id = :election_id 
          AND c.approved = 1
          AND (
                LOWER(p.position_name) IN ('president', 'vice president')
             OR (LOWER(p.position_name) IN ('senator', 'governor', 'vice governor') AND s.institute_name = :institute_name)
          )
        ORDER BY 
            CASE 
                WHEN LOWER(p.position_name) = 'president' THEN 1
                WHEN LOWER(p.position_name) = 'vice president' THEN 2
                WHEN LOWER(p.position_name) = 'senator' THEN 3
                WHEN LOWER(p.position_name) = 'governor' THEN 4
                WHEN LOWER(p.position_name) = 'vice governor' THEN 5
                ELSE 99
            END,
            p.position_name
    ");
    $stmt->execute([
        'election_id' => $election_id,
        'institute_name' => $student_institute
    ]);
    $positions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch candidates for each position
$candidates_by_position = [];
if ($election_id > 0) {
    foreach ($positions as $position) {
        $stmt = $pdo->prepare("
            SELECT 
                c.candidate_id,
                CONCAT(s.first_name, ' ', IFNULL(s.middle_name, ''), ' ', s.last_name) AS full_name,
                c.platform_text,
                p.party_name,
                c.photo_url,
                s.institute_name
            FROM candidate c
            JOIN student s ON c.student_id = s.student_id
            LEFT JOIN party p ON c.party_id = p.party_id
            JOIN positions pos ON c.position_id = pos.position_id
            WHERE c.position_id = :position_id 
              AND c.election_id = :election_id 
              AND c.approved = 1
              AND (
                    LOWER(pos.position_name) IN ('president', 'vice president')
                 OR (LOWER(pos.position_name) IN ('senator', 'governor', 'vice governor') AND s.institute_name = :institute_name)
              )
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([
            'position_id' => $position['position_id'],
            'election_id' => $election_id,
            'institute_name' => $student_institute
        ]);
        $candidates_by_position[$position['position_id']] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Ballot - Electronic Voting System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root {
        --primary: #2563eb;
        --secondary: #0ea5e9;
        --success: #16a34a;
        --warning: #f59e0b;
        --info: #0ea5e9;
        --light: #f8fafc;
        --dark: #0f172a;
        --sidebar-width: 280px;
    }
    
    body { 
        font-family: 'Inter', sans-serif; 
        background: #f8fafc; 
        min-height: 100vh;
        color: #0f172a;
    }
    
    .sidebar { 
        width: var(--sidebar-width);
        background: linear-gradient(180deg, #111827 0%, #0b1224 100%); 
        color: #fff; 
        height: 100vh; 
        position: fixed; 
        top: 0; 
        left: 0; 
        padding: 22px 0; 
        overflow-y: auto;
        z-index: 1000;
        box-shadow: 4px 0 18px rgba(0, 0, 0, 0.35);
    }
    
    .sidebar .logo { 
        text-align: center; 
        margin-bottom: 26px; 
        padding: 0 18px;
    }
    
    .sidebar .logo-icon { 
        font-size: 34px; 
        margin-bottom: 10px; 
        color: #3b82f6;
    }
    
    .sidebar .logo-text h2 { 
        margin: 0; 
        font-size: 18px; 
        font-weight: 700;
    }
    
    .sidebar .logo-text p { 
        margin: 0; 
        font-size: 11px; 
        color: #94a3b8; 
    }
    
    .sidebar-menu { 
        list-style: none; 
        padding: 0;
        margin: 0;
    }
    
    .sidebar-menu li { 
        margin-bottom: 5px;
        padding: 0 10px;
    }
    
    .sidebar-menu a { 
        display: flex; 
        align-items: center; 
        gap: 14px;
        padding: 14px 16px; 
        color: #cbd5e1; 
        text-decoration: none; 
        border-radius: 10px; 
        transition: all 0.25s ease;
        font-size: 15px;
        font-weight: 600;
        position: relative;
        overflow: hidden;
    }
    
    .sidebar-menu a::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        width: 4px;
        height: 100%;
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        transform: translateX(-100%);
        transition: transform 0.25s ease;
    }
    
    .sidebar-menu a:hover { 
        background: rgba(59, 130, 246, 0.12); 
        color: #fff;
        transform: translateX(4px);
    }
    
    .sidebar-menu a:hover::before {
        transform: translateX(0);
    }
    
    .sidebar-menu a.active { 
        background: linear-gradient(135deg, rgba(59, 130, 246, 0.18) 0%, rgba(37, 99, 235, 0.18) 100%);
        color: #fff;
        border-left: 4px solid #3b82f6;
    }
    
    .sidebar-menu a i { 
        width: 20px;
        text-align: center;
        font-size: 16px;
    }
    
    .content { 
        margin-left: var(--sidebar-width);
        padding: 28px 32px;
        min-height: 100vh;
        width: calc(100% - var(--sidebar-width));
        background: #f8fafc;
    }
    
    .header { 
        margin-left: var(--sidebar-width);
        height: 70px;
        display: flex; 
        align-items: center; 
        justify-content: space-between; 
        padding: 0 28px; 
        background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        position: sticky;
        top: 0;
        z-index: 999;
        width: calc(100% - var(--sidebar-width));
        color: white;
        box-shadow: 0 2px 12px rgba(0,0,0,0.35);
    }
    
    .header-left {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .header-title { 
        font-size: 20px; 
        font-weight: 700; 
        color: white;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .header-logos {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .header-logo {
        height: 38px;
        width: auto;
        object-fit: contain;
        filter: drop-shadow(0 2px 6px rgba(0,0,0,0.3));
    }
    
    .header-info { 
        background: rgba(255, 255, 255, 0.08);
        padding: 9px 16px;
        border-radius: 999px;
        color: white; 
        font-weight: 600;
        font-size: 13px;
        white-space: nowrap;
        border: 1px solid rgba(255, 255, 255, 0.18);
    }
    
    .ballot-container {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        padding: 25px;
        margin-bottom: 25px;
    }
    
    .election-selector {
        background: white;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 20px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
    }
    
    .position-card {
        background: #f8fafc;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 25px;
        border-left: 4px solid var(--primary);
        box-shadow: 0 3px 10px rgba(0,0,0,0.05);
    }
    
    .candidate-card {
        background: white;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 15px;
        border: 1px solid #e2e8f0;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
    }
    
    .candidate-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    }
    
    .candidate-photo {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid #e2e8f0;
    }
    
    .candidate-info {
        flex: 1;
        padding: 0 15px;
    }
    
    .candidate-name {
        font-weight: 600;
        color: var(--dark);
        margin-bottom: 5px;
        font-size: 16px;
    }
    
    .candidate-party {
        color: var(--primary);
        font-weight: 500;
        font-size: 14px;
        margin-bottom: 8px;
    }
    
    .candidate-platform {
        color: #64748b;
        font-size: 14px;
        line-height: 1.4;
    }
    
    .vote-radio {
        margin-left: 15px;
    }
    
    .success-message {
        background: rgba(16, 185, 129, 0.1);
        border: 1px solid rgba(16, 185, 129, 0.3);
        border-radius: 8px;
        padding: 20px;
        text-align: center;
        margin-bottom: 25px;
    }
    
    .already-voted {
        background: rgba(239, 68, 68, 0.1);
        border: 1px solid rgba(239, 68, 68, 0.3);
        border-radius: 8px;
        padding: 20px;
        text-align: center;
        margin-bottom: 25px;
    }
    
    .btn-submit {
        background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
        color: white;
        border: none;
        border-radius: 8px;
        padding: 12px 24px;
        font-weight: 600;
        transition: all 0.3s ease;
        font-size: 16px;
    }
    
    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        color: white;
    }
    
    .btn-submit:disabled {
        background: #9ca3af;
        transform: none;
        box-shadow: none;
        cursor: not-allowed;
    }
    
    .btn-preview {
        background: linear-gradient(135deg, var(--info) 0%, #1e40af 100%);
        color: white;
        border: none;
        border-radius: 8px;
        padding: 12px 24px;
        font-weight: 600;
        transition: all 0.3s ease;
        font-size: 16px;
    }
    
    .btn-preview:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(59, 130, 246, 0.4);
        color: white;
    }
    
    .no-photo {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        background: #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        font-size: 24px;
        border: 3px solid #e2e8f0;
    }
    
    .election-status-badge {
        font-size: 11px;
        padding: 3px 8px;
        border-radius: 12px;
        font-weight: 600;
        margin-left: 8px;
    }
    
    .status-upcoming {
        background: rgba(245, 158, 11, 0.1);
        color: #f59e0b;
    }
    
    .status-active {
        background: rgba(16, 185, 129, 0.1);
        color: #10b981;
    }
    
    .status-completed {
        background: rgba(107, 114, 128, 0.1);
        color: #6b7280;
    }
    
    .status-voted {
        background: rgba(16, 185, 129, 0.1);
        color: var(--success);
    }
    
    .status-not-voted {
        background: rgba(239, 68, 68, 0.1);
        color: #ef4444;
    }
    
    .preview-selection {
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 10px;
    }
    
    .preview-position {
        font-weight: 600;
        color: var(--dark);
        margin-bottom: 5px;
    }
    
    .preview-candidate {
        color: #475569;
        font-size: 14px;
    }
    
    .preview-empty {
        color: #94a3b8;
        font-style: italic;
    }
    
    .disabled-ballot {
        opacity: 0.7;
        pointer-events: none;
    }
    
    .disabled-overlay {
        position: relative;
    }
    
    .disabled-overlay::after {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(255, 255, 255, 0.8);
        z-index: 10;
        border-radius: 8px;
    }
    
    .disabled-message {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background: rgba(59, 130, 246, 0.9);
        color: white;
        padding: 20px;
        border-radius: 10px;
        text-align: center;
        z-index: 11;
        width: 80%;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    }
    
    @media (max-width: 1024px) {
        .sidebar {
            width: 240px;
        }
        
        .content, .header {
            margin-left: 240px;
            width: calc(100% - 240px);
        }
    }
    
    @media (max-width: 768px) {
        .sidebar {
            width: 100%;
            height: auto;
            position: relative;
        }
        
        .content, .header {
            margin-left: 0;
            width: 100%;
        }
        
        .sidebar-menu {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 5px;
        }
        
        .sidebar-menu li {
            flex: 1;
            min-width: 120px;
        }
        
        .sidebar-menu a {
            justify-content: center;
            text-align: center;
            padding: 10px;
        }
        
        .sidebar-menu a i {
            margin-right: 0;
            margin-bottom: 5px;
        }
        
        .sidebar-menu a span {
            display: block;
            font-size: 11px;
        }
        
        .candidate-card {
            flex-direction: column;
            text-align: center;
        }
        
        .vote-radio {
            margin-left: 0;
            margin-top: 10px;
        }
        
        .candidate-info {
            padding: 15px 0;
        }
        
      .btn-group-mobile {
          display: flex;
          flex-direction: column;
          gap: 10px;
      }
      
      .btn-group-mobile .btn {
          width: 100%;
      }
  }

  /* Receipt styling */
  .receipt-print {
      font-family: 'Courier New', monospace;
      background: #fff;
      border: 1px dashed #94a3b8;
      border-radius: 8px;
      padding: 16px;
      color: #0f172a;
      text-align: left;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  .receipt-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      border-bottom: 1px dashed #cbd5e1;
      padding-bottom: 6px;
  }
  .receipt-header .title {
      font-weight: 800;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      font-size: 14px;
      text-align: center;
      flex: 1;
  }
  .receipt-meta {
      font-size: 12px;
      margin: 6px 0 10px;
      line-height: 1.5;
  }
  .receipt-meta strong {
      display: inline-block;
      width: 110px;
  }
  .receipt-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
      margin-bottom: 10px;
  }
  .receipt-table th,
  .receipt-table td {
      border-bottom: 1px dashed #cbd5e1;
      padding: 6px 4px;
  }
  .receipt-table th {
      text-align: left;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      font-size: 11px;
  }
  .receipt-footer {
      font-size: 11px;
      color: #475569;
      border-top: 1px dashed #cbd5e1;
      padding-top: 6px;
      margin-top: 4px;
      text-align: center;
  }
  .receipt-logo {
      width: 46px;
      height: 46px;
      object-fit: contain;
  }

  @media print {
      body {
          background: #fff;
          margin: 0;
          padding: 0;
      }
      body * {
          visibility: hidden;
      }
      #receiptPrint, #receiptPrint * {
          visibility: visible;
      }
      #receiptPrint {
          position: absolute;
          left: 0;
          top: 0;
          width: 100%;
          box-shadow: none;
          border: 1px solid #0f172a;
      }
      .no-print {
          display: none !important;
      }
  }
  </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
  <div class="logo">
    <div class="logo-icon"><i class="fas fa-vote-yea"></i></div>
    <div class="logo-text">
        <h2>Voting System</h2>
        <p>Student Panel</p>
    </div>
  </div>

  <ul class="sidebar-menu">
    <li><a href="student_dashboard.php">
        <i class="fas fa-home"></i>
        <span>Dashboard</span>
    </a></li>
    <li><a href="student_ballot.php" class="active">
        <i class="fas fa-vote-yea"></i>
        <span>My Ballot</span>
    </a></li>
    <li><a href="student_candidates.php">
        <i class="fas fa-users"></i>
        <span>Candidates</span>
    </a></li>
    <li><a href="student_results.php">
        <i class="fas fa-poll"></i>
        <span>Results</span>
    </a></li>
    <li><a href="logout.php" style="background:rgba(239,68,68,0.2);">
        <i class="fas fa-sign-out-alt"></i>
        <span>Logout</span>
    </a></li>
  </ul>
</div>

<!-- Header -->
<div class="header">
  <div class="header-left">
    <div class="header-logos">
      <img src="/cpsc logo2.png" alt="CPSC Logo" class="header-logo">
      <img src="/cpsc-csg.png" alt="CSG Logo" class="header-logo">
    </div>
    <div class="header-title">
      <i class="fas fa-vote-yea"></i> My Ballot
    </div>
  </div>
  <div class="header-info">
    <i class="fas fa-user-graduate me-1"></i><?= htmlspecialchars($student_name) ?>
  </div>
</div>

<!-- Content -->
<div class="content">
  <div class="ballot-container">
    <h2 class="mb-4">Cast Your Vote</h2>
    
    <!-- Election Selector -->
    <div class="election-selector">
      <label for="electionSelect" class="form-label fw-bold">Select Election:</label>
      <select id="electionSelect" class="form-select" onchange="if(this.value) window.location.href='student_ballot.php?election_id=' + this.value">
        <option value="">-- Select an Election --</option>
        <?php foreach ($all_elections as $e): 
            $now = date('Y-m-d H:i:s');
            $start = $e['start_at'];
            $end = $e['end_at'];
            
            // Use the EXACT SAME LOGIC as election.php
            if ($now >= $start && $now <= $end) {
                $status = "active";
                $status_text = "Active";
            } elseif ($now < $start) {
                $status = "upcoming";
                $status_text = "Upcoming";
            } else {
                $status = "completed";
                $status_text = "Completed";
            }
        ?>
          <option value="<?= $e['election_id'] ?>" <?= $election_id == $e['election_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($e['name']) ?> 
            (<?= date('M j, Y', strtotime($e['start_at'])) ?> - <?= date('M j, Y', strtotime($e['end_at'])) ?>)
            - <?= htmlspecialchars($e['school_year']) ?> <?= htmlspecialchars($e['semester']) ?>
            - <?= $status_text ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if (empty($all_elections)): ?>
        <div class="alert alert-warning mt-2 mb-0">
          <i class="fas fa-exclamation-triangle me-2"></i>
          No elections found for your school year/semester (<?= htmlspecialchars($student_school_year) ?> <?= htmlspecialchars($student_semester) ?>). Please contact administrator.
        </div>
      <?php endif; ?>
    </div>
    
    <?php if (isset($_GET['success']) && $_GET['success'] == 1): 
        $receipt = $_SESSION['ballot_receipt'] ?? null;
        if ($receipt && (int)$receipt['election_id'] !== (int)$election_id) {
            $receipt = null;
        }
    ?>
      <div class="success-message">
        <i class="fas fa-check-circle text-success mb-3" style="font-size: 3rem;"></i>
        <h4 class="text-success">Thank You for Voting!</h4>
        <p class="mb-3">Your ballot has been successfully submitted.</p>
        <?php if ($receipt && !empty($receipt['selections'])): ?>
          <div class="mb-3">
            <div id="receiptPrint" class="receipt-print">
              <div class="receipt-header">
                <img src="cpsc logo2.png" alt="CPSC Logo" class="receipt-logo">
                <div class="title">Official Ballot Receipt</div>
                <img src="cpsc-csg.png" alt="CSG Logo" class="receipt-logo">
              </div>
              <div class="receipt-meta">
                <div><strong>Election:</strong> <?= htmlspecialchars($receipt['election_name']) ?></div>
                <div><strong>Student:</strong> <?= htmlspecialchars($student_name) ?></div>
                <div><strong>Submitted:</strong> <?= date('M j, Y g:i A', strtotime($receipt['submitted_at'])) ?></div>
                <div><strong>School Yr/Sem:</strong> <?= htmlspecialchars($student_school_year) ?> <?= htmlspecialchars($student_semester) ?></div>
              </div>
              <table class="receipt-table">
                <thead>
                  <tr>
                    <th style="width:45%;">Position</th>
                    <th style="width:55%;">Selected Candidate</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($receipt['selections'] as $choice): ?>
                    <tr>
                      <td><?= htmlspecialchars($choice['position_name']) ?></td>
                      <td>
                        <?= htmlspecialchars($choice['candidate_name']) ?>
                        <?php if (!empty($choice['party_name'])): ?>
                          <div style="font-size:11px;color:#2563eb;">(<?= htmlspecialchars($choice['party_name']) ?>)</div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <div class="receipt-footer">
                This serves as your voter acknowledgment. Please keep for your records.
              </div>
            </div>
            <div class="mt-2 d-flex justify-content-end">
              <button class="btn btn-secondary btn-sm no-print" onclick="window.print();">
                <i class="fas fa-print me-1"></i> Print Receipt
              </button>
            </div>
          </div>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
          <a href="student_dashboard.php" class="btn btn-primary">Return to Dashboard</a>
          <?php if (!empty($election_id)): ?>
            <a href="student_tally.php?election_id=<?= $election_id ?>" class="btn btn-outline-primary">
              <i class="fas fa-chart-bar me-1"></i> View Live Tally
            </a>
          <?php endif; ?>
        </div>
      </div>
      <?php unset($_SESSION['ballot_receipt']); ?>
    <?php elseif ($has_voted && $election_status == 'active'): ?>
      <div class="already-voted">
        <i class="fas fa-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
        <h4 class="text-danger">You Have Already Voted</h4>
        <p class="mb-3">You have already cast your vote in this election.</p>
        <a href="student_dashboard.php" class="btn btn-primary">Return to Dashboard</a>
      </div>
    <?php elseif ($election_id > 0 && $election): ?>
      <!-- Ballot Form -->
      <div class="election-info mb-4 p-3 bg-light rounded">
        <h4>
          <?= htmlspecialchars($election['name']) ?>
          <span class="election-status-badge status-<?= $election_status ?>">
            <?= ucfirst($election_status) ?>
          </span>
        </h4>
        <?php if (!empty($election['description'])): ?>
          <p class="mb-0"><?= htmlspecialchars($election['description']) ?></p>
        <?php endif; ?>
        <small class="text-muted">
          <i class="far fa-calendar me-1"></i>
          <?= date('F j, Y g:i A', strtotime($election['start_at'])) ?> to 
          <?= date('F j, Y g:i A', strtotime($election['end_at'])) ?>
        </small>
        <div class="text-muted">
          <i class="fas fa-school me-1"></i>
          <?= htmlspecialchars($student_school_year) ?> <?= htmlspecialchars($student_semester) ?>
        </div>
        
        <?php if ($election_status == 'upcoming'): ?>
          <div class="alert alert-info mt-2 mb-0">
            <i class="fas fa-clock me-2"></i>
            This election hasn't started yet. You can preview the ballot, but voting will begin on <?= date('F j, Y g:i A', strtotime($election['start_at'])) ?>.
          </div>
        <?php elseif ($election_status == 'completed'): ?>
          <div class="alert alert-warning mt-2 mb-0">
            <i class="fas fa-exclamation-triangle me-2"></i>
            This election has already ended.
          </div>
        <?php endif; ?>
      </div>
      
      <?php if (isset($error_message)): ?>
        <div class="alert alert-danger"><?= e($error_message) ?></div>
      <?php endif; ?>
      
      <?php if (empty($positions)): ?>
        <div class="alert alert-info text-center">
          <i class="fas fa-info-circle me-2"></i>
          No positions available for this election.
        </div>
      <?php else: ?>
        <form method="POST" id="ballotForm">
          <?= csrf_field() ?>
          <input type="hidden" name="election_id" value="<?= $election_id ?>">
          
          <!-- Disabled overlay for upcoming elections -->
          <?php if ($election_status == 'upcoming'): ?>
            <div class="disabled-overlay">
              <div class="disabled-message">
                <i class="fas fa-clock mb-3" style="font-size: 3rem;"></i>
                <h5>Election Not Started</h5>
                <p>Voting will begin on <?= date('F j, Y g:i A', strtotime($election['start_at'])) ?></p>
                <p class="small">You can preview the ballot but cannot vote yet.</p>
              </div>
          <?php endif; ?>
          
          <?php foreach ($positions as $position): ?>
            <div class="position-card <?= $election_status != 'active' ? 'disabled-ballot' : '' ?>">
              <h4 class="mb-3"><?= htmlspecialchars($position['position_name']) ?></h4>
              <?php if (!empty($position['description'])): ?>
                <p class="text-muted mb-3"><?= htmlspecialchars($position['description']) ?></p>
              <?php endif; ?>
              
              <?php 
              $candidates = $candidates_by_position[$position['position_id']] ?? [];
              if (empty($candidates)): 
              ?>
                <div class="alert alert-warning">
                  <i class="fas fa-exclamation-triangle me-2"></i>
                  No candidates available for this position.
                </div>
              <?php else: ?>
                <div class="candidates-list">
                  <?php foreach ($candidates as $candidate): ?>
                    <div class="candidate-card">
                      <div class="candidate-photo-container">
                        <?php if (!empty($candidate['photo_url'])): ?>
                          <img src="<?= htmlspecialchars($candidate['photo_url']) ?>" alt="Candidate Photo" class="candidate-photo">
                        <?php else: ?>
                          <div class="no-photo">
                            <i class="fas fa-user"></i>
                          </div>
                        <?php endif; ?>
                      </div>
                      <div class="candidate-info">
                        <div class="candidate-name"><?= htmlspecialchars($candidate['full_name']) ?></div>
                        <?php if (!empty($candidate['party_name'])): ?>
                          <div class="candidate-party">
                            <i class="fas fa-landmark me-1"></i>
                            <?= htmlspecialchars($candidate['party_name']) ?>
                          </div>
                        <?php endif; ?>
                        <?php if (!empty($candidate['platform_text'])): ?>
                          <div class="candidate-platform"><?= htmlspecialchars($candidate['platform_text']) ?></div>
                        <?php endif; ?>
                      </div>
                      <div class="vote-radio">
                        <input 
                          type="radio" 
                          name="vote[<?= $position['position_id'] ?>]" 
                          value="<?= $candidate['candidate_id'] ?>" 
                          id="candidate_<?= $candidate['candidate_id'] ?>"
                          class="form-check-input"
                          <?= $election_status == 'active' && !$has_voted ? 'required' : 'disabled' ?>
                        >
                        <label class="form-check-label" for="candidate_<?= $candidate['candidate_id'] ?>">
                          Vote
                        </label>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          
          <?php if ($election_status == 'upcoming'): ?>
            </div> <!-- End disabled overlay -->
          <?php endif; ?>
          
          <?php if ($election_status == 'active' && !$has_voted): ?>
            <div class="text-center mt-4 btn-group-mobile">
              <button type="button" class="btn btn-preview mb-2" data-bs-toggle="modal" data-bs-target="#previewModal">
                <i class="fas fa-eye me-2"></i> Preview Ballot
              </button>
              <button type="submit" name="submit_ballot" class="btn btn-submit mb-2">
                <i class="fas fa-paper-plane me-2"></i> Submit Ballot
              </button>
            </div>
          <?php elseif ($election_status == 'upcoming'): ?>
            <div class="text-center mt-4">
              <button type="button" class="btn btn-preview mb-2" data-bs-toggle="modal" data-bs-target="#previewModal">
                <i class="fas fa-eye me-2"></i> Preview Ballot
              </button>
              <button type="button" class="btn btn-secondary mb-2" disabled>
                <i class="fas fa-clock me-2"></i> Voting Not Available
              </button>
            </div>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    <?php elseif ($election_id > 0 && !$election): ?>
      <div class="alert alert-danger text-center">
        <i class="fas fa-exclamation-triangle me-2"></i>
        The selected election is not available or does not exist.
      </div>
    <?php else: ?>
      <div class="alert alert-info text-center">
        <i class="fas fa-info-circle me-2"></i>
        Please select an election to view the ballot.
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="previewModalLabel">
          <i class="fas fa-eye me-2"></i>Ballot Preview
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info">
          <i class="fas fa-info-circle me-2"></i>
          Please review your selections before submitting. You can still make changes after previewing.
        </div>
        
        <div id="previewContent">
          <!-- Preview content will be dynamically inserted here -->
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Continue Editing</button>
        <?php if ($election_status == 'active' && !$has_voted): ?>
          <button type="button" class="btn btn-primary" onclick="document.getElementById('ballotForm').submit()">
            <i class="fas fa-paper-plane me-2"></i>Submit Ballot
          </button>
        <?php else: ?>
          <button type="button" class="btn btn-primary" disabled>
            <i class="fas fa-clock me-2"></i>Voting Not Available
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Form validation
document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('ballotForm');
  if (form) {
    form.addEventListener('submit', function(e) {
      const radioGroups = document.querySelectorAll('input[type="radio"]');
      const groups = {};
      
      // Group radio buttons by name
      radioGroups.forEach(radio => {
        if (!groups[radio.name]) {
          groups[radio.name] = [];
        }
        groups[radio.name].push(radio);
      });
      
      // Check if at least one radio is selected in each group
      let allSelected = true;
      for (const groupName in groups) {
        const group = groups[groupName];
        const hasSelection = Array.from(group).some(radio => radio.checked);
        
        if (!hasSelection) {
          allSelected = false;
          // Find the position name from the group name
          const positionId = groupName.replace('vote[', '').replace(']', '');
          const positionCard = document.querySelector(`input[name="${groupName}"]`).closest('.position-card');
          const positionName = positionCard ? positionCard.querySelector('h4').textContent : 'this position';
          
          // Highlight the position that needs a selection
          positionCard.style.borderLeftColor = '#ef4444';
          
          // Add error message if not already present
          if (!positionCard.querySelector('.selection-error')) {
            const errorDiv = document.createElement('div');
            errorDiv.className = 'alert alert-warning mt-2 selection-error';
            errorDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Please select a candidate for ${positionName}.`;
            positionCard.appendChild(errorDiv);
          }
        }
      }
      
      if (!allSelected) {
        e.preventDefault();
        // Scroll to the first error
        const firstError = document.querySelector('.selection-error');
        if (firstError) {
          firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
    });
    
    // Remove error styling when a radio is selected
    const radioButtons = document.querySelectorAll('input[type="radio"]');
    radioButtons.forEach(radio => {
      radio.addEventListener('change', function() {
        const positionCard = this.closest('.position-card');
        positionCard.style.borderLeftColor = '';
        
        const errorDiv = positionCard.querySelector('.selection-error');
        if (errorDiv) {
          errorDiv.remove();
        }
      });
    });
  }

  // Handle preview modal
  const previewModal = document.getElementById('previewModal');
  if (previewModal) {
    previewModal.addEventListener('show.bs.modal', function(event) {
      // Get all selected candidates
      const selectedCandidates = {};
      const radioGroups = document.querySelectorAll('input[type="radio"]:checked');
      
      radioGroups.forEach(radio => {
        const positionId = radio.name.replace('vote[', '').replace(']', '');
        const candidateId = radio.value;
        const candidateCard = radio.closest('.candidate-card');
        const candidateName = candidateCard.querySelector('.candidate-name').textContent;
        const positionName = candidateCard.closest('.position-card').querySelector('h4').textContent;
        
        selectedCandidates[positionId] = {
          positionName: positionName,
          candidateName: candidateName,
          candidateId: candidateId
        };
      });
      
      // Get all positions to show which ones are missing
      const allPositions = {};
      document.querySelectorAll('.position-card').forEach(positionCard => {
        const positionId = positionCard.querySelector('input[type="radio"]').name.replace('vote[', '').replace(']', '');
        const positionName = positionCard.querySelector('h4').textContent;
        allPositions[positionId] = positionName;
      });
      
      // Build preview HTML
      let previewHTML = '<h6 class="mb-3">Your Selections:</h6>';
      
      for (const positionId in allPositions) {
        const positionName = allPositions[positionId];
        const selection = selectedCandidates[positionId];
        
        previewHTML += `
          <div class="preview-selection">
            <div class="preview-position">${positionName}</div>
            <div class="preview-candidate">
              ${selection ? 
                `<i class="fas fa-check text-success me-2"></i>${selection.candidateName}` : 
                `<span class="preview-empty"><i class="fas fa-times text-warning me-2"></i>No selection made</span>`
              }
            </div>
          </div>
        `;
      }
      
      // Add summary
      const selectedCount = Object.keys(selectedCandidates).length;
      const totalCount = Object.keys(allPositions).length;
      
      previewHTML += `
        <div class="mt-4 p-3 rounded" style="background: #f8fafc;">
          <div class="row">
            <div class="col-6">
              <strong>Positions Selected:</strong> ${selectedCount} of ${totalCount}
            </div>
            <div class="col-6">
              <strong>Status:</strong> 
              ${selectedCount === totalCount ? 
                '<span class="text-success">Ready to Submit</span>' : 
                '<span class="text-warning">Incomplete</span>'
              }
            </div>
          </div>
        </div>
      `;
      
      document.getElementById('previewContent').innerHTML = previewHTML;
    });
  }
});
</script>

</body>
</html>
