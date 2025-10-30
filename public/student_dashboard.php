
<?php
session_start();
require_once __DIR__ . '/../config/connect.php';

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

// Get elections data - Updated queries to use date comparisons instead of status
$active_elections = $pdo->query("
    SELECT * FROM election 
    WHERE start_at <= NOW() 
    AND end_at >= NOW()
    ORDER BY start_at DESC
")->fetchAll();

$upcoming_elections = $pdo->query("
    SELECT * FROM election 
    WHERE start_at > NOW()
    ORDER BY start_at ASC
")->fetchAll();

$past_elections = $pdo->query("
    SELECT * FROM election 
    WHERE end_at < NOW()
    ORDER BY end_at DESC
")->fetchAll();

// Check voting status for each active election
$voting_status = [];
foreach ($active_elections as $election) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as has_voted 
        FROM ballot 
        WHERE election_id = ? AND student_id = ?
    ");
    $stmt->execute([$election['election_id'], $student_id]);
    $result = $stmt->fetch();
    $voting_status[$election['election_id']] = $result['has_voted'] > 0;
}

// Get summary statistics
$total_elections = $pdo->query("SELECT COUNT(*) as count FROM election")->fetch()['count'];
$voted_elections = $pdo->query("SELECT COUNT(DISTINCT election_id) as count FROM ballot WHERE student_id = $student_id")->fetch()['count'];
$total_candidates = $pdo->query("SELECT COUNT(*) as count FROM candidate WHERE approved = 1")->fetch()['count'];

// Fetch approved candidates for the voting section
$candidates = $pdo->query("
    SELECT c.candidate_id AS id, 
           CONCAT(s.first_name, ' ', IFNULL(s.middle_name,''), ' ', s.last_name) AS name,
           c.platform_text AS platform,
           p.position_name AS position
    FROM candidate c
    JOIN positions p ON c.position_id = p.position_id
    JOIN student s ON c.student_id = s.student_id
    WHERE c.approved = 1
    ORDER BY p.position_name, s.last_name
")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Dashboard - Electronic Voting System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
    
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    
    body { 
        font-family: 'Inter', sans-serif; 
        background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); 
        min-height: 100vh;
        overflow-x: hidden;
    }
    
    /* Sidebar Styles */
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
    
    /* Content Area */
    .content { 
        margin-left: 250px;
        padding: 20px;
        min-height: 100vh;
        width: calc(100% - 250px);
    }
    
    /* Header */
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
    
    /* Dashboard Styles */
    .dashboard-header {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        margin-bottom: 25px;
        padding: 20px;
        border-left: 4px solid var(--primary);
    }
    
    .dashboard-header h1 {
        font-size: 24px;
        color: var(--dark);
        font-weight: 700;
        margin-bottom: 8px;
        word-wrap: break-word;
    }
    
    .dashboard-header p {
        color: #64748b;
        font-size: 14px;
        margin: 0;
        line-height: 1.4;
    }
    
    /* Summary Cards */
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }
    
    .summary-card {
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        border: none;
        overflow: hidden;
        padding: 20px;
        text-align: center;
    }
    
    .summary-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 15px rgba(0,0,0,0.12);
    }
    
    .summary-icon {
        font-size: 2rem;
        margin-bottom: 12px;
        opacity: 0.8;
    }
    
    .summary-card h3 {
        font-size: 22px;
        font-weight: 700;
        margin-bottom: 5px;
        color: var(--dark);
    }
    
    .summary-card p {
        color: #64748b;
        margin: 0;
        font-size: 12px;
    }
    
    /* Election Cards */
    .election-card {
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
        transition: all 0.3s ease;
        border: none;
        margin-bottom: 15px;
        overflow: hidden;
        padding: 18px;
    }
    
    .election-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.12);
    }
    
    .election-card.active {
        border-left: 4px solid var(--success);
    }
    
    .election-card.upcoming {
        border-left: 4px solid var(--warning);
    }
    
    .election-card.past {
        border-left: 4px solid var(--info);
    }
    
    .status-badge {
        padding: 5px 10px;
        border-radius: 15px;
        font-size: 11px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
    }
    
    .status-active {
        background: rgba(16, 185, 129, 0.1);
        color: var(--success);
    }
    
    .status-upcoming {
        background: rgba(245, 158, 11, 0.1);
        color: var(--warning);
    }
    
    .status-past {
        background: rgba(59, 130, 246, 0.1);
        color: var(--info);
    }
    
    .status-voted {
        background: rgba(16, 185, 129, 0.1);
        color: var(--success);
    }
    
    .status-not-voted {
        background: rgba(239, 68, 68, 0.1);
        color: #ef4444;
    }
    
    .btn-vote {
        background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
        color: white;
        border: none;
        border-radius: 6px;
        padding: 8px 16px;
        font-weight: 600;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        font-size: 12px;
        white-space: nowrap;
    }
    
    .btn-vote:hover {
        transform: translateY(-1px);
        box-shadow: 0 3px 10px rgba(102, 126, 234, 0.4);
        color: white;
    }
    
    .btn-vote:disabled {
        background: #9ca3af;
        transform: none;
        box-shadow: none;
        cursor: not-allowed;
    }
    
    .section-title {
        color: var(--dark);
        font-weight: 700;
        margin-bottom: 15px;
        padding-bottom: 8px;
        border-bottom: 1px solid rgba(0,0,0,0.05);
        font-size: 18px;
    }
    
    .empty-state {
        text-align: center;
        padding: 40px 15px;
        color: #6b7280;
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
    }
    
    .empty-state i {
        font-size: 3rem;
        margin-bottom: 15px;
        opacity: 0.3;
    }
    
    .empty-state h5 {
        font-size: 16px;
        margin-bottom: 8px;
        color: #4b5563;
    }
    
    /* Candidate Cards */
    .candidate-section {
        background: white;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 25px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.08);
    }
    
    .candidate-card {
        background: #f8fafc;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 12px;
        border-left: 3px solid var(--primary);
        transition: all 0.3s ease;
    }
    
    .candidate-card:hover {
        transform: translateX(3px);
        box-shadow: 0 3px 10px rgba(0,0,0,0.1);
    }
    
    .candidate-card h4 {
        margin: 0 0 8px 0;
        color: var(--dark);
        font-weight: 600;
        font-size: 14px;
        word-wrap: break-word;
    }
    
    .candidate-card p {
        color: #64748b;
        margin: 0 0 12px 0;
        font-size: 12px;
        line-height: 1.4;
        word-wrap: break-word;
    }
    
    .position-title {
        color: var(--dark);
        font-weight: 700;
        margin: 20px 0 12px 0;
        padding-bottom: 6px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 16px;
    }
    
    .grid-container {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 15px;
        margin-bottom: 15px;
    }
    
    .elections-container {
        display: grid;
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    /* Responsive */
    @media (max-width: 1024px) {
        .sidebar {
            width: 220px;
        }
        
        .content, .header {
            margin-left: 220px;
            width: calc(100% - 220px);
        }
        
        .grid-container {
            grid-template-columns: 1fr;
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
        
        .summary-grid {
            grid-template-columns: repeat(2, 1fr);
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
    }
    
    @media (max-width: 480px) {
        .summary-grid {
            grid-template-columns: 1fr;
        }
        
        .content {
            padding: 15px;
        }
        
        .header {
            padding: 0 15px;
            flex-direction: column;
            height: auto;
            padding: 10px 15px;
            gap: 10px;
        }
        
        .header-title, .header-info {
            width: 100%;
            justify-content: center;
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
    <li><a href="student_dashboard.php" class="active">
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
    <i class="fas fa-chart-line"></i> Student Dashboard
  </div>
  <div class="header-info">
    <i class="fas fa-user-graduate me-1"></i><?= htmlspecialchars($student_name) ?>
  </div>
</div>

<!-- Content -->
<div class="content">
  <!-- Dashboard Header -->
  <div class="dashboard-header">
    <h1>Welcome, <?= htmlspecialchars($student_name) ?></h1>
    <p>Cast your vote for the Student Council Elections at Camiguin Polytechnic State College</p>
  </div>

  <!-- Summary Cards -->
  <div class="summary-grid">
    <div class="summary-card">
      <div class="summary-icon text-primary">
        <i class="fas fa-calendar-alt"></i>
      </div>
      <h3><?php echo $total_elections; ?></h3>
      <p>Total Elections</p>
    </div>
    <div class="summary-card">
      <div class="summary-icon text-success">
        <i class="fas fa-check-circle"></i>
      </div>
      <h3><?php echo $voted_elections; ?></h3>
      <p>Voted Elections</p>
    </div>
    <div class="summary-card">
      <div class="summary-icon text-info">
        <i class="fas fa-users"></i>
      </div>
      <h3><?php echo $total_candidates; ?></h3>
      <p>Total Candidates</p>
    </div>
    <div class="summary-card">
      <div class="summary-icon text-warning">
        <i class="fas fa-user-graduate"></i>
      </div>
      <h3><?php echo htmlspecialchars(ucfirst($student['year_level'])); ?></h3>
      <p>Year Level</p>
    </div>
  </div>

  <div class="elections-container">
    <!-- Active Elections -->
    <div class="election-section">
      <h3 class="section-title">🗳️ Active Elections</h3>
      
      <?php if (empty($active_elections)): ?>
        <div class="empty-state">
          <i class="fas fa-inbox"></i>
          <h5>No Active Elections</h5>
          <p>There are currently no active elections.</p>
        </div>
      <?php else: ?>
        <?php foreach ($active_elections as $election): ?>
          <div class="election-card active">
            <div class="election-header">
              <h5><?php echo htmlspecialchars($election['name']); ?></h5>
              <span class="status-badge status-active">
                <i class="fas fa-circle"></i> Active
              </span>
            </div>
            <p class="election-dates">
              <i class="far fa-calendar me-1"></i>
              <?php echo date('M j, Y g:i A', strtotime($election['start_at'])); ?> to 
              <?php echo date('M j, Y g:i A', strtotime($election['end_at'])); ?>
            </p>
            
            <div class="election-footer">
              <div class="voting-status">
                <?php if ($voting_status[$election['election_id']]): ?>
                  <span class="status-badge status-voted">
                    <i class="fas fa-check-circle me-1"></i> Voted
                  </span>
                <?php else: ?>
                  <span class="status-badge status-not-voted">
                    <i class="fas fa-clock me-1"></i> Not Voted
                  </span>
                <?php endif; ?>
              </div>
              <div class="vote-action">
                <?php if (!$voting_status[$election['election_id']]): ?>
                  <a href="vote.php?election_id=<?php echo $election['election_id']; ?>" class="btn-vote">
                    <i class="fas fa-vote-yea me-1"></i> Cast Vote
                  </a>
                <?php else: ?>
                  <button class="btn-vote" disabled>
                    <i class="fas fa-check me-1"></i> Already Voted
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Upcoming Elections -->
    <div class="election-section">
      <h3 class="section-title">📅 Upcoming Elections</h3>
      
      <?php if (empty($upcoming_elections)): ?>
        <div class="empty-state">
          <i class="fas fa-calendar-plus"></i>
          <h5>No Upcoming Elections</h5>
          <p>There are no scheduled elections at this time.</p>
        </div>
      <?php else: ?>
        <?php foreach ($upcoming_elections as $election): ?>
          <div class="election-card upcoming">
            <div class="election-header">
              <h5><?php echo htmlspecialchars($election['name']); ?></h5>
              <span class="status-badge status-upcoming">
                <i class="fas fa-clock me-1"></i> Upcoming
              </span>
            </div>
            <p class="election-dates">
              <i class="far fa-calendar me-1"></i>
              Starts: <?php echo date('M j, Y g:i A', strtotime($election['start_at'])); ?>
            </p>
            <p class="election-dates">
              <i class="far fa-calendar me-1"></i>
              Ends: <?php echo date('M j, Y g:i A', strtotime($election['end_at'])); ?>
            </p>
            <div class="election-footer">
              <div class="vote-action">
                <button class="btn-vote" disabled style="background: #9ca3af;">
                  <i class="fas fa-clock me-1"></i> Election Not Started
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Past Elections -->
    <div class="election-section">
      <h3 class="section-title">📜 Past Elections</h3>
      
      <?php if (empty($past_elections)): ?>
        <div class="empty-state">
          <i class="fas fa-history"></i>
          <h5>No Past Elections</h5>
          <p>There are no completed elections to display.</p>
        </div>
      <?php else: ?>
        <?php foreach ($past_elections as $election): ?>
          <div class="election-card past">
            <div class="election-header">
              <h5><?php echo htmlspecialchars($election['name']); ?></h5>
              <span class="status-badge status-past">
                <i class="fas fa-flag me-1"></i> Completed
              </span>
            </div>
            <p class="election-dates">
              <i class="far fa-calendar me-1"></i>
              Ended: <?php echo date('M j, Y g:i A', strtotime($election['end_at'])); ?>
            </p>
            <div class="election-footer">
              <div class="vote-action">
                <a href="student_results.php?election_id=<?php echo $election['election_id']; ?>" class="btn-vote" style="background: var(--info);">
                  <i class="fas fa-poll me-1"></i> View Results
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- Candidates Section -->
  <?php if (!empty($active_elections)): ?>
    <div class="candidate-section">
      <h3 class="section-title">👥 Available Candidates</h3>
      
      <?php
      $current_position = '';
      foreach ($candidates as $c):
        if ($c['position'] !== $current_position):
          if ($current_position !== '') echo '</div>';
          echo '<h4 class="position-title">' . htmlspecialchars($c['position']) . '</h4>';
          echo '<div class="grid-container">';
          $current_position = $c['position'];
        endif;
      ?>
        <div class="candidate-card">
          <h4><?= htmlspecialchars($c['name']) ?></h4>
          <p><?= htmlspecialchars($c['platform']) ?></p>
          <?php if (!$voting_status[$active_elections[0]['election_id']]): ?>
            <a href="vote.php?election_id=<?php echo $active_elections[0]['election_id']; ?>&candidate_id=<?= $c['id'] ?>" class="btn-vote">
              <i class="fas fa-check-circle"></i> Vote for <?= htmlspecialchars(explode(' ', $c['name'])[0]) ?>
            </a>
          <?php else: ?>
            <button class="btn-vote" disabled>
              <i class="fas fa-check"></i> Already Voted
            </button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
// Add some CSS for the new classes
const style = document.createElement('style');
style.textContent = `
  .election-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 10px;
    flex-wrap: wrap;
    gap: 10px;
  }
  
  .election-header h5, .election-header h6 {
    margin: 0;
    flex: 1;
    min-width: 200px;
  }
  
  .election-dates {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 15px;
  }
  
  .election-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
  }
  
  .voting-status, .vote-action {
    flex: 1;
    min-width: 120px;
  }
  
  .election-sections {
    display: grid;
    gap: 25px;
  }
  
  .election-section {
    margin-bottom: 0;
  }
`;
document.head.appendChild(style);
</script>

</body>
</html>
