<?php
require_once __DIR__ . '/../config/bootstrap.php';

// Ensure only students can view this page
require_student();

$student_id = $_SESSION['student_id'];
$notice = '';

// Fetch student info for filtering
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, school_year, semester FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];
$student_school_year = $student['school_year'] ?? '';
$student_semester = $student['semester'] ?? '';

// Completed elections for the student's school year/semester
$election_stmt = $pdo->prepare("
    SELECT * FROM election 
    WHERE school_year = :school_year
      AND semester = :semester
      AND end_at < NOW()
    ORDER BY end_at DESC
");
$election_stmt->execute([
    'school_year' => $student_school_year,
    'semester' => $student_semester
]);
$completed_elections = $election_stmt->fetchAll(PDO::FETCH_ASSOC);
$allowed_election_ids = array_column($completed_elections, 'election_id');

// Determine selected election
$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;
if ($election_id && !in_array($election_id, $allowed_election_ids, true)) {
    $notice = "You can only view results for elections in {$student_school_year} {$student_semester}.";
    $election_id = 0;
}
if ($election_id === 0 && !empty($completed_elections)) {
    $election_id = $completed_elections[0]['election_id'];
}

// Fetch selected election details
$selected_election = null;
if ($election_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM election WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $selected_election = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Helper to normalize photo URLs
function studentResultPhotoUrl($photo_url) {
    if (empty($photo_url)) {
        return '/uploads/default.png';
    }
    $trimmed = ltrim($photo_url);
    if (stripos($trimmed, 'http://') === 0 || stripos($trimmed, 'https://') === 0 || strpos($trimmed, '//') === 0) {
        return $trimmed;
    }
    return '/' . ltrim($trimmed, '/');
}

$vote_tally = [];
$winners = [];
$total_ballots = 0;
$voter_turnout = 0;

if ($selected_election) {
    // Total ballots and turnout
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT ballot_id) FROM ballot WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $total_ballots = (int) $stmt->fetchColumn();

    $total_students = (int) $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
    $voter_turnout = $total_students > 0 ? round(($total_ballots / $total_students) * 100, 2) : 0;

    // Votes grouped by position and candidate
    $stmt = $pdo->prepare("
        SELECT 
            p.position_id,
            p.position_name,
            c.candidate_id,
            CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) AS candidate_name,
            s.year_level,
            s.program_name,
            pt.party_name,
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
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $position_id = (int) $row['position_id'];
        if (!isset($vote_tally[$position_id])) {
            $vote_tally[$position_id] = [
                'position_name' => $row['position_name'],
                'total_votes' => 0,
                'candidates' => []
            ];
        }

        if (!empty($row['candidate_id'])) {
            $vote_tally[$position_id]['candidates'][] = [
                'candidate_id' => (int) $row['candidate_id'],
                'candidate_name' => $row['candidate_name'],
                'year_level' => $row['year_level'],
                'program_name' => $row['program_name'],
                'party_name' => $row['party_name'],
                'photo_url' => $row['photo_url'],
                'vote_count' => (int) $row['vote_count'],
                'percentage' => 0
            ];
            $vote_tally[$position_id]['total_votes'] += (int) $row['vote_count'];
        }
    }

    // Calculate percentages and determine winners
    foreach ($vote_tally as $position_id => $position_data) {
        $position_total = $position_data['total_votes'];
        $candidates = $position_data['candidates'];

        foreach ($candidates as $index => $candidate) {
            $percentage = $position_total > 0 ? round(($candidate['vote_count'] / $position_total) * 100, 2) : 0;
            $vote_tally[$position_id]['candidates'][$index]['percentage'] = $percentage;
        }

        if (!empty($candidates)) {
            $max_votes = max(array_column($candidates, 'vote_count'));
            $winners[$position_id] = [
                'position_name' => $position_data['position_name'],
                'winners' => array_values(array_filter($vote_tally[$position_id]['candidates'], function ($c) use ($max_votes) {
                    return $c['vote_count'] === $max_votes;
                }))
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Results - Electronic Voting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --secondary: #0ea5e9;
            --success: #16a34a;
            --warning: #f59e0b;
            --info: #3b82f6;
            --light: #f8fafc;
            --dark: #0f172a;
        }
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
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            overflow-x: hidden;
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
        .sidebar .logo { text-align: center; margin-bottom: 26px; padding: 0 18px; }
        .sidebar .logo-icon { font-size: 34px; margin-bottom: 10px; color: #3b82f6; }
        .sidebar .logo-text h2 { margin: 0; font-size: 18px; font-weight: 700; }
        .sidebar .logo-text p { margin: 0; font-size: 11px; color: #94a3b8; }
        .sidebar-menu { list-style: none; padding: 0; margin: 0; }
        .sidebar-menu li { margin-bottom: 5px; padding: 0 10px; }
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
        .sidebar-menu a:hover { background: rgba(59, 130, 246, 0.12); color: #fff; transform: translateX(4px); }
        .sidebar-menu a:hover::before { transform: translateX(0); }
        .sidebar-menu a.active {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.18), rgba(37, 99, 235, 0.18));
            color: #fff;
            border-left: 4px solid #3b82f6;
        }
        .sidebar-menu a i { width: 20px; text-align: center; font-size: 16px; }
        .content { margin-left: var(--sidebar-width); padding: 28px 32px; min-height: 100vh; width: calc(100% - var(--sidebar-width)); background: #f8fafc; }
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

        .header-title { font-size: 20px; font-weight: 700; display: flex; align-items: center; gap: 10px; color: white; }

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
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
            padding: 20px;
            margin-bottom: 20px;
        }
        .section-title {
            color: var(--dark);
            font-weight: 700;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(15, 23, 42, 0.06);
            font-size: 18px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            position: relative;
        }
        .section-title::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: -1px;
            width: 64px;
            height: 3px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
            margin-bottom: 10px;
        }
        .summary-card {
            background: linear-gradient(145deg, #ffffff 0%, #f4f7fb 100%);
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            padding: 16px;
        }
        .summary-card h3 { margin: 4px 0; font-size: 22px; color: var(--dark); }
        .summary-card p { margin: 0; color: #64748b; font-size: 12px; }
        .winner-card {
            background: #fffbeb;
            border: 1px solid #fcd34d;
            border-left: 4px solid var(--warning);
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 10px;
        }
        .winner-header { display: flex; align-items: center; gap: 12px; }
        .winner-avatar {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: #fff;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }
        .winner-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: inherit; }
        .crown-icon {
            position: absolute;
            bottom: -6px;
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
        .candidate-row {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px;
            margin-bottom: 10px;
        }
        .vote-bar {
            background: #e2e8f0;
            height: 8px;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 8px;
        }
        .vote-bar span {
            display: block;
            height: 100%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: inherit;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }
        .badge.success { background: rgba(22, 163, 74, 0.12); color: #16a34a; }
        .badge.warning { background: rgba(245, 158, 11, 0.12); color: #b45309; }
        .alert {
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid #fcd34d;
            background: #fffbeb;
            color: #854d0e;
            margin-bottom: 12px;
        }
        .selector {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            font-size: 14px;
            background: #fff;
        }
        @media (max-width: 1024px) {
            .sidebar { width: 240px; }
            .content, .header { margin-left: 240px; width: calc(100% - 240px); }
        }
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .content, .header { margin-left: 0; width: 100%; }
            .sidebar-menu { display: flex; justify-content: center; flex-wrap: wrap; gap: 5px; }
            .sidebar-menu li { flex: 1; min-width: 120px; }
            .sidebar-menu a { justify-content: center; text-align: center; padding: 10px; }
            .sidebar-menu a i { margin-right: 0; margin-bottom: 5px; }
            .sidebar-menu a span { display: block; font-size: 11px; }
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
    <li><a href="student_ballot.php">
        <i class="fas fa-vote-yea"></i>
        <span>My Ballot</span>
    </a></li>
    <li><a href="student_candidates.php">
        <i class="fas fa-users"></i>
        <span>Candidates</span>
    </a></li>
    <li><a href="student_results.php" class="active">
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
      <i class="fas fa-trophy"></i> Results &amp; Tally
    </div>
  </div>
  <div class="header-info">
    <i class="fas fa-user-graduate me-1"></i><?= htmlspecialchars($student_name) ?>
    <a class="view-live-btn" href="vote_tally.php<?= $election_id ? '?election_id=' . $election_id : '' ?>" style="margin-left:12px; font-weight:600;">
      <i class="fas fa-chart-line"></i> View Live Tally
    </a>
  </div>
</div>

<!-- Content -->
<div class="content">
  <div class="card" style="margin-bottom: 18px;">
    <h2 class="section-title"><i class="fas fa-poll"></i> Election Results</h2>

    <?php if (!empty($notice)): ?>
      <div class="alert">
        <i class="fas fa-info-circle me-1"></i> <?= htmlspecialchars($notice) ?>
      </div>
    <?php endif; ?>

    <label for="electionSelect" class="fw-bold" style="display:block;margin-bottom:6px;">Select Completed Election</label>
    <select id="electionSelect" class="selector" onchange="if(this.value) window.location.href='student_results.php?election_id=' + this.value">
      <option value="">-- Completed elections for <?= htmlspecialchars($student_school_year . ' ' . $student_semester) ?> --</option>
      <?php foreach ($completed_elections as $e): ?>
        <option value="<?= $e['election_id'] ?>" <?= $election_id == $e['election_id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($e['name']) ?> (Ended <?= date('M j, Y g:i A', strtotime($e['end_at'])) ?>)
        </option>
      <?php endforeach; ?>
    </select>
    <?php if (empty($completed_elections)): ?>
      <div class="alert" style="margin-top:10px;">
        <i class="fas fa-exclamation-triangle me-1"></i>
        No completed elections for your school year and semester yet.
      </div>
    <?php endif; ?>
  </div>

  <?php if ($selected_election): ?>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
        <div>
          <h3 style="margin:0;color:var(--dark);"><?= htmlspecialchars($selected_election['name']) ?></h3>
          <p style="margin:4px 0 0 0;color:#64748b;"><?= htmlspecialchars($selected_election['description'] ?? '') ?></p>
          <small style="color:#475569;">
            <i class="far fa-calendar me-1"></i>
            <?= date('M j, Y g:i A', strtotime($selected_election['start_at'])) ?> to
            <?= date('M j, Y g:i A', strtotime($selected_election['end_at'])) ?>
          </small>
        </div>
        <div class="badge warning">Completed</div>
      </div>

      <div class="summary-grid" style="margin-top:16px;">
        <div class="summary-card">
          <p>Total Ballots Submitted</p>
          <h3><?= $total_ballots ?></h3>
        </div>
        <div class="summary-card">
          <p>Voter Turnout</p>
          <h3><?= $voter_turnout ?>%</h3>
        </div>
        <div class="summary-card">
          <p>School Year</p>
          <h3><?= htmlspecialchars($student_school_year) ?> <?= htmlspecialchars($student_semester) ?></h3>
        </div>
      </div>
    </div>

    <?php if (!empty($winners)): ?>
      <div class="card">
        <h3 class="section-title"><i class="fas fa-crown"></i> Official Winners</h3>
        <?php foreach ($winners as $position): ?>
          <div style="margin-bottom:18px;">
            <h4 style="margin:0 0 10px 0;color:var(--dark);"><?= htmlspecialchars($position['position_name']) ?></h4>
            <?php foreach ($position['winners'] as $winner):
              $name_parts = explode(' ', $winner['candidate_name']);
              $initials = '';
              foreach ($name_parts as $part) {
                  $initials .= strtoupper(substr(trim($part), 0, 1));
              }
              $photo = studentResultPhotoUrl($winner['photo_url'] ?? '');
            ?>
              <div class="winner-card">
                <div class="winner-header">
                  <div class="winner-avatar">
                    <?php if (!empty($winner['photo_url'])): ?>
                      <img src="<?= htmlspecialchars($photo) ?>" alt="Candidate Photo" onerror="this.src='/uploads/default.png'">
                    <?php else: ?>
                      <?= htmlspecialchars($initials) ?>
                    <?php endif; ?>
                    <div class="crown-icon"><i class="fas fa-crown"></i></div>
                  </div>
                  <div style="flex:1;">
                    <div style="font-weight:700;color:var(--dark);"><?= htmlspecialchars($winner['candidate_name']) ?></div>
                    <div style="color:#475569;font-size:12px;">
                      <?= htmlspecialchars($winner['program_name'] ?? ''); ?>
                      <?= !empty($winner['year_level']) ? ' • Year ' . htmlspecialchars($winner['year_level']) : '' ?>
                    </div>
                    <?php if (!empty($winner['party_name'])): ?>
                      <div class="badge success" style="margin-top:6px;display:inline-block;">
                        <i class="fas fa-flag me-1"></i><?= htmlspecialchars($winner['party_name']) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div style="text-align:right;">
                    <div style="font-weight:800;color:#b45309;"><?= $winner['vote_count'] ?> votes</div>
                    <div style="color:#b45309;font-size:13px;"><?= $winner['percentage'] ?>%</div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="card">
      <h3 class="section-title"><i class="fas fa-list-ol"></i> Final Tally</h3>
      <?php if (empty($vote_tally)): ?>
        <div class="alert">
          <i class="fas fa-info-circle me-1"></i>No tally data found for this election.
        </div>
      <?php else: ?>
        <?php foreach ($vote_tally as $position): ?>
          <div class="candidate-row" style="background:#fff;border-left:4px solid var(--info);">
            <h4 style="margin:0 0 8px 0;color:var(--dark);"><?= htmlspecialchars($position['position_name']) ?></h4>
            <?php if (empty($position['candidates'])): ?>
              <div style="color:#475569;">No candidates recorded for this position.</div>
            <?php else: ?>
              <?php foreach ($position['candidates'] as $candidate): ?>
                <div class="candidate-row">
                  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                    <div>
                      <div style="font-weight:700;color:var(--dark);"><?= htmlspecialchars($candidate['candidate_name']) ?></div>
                      <div style="color:#475569;font-size:12px;">
                        <?= htmlspecialchars($candidate['program_name'] ?? '') ?>
                        <?= !empty($candidate['year_level']) ? ' • Year ' . htmlspecialchars($candidate['year_level']) : '' ?>
                      </div>
                    </div>
                    <div style="text-align:right;">
                      <div style="font-weight:800;color:var(--dark);"><?= $candidate['vote_count'] ?> votes</div>
                      <div style="color:#2563eb;font-size:13px;"><?= $candidate['percentage'] ?>%</div>
                    </div>
                  </div>
                  <div class="vote-bar">
                    <span style="width: <?= $candidate['percentage'] ?>%;"></span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

</body>
</html>
