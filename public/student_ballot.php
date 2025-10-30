
<?php
session_start();
require_once __DIR__ . '/../config/connect.php';

// Set timezone to match election.php
date_default_timezone_set('Asia/Manila'); // Change to your timezone

// Check if student is logged in
if (!isset($_SESSION['student_id'])) {
    header('Location: login_student.php');
    exit;
}

$student_id = $_SESSION['student_id'];

// Fetch student info
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, year_level FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];

// Get election_id from URL
$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

// Get ALL elections (active, upcoming, and past) for the dropdown
try {
    $all_elections = $pdo->query("
        SELECT * FROM election 
        ORDER BY start_at ASC
    ")->fetchAll();
    
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_ballot']) && !$has_voted) {
    try {
        // Check if election is active (current time between start and end)
        $stmt = $pdo->prepare("SELECT start_at, end_at FROM election WHERE election_id = ?");
        $stmt->execute([$election_id]);
        $election = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $now = date('Y-m-d H:i:s');
        if ($now < $election['start_at'] || $now > $election['end_at']) {
            $error_message = "This election is not currently active. Voting is only allowed during the election period.";
        } else {
            $pdo->beginTransaction();
            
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
            
            foreach ($_POST['vote'] as $position_id => $candidate_id) {
                if (!empty($candidate_id)) {
                    $stmt->execute([$ballot_id, $position_id, $candidate_id]);
                }
            }
            
            $pdo->commit();
            
            // Redirect to success page
            header('Location: student_ballot.php?success=1&election_id=' . $election_id);
            exit;
        }
        
    } catch (Exception $e) {
        $pdo->rollBack();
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
        WHERE c.election_id = ? AND c.approved = 1
        ORDER BY p.position_name
    ");
    $stmt->execute([$election_id]);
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
                c.photo_url
            FROM candidate c
            JOIN student s ON c.student_id = s.student_id
            LEFT JOIN party p ON c.party_id = p.party_id
            WHERE c.position_id = ? AND c.election_id = ? AND c.approved = 1
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([$position['position_id'], $election_id]);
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
        --primary: #667eea;
        --secondary: #764ba2;
        --success: #10b981;
        --warning: #f59e0b;
        --info: #3b82f6;
        --light: #f8fafc;
        --dark: #1e293b;
    }
    
    body { 
        font-family: 'Inter', sans-serif; 
        background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); 
        min-height: 100vh;
    }
    
    .sidebar { 
        width: 250px;
        background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%); 
        color: #fff; 
        height: 100vh; 
        position: fixed; 
        top: 0; 
        left: 0; 
        padding: 20px 0; 
        overflow-y: auto;
        z-index: 1000;
    }
    
    .sidebar .logo { 
        text-align: center; 
        margin-bottom: 30px; 
        padding: 0 15px;
    }
    
    .sidebar .logo-icon { 
        font-size: 32px; 
        margin-bottom: 8px; 
        color: var(--primary);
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
        padding: 12px 15px; 
        color: white; 
        text-decoration: none; 
        border-radius: 8px; 
        transition: 0.3s;
        font-size: 14px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    
    .sidebar-menu a:hover { 
        background: rgba(255,255,255,0.15); 
    }
    
    .sidebar-menu a.active { 
        background: rgba(102, 126, 234, 0.3); 
        border-left: 4px solid var(--primary);
    }
    
    .sidebar-menu a i { 
        margin-right: 10px; 
        width: 18px;
        text-align: center;
        font-size: 14px;
    }
    
    .content { 
        margin-left: 250px;
        padding: 20px;
        min-height: 100vh;
        width: calc(100% - 250px);
    }
    
    .header { 
        margin-left: 250px;
        height: 60px;
        display: flex; 
        align-items: center; 
        justify-content: space-between; 
        padding: 0 20px; 
        background: rgba(255,255,255,0.95);
        backdrop-filter: blur(10px);
        border-bottom: 1px solid #e2e8f0;
        position: sticky;
        top: 0;
        z-index: 999;
        width: calc(100% - 250px);
    }
    
    .header-title { 
        font-size: 18px; 
        font-weight: 700; 
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .header-info { 
        background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
        padding: 6px 12px;
        border-radius: 6px;
        color: white; 
        font-weight: 600;
        font-size: 12px;
        white-space: nowrap;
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
            width: 220px;
        }
        
        .content, .header {
            margin-left: 220px;
            width: calc(100% - 220px);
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
    <li><a href="index.php" style="background:rgba(239,68,68,0.2);">
        <i class="fas fa-sign-out-alt"></i>
        <span>Logout</span>
    </a></li>
  </ul>
</div>

<!-- Header -->
<div class="header">
  <div class="header-title">
    <i class="fas fa-vote-yea"></i> My Ballot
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
            - <?= $status_text ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if (empty($all_elections)): ?>
        <div class="alert alert-warning mt-2 mb-0">
          <i class="fas fa-exclamation-triangle me-2"></i>
          No elections found. Please contact administrator.
        </div>
      <?php endif; ?>
    </div>
    
    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
      <div class="success-message">
        <i class="fas fa-check-circle text-success mb-3" style="font-size: 3rem;"></i>
        <h4 class="text-success">Thank You for Voting!</h4>
        <p class="mb-3">Your ballot has been successfully submitted.</p>
        <a href="student_dashboard.php" class="btn btn-primary">Return to Dashboard</a>
      </div>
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
        <div class="alert alert-danger"><?= $error_message ?></div>
      <?php endif; ?>
      
      <?php if (empty($positions)): ?>
        <div class="alert alert-info text-center">
          <i class="fas fa-info-circle me-2"></i>
          No positions available for this election.
        </div>
      <?php else: ?>
        <form method="POST" id="ballotForm">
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
