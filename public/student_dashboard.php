
<?php
require_once __DIR__ . '/../config/bootstrap.php';

// Ensure only students can view this page
require_student();

$student_id = $_SESSION['student_id'];
$success_message = '';
$error_message = '';
$alignment_notice = $_SESSION['alignment_notice'] ?? '';
unset($_SESSION['alignment_notice']);
$show_academic_form = false;

// Handle academic info updates (semester and school year only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_academic'])) {
    verify_csrf();
    $new_semester = trim($_POST['semester'] ?? '');
    $new_school_year = trim($_POST['school_year'] ?? '');

    // Whitelist semesters (case-insensitive compare; store canonical casing)
    $allowed_semesters = ['1st' => '1st', '2nd' => '2nd', 'summer' => 'Summer'];

    if (!$new_semester || !$new_school_year) {
        $error_message = "Please provide both semester and school year.";
        $show_academic_form = true;
    } elseif (!preg_match('/^\d{4}-\d{4}$/', $new_school_year)) {
        $error_message = "School Year must be in the format YYYY-YYYY (e.g., 2024-2025).";
        $show_academic_form = true;
    } elseif (!isset($allowed_semesters[strtolower($new_semester)])) {
        $error_message = "Invalid semester selected.";
        $show_academic_form = true;
    } else {
        $new_semester = $allowed_semesters[strtolower($new_semester)];

        $update_stmt = $pdo->prepare("UPDATE student SET semester = ?, school_year = ? WHERE student_id = ?");
        $update_stmt->execute([$new_semester, $new_school_year, $student_id]);

        // Keep session in sync for subsequent requests
        $_SESSION['student_semester'] = $new_semester;
        $_SESSION['student_school_year'] = $new_school_year;
        $success_message = "Academic details updated. Please review available elections below.";
        $alignment_notice = '';
        $show_academic_form = false;
    }
}

// Fetch student info
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name, year_level, school_year, semester FROM student WHERE student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$student_name = $student['first_name'] . ' ' . ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . $student['last_name'];
$student_school_year = $student['school_year'] ?? '';
$student_semester = $student['semester'] ?? '';

// Get elections data - Updated queries to use date comparisons instead of status
$filterParams = [
    'school_year' => $student_school_year,
    'semester' => $student_semester,
];

$active_stmt = $pdo->prepare("
    SELECT * FROM election 
    WHERE school_year = :school_year
    AND semester = :semester
    AND start_at <= NOW() 
    AND end_at >= NOW()
    ORDER BY start_at DESC
");
$active_stmt->execute($filterParams);
$active_elections = $active_stmt->fetchAll();

$upcoming_stmt = $pdo->prepare("
    SELECT * FROM election 
    WHERE school_year = :school_year
    AND semester = :semester
    AND start_at > NOW()
    ORDER BY start_at ASC
");
$upcoming_stmt->execute($filterParams);
$upcoming_elections = $upcoming_stmt->fetchAll();

$past_stmt = $pdo->prepare("
    SELECT * FROM election 
    WHERE school_year = :school_year
    AND semester = :semester
    AND end_at < NOW()
    ORDER BY end_at DESC
");
$past_stmt->execute($filterParams);
$past_elections = $past_stmt->fetchAll();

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

// Get summary statistics (filtered to the student's school year and semester)
$total_elections_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM election WHERE school_year = :school_year AND semester = :semester");
$total_elections_stmt->execute($filterParams);
$total_elections = $total_elections_stmt->fetch()['count'];

$voted_elections_stmt = $pdo->prepare("SELECT COUNT(DISTINCT election_id) as count FROM ballot WHERE student_id = :student_id");
$voted_elections_stmt->execute(['student_id' => $student_id]);
$voted_elections = $voted_elections_stmt->fetch()['count'];

$total_candidates_stmt = $pdo->prepare("
    SELECT COUNT(*) as count 
    FROM candidate c
    JOIN election e ON c.election_id = e.election_id
    WHERE c.approved = 1
    AND e.school_year = :school_year
    AND e.semester = :semester
");
$total_candidates_stmt->execute($filterParams);
$total_candidates = $total_candidates_stmt->fetch()['count'];

// Fetch approved candidates for the voting section
$candidates_stmt = $pdo->prepare("
    SELECT c.candidate_id AS id, 
           CONCAT(s.first_name, ' ', IFNULL(s.middle_name,''), ' ', s.last_name) AS name,
           c.platform_text AS platform,
           p.position_name AS position
    FROM candidate c
    JOIN positions p ON c.position_id = p.position_id
    JOIN student s ON c.student_id = s.student_id
    JOIN election e ON c.election_id = e.election_id
    WHERE c.approved = 1
    AND e.school_year = :school_year
    AND e.semester = :semester
    ORDER BY p.position_name, s.last_name
");
$candidates_stmt->execute($filterParams);
$candidates = $candidates_stmt->fetchAll(PDO::FETCH_ASSOC);

$no_elections_for_student = empty($active_elections) && empty($upcoming_elections) && empty($past_elections);
if (empty($alignment_notice) && $no_elections_for_student) {
    $alignment_notice = "Your school year ({$student_school_year}) and semester ({$student_semester}) are not aligned with any available elections. Update them below.";
}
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
        --primary: #2563eb;
        --secondary: #0ea5e9;
        --success: #16a34a;
        --warning: #f59e0b;
        --info: #0ea5e9;
        --light: #f8fafc;
        --dark: #0f172a;
        --sidebar-width: 280px;
    }
    
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    
    body { 
        font-family: 'Inter', sans-serif; 
        background: #f8fafc;
        color: #0f172a;
        min-height: 100vh;
        overflow-x: hidden;
    }
    
    /* Sidebar Styles (match admin look) */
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

    .text-primary { color: var(--primary); }
    .text-success { color: var(--success); }
    .text-info { color: var(--info); }
    .text-warning { color: var(--warning); }
    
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
        margin-right: 0; 
        width: 20px;
        text-align: center;
        font-size: 16px;
    }
    
    /* Content Area */
    .content { 
        margin-left: var(--sidebar-width);
        padding: 28px 32px;
        min-height: 100vh;
        width: calc(100% - var(--sidebar-width));
        background: #f8fafc;
    }
    
    /* Header */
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
    
    .header-title { 
        font-size: 20px; 
        font-weight: 700; 
        color: white;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .header-left {
        display: flex;
        align-items: center;
        gap: 14px;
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
    
    .profile-link {
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        border-radius: 999px;
        padding: 8px 14px;
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.2);
        color: white;
        transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
    }
    
    .profile-link:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 16px rgba(0, 0, 0, 0.25);
        background: rgba(255, 255, 255, 0.18);
        color: white;
    }
    
    /* Dashboard Styles */
    .dashboard-header {
        background: white;
        border-radius: 16px;
        box-shadow: 0 10px 28px rgba(0,0,0,0.12);
        margin-bottom: 26px;
        padding: 24px;
        border: 1px solid #e2e8f0;
    }
    
    .dashboard-header h1 {
        font-size: 28px;
        color: #0f172a;
        font-weight: 800;
        margin-bottom: 6px;
        word-wrap: break-word;
    }
    
    .dashboard-header p {
        color: #475569;
        font-size: 15px;
        margin: 0;
        line-height: 1.4;
    }

    /* Greeting card (match admin) */
    .greeting-card {
        background: linear-gradient(135deg, #1e3a8a 0%, #0f172a 100%);
        border: 1px solid rgba(15, 23, 42, 0.3);
        box-shadow: 0 18px 44px rgba(0, 0, 0, 0.22);
        color: white;
        position: relative;
        overflow: hidden;
    }

    .greeting-card::before {
        content: '';
        position: absolute;
        top: -40px;
        right: -60px;
        width: 220px;
        height: 220px;
        background: rgba(255, 255, 255, 0.12);
        border-radius: 50%;
    }

    .greeting-card::after {
        content: '';
        position: absolute;
        bottom: -50px;
        left: -40px;
        width: 180px;
        height: 180px;
        background: rgba(255, 255, 255, 0.08);
        border-radius: 50%;
    }

    .greeting-card h1,
    .greeting-card p {
        position: relative;
        z-index: 1;
        color: white;
    }
    
    /* Summary Cards */
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 18px;
        margin-bottom: 28px;
    }
    
    .summary-card {
        position: relative;
        overflow: hidden;
        border-radius: 14px;
        padding: 20px;
        color: #fff;
        background: linear-gradient(135deg, #3b82f6, #2563eb);
        box-shadow: 0 10px 28px rgba(37, 99, 235, 0.35);
        border: none;
        isolation: isolate;
    }
    
    .summary-card::after {
        content: '';
        position: absolute;
        top: -30%;
        right: -10%;
        width: 160px;
        height: 160px;
        background: radial-gradient(circle at center, rgba(255,255,255,0.25), transparent 55%);
        opacity: 0.6;
        transform: rotate(25deg);
        z-index: 0;
    }
    
    .summary-card:nth-child(2) { background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 10px 28px rgba(16,185,129,0.3); }
    .summary-card:nth-child(3) { background: linear-gradient(135deg, #f59e0b, #d97706); box-shadow: 0 10px 28px rgba(245,158,11,0.3); }
    .summary-card:nth-child(4) { background: linear-gradient(135deg, #6366f1, #4338ca); box-shadow: 0 10px 28px rgba(99,102,241,0.35); }
    
    .summary-icon {
        font-size: 28px;
        margin-bottom: 12px;
        color: #fff;
        position: relative;
        z-index: 1;
    }
    
    .summary-card h3 {
        font-size: 26px;
        font-weight: 800;
        margin-bottom: 4px;
        color: #fff;
        position: relative;
        z-index: 1;
    }
    
    .summary-card p {
        color: rgba(255,255,255,0.9);
        margin: 0;
        font-size: 13px;
        letter-spacing: 0.2px;
        position: relative;
        z-index: 1;
    }
    
    /* Election Cards */
    .election-card {
        background: white;
        border-radius: 16px;
        box-shadow: 0 12px 28px rgba(0,0,0,0.12);
        transition: all 0.25s ease;
        border: 1px solid #e2e8f0;
        margin-bottom: 16px;
        overflow: hidden;
        padding: 18px;
    }
    
    .election-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 14px 32px rgba(0,0,0,0.14);
    }
    
    .election-card.active {
        border-left: 5px solid var(--success);
    }
    
    .election-card.upcoming {
        border-left: 5px solid var(--warning);
    }
    
    .election-card.past {
        border-left: 5px solid var(--info);
    }

    .election-card h5,
    .election-card h6 {
        color: #0f172a;
        font-weight: 700;
    }

    .election-card p {
        color: #475569;
    }
    
    .status-badge {
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
        letter-spacing: 0.2px;
        text-transform: uppercase;
    }
    
    .status-active {
        background: rgba(16, 185, 129, 0.14);
        color: #0f766e;
    }
    
    .status-upcoming {
        background: rgba(245, 158, 11, 0.14);
        color: #92400e;
    }
    
    .status-past {
        background: rgba(59, 130, 246, 0.14);
        color: #1d4ed8;
    }
    
    .status-voted {
        background: rgba(16, 185, 129, 0.14);
        color: #0f766e;
    }
    
    .status-not-voted {
        background: rgba(239, 68, 68, 0.12);
        color: #b91c1c;
    }
    
    .btn-vote {
        background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
        color: white;
        border: none;
        border-radius: 10px;
        padding: 10px 16px;
        font-weight: 700;
        transition: all 0.25s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        font-size: 12px;
        white-space: nowrap;
        box-shadow: 0 10px 22px rgba(37, 99, 235, 0.28);
    }
    
    .btn-vote:hover {
        transform: translateY(-1px) scale(1.01);
        box-shadow: 0 12px 28px rgba(37, 99, 235, 0.35);
        color: white;
    }
    
    .btn-vote:disabled {
        background: linear-gradient(135deg, #9ca3af, #6b7280);
        transform: none;
        box-shadow: none;
        cursor: not-allowed;
    }
    
    .section-title {
        color: #0f172a;
        font-weight: 800;
        margin-bottom: 14px;
        padding-bottom: 10px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        font-size: 18px;
        letter-spacing: 0.4px;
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
        width: 72px;
        height: 3px;
        border-radius: 999px;
        background: linear-gradient(135deg, var(--primary), var(--secondary));
    }
    
    .empty-state {
        text-align: center;
        padding: 40px 15px;
        color: #475569;
        background: linear-gradient(135deg, rgba(37, 99, 235, 0.05), rgba(14, 165, 233, 0.05));
        border-radius: 12px;
        box-shadow: 0 10px 22px rgba(0, 0, 0, 0.08);
        border: 1px solid #e2e8f0;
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
    
    .notice-card {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        background: linear-gradient(135deg, rgba(245, 158, 11, 0.12), rgba(245, 158, 11, 0.08));
        border: 1px solid rgba(245, 158, 11, 0.25);
        color: #92400e;
        padding: 14px 16px;
        border-radius: 12px;
        margin-bottom: 16px;
        box-shadow: 0 10px 22px rgba(0, 0, 0, 0.08);
    }
    
    .notice-card.success {
        background: linear-gradient(135deg, rgba(16, 185, 129, 0.14), rgba(16, 185, 129, 0.1));
        border-color: rgba(16, 185, 129, 0.35);
        color: #065f46;
    }
    
    .notice-card.error {
        background: linear-gradient(135deg, rgba(239, 68, 68, 0.14), rgba(239, 68, 68, 0.1));
        border-color: rgba(239, 68, 68, 0.25);
        color: #991b1b;
    }
    
    .notice-card a {
        color: #92400e;
        font-weight: 600;
    }
    
    .edit-card {
        margin-bottom: 20px;
    }
    
    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 16px;
        margin-top: 12px;
        align-items: end;
    }
    
    .form-group label {
        display: block;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 6px;
    }
    
    .form-group input,
    .form-group select {
        width: 100%;
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #fff;
        font-size: 14px;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    
    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    
    .btn-primary {
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        color: white;
        border: none;
        border-radius: 8px;
        padding: 12px 16px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 12px 24px rgba(37, 99, 235, 0.2);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    
    .btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 16px 30px rgba(37, 99, 235, 0.25);
    }
    
    /* Candidate Cards */
    .candidate-section {
        background: linear-gradient(145deg, #ffffff 0%, #f6f8fb 100%);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 25px;
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.08);
        border: 1px solid #e2e8f0;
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
        border-bottom: 1px solid rgba(15, 23, 42, 0.06);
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
      <i class="fas fa-chart-line"></i> Student Dashboard
    </div>
  </div>
  <a href="#academic-info" class="header-info profile-link" title="Update semester or school year">
    <i class="fas fa-user-graduate me-1"></i><?= htmlspecialchars($student_name) ?>
  </a>
</div>

<!-- Content -->
<div class="content">
  <!-- Dashboard Header -->
  <div class="dashboard-header greeting-card">
    <h1>Welcome, <?= htmlspecialchars($student_name) ?></h1>
    <p>Monitor and participate in your student elections</p>
  </div>

  <?php if (!empty($error_message)): ?>
    <div class="notice-card error">
      <i class="fas fa-times-circle"></i>
      <div>
        <strong><?= htmlspecialchars($error_message) ?></strong>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!empty($alignment_notice)): ?>
    <div class="notice-card">
      <i class="fas fa-info-circle"></i>
      <div>
        <strong>Not aligned with an election</strong>
        <p style="margin: 4px 0 0 0; color:#4b5563;">
            <?= htmlspecialchars($alignment_notice) ?> <a href="#academic-info" class="open-academic">Update now</a>.
        </p>
      </div>
    </div>
  <?php endif; ?>

  <div id="academic-info" class="dashboard-header edit-card" style="<?= $show_academic_form ? '' : 'display:none;' ?>">
    <div class="edit-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
            <h3 style="margin:0;color:#0f172a;">Academic Details</h3>
            <p style="margin:4px 0 0 0;color:#64748b;">Adjust your semester or school year to match the correct election.</p>
        </div>
    </div>
    <form method="POST" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="update_academic" value="1">
        <div class="form-group">
            <label for="semester">Semester</label>
            <select id="semester" name="semester" required>
                <option value="" disabled <?= $student_semester === '' ? 'selected' : '' ?>>Select semester</option>
                <option value="1st" <?= $student_semester === '1st' ? 'selected' : '' ?>>1st</option>
                <option value="2nd" <?= $student_semester === '2nd' ? 'selected' : '' ?>>2nd</option>
                <option value="Summer" <?= $student_semester === 'Summer' ? 'selected' : '' ?>>Summer</option>
            </select>
        </div>
        <div class="form-group">
            <label for="school_year">School Year</label>
            <input type="text" id="school_year" name="school_year" placeholder="2024-2025" value="<?= htmlspecialchars($student_school_year) ?>" required>
        </div>
        <div class="form-group" style="align-self:stretch;display:flex;align-items:flex-end;">
            <button type="submit" class="btn-primary" style="width:100%;">Save changes</button>
        </div>
    </form>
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
      <h3 class="section-title">Active Elections</h3>
      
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
                  <a href="student_ballot.php?election_id=<?php echo $election['election_id']; ?>" class="btn-vote">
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
      <h3 class="section-title">Upcoming Elections</h3>
      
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
      <h3 class="section-title">Past Elections</h3>
      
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
  
  .hidden {
    display: none;
  }
`;
document.head.appendChild(style);

// Toggle academic info form when clicking name badge or notice links
const academicSection = document.getElementById('academic-info');
const openAcademic = () => {
  if (academicSection) {
    academicSection.style.display = '';
    academicSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
};

document.querySelectorAll('.profile-link, .open-academic').forEach(el => {
  el.addEventListener('click', (e) => {
    e.preventDefault();
    openAcademic();
  });
});
</script>

</body>
</html>


