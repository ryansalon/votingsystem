<?php
require_once __DIR__ . '/../config/bootstrap.php';

// Ensure only students can view this page
require_student();

$student_id = $_SESSION['student_id'];

// Fetch student info
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, year_level FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];

// Get election_id from URL for filtering
$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

// Fetch all active elections for dropdown
$elections = $pdo->query("
    SELECT election_id, name, start_at, end_at 
    FROM election 
    WHERE start_at <= NOW() AND end_at >= NOW()
    ORDER BY start_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch candidates with their information - UPDATED: Added correct party columns
$candidates_query = "
    SELECT 
        c.candidate_id,
        c.platform_text,
        c.approved,
        c.photo_url,
        s.student_id,
        s.first_name,
        s.middle_name,
        s.last_name,
        s.year_level,
        p.position_id,
        p.position_name,
        pr.party_id,
        pr.party_name,
        pr.acronym AS party_acronym,
        pr.platform_text AS party_platform,
        e.election_id,
        e.name AS election_name
    FROM candidate c
    JOIN student s ON c.student_id = s.student_id
    JOIN positions p ON c.position_id = p.position_id
    JOIN party pr ON c.party_id = pr.party_id
    JOIN election e ON c.election_id = e.election_id
    WHERE c.approved = 1
";

// Add election filter if selected
if ($election_id > 0) {
    $candidates_query .= " AND c.election_id = :election_id";
    $stmt = $pdo->prepare($candidates_query);
    $stmt->execute(['election_id' => $election_id]);
} else {
    $stmt = $pdo->query($candidates_query);
}

$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group candidates by election and position for better organization
$candidates_by_election = [];
foreach ($candidates as $candidate) {
    $election_id = $candidate['election_id'];
    $position_id = $candidate['position_id'];
    
    if (!isset($candidates_by_election[$election_id])) {
        $candidates_by_election[$election_id] = [
            'election_name' => $candidate['election_name'],
            'positions' => []
        ];
    }
    
    if (!isset($candidates_by_election[$election_id]['positions'][$position_id])) {
        $candidates_by_election[$election_id]['positions'][$position_id] = [
            'position_name' => $candidate['position_name'],
            'candidates' => []
        ];
    }
    
    $candidates_by_election[$election_id]['positions'][$position_id]['candidates'][] = $candidate;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Candidates - Electronic Voting System</title>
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
        
        .candidates-container {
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
        
        .election-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            border-left: 4px solid var(--primary);
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }
        
        .position-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        
        .candidate-card {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            display: flex;
            align-items: flex-start;
        }
        
        .candidate-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border-color: var(--primary);
        }
        
        .candidate-photo {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #e2e8f0;
            margin-right: 20px;
        }
        
        .candidate-info {
            flex: 1;
        }
        
        .candidate-name {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
            font-size: 18px;
        }
        
        .candidate-meta {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .candidate-party {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .candidate-platform {
            color: #475569;
            font-size: 14px;
            line-height: 1.6;
            background: white;
            padding: 15px;
            border-radius: 8px;
            border-left: 3px solid var(--primary);
        }
        
        .no-photo {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 32px;
            border: 4px solid #e2e8f0;
            margin-right: 20px;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        .election-header {
            display: flex;
            align-items: center;
            justify-content: between;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .election-title {
            font-size: 24px;
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }
        
        .position-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .profile-btn {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 10px;
        }
        
        .profile-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .modal-profile-photo {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid #e2e8f0;
            margin: 0 auto 20px;
            display: block;
        }
        
        .profile-detail-item {
            display: flex;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .profile-detail-label {
            font-weight: 600;
            color: var(--dark);
            min-width: 120px;
        }
        
        .profile-detail-value {
            color: #475569;
            flex: 1;
        }
        
        .party-platform {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            border-left: 3px solid var(--info);
            margin-top: 10px;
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
            
            .candidate-photo, .no-photo {
                margin-right: 0;
                margin-bottom: 15px;
                align-self: center;
            }
            
            .profile-detail-item {
                flex-direction: column;
            }
            
            .profile-detail-label {
                min-width: auto;
                margin-bottom: 4px;
            }
        }
        
        @media (max-width: 480px) {
            .candidate-photo, .no-photo {
                width: 100px;
                height: 100px;
            }
            
            .modal-profile-photo {
                width: 120px;
                height: 120px;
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
    <li><a href="student_ballot.php">
        <i class="fas fa-vote-yea"></i>
        <span>My Ballot</span>
    </a></li>
    <li><a href="student_candidates.php" class="active">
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
      <img src="<?= e(asset_url('cpsc logo2.png')) ?>" alt="CPSC Logo" class="header-logo">
      <img src="<?= e(asset_url('cpsc-csg.png')) ?>" alt="CSG Logo" class="header-logo">
    </div>
    <div class="header-title">
      <i class="fas fa-users"></i> View Candidates
    </div>
  </div>
  <div class="header-info">
    <i class="fas fa-user-graduate me-1"></i><?= htmlspecialchars($student_name) ?>
  </div>
</div>

<!-- Content -->
<div class="content">
  <div class="candidates-container">
    <h2 class="mb-4">Meet the Candidates</h2>
    
    <!-- Election Selector -->
    <div class="election-selector">
      <label for="electionSelect" class="form-label fw-bold">Filter by Election:</label>
      <select id="electionSelect" class="form-select" onchange="if(this.value) window.location.href='student_candidates.php?election_id=' + this.value">
        <option value="0">-- All Elections --</option>
        <?php foreach ($elections as $election): ?>
          <option value="<?= $election['election_id'] ?>" <?= $election_id == $election['election_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($election['name']) ?> 
            (<?= date('M j, Y', strtotime($election['start_at'])) ?> - <?= date('M j, Y', strtotime($election['end_at'])) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    
    <?php if (empty($candidates_by_election)): ?>
      <div class="empty-state">
        <i class="fas fa-users"></i>
        <h4>No Candidates Available</h4>
        <p>There are no approved candidates for the selected election.</p>
      </div>
    <?php else: ?>
      <?php foreach ($candidates_by_election as $election_id => $election_data): ?>
        <div class="election-card">
          <div class="election-header">
            <h3 class="election-title">
              <i class="fas fa-vote-yea me-2"></i>
              <?= htmlspecialchars($election_data['election_name']) ?>
            </h3>
          </div>
          
          <?php foreach ($election_data['positions'] as $position_id => $position_data): ?>
            <div class="position-card">
              <h4 class="position-title">
                <i class="fas fa-medal"></i>
                <?= htmlspecialchars($position_data['position_name']) ?>
              </h4>
              
              <div class="candidates-list">
                <?php foreach ($position_data['candidates'] as $candidate): ?>
                  <div class="candidate-card">
                    <div class="candidate-photo-container">
                      <?php if (!empty($candidate['photo_url'])): ?>
                        <img src="<?= e(asset_url($candidate['photo_url'])) ?>" alt="Candidate Photo" class="candidate-photo" onerror="this.src='<?= e(asset_url('uploads/default.png')) ?>'">
                      <?php else: ?>
                        <div class="no-photo">
                          <i class="fas fa-user"></i>
                        </div>
                      <?php endif; ?>
                    </div>
                    
                    <div class="candidate-info">
                      <div class="candidate-name">
                        <?= htmlspecialchars($candidate['first_name'] . ' ' . ($candidate['middle_name'] ? $candidate['middle_name'] . ' ' : '') . $candidate['last_name']) ?>
                      </div>
                      
                      <div class="candidate-meta">
                        <i class="fas fa-graduation-cap me-1"></i>
                        Year <?= htmlspecialchars($candidate['year_level']) ?> Student
                      </div>
                      
                      <?php if (!empty($candidate['party_name'])): ?>
                        <div class="candidate-party">
                          <i class="fas fa-flag"></i>
                          <?= htmlspecialchars($candidate['party_name']) ?>
                          <?php if (!empty($candidate['party_acronym'])): ?>
                            (<?= htmlspecialchars($candidate['party_acronym']) ?>)
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                      
                      <?php if (!empty($candidate['platform_text'])): ?>
                        <div class="candidate-platform">
                          <strong><i class="fas fa-bullhorn me-1"></i>Platform:</strong><br>
                          <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                        </div>
                      <?php endif; ?>
                      
                      <?php
                        $modalCandidate = $candidate;
                        $modalCandidate['resolved_photo_url'] = !empty($candidate['photo_url']) ? asset_url($candidate['photo_url']) : '';
                      ?>
                      <button class="btn profile-btn" data-bs-toggle="modal" data-bs-target="#candidateProfileModal" 
                              data-candidate="<?= e(json_encode($modalCandidate)) ?>">
                        <i class="fas fa-user-circle"></i> View Profile
                      </button>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Candidate Profile Modal -->
<div class="modal fade" id="candidateProfileModal" tabindex="-1" aria-labelledby="candidateProfileModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="candidateProfileModalLabel">Candidate Profile</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="profileContent">
          <!-- Profile content will be dynamically inserted here -->
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Add some interactive features
document.addEventListener('DOMContentLoaded', function() {
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelector(this.getAttribute('href')).scrollIntoView({
                behavior: 'smooth'
            });
        });
    });
    
    // Add animation to candidate cards when they come into view
    const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
    };
    
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }
        });
    }, observerOptions);
    
    // Observe all candidate cards
    document.querySelectorAll('.candidate-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
        observer.observe(card);
    });
    
    // Handle candidate profile modal
    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    const profileModal = document.getElementById('candidateProfileModal');
    if (profileModal) {
        profileModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            const candidateData = JSON.parse(button.getAttribute('data-candidate'));
            const fullName = [candidateData.first_name, candidateData.middle_name, candidateData.last_name].filter(Boolean).join(' ');
            const photoSrc = candidateData.resolved_photo_url || '';
            
            // Build profile HTML safely (all dynamic values HTML-escaped)
            let profileHTML = `
                <div class="text-center mb-4">
                    ${photoSrc ? 
                        `<img src="${escapeHtml(photoSrc)}" alt="Candidate Photo" class="modal-profile-photo">` : 
                        `<div class="modal-profile-photo d-flex align-items-center justify-content-center bg-light">
                            <i class="fas fa-user fa-3x text-muted"></i>
                         </div>`
                    }
                    <h3 class="mt-3">${escapeHtml(fullName)}</h3>
                    <p class="text-muted">Candidate for ${escapeHtml(candidateData.position_name)}</p>
                </div>
                
                <div class="profile-details">
                    <div class="profile-detail-item">
                        <div class="profile-detail-label">Year Level:</div>
                        <div class="profile-detail-value">Year ${escapeHtml(candidateData.year_level)}</div>
                    </div>
                    
                    <div class="profile-detail-item">
                        <div class="profile-detail-label">Student ID:</div>
                        <div class="profile-detail-value">${escapeHtml(candidateData.student_id)}</div>
                    </div>
                    
                    <div class="profile-detail-item">
                        <div class="profile-detail-label">Political Party:</div>
                        <div class="profile-detail-value">
                            <span class="badge bg-primary">${escapeHtml(candidateData.party_name)} ${candidateData.party_acronym ? '(' + escapeHtml(candidateData.party_acronym) + ')' : ''}</span>
                        </div>
                    </div>
                    
                    ${candidateData.party_platform ? `
                    <div class="profile-detail-item">
                        <div class="profile-detail-label">Party Platform:</div>
                        <div class="profile-detail-value">
                            <div class="party-platform small">
                                ${escapeHtml(candidateData.party_platform).replace(/\n/g, '<br>')}
                            </div>
                        </div>
                    </div>
                    ` : ''}
                    
                    ${candidateData.platform_text ? `
                    <div class="profile-detail-item">
                        <div class="profile-detail-label">Personal Platform:</div>
                        <div class="profile-detail-value">
                            <div class="candidate-platform small">
                                ${escapeHtml(candidateData.platform_text).replace(/\n/g, '<br>')}
                            </div>
                        </div>
                    </div>
                    ` : ''}
                </div>
            `;
            
            document.getElementById('profileContent').innerHTML = profileHTML;
        });
    }
});
</script>

</body>
</html>
