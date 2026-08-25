<?php
require_once __DIR__ . '/../config/bootstrap.php';

require_student();

$student_id = $_SESSION['student_id'];

// Student info for filtering
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, school_year, semester FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];
$student_school_year = $student['school_year'] ?? '';
$student_semester = $student['semester'] ?? '';

$notice = '';

// Load active elections for this student
$elections_stmt = $pdo->prepare("
    SELECT * FROM election
    WHERE school_year = :school_year
      AND semester = :semester
      AND start_at <= NOW()
      AND end_at >= NOW()
    ORDER BY start_at ASC
");
$elections_stmt->execute([
    'school_year' => $student_school_year,
    'semester' => $student_semester
]);
$active_elections = $elections_stmt->fetchAll(PDO::FETCH_ASSOC);
$allowed_ids = array_column($active_elections, 'election_id');

$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

if ($election_id && !in_array($election_id, $allowed_ids, true)) {
    $notice = "You can only view tally for active elections in {$student_school_year} {$student_semester}.";
    $election_id = 0;
}

if ($election_id === 0 && !empty($active_elections)) {
    $election_id = $active_elections[0]['election_id'];
}

// Fetch election details
$election = null;
if ($election_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM election WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Helper to normalize photo URLs
function studentTallyPhoto($photo_url) {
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
$total_ballots = 0;
$voter_turnout = 0;

if ($election) {
    // Ballots and turnout
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT ballot_id) FROM ballot WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $total_ballots = (int) $stmt->fetchColumn();

    $total_students = (int) $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
    $voter_turnout = $total_students > 0 ? round(($total_ballots / $total_students) * 100, 2) : 0;

    // Votes per candidate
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
        $pid = (int) $row['position_id'];
        if (!isset($vote_tally[$pid])) {
            $vote_tally[$pid] = [
                'position_name' => $row['position_name'],
                'total_votes' => 0,
                'candidates' => []
            ];
        }
        if (!empty($row['candidate_id'])) {
            $vote_tally[$pid]['candidates'][] = [
                'candidate_id' => (int) $row['candidate_id'],
                'candidate_name' => $row['candidate_name'],
                'year_level' => $row['year_level'],
                'program_name' => $row['program_name'],
                'party_name' => $row['party_name'],
                'photo_url' => $row['photo_url'],
                'vote_count' => (int) $row['vote_count'],
                'percentage' => 0
            ];
            $vote_tally[$pid]['total_votes'] += (int) $row['vote_count'];
        }
    }

    foreach ($vote_tally as $pid => $data) {
        $total = $data['total_votes'];
        foreach ($vote_tally[$pid]['candidates'] as $idx => $candidate) {
            $vote_tally[$pid]['candidates'][$idx]['percentage'] = $total > 0 ? round(($candidate['vote_count'] / $total) * 100, 2) : 0;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Tally - Electronic Voting System</title>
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
        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            min-height: 100vh;
        }
        .container { max-width: 1100px; margin: 0 auto; padding: 20px; }
        .card {
            background: #fff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 8px 20px rgba(15,23,42,0.08);
            padding: 20px;
            margin-bottom: 16px;
        }
        .header {
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:12px;
        }
        .title { font-size: 20px; font-weight: 700; color: var(--dark); }
        .badge { display:inline-block; padding:6px 10px; border-radius:12px; font-size:12px; font-weight:700; }
        .badge.success { background: rgba(22,163,74,0.12); color:#16a34a; }
        .badge.info { background: rgba(37,99,235,0.12); color:#2563eb; }
        .selector {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            font-size: 14px;
            background: #fff;
        }
        .stat-grid {
            display:grid;
            grid-template-columns: repeat(auto-fit, minmax(220px,1fr));
            gap:10px;
            margin-top:10px;
        }
        .stat {
            background: linear-gradient(145deg, #ffffff 0%, #f4f7fb 100%);
            border:1px solid #e2e8f0;
            border-radius:10px;
            padding:12px;
        }
        .stat h3 { margin:4px 0; color:var(--dark); }
        .position {
            margin-top:12px;
            border-left:4px solid var(--info);
            padding-left:12px;
        }
        .candidate {
            background:#f8fafc;
            border:1px solid #e2e8f0;
            border-radius:10px;
            padding:10px;
            margin:8px 0;
        }
        .bar {
            background:#e2e8f0;
            height:8px;
            border-radius:999px;
            overflow:hidden;
            margin-top:6px;
        }
        .bar span {
            display:block;
            height:100%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
        .alert {
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid #fcd34d;
            background: #fffbeb;
            color: #854d0e;
            margin-bottom: 12px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header">
                <div>
                    <div class="title"><i class="fas fa-chart-line me-1"></i>Live Tally</div>
                    <div style="color:#475569;font-size:13px;">Logged in as <?= htmlspecialchars($student_name) ?> • <?= htmlspecialchars($student_school_year) ?> <?= htmlspecialchars($student_semester) ?></div>
                </div>
                <div class="badge info">Student View</div>
            </div>

            <?php if (!empty($notice)): ?>
                <div class="alert"><i class="fas fa-info-circle me-1"></i><?= htmlspecialchars($notice) ?></div>
            <?php endif; ?>

            <label for="electionSelect" style="display:block;margin-bottom:6px;font-weight:700;">Select Active Election</label>
            <select id="electionSelect" class="selector" onchange="if(this.value) window.location.href='student_tally.php?election_id=' + this.value">
                <option value="">-- Active elections for <?= htmlspecialchars($student_school_year . ' ' . $student_semester) ?> --</option>
                <?php foreach ($active_elections as $e): ?>
                    <option value="<?= $e['election_id'] ?>" <?= $election_id == $e['election_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($e['name']) ?> (Ends <?= date('M j, Y g:i A', strtotime($e['end_at'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($active_elections)): ?>
                <div class="alert" style="margin-top:10px;"><i class="fas fa-exclamation-triangle me-1"></i>No active elections available.</div>
            <?php endif; ?>
        </div>

        <?php if ($election): ?>
            <div class="card">
                <div class="header">
                    <div>
                        <div class="title"><?= htmlspecialchars($election['name']) ?></div>
                        <div style="color:#475569;font-size:13px;">
                            <i class="far fa-calendar me-1"></i>
                            <?= date('M j, Y g:i A', strtotime($election['start_at'])) ?> to <?= date('M j, Y g:i A', strtotime($election['end_at'])) ?>
                        </div>
                    </div>
                    <div class="badge success">Active</div>
                </div>
                <div class="stat-grid">
                    <div class="stat">
                        <div class="text-muted" style="font-size:12px;">Total Ballots</div>
                        <h3><?= $total_ballots ?></h3>
                    </div>
                    <div class="stat">
                        <div class="text-muted" style="font-size:12px;">Turnout (overall)</div>
                        <h3><?= $voter_turnout ?>%</h3>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="title" style="margin-bottom:10px;"><i class="fas fa-list-ol me-1"></i>Position Tally</div>
                <?php if (empty($vote_tally)): ?>
                    <div class="alert"><i class="fas fa-info-circle me-1"></i>No votes recorded yet.</div>
                <?php else: ?>
                    <?php foreach ($vote_tally as $position): ?>
                        <div class="position">
                            <h4 style="margin:0 0 6px 0;color:var(--dark);"><?= htmlspecialchars($position['position_name']) ?></h4>
                            <?php if (empty($position['candidates'])): ?>
                                <div style="color:#475569;">No candidates for this position.</div>
                            <?php else: ?>
                                <?php foreach ($position['candidates'] as $candidate):
                                    $photo = studentTallyPhoto($candidate['photo_url'] ?? '');
                                ?>
                                    <div class="candidate">
                                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                                            <div style="display:flex;align-items:center;gap:10px;">
                                                <div style="width:40px;height:40px;border-radius:8px;overflow:hidden;background:#e2e8f0;">
                                                    <img src="<?= htmlspecialchars($photo) ?>" alt="Candidate" style="width:100%;height:100%;object-fit:cover;" onerror="this.src='/uploads/default.png'">
                                                </div>
                                                <div>
                                                    <div style="font-weight:700;color:var(--dark);"><?= htmlspecialchars($candidate['candidate_name']) ?></div>
                                                    <div style="color:#475569;font-size:12px;">
                                                        <?= htmlspecialchars($candidate['program_name'] ?? '') ?>
                                                        <?= !empty($candidate['year_level']) ? ' • Year ' . htmlspecialchars($candidate['year_level']) : '' ?>
                                                    </div>
                                                    <?php if (!empty($candidate['party_name'])): ?>
                                                        <div style="font-size:12px;color:#2563eb;"><?= htmlspecialchars($candidate['party_name']) ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div style="text-align:right;">
                                                <div style="font-weight:800;color:var(--dark);"><?= $candidate['vote_count'] ?> votes</div>
                                                <div style="color:#2563eb;font-size:12px;"><?= $candidate['percentage'] ?>%</div>
                                            </div>
                                        </div>
                                        <div class="bar"><span style="width: <?= $candidate['percentage'] ?>%;"></span></div>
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
