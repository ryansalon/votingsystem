<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

function tallyCandidatePhotoUrl($photo_url) {
    if (empty($photo_url)) {
        return '/uploads/default.png';
    }
    $trimmed = ltrim($photo_url);
    if (stripos($trimmed, 'http://') === 0 || stripos($trimmed, 'https://') === 0 || strpos($trimmed, '//') === 0) {
        return $trimmed;
    }
    return '/' . ltrim($trimmed, '/');
}

// Helper to get base64 image for print receipt
function getBase64Image($path) {
    if (file_exists($path)) {
        $data = file_get_contents($path);
        $type = pathinfo($path, PATHINFO_EXTENSION);
        // Handle jpg/jpeg
        if ($type == 'jpg') $type = 'jpeg';
        return 'data:image/' . $type . ';base64,' . base64_encode($data);
    }
    return '';
}

$cpsc_logo_base64 = getBase64Image(__DIR__ . '/cpsc logo2.png');
$csg_logo_base64 = getBase64Image(__DIR__ . '/cpsc-csg.png');

// Allow both admin and staff to view; if unauthenticated, redirect before output when possible
$is_admin = isset($_SESSION["admin_id"]) && ($_SESSION["role"] ?? null) === "admin";
$is_staff = isset($_SESSION["staff_id"]) && ($_SESSION["role"] ?? null) === "staff";

if (!$is_admin && !$is_staff) {
    if (!headers_sent()) {
        header("Location: admin_login.php");
        exit;
    } else {
        echo "<div class='alert alert-danger text-center'>Please log in to view the vote tally.</div>";
        return;
    }
}

// Get election_id from URL or use active election
$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

// Get all elections for dropdown
$elections = $pdo->query("SELECT * FROM election ORDER BY start_at DESC")->fetchAll();

// If no election selected but there are elections, use the first one
if ($election_id == 0 && !empty($elections)) {
    $election_id = $elections[0]['election_id'];
}

// Fetch election details
$election = null;
if ($election_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM election WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch(PDO::FETCH_ASSOC);
}

// FIXED: Correct election status calculation using same logic as election.php
$current_time = date('Y-m-d H:i:s');
$election_status = '';
if ($election) {
    $start = $election['start_at'];
    $end = $election['end_at'];
    
    // Use proper date comparison for time-based status (same as election.php)
    if ($current_time >= $start && $current_time <= $end) {
        $election_status = 'active';
    } elseif ($current_time < $start) {
        $election_status = 'upcoming';
    } else {
        $election_status = 'completed';
    }
}

// Fetch vote tally data
$vote_tally = [];
$total_votes = 0;
$total_students = 0;
$voter_turnout = 0;
$winners = []; // Array to store winners
$print_positions = []; // for printing winners/leaders

if ($election_id > 0) {
    // Get total votes cast in this election
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT ballot_id) as total FROM ballot WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $total_votes = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get total number of students (for turnout calculation)
    $total_students = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
    $voter_turnout = $total_students > 0 ? round(($total_votes / $total_students) * 100, 2) : 0;
    
    // Get votes per candidate per position
    $stmt = $pdo->prepare("
        SELECT 
            p.position_id,
            p.position_name,
            c.candidate_id,
            CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) AS candidate_name,
            s.year_level,
            s.program_name,
            pt.party_name,
            pt.acronym,
            c.photo_url,
            COUNT(v.vote_id) AS vote_count
        FROM positions p
        LEFT JOIN candidate c ON p.position_id = c.position_id AND c.election_id = ? AND c.approved = 1
        LEFT JOIN student s ON c.student_id = s.student_id
        LEFT JOIN party pt ON c.party_id = pt.party_id
        LEFT JOIN vote v ON c.candidate_id = v.candidate_id 
            AND v.ballot_id IN (SELECT ballot_id FROM ballot WHERE election_id = ?)
        WHERE p.position_id IN (SELECT DISTINCT position_id FROM candidate WHERE election_id = ?)
        GROUP BY p.position_id, c.candidate_id
        ORDER BY 
            CASE 
                WHEN LOWER(p.position_name) = 'president' THEN 1
                WHEN LOWER(p.position_name) = 'vice president' THEN 2
                WHEN LOWER(p.position_name) = 'senator' THEN 3
                ELSE 99
            END,
            p.position_name,
            vote_count DESC
    ");
    $stmt->execute([$election_id, $election_id, $election_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Organize data by position
    foreach ($results as $row) {
        $position_id = $row['position_id'];
        if (!isset($vote_tally[$position_id])) {
            $vote_tally[$position_id] = [
                'position_name' => $row['position_name'],
                'total_votes' => 0,
                'candidates' => []
            ];
        }
        
        if ($row['candidate_id']) {
            $vote_tally[$position_id]['candidates'][] = [
                'candidate_id' => $row['candidate_id'],
                'candidate_name' => $row['candidate_name'] ?? 'Unknown Candidate',
                'year_level' => $row['year_level'],
                'program_name' => $row['program_name'],
                'party_name' => $row['party_name'],
                'acronym' => $row['acronym'],
                'photo_url' => $row['photo_url'],
                'vote_count' => $row['vote_count'],
                'percentage' => 0 // Will calculate after we have position total
            ];
            
            $vote_tally[$position_id]['total_votes'] += $row['vote_count'];
        }
    }
    
    // Calculate percentages for each candidate
    foreach ($vote_tally as $position_id => $position_data) {
        $position_total = $position_data['total_votes'];
        foreach ($vote_tally[$position_id]['candidates'] as $index => $candidate) {
            $percentage = $position_total > 0 ? round(($candidate['vote_count'] / $position_total) * 100, 2) : 0;
            $vote_tally[$position_id]['candidates'][$index]['percentage'] = $percentage;
        }
    }
    
    // NEW: Determine winners for completed elections
    if ($election_status === 'completed') {
        foreach ($vote_tally as $position_id => $position_data) {
            if (!empty($position_data['candidates'])) {
                // Find the maximum vote count for this position
                $max_votes = max(array_column($position_data['candidates'], 'vote_count'));
                
                // Get all candidates with the maximum votes (in case of tie)
                $position_winners = array_filter($position_data['candidates'], function($candidate) use ($max_votes) {
                    return $candidate['vote_count'] == $max_votes;
                });
                
                // Store winners for this position
                $winners[$position_id] = [
                    'position_name' => $position_data['position_name'],
                    'winners' => array_values($position_winners)
                ];
            }
        }
        if (!empty($winners)) {
            foreach ($winners as $pid => $pdata) {
                $print_positions[] = [
                    'position_name' => $pdata['position_name'],
                    'candidates' => $pdata['winners']
                ];
            }
        }
    }
    // If not completed or no winners yet, use current leaders for print
    if (empty($print_positions) && !empty($vote_tally)) {
        foreach ($vote_tally as $pid => $pdata) {
            if (empty($pdata['candidates'])) {
                continue;
            }
            $maxVotes = max(array_column($pdata['candidates'], 'vote_count'));
            $leaders = array_values(array_filter($pdata['candidates'], function($c) use ($maxVotes) {
                return $c['vote_count'] == $maxVotes;
            }));
            $print_positions[] = [
                'position_name' => $pdata['position_name'],
                'candidates' => $leaders
            ];
        }
    }
}

// Get recent votes for the activity feed
// Vote secrecy: only ballot timestamps are exposed - no voter names or IDs.
$recent_votes = [];
if ($election_id > 0) {
    $stmt = $pdo->prepare("
        SELECT 
            b.submitted_at
        FROM ballot b
        WHERE b.election_id = ?
        ORDER BY b.submitted_at DESC
        LIMIT 10
    ");
    $stmt->execute([$election_id]);
    $recent_votes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Vote Tally - Electronic Voting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #3b82f6;
            --secondary: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --dark: #1e293b;
            --light: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --gray-900: #0f172a;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            min-height: 100vh;
            color: #334155;
        }
        
        .tally-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 24px;
            margin: 20px;
            border: 1px solid #e2e8f0;
        }
        
        .election-selector {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
        }
        
        .form-select {
            background: white;
            border: 1px solid #cbd5e1;
            color: #334155;
            border-radius: 6px;
            padding: 10px 16px;
        }
        
        .form-select:focus {
            background: white;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            color: #334155;
        }
        
        .position-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
            border-left: 4px solid var(--primary);
        }
        
        .candidate-row {
            background: white;
            border-radius: 6px;
            padding: 16px;
            margin-bottom: 12px;
            border: 1px solid #e2e8f0;
            transition: all 0.2s ease;
        }
        
        .candidate-row:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        
        .candidate-row.leading {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-left: 4px solid var(--success);
        }
        
        .vote-count {
            font-weight: 700;
            font-size: 18px;
            color: var(--dark);
        }
        
        .vote-bar-container {
            height: 20px;
            background: #f1f5f9;
            border-radius: 10px;
            overflow: hidden;
            margin: 10px 0;
            position: relative;
        }
        
        .vote-fill {
            height: 100%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 10px;
            transition: width 0.8s ease;
            position: relative;
            min-width: 0%;
        }
        
        .vote-fill.leading {
            background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
        }
        
        .percentage-text {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-weight: 600;
            font-size: 12px;
            color: var(--dark);
            z-index: 2;
        }
        
        .leading-badge {
            background: var(--success);
            color: white;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
            margin-left: 8px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            text-align: left;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
            transition: all 0.2s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin: 8px 0;
            color: var(--primary);
        }
        
        .stat-card.total-votes .stat-number {
            color: var(--success);
        }
        
        .stat-card.turnout .stat-number {
            color: var(--warning);
        }
        
        .last-updated {
            background: #f8fafc;
            border-radius: 6px;
            padding: 12px 16px;
            margin-bottom: 20px;
            text-align: left;
            font-size: 14px;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }
        
        .party-badge {
            background: #f1f5f9;
            color: #475569;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-right: 6px;
            margin-bottom: 6px;
            border: 1px solid #e2e8f0;
        }
        
        .auto-refresh-toggle {
            background: #f8fafc;
            border-radius: 6px;
            padding: 16px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid #e2e8f0;
        }
        
        .candidate-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .candidate-avatar {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 16px;
            flex-shrink: 0;
        }
        
        .candidate-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: inherit;
        }
        
        .candidate-details h5 {
            margin: 0 0 4px 0;
            color: var(--dark);
            font-weight: 600;
        }
        
        .candidate-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 6px;
        }
        
        .meta-badge {
            background: #f8fafc;
            color: #475569;
            padding: 3px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 500;
            border: 1px solid #e2e8f0;
        }
        
        .activity-feed {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            flex-shrink: 0;
        }
        
        .refresh-btn {
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 10px 16px;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        
        .refresh-btn:hover {
            background: var(--secondary);
            transform: translateY(-1px);
        }
        
        .export-btn {
            display: none;
        }

        /* Winners Section */
        .winner-card {
            background: #fffbeb;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 16px;
            border: 1px solid #fcd34d;
            border-left: 4px solid var(--warning);
        }
        
        .winner-avatar {
            position: relative;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        }
        
        .winner-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: inherit;
        }
        
        .crown-icon {
            position: absolute;
            top: -6px;
            right: -6px;
            background: #f59e0b;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            border: 2px solid white;
        }
        
        .winner-votes {
            font-size: 20px;
            font-weight: 800;
            color: #d97706;
            margin-bottom: 4px;
        }
        
        .winner-badge {
            background: var(--warning);
            color: white;
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 700;
        }
        
        .winners-section .position-card {
            border-left: 4px solid var(--warning);
        }
        
        /* Header styling */
        .section-header {
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        
        .section-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            color: var(--dark);
        }
        
        .section-header h3 {
            font-size: 1.1rem;
            font-weight: 600;
            margin: 4px 0 0 0;
            color: #64748b;
        }
        
        /* Status indicators */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .form-check-input:checked {
            background-color: var(--success);
            border-color: var(--success);
        }
        
        .badge {
            font-weight: 600;
            padding: 6px 10px;
            border-radius: 6px;
        }
        
        @media (max-width: 768px) {
            .tally-container {
                padding: 16px;
                margin: 10px;
            }
            
            .candidate-info {
                flex-direction: column;
                text-align: left;
                gap: 8px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .auto-refresh-toggle {
                flex-direction: column;
                gap: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="tally-container">
        <!-- Header Section -->
        <div class="section-header">
            <h2><i class="fas fa-chart-bar me-2"></i>Election Progress</h2>
            <h3><i class="fas fa-sync-alt me-2"></i>Live Vote Tally Updates</h3>
        </div>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="mb-1">Vote Tally Dashboard</h4>
                <p class="text-muted mb-0">Real-time election results and analytics</p>
            </div>
            <div>
                <button type="button" class="refresh-btn" onclick="updateVoteTally()">
                    <i class="fas fa-sync-alt me-2"></i>Refresh
                </button>
                <button type="button" class="refresh-btn" style="margin-left:8px; background:#111827;" onclick="printWinnersReceipt()">
                    <i class="fas fa-print me-2"></i>Print Winners
                </button>
            </div>
        </div>
        
        <!-- Election Selector -->
        <div class="election-selector">
            <label for="electionSelect" class="form-label fw-bold">Select Election:</label>
            <select id="electionSelect" class="form-select" onchange="if(this.value) window.location.href='vote_tally.php?election_id=' + this.value">
                <option value="">-- Select an Election --</option>
                <?php foreach ($elections as $e): 
                    // FIXED: Use correct status calculation (same as election.php)
                    $now = date('Y-m-d H:i:s');
                    $status = '';
                    $e_start = $e['start_at'];
                    $e_end = $e['end_at'];
                    
                    // Use proper date comparison for time-based status
                    if ($now >= $e_start && $now <= $e_end) {
                        $status = 'active';
                    } elseif ($now < $e_start) {
                        $status = 'upcoming';
                    } else {
                        $status = 'completed';
                    }
                ?>
                    <option value="<?= $e['election_id'] ?>" <?= $election_id == $e['election_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($e['name']) ?> 
                        (<?= date('M j, Y', strtotime($e['start_at'])) ?> - <?= date('M j, Y', strtotime($e['end_at'])) ?>)
                        - <?= ucfirst($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if ($election_id > 0 && $election): ?>
            <!-- Election Info -->
            <div class="election-info mb-4 p-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-2"><?= htmlspecialchars($election['name']) ?></h5>
                        <?php if (!empty($election['description'])): ?>
                            <p class="mb-2 text-muted"><?= htmlspecialchars($election['description']) ?></p>
                        <?php endif; ?>
                        <div class="d-flex gap-4">
                            <small class="text-muted">
                                <i class="far fa-calendar me-1"></i>
                                Starts: <?= date('M j, Y g:i A', strtotime($election['start_at'])) ?>
                            </small>
                            <small class="text-muted">
                                <i class="far fa-calendar me-1"></i>
                                Ends: <?= date('M j, Y g:i A', strtotime($election['end_at'])) ?>
                            </small>
                        </div>
                    </div>
                    <!-- Election Status Badge -->
                    <div>
                        <?php if ($election_status === 'upcoming'): ?>
                            <span class="status-badge bg-warning text-dark">Upcoming</span>
                        <?php elseif ($election_status === 'active'): ?>
                            <span class="status-badge bg-success">Active</span>
                        <?php else: ?>
                            <span class="status-badge bg-secondary">Completed</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-card total-votes">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-vote-yea fa-2x me-3" style="color: #10b981;"></i>
                        <div>
                            <h6 class="mb-1">Total Votes Cast</h6>
                            <div class="stat-number" id="totalVotes"><?= $total_votes ?></div>
                            <small class="text-muted">Ballots Processed</small>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card turnout">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-users fa-2x me-3" style="color: #f59e0b;"></i>
                        <div>
                            <h6 class="mb-1">Voter Turnout</h6>
                            <div class="stat-number" id="voterTurnout"><?= $voter_turnout ?>%</div>
                            <small class="text-muted"><?= $total_votes ?> of <?= $total_students ?> students</small>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-medal fa-2x me-3" style="color: #3b82f6;"></i>
                        <div>
                            <h6 class="mb-1">Positions</h6>
                            <div class="stat-number"><?= count($vote_tally) ?></div>
                            <small class="text-muted">Contested Positions</small>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-user-tie fa-2x me-3" style="color: #8b5cf6;"></i>
                        <div>
                            <h6 class="mb-1">Candidates</h6>
                            <div class="stat-number" id="totalCandidates">
                                <?php
                                    $total_candidates = 0;
                                    foreach ($vote_tally as $position) {
                                        $total_candidates += count($position['candidates']);
                                    }
                                    echo $total_candidates;
                                ?>
                            </div>
                            <small class="text-muted">Total Candidates</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Auto Refresh Toggle -->
            <div class="auto-refresh-toggle">
                <div>
                    <i class="fas fa-sync-alt me-2"></i>
                    <span class="fw-bold">Auto-refresh enabled</span>
                    <small class="text-muted d-block">Updates every 10 seconds</small>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="autoRefreshToggle" checked>
                    <label class="form-check-label" for="autoRefreshToggle">Live Updates</label>
                </div>
            </div>
            
            <!-- Last Updated -->
            <div class="last-updated" id="lastUpdated">
                <i class="fas fa-clock me-2"></i>
                Last updated: <span id="updateTime"><?= date('F j, Y g:i:s A') ?></span>
                <span class="ms-2" id="refreshStatus"></span>
            </div>
            
            <?php if (empty($vote_tally)): ?>
                <div class="text-center py-4">
                    <i class="fas fa-chart-bar fa-3x mb-3 text-muted"></i>
                    <h5>No Votes Recorded</h5>
                    <p class="text-muted">No votes have been cast in this election yet.</p>
                </div>
            <?php else: ?>
                <!-- Vote Tally by Position -->
                <?php foreach ($vote_tally as $position_id => $position_data): 
                    $candidates = $position_data['candidates'];
                    if (empty($candidates)) continue;
                    
                    // Find the leading candidate(s)
                    $max_votes = max(array_column($candidates, 'vote_count'));
                ?>
                    <div class="position-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0"><?= htmlspecialchars($position_data['position_name']) ?></h5>
                            <span class="badge bg-primary"><?= $position_data['total_votes'] ?> total votes</span>
                        </div>
                        
                        <?php foreach ($candidates as $candidate): 
                            $is_leading = $candidate['vote_count'] == $max_votes && $max_votes > 0;
                            $initials = '';
                            $name_parts = explode(' ', $candidate['candidate_name']);
                            foreach ($name_parts as $part) {
                                if (!empty(trim($part))) {
                                    $initials .= strtoupper(substr(trim($part), 0, 1));
                                }
                            }
                            $photo = tallyCandidatePhotoUrl($candidate['photo_url'] ?? '');
                        ?>
                            <div class="candidate-row <?= $is_leading ? 'leading' : '' ?>" id="candidate_<?= $candidate['candidate_id'] ?>">
                                <div class="row align-items-center">
                                    <div class="col-md-7">
                                        <div class="candidate-info">
                                            <div class="candidate-avatar">
                                                <?php if (!empty($candidate['photo_url'])): ?>
                                                    <img src="<?= htmlspecialchars($photo) ?>" alt="Candidate Photo" onerror="this.src='/uploads/default.png'">
                                                <?php else: ?>
                                                    <?= $initials ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="candidate-details">
                                                <h6 class="mb-1">
                                                    <?= htmlspecialchars($candidate['candidate_name']) ?>
                                                    <?php if ($is_leading): ?>
                                                        <span class="leading-badge">LEADING</span>
                                                    <?php endif; ?>
                                                </h6>
                                                <?php if (!empty($candidate['party_name'])): ?>
                                                    <span class="party-badge">
                                                        <i class="fas fa-flag me-1"></i>
                                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <div class="candidate-meta">
                                                    <?php if (!empty($candidate['program_name'])): ?>
                                                        <span class="meta-badge">
                                                            <i class="fas fa-graduation-cap"></i>
                                                            <?= htmlspecialchars($candidate['program_name']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($candidate['year_level'])): ?>
                                                        <span class="meta-badge">
                                                            <i class="fas fa-calendar"></i>
                                                            Year <?= htmlspecialchars($candidate['year_level']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="vote-count" id="votes_<?= $candidate['candidate_id'] ?>">
                                                <?= $candidate['vote_count'] ?> votes
                                            </span>
                                            <span class="fw-bold text-dark">
                                                <?= $candidate['percentage'] ?>%
                                            </span>
                                        </div>
                                        <div class="vote-bar-container">
                                            <div class="vote-fill <?= $is_leading ? 'leading' : '' ?>" 
                                                 id="bar_<?= $candidate['candidate_id'] ?>"
                                                 style="width: <?= $candidate['percentage'] ?>%">
                                            </div>
                                            <span class="percentage-text"><?= $candidate['percentage'] ?>%</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Winners Section for Completed Elections -->
        <?php if ($election_status === 'completed' && !empty($winners)): ?>
            <div class="winners-section mt-4">
                <div class="section-header">
                    <h2><i class="fas fa-trophy me-2"></i>Election Results</h2>
                    <h3>Official Winners Declaration</h3>
                </div>
                
                <?php foreach ($winners as $position_id => $position_data): ?>
                    <div class="position-card">
                        <h5 class="mb-3"><?= htmlspecialchars($position_data['position_name']) ?></h5>
                            
                            <?php foreach ($position_data['winners'] as $winner): 
                                $initials = '';
                                $name_parts = explode(' ', $winner['candidate_name']);
                                foreach ($name_parts as $part) {
                                    if (!empty(trim($part))) {
                                        $initials .= strtoupper(substr(trim($part), 0, 1));
                                    }
                                }
                                $winner_photo = tallyCandidatePhotoUrl($winner['photo_url'] ?? '');
                            ?>
                                <div class="winner-card">
                                    <div class="row align-items-center">
                                        <div class="col-md-8">
                                            <div class="candidate-info">
                                                <div class="candidate-avatar winner-avatar">
                                                    <?php if (!empty($winner['photo_url'])): ?>
                                                        <img src="<?= htmlspecialchars($winner_photo) ?>" alt="Candidate Photo" onerror="this.src='/uploads/default.png'">
                                                    <?php else: ?>
                                                        <?= $initials ?>
                                                    <?php endif; ?>
                                                    <div class="crown-icon">
                                                        <i class="fas fa-crown"></i>
                                                    </div>
                                                </div>
                                                <div class="candidate-details">
                                                    <h6 class="mb-1"><?= htmlspecialchars($winner['candidate_name']) ?></h6>
                                                    <?php if (!empty($winner['party_name'])): ?>
                                                        <span class="party-badge">
                                                            <i class="fas fa-flag me-1"></i>
                                                            <?= htmlspecialchars($winner['party_name']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <div class="candidate-meta">
                                                        <?php if (!empty($winner['program_name'])): ?>
                                                            <span class="meta-badge">
                                                                <i class="fas fa-graduation-cap"></i>
                                                                <?= htmlspecialchars($winner['program_name']) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($winner['year_level'])): ?>
                                                            <span class="meta-badge">
                                                                <i class="fas fa-calendar"></i>
                                                                Year <?= htmlspecialchars($winner['year_level']) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4 text-end">
                                            <div class="winner-votes">
                                                <?= $winner['vote_count'] ?> votes
                                            </div>
                                            <div class="winner-percentage text-muted mb-2">
                                                <?= $winner['percentage'] ?>% of votes
                                            </div>
                                            <div class="winner-badge">
                                                <i class="fas fa-trophy me-1"></i>
                                                WINNER
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Recent Activity Feed -->
            <?php if (!empty($recent_votes)): ?>
                <div class="activity-feed">
                    <h6 class="mb-3"><i class="fas fa-history me-2"></i>Recent Voting Activity</h6>
                    <div id="activityFeed">
                        <?php foreach ($recent_votes as $vote): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-vote-yea"></i>
                                </div>
                                <div class="activity-content">
                                    <strong>A voter</strong> cast their vote
                                    <div class="activity-time">
                                        <?= date('M j, g:i A', strtotime($vote['submitted_at'])) ?>
                                    </div>
                                </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Hidden receipt content for COMELEC-style print -->
                <div id="winnersReceipt" style="display:none;">
                    <div class="receipt">
                        <div class="header">
                            <h3>COMELEC Official Winners</h3>
                            <div style="font-size:12px;">
                                Election: <?= htmlspecialchars($election['name'] ?? '') ?><br>
                                Period: <?= isset($election['start_at']) ? date('M j, Y g:i A', strtotime($election['start_at'])) : '' ?>
                                - <?= isset($election['end_at']) ? date('M j, Y g:i A', strtotime($election['end_at'])) : '' ?><br>
                                Printed: <?= date('M j, Y g:i A') ?>
                            </div>
                        </div>
                        <?php foreach ($winners as $position_id => $position_data): ?>
                            <div class="position" style="margin-bottom:10px;">
                                <h4 style="margin:0 0 4px 0; font-size:14px;"><?= htmlspecialchars($position_data['position_name']) ?></h4>
                                <?php foreach ($position_data['winners'] as $winner): ?>
                                    <div class="winner-line" style="font-size:13px; display:flex; justify-content:space-between;">
                                        <span class="name"><strong><?= htmlspecialchars($winner['candidate_name']) ?></strong><?php if (!empty($winner['party_name'])): ?> (<?= htmlspecialchars($winner['party_name']) ?>)<?php endif; ?></span>
                                        <span class="votes"><?= $winner['vote_count'] ?> votes</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div id="winnersReceipt" style="display:none;"></div>
        <?php endif; ?>
            
        <?php else: ?>
            <div class="alert alert-info text-center py-4">
                <i class="fas fa-info-circle me-2 fa-2x"></i>
                <h5>No Election Selected</h5>
                <p class="mb-0">Please select an election from the dropdown above to view the live vote tally.</p>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let autoRefreshInterval;
        const refreshInterval = 10000; // 10 seconds
        let isUpdating = false;
        window.printPositions = <?php echo json_encode($print_positions ?? []); ?>;
        
        // Function to update the vote tally
        function updateVoteTally() {
            if (isUpdating) return;
            
            isUpdating = true;
            const electionId = <?= $election_id ?>;
            if (!electionId) {
                isUpdating = false;
                return;
            }
            
            document.getElementById('refreshStatus').innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
            
            fetch(`get_live_tally.php?election_id=${electionId}&t=${new Date().getTime()}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Update total votes
                        document.getElementById('totalVotes').textContent = data.total_votes;
                        document.getElementById('voterTurnout').textContent = data.voter_turnout + '%';
                        
                        // Update each candidate's vote count and progress bar
                        data.tally.forEach(position => {
                            position.candidates.forEach(candidate => {
                                const votesElement = document.getElementById(`votes_${candidate.candidate_id}`);
                                const barElement = document.getElementById(`bar_${candidate.candidate_id}`);
                                const candidateRow = document.getElementById(`candidate_${candidate.candidate_id}`);
                                
                                if (votesElement) {
                                    votesElement.textContent = `${candidate.vote_count} votes`;
                                }
                                if (barElement) {
                                    // Animate the progress bar
                                    barElement.style.transition = 'width 0.8s ease';
                                    barElement.style.width = `${candidate.percentage}%`;
                                    // Update percentage text
                                    barElement.parentElement.querySelector('.percentage-text').textContent = `${candidate.percentage}%`;
                                }
                            });
                        });
                        
                        // Update leading badges
                        updateLeadingBadges(data.tally);
                        
                        // Update activity feed
                        updateActivityFeed(data.recent_votes);
                        
                        // Update last updated time
                        document.getElementById('updateTime').textContent = new Date().toLocaleString();
                        document.getElementById('refreshStatus').innerHTML = '<span class="text-success"><i class="fas fa-check me-1"></i>Updated</span>';
                        
                        // Clear success status after 2 seconds
                        setTimeout(() => {
                            document.getElementById('refreshStatus').innerHTML = '';
                        }, 2000);
                    } else {
                        document.getElementById('refreshStatus').innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Update failed</span>';
                    }
                })
                .catch(error => {
                    console.error('Error updating vote tally:', error);
                    document.getElementById('refreshStatus').innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Update failed</span>';
                })
                .finally(() => {
                    isUpdating = false;
                });
        }
        
        // Function to update leading badges
        function updateLeadingBadges(tally) {
            // Remove all existing leading badges and classes
            document.querySelectorAll('.leading-badge').forEach(badge => {
                badge.remove();
            });
            document.querySelectorAll('.candidate-row.leading').forEach(row => {
                row.classList.remove('leading');
            });
            document.querySelectorAll('.vote-fill.leading').forEach(fill => {
                fill.classList.remove('leading');
            });
            
            // Add leading badges to candidates with highest votes in each position
            tally.forEach(position => {
                if (position.candidates.length > 0) {
                    const maxVotes = Math.max(...position.candidates.map(c => c.vote_count));
                    if (maxVotes > 0) {
                        position.candidates.forEach(candidate => {
                            if (candidate.vote_count === maxVotes) {
                                const candidateRow = document.getElementById(`candidate_${candidate.candidate_id}`);
                                const barElement = document.getElementById(`bar_${candidate.candidate_id}`);
                                const candidateName = candidateRow.querySelector('h6');
                                
                                if (candidateRow && candidateName && !candidateName.querySelector('.leading-badge')) {
                                    candidateRow.classList.add('leading');
                                    if (barElement) {
                                        barElement.classList.add('leading');
                                    }
                                    
                                    const badge = document.createElement('span');
                                    badge.className = 'leading-badge';
                                    badge.textContent = 'LEADING';
                                    candidateName.appendChild(badge);
                                }
                            }
                        });
                    }
                }
            });
        }
        
        // Function to update activity feed
        function updateActivityFeed(recentVotes) {
            const activityFeed = document.getElementById('activityFeed');
            if (!activityFeed || !recentVotes) return;
            
            let activityHTML = '';
            recentVotes.forEach(vote => {
                activityHTML += `
                    <div class="activity-item">
                        <div class="activity-icon">
                            <i class="fas fa-vote-yea"></i>
                        </div>
                        <div class="activity-content">
                            <strong>A voter</strong> cast their vote
                            <div class="activity-time">
                                ${new Date(vote.submitted_at).toLocaleString()}
                            </div>
                        </div>
                    </div>
                `;
            });
            
            activityFeed.innerHTML = activityHTML;
        }
        
        // Print winners receipt (Official Certificate of Canvass style)
        function printWinnersReceipt() {
            let data = window.printPositions || [];
            // Fallback: scrape current DOM winners if data is empty
            if (!data || data.length === 0) {
                const sections = document.querySelectorAll('.winners-section .position-card');
                data = [];
                sections.forEach(sec => {
                    const posName = (sec.querySelector('h5')?.textContent || '').trim();
                    const cands = [];
                    sec.querySelectorAll('.winner-card').forEach(card => {
                        const name = (card.querySelector('.candidate-details h6')?.textContent || '').trim();
                        const party = (card.querySelector('.party-badge')?.textContent || '').trim();
                        const votesText = (card.querySelector('.winner-votes')?.textContent || '').trim();
                        const votes = parseInt((votesText || '0').replace(/\D/g, ''), 10) || 0;
                        cands.push({ candidate_name: name, party_name: party, vote_count: votes });
                    });
                    if (posName && cands.length > 0) {
                        data.push({ position_name: posName, candidates: cands });
                    }
                });
            }
            if (!data || data.length === 0) {
                alert('No winners or leaders to print yet.');
                return;
            }
            const metaName = <?= json_encode($election['name'] ?? 'Election') ?>;
            const metaStart = <?= json_encode(isset($election['start_at']) ? date('M j, Y', strtotime($election['start_at'])) : '') ?>;
            const metaEnd = <?= json_encode(isset($election['end_at']) ? date('M j, Y', strtotime($election['end_at'])) : '') ?>;
            const printed = new Date().toLocaleString();
            
            // Use server-side generated Base64 images to ensure they load in print window
            const cpscLogoUrl = "<?= $cpsc_logo_base64 ?>";
            const csgLogoUrl = "<?= $csg_logo_base64 ?>";

            let html = `
                <div class="official-header" style="position: relative; margin-bottom: 40px; min-height: 100px; width: 100%; display: flex; align-items: center; justify-content: center;">
                    <div style="position: absolute; left: 0; top: 0;">
                        <img src="${cpscLogoUrl}" alt="CPSC Logo" style="height: 100px; width: auto;">
                    </div>
                    <div style="text-align: center; width: 100%; padding: 0 110px; box-sizing: border-box;">
                        <h2 style="font-size: 18pt; margin: 0; line-height: 1.2;">COMMISSION ON ELECTIONS</h2>
                        <h3 style="font-size: 14pt; margin: 5px 0 10px 0; font-weight: normal;">OFFICIAL CERTIFICATE OF CANVASS</h3>
                        <div class="election-meta" style="font-size: 11pt;">
                            <strong>Election Event:</strong> ${metaName}<br>
                            <strong>Date:</strong> ${metaStart} to ${metaEnd}
                        </div>
                    </div>
                    <div style="position: absolute; right: 0; top: 0;">
                        <img src="${csgLogoUrl}" alt="CSG Logo" style="height: 100px; width: auto;">
                    </div>
                </div>

                <div class="certification-text">
                    <p>WE HEREBY CERTIFY that the following is a true and correct statement of the votes cast for each candidate in the election held on the dates stated above.</p>
                </div>

                <div class="results-table-container">
            `;
            
            data.forEach(pp => {
                html += `
                    <div class="position-group">
                        <div class="position-title">${pp.position_name}</div>
                        <table class="results-table">
                            <thead>
                                <tr>
                                    <th style="width: 50%">Candidate Name</th>
                                    <th style="width: 30%">Party / Affiliation</th>
                                    <th style="width: 20%; text-align: right;">Total Votes</th>
                                </tr>
                            </thead>
                            <tbody>
                `;
                
                // Sort candidates by vote count descending
                pp.candidates.sort((a, b) => b.vote_count - a.vote_count);
                
                (pp.candidates || []).forEach(c => {
                    html += `
                        <tr>
                            <td><strong>${c.candidate_name}</strong></td>
                            <td>${c.party_name || 'Independent'}</td>
                            <td style="text-align: right;">${c.vote_count}</td>
                        </tr>
                    `;
                });
                
                html += `
                            </tbody>
                        </table>
                    </div>
                `;
            });

            html += `
                </div>

                <div class="footer-certification">
                    <p>IN WITNESS WHEREOF, we have hereunto set our hands this <u>${new Date().toLocaleDateString()}</u> at <u>Taguig City, Philippines</u>.</p>
                </div>

                <div class="signatories">
                    <div class="signatory-box">
                        <div class="line"></div>
                        <div class="title">Chairman, Board of Canvassers</div>
                    </div>
                    <div class="signatory-box">
                        <div class="line"></div>
                        <div class="title">Member</div>
                    </div>
                    <div class="signatory-box">
                        <div class="line"></div>
                        <div class="title">Member</div>
                    </div>
                </div>
                
                <div class="system-footer">
                    Generated by: Electronic Voting System | Printed: ${printed}
                </div>
            `;

            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                  <head>
                    <title>Official Certificate of Canvass</title>
                    <style>
                      @page { size: A4; margin: 2cm; }
                      body { 
                        font-family: "Times New Roman", Times, serif; 
                        color: #000; 
                        padding: 0; 
                        margin: 0; 
                        font-size: 12pt;
                        line-height: 1.3;
                      }
                      .official-header { text-align: center; margin-bottom: 30px; }
                      .official-header h2 { margin: 0; font-size: 18pt; text-transform: uppercase; letter-spacing: 1px; }
                      .official-header h3 { margin: 5px 0 0 0; font-size: 14pt; font-weight: normal; text-transform: uppercase; }
                      .election-meta { margin-top: 15px; font-size: 11pt; }
                      
                      .certification-text { margin-bottom: 20px; text-align: justify; }
                      
                      .position-group { margin-bottom: 20px; break-inside: avoid; }
                      .position-title { 
                        background-color: #f3f4f6; 
                        border: 1px solid #000; 
                        padding: 5px 10px; 
                        font-weight: bold; 
                        text-transform: uppercase; 
                        text-align: center;
                        font-size: 11pt;
                      }
                      
                      .results-table { width: 100%; border-collapse: collapse; border: 1px solid #000; border-top: none; }
                      .results-table th { border: 1px solid #000; padding: 6px; font-size: 10pt; text-transform: uppercase; background: #fff; }
                      .results-table td { border: 1px solid #000; padding: 6px; font-size: 11pt; }
                      
                      .footer-certification { margin-top: 40px; margin-bottom: 60px; text-align: center; }
                      
                      .signatories { display: flex; justify-content: space-between; margin-top: 50px; page-break-inside: avoid; }
                      .signatory-box { width: 30%; text-align: center; }
                      .signatory-box .line { border-bottom: 1px solid #000; margin-bottom: 8px; height: 1px; }
                      .signatory-box .title { font-size: 10pt; }
                      
                      .system-footer { margin-top: 30px; font-size: 8pt; text-align: center; color: #666; font-style: italic; border-top: 1px solid #ccc; padding-top: 5px; }
                    </style>
                  </head>
                  <body>
                    ${html}
                  </body>
                </html>
            `);
            printWindow.document.close();
            setTimeout(() => {
                printWindow.focus();
                printWindow.print();
            }, 500);
        }
        
        // Auto-refresh functionality
        function startAutoRefresh() {
            autoRefreshInterval = setInterval(updateVoteTally, refreshInterval);
        }
        
        function stopAutoRefresh() {
            if (autoRefreshInterval) {
                clearInterval(autoRefreshInterval);
            }
        }
        
        // Toggle auto-refresh
        document.getElementById('autoRefreshToggle').addEventListener('change', function(e) {
            if (e.target.checked) {
                startAutoRefresh();
            } else {
                stopAutoRefresh();
            }
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            startAutoRefresh();
            
            // Add click handler for manual refresh
            document.querySelector('.refresh-btn').addEventListener('click', updateVoteTally);
        });
        
        // Clean up on page unload
        window.addEventListener('beforeunload', function() {
            stopAutoRefresh();
        });
    </script>
</body>
</html>
