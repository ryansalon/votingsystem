<?php
session_start();

require_once __DIR__ . '/../../config/connect.php';

if (!isset($_SESSION["admin_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: admin_login.php");
    exit;
}

// Fetch stats for dashboard
$total_students     = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
$total_candidates   = $pdo->query("SELECT COUNT(*) FROM candidate")->fetchColumn();
$total_positions    = $pdo->query("SELECT COUNT(*) FROM positions")->fetchColumn();
$active_elections   = $pdo->query("SELECT COUNT(*) FROM election WHERE status='active'")->fetchColumn();
$total_institutions = $pdo->query("SELECT COUNT(*) FROM institute")->fetchColumn();
$total_parties      = $pdo->query("SELECT COUNT(*) FROM party")->fetchColumn();
$total_ballots      = $pdo->query("SELECT COUNT(*) FROM ballot")->fetchColumn();

// Fetch recent students (last 5) - using correct column names
try {
    $recent_students = $pdo->query("
        SELECT student_id, first_name, middle_name, last_name, program_name, year_level 
        FROM student 
        ORDER BY student_id DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Student query error: " . $e->getMessage());
    $recent_students = [];
}

// Fetch active candidates - JOIN with student table to get names
try {
    $active_candidates = $pdo->query("
        SELECT 
            c.candidate_id,
            c.student_id,
            s.first_name,
            s.last_name,
            p.position_name,
            pt.party_name 
        FROM candidate c 
        LEFT JOIN student s ON c.student_id = s.student_id
        LEFT JOIN positions p ON c.position_id = p.position_id 
        LEFT JOIN party pt ON c.party_id = pt.party_id 
        ORDER BY c.candidate_id DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Candidate query error: " . $e->getMessage());
    $active_candidates = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard - Electronic Voting System</title>
  
  <!-- CRITICAL: Apply sidebar state BEFORE page renders to prevent jitter -->
  <script>
    (function() {
      const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
      if (isCollapsed) {
        document.documentElement.classList.add('sidebar-collapsed');
      }
    })();
  </script>
  
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    
    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: #ffffff;
      min-height: 100vh;
    }

    /* Sidebar */
    .sidebar {
      width: 280px;
      background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
      color: #fff;
      height: 100vh;
      position: fixed;
      top: 0;
      left: 0;
      padding: 24px 0;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      overflow-y: auto;
      box-shadow: 4px 0 24px rgba(0,0,0,0.2);
      z-index: 1000;
      transform: translateX(0);
    }

    /* Use root-level class for sidebar state */
    .sidebar-collapsed .sidebar {
      width: 80px;
    }

    .sidebar-header {
      padding: 0 24px 24px;
      border-bottom: 1px solid rgba(255,255,255,0.1);
      margin-bottom: 24px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      display: flex;
      flex-direction: column;
      align-items: center;
    }

    .sidebar-collapsed .sidebar-header {
      padding: 0 16px 24px;
    }

    .logo {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 12px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .logo-image {
      width: 120px;
      height: auto;
      object-fit: contain;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .logo-text {
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      text-align: center;
    }

    .logo-text h2 {
      font-size: 18px;
      font-weight: 700;
      margin-bottom: 4px;
    }

    .logo-text p {
      font-size: 12px;
      color: #94a3b8;
    }

    .sidebar-collapsed .logo-text {
      opacity: 0;
      visibility: hidden;
      height: 0;
      margin: 0;
    }

    .sidebar-collapsed .logo-image {
      width: 50px;
    }

    .nav-menu {
      padding: 0 16px;
    }

    .nav-section {
      margin-bottom: 24px;
    }

    .section-title {
      font-size: 13px;
      color: #94a3b8;
      text-transform: uppercase;
      letter-spacing: 1px;
      margin-bottom: 12px;
      padding: 0 16px;
      font-weight: 600;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .nav-item {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 16px;
      color: #cbd5e1;
      text-decoration: none;
      font-size: 15px;
      font-weight: 500;
      border-radius: 10px;
      margin-bottom: 6px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      position: relative;
      overflow: hidden;
    }

    .nav-item::before {
      content: '';
      position: absolute;
      left: 0;
      top: 0;
      width: 4px;
      height: 100%;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      transform: translateX(-100%);
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .nav-item:hover {
      background: rgba(102, 126, 234, 0.15);
      color: #fff;
      transform: translateX(4px);
    }

    .nav-item:hover::before {
      transform: translateX(0);
    }

    .nav-item.active {
      background: linear-gradient(135deg, rgba(102, 126, 234, 0.2) 0%, rgba(118, 75, 162, 0.2) 100%);
      color: #fff;
      border-left: 4px solid #667eea;
    }

    .nav-item i {
      font-size: 20px;
      width: 24px;
      text-align: center;
      flex-shrink: 0;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .nav-item span {
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      white-space: nowrap;
      overflow: hidden;
    }

    .sidebar-collapsed .nav-item span {
      opacity: 0;
      width: 0;
      visibility: hidden;
    }

    .sidebar-collapsed .nav-item {
      justify-content: center;
      padding: 14px;
      transform: translateX(0);
    }

    .sidebar-collapsed .section-title {
      opacity: 0;
      visibility: hidden;
      height: 0;
      margin: 0;
      padding: 0;
    }

    .logout-item {
      background: rgba(239, 68, 68, 0.1);
      color: #fca5a5;
    }

    .logout-item:hover {
      background: rgba(239, 68, 68, 0.2);
      color: #fff;
    }

    /* Header */
    .header {
      margin-left: 280px;
      height: 70px;
      background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
      border-bottom: 1px solid rgba(255,255,255,0.1);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 32px;
      position: sticky;
      top: 0;
      z-index: 100;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      box-shadow: 0 2px 12px rgba(0,0,0,0.2);
    }

    .sidebar-collapsed .header {
      margin-left: 80px;
    }

    .header-left {
      display: flex;
      align-items: center;
      gap: 20px;
    }

    .toggle-btn {
      width: 40px;
      height: 40px;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 20px;
      color: #cbd5e1;
      border-radius: 10px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      background: rgba(255,255,255,0.1);
    }

    .toggle-btn:hover {
      background: rgba(102, 126, 234, 0.3);
      color: #fff;
      transform: scale(1.05);
    }

    .header-title {
      font-size: 20px;
      font-weight: 600;
      color: #fff;
      display: flex;
      align-items: center;
      gap: 16px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .header-logos {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .header-logo {
      height: 35px;
      width: auto;
      object-fit: contain;
    }

    .header-right {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .header-info {
      text-align: right;
    }

    .header-info .role {
      font-size: 13px;
      color: #cbd5e1;
      font-weight: 500;
    }

    .header-info .time {
      font-size: 12px;
      color: #94a3b8;
    }

    .admin-badge {
      padding: 8px 16px;
      background: linear-gradient(135deg, rgba(102, 126, 234, 0.3) 0%, rgba(118, 75, 162, 0.3) 100%);
      color: white;
      border-radius: 20px;
      font-size: 13px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 6px;
      border: 1px solid rgba(255,255,255,0.1);
      backdrop-filter: blur(10px);
    }

    /* Content */
    .content {
      margin-left: 280px;
      padding: 32px;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      min-height: calc(100vh - 70px);
      background: #ffffff;
    }

    .sidebar-collapsed .content {
      margin-left: 80px;
    }

    .dashboard-header {
      margin-bottom: 32px;
      animation: fadeInDown 0.6s ease;
    }

    .dashboard-header h1 {
      font-size: 32px;
      color: #1e293b;
      font-weight: 700;
      margin-bottom: 8px;
    }

    .dashboard-header p {
      font-size: 16px;
      color: #64748b;
    }

    /* Stats Grid */
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 24px;
      margin-bottom: 32px;
    }

    .stat-card {
      background: white;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      display: flex;
      align-items: center;
      justify-content: space-between;
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
      animation: fadeInUp 0.6s ease;
      animation-fill-mode: both;
      border: 1px solid #e2e8f0;
    }

    .stat-card:nth-child(1) { animation-delay: 0.1s; }
    .stat-card:nth-child(2) { animation-delay: 0.2s; }
    .stat-card:nth-child(3) { animation-delay: 0.3s; }
    .stat-card:nth-child(4) { animation-delay: 0.4s; }
    .stat-card:nth-child(5) { animation-delay: 0.5s; }
    .stat-card:nth-child(6) { animation-delay: 0.6s; }
    .stat-card:nth-child(7) { animation-delay: 0.7s; }

    .stat-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: linear-gradient(90deg, var(--gradient-start), var(--gradient-end));
    }

    .stat-card:hover {
      transform: translateY(-8px);
      box-shadow: 0 12px 40px rgba(0,0,0,0.15);
    }

    .stat-info h3 {
      margin: 0 0 8px 0;
      font-size: 14px;
      font-weight: 600;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .stat-info p {
      margin: 0;
      font-size: 36px;
      font-weight: 700;
      color: #1e293b;
    }

    .stat-icon {
      width: 70px;
      height: 70px;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 16px;
      font-size: 32px;
      color: white;
      background: linear-gradient(135deg, var(--gradient-start), var(--gradient-end));
      box-shadow: 0 8px 16px var(--shadow-color);
    }

    /* Color schemes */
    .stat-card:nth-child(1) { --gradient-start: #3b82f6; --gradient-end: #2563eb; --shadow-color: rgba(59, 130, 246, 0.3); }
    .stat-card:nth-child(2) { --gradient-start: #10b981; --gradient-end: #059669; --shadow-color: rgba(16, 185, 129, 0.3); }
    .stat-card:nth-child(3) { --gradient-start: #f59e0b; --gradient-end: #d97706; --shadow-color: rgba(245, 158, 11, 0.3); }
    .stat-card:nth-child(4) { --gradient-start: #ef4444; --gradient-end: #dc2626; --shadow-color: rgba(239, 68, 68, 0.3); }
    .stat-card:nth-child(5) { --gradient-start: #8b5cf6; --gradient-end: #7c3aed; --shadow-color: rgba(139, 92, 246, 0.3); }
    .stat-card:nth-child(6) { --gradient-start: #ec4899; --gradient-end: #db2777; --shadow-color: rgba(236, 72, 153, 0.3); }
    .stat-card:nth-child(7) { --gradient-start: #06b6d4; --gradient-end: #0891b2; --shadow-color: rgba(6, 182, 212, 0.3); }

    /* Quick Actions */
    .quick-actions {
      background: white;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      animation: fadeInUp 0.6s ease 0.7s both;
      border: 1px solid #e2e8f0;
      margin-bottom: 32px;
    }

    .quick-actions h2 {
      font-size: 20px;
      color: #1e293b;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .quick-actions h2 i {
      color: #667eea;
    }

    .action-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 16px;
    }

    .action-btn {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 16px 20px;
      background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
      border: 2px solid #e2e8f0;
      border-radius: 12px;
      color: #475569;
      text-decoration: none;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .action-btn:hover {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      color: white;
      border-color: #667eea;
      transform: translateY(-4px);
      box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
    }

    .action-btn i {
      font-size: 24px;
    }

/* Replace the existing dashboard sections and related styles with these updated styles */

/* Dashboard Sections */
.dashboard-sections {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 24px;
}

.recent-students, .active-candidates {
  background: white;
  border-radius: 16px;
  padding: 28px;
  box-shadow: 0 4px 20px rgba(0,0,0,0.08);
  animation: fadeInUp 0.6s ease 0.8s both;
  border: 1px solid #e2e8f0;
}

.recent-students h2, .active-candidates h2 {
  font-size: 20px;
  color: #1e293b;
  margin-bottom: 24px;
  display: flex;
  align-items: center;
  gap: 10px;
  padding-bottom: 16px;
  border-bottom: 2px solid #f1f5f9;
}

.recent-students h2 i {
  color: #3b82f6;
}

.active-candidates h2 i {
  color: #10b981;
}

.student-item, .candidate-item {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 16px;
  border-radius: 12px;
  margin-bottom: 12px;
  transition: all 0.3s ease;
  border: 1px solid transparent;
}

.student-item:last-child, .candidate-item:last-child {
  margin-bottom: 0;
}

.student-item:hover, .candidate-item:hover {
  background: #f8fafc;
  border-color: #e2e8f0;
  transform: translateX(4px);
}

.student-avatar, .candidate-avatar {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 600;
  font-size: 16px;
  flex-shrink: 0;
  box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  transition: all 0.3s ease;
}

.student-avatar {
  background: linear-gradient(135deg, #3b82f6, #2563eb);
}

.candidate-avatar {
  background: linear-gradient(135deg, #10b981, #059669);
}

.student-item:hover .student-avatar,
.candidate-item:hover .candidate-avatar {
  transform: scale(1.1) rotate(5deg);
}

.student-info, .candidate-info {
  flex: 1;
}

.student-info h4, .candidate-info h4 {
  margin: 0 0 4px 0;
  font-size: 16px;
  color: #1e293b;
  font-weight: 600;
}

.student-info p, .candidate-info p {
  margin: 0;
  font-size: 14px;
  color: #64748b;
  display: flex;
  align-items: center;
  gap: 8px;
}

.info-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 10px;
  background: #f1f5f9;
  color: #475569;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 600;
  margin-top: 6px;
}

.info-badge i {
  font-size: 11px;
}

.empty-list {
  text-align: center;
  padding: 40px 20px;
  color: #94a3b8;
}

.empty-list i {
  font-size: 48px;
  margin-bottom: 12px;
  opacity: 0.3;
}

.empty-list p {
  font-size: 14px;
  margin: 0;
}

/* Update color schemes for stat cards - remove purple */
.stat-card:nth-child(1) { --gradient-start: #3b82f6; --gradient-end: #2563eb; --shadow-color: rgba(59, 130, 246, 0.3); }
.stat-card:nth-child(2) { --gradient-start: #10b981; --gradient-end: #059669; --shadow-color: rgba(16, 185, 129, 0.3); }
.stat-card:nth-child(3) { --gradient-start: #f59e0b; --gradient-end: #d97706; --shadow-color: rgba(245, 158, 11, 0.3); }
.stat-card:nth-child(4) { --gradient-start: #ef4444; --gradient-end: #dc2626; --shadow-color: rgba(239, 68, 68, 0.3); }
.stat-card:nth-child(5) { --gradient-start: #0f766e; --gradient-end: #14b8a6; --shadow-color: rgba(15, 118, 110, 0.3); }
.stat-card:nth-child(6) { --gradient-start: #ec4899; --gradient-end: #db2777; --shadow-color: rgba(236, 72, 153, 0.3); }
.stat-card:nth-child(7) { --gradient-start: #06b6d4; --gradient-end: #0891b2; --shadow-color: rgba(6, 182, 212, 0.3); }

/* Update sidebar and header gradients - remove purple */
.sidebar {
  background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
}

.header {
  background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
}

.nav-item::before {
  background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
}

.nav-item:hover {
  background: rgba(59, 130, 246, 0.15);
}

.nav-item.active {
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.2) 0%, rgba(37, 99, 235, 0.2) 100%);
  border-left: 4px solid #3b82f6;
}

.toggle-btn:hover {
  background: rgba(59, 130, 246, 0.3);
}

.admin-badge {
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.3) 0%, rgba(37, 99, 235, 0.3) 100%);
}

.action-btn:hover {
  background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
  border-color: #3b82f6;
  box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3);
}

.quick-actions h2 i {
  color: #3b82f6;
}

@media (max-width: 768px) {
  .dashboard-sections { 
    grid-template-columns: 1fr; 
  }
}

    /* Animations */
    @keyframes fadeInDown {
      from { opacity: 0; transform: translateY(-20px); }
      to { opacity: 1; transform: translateY(0); }
    }

    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }

    /* Scrollbar */
    .sidebar::-webkit-scrollbar { width: 6px; }
    .sidebar::-webkit-scrollbar-track { background: rgba(255,255,255,0.05); }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 3px; }
    .sidebar::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.3); }

    /* Responsive */
    @media (max-width: 768px) {
      .sidebar { 
        transform: translateX(-100%); 
        width: 280px;
      }
      .sidebar.mobile-open { 
        transform: translateX(0); 
      }
      .sidebar-collapsed .sidebar {
        width: 280px;
        transform: translateX(-100%);
      }
      .sidebar-collapsed .sidebar.mobile-open {
        transform: translateX(0);
      }
      .header, .content { 
        margin-left: 0; 
      }
      .sidebar-collapsed .header,
      .sidebar-collapsed .content {
        margin-left: 0;
      }
      .stats { grid-template-columns: 1fr; }
      .dashboard-header h1 { font-size: 24px; }
      .header-logos { display: none; }
      .header-title span { font-size: 16px; }
      .dashboard-sections { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar" id="sidebar">
  <div class="sidebar-header">
    <div class="logo">
      <img src="../cpsc logo2.png" alt="CPSC Logo" class="logo-image">
      <div class="logo-text">
        <h2>Admin</h2>
        <p>Electronic Voting System</p>
      </div>
    </div>
  </div>

  <nav class="nav-menu">
    <!-- MAIN Section -->
    <div class="nav-section">
      <div class="section-title">MAIN</div>
      <a href="?page=home" class="nav-item <?= (!isset($_GET['page']) || $_GET['page'] === 'home') ? 'active' : '' ?>">
        <i class="fas fa-home"></i>
        <span>Dashboard</span>
      </a>
    </div>

    <!-- USER MANAGEMENT Section -->
    <div class="nav-section">
      <div class="section-title">USER MANAGEMENT</div>
      <a href="?page=students" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'students') ? 'active' : '' ?>">
        <i class="fas fa-user-graduate"></i>
        <span>Students</span>
      </a>
      <a href="?page=users" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'users') ? 'active' : '' ?>">
        <i class="fas fa-user-cog"></i>
        <span>Users</span>
      </a>
    </div>

    <!-- ELECTION SYSTEM Section -->
    <div class="nav-section">
      <div class="section-title">ELECTION SYSTEM</div>
      <a href="?page=elections" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'elections') ? 'active' : '' ?>">
        <i class="fas fa-calendar-check"></i>
        <span>Elections</span>
      </a>
      <a href="?page=candidates" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'candidates') ? 'active' : '' ?>">
        <i class="fas fa-users"></i>
        <span>Candidates</span>
      </a>
      <a href="?page=positions" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'positions') ? 'active' : '' ?>">
        <i class="fas fa-medal"></i>
        <span>Positions</span>
      </a>
      <a href="?page=parties" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'party') ? 'active' : '' ?>">
        <i class="fas fa-flag"></i>
        <span>Parties</span>
      </a>
      <a href="?page=ballot" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'ballot') ? 'active' : '' ?>">
        <i class="fas fa-clipboard-list"></i>
        <span>Ballots</span>
      </a>
    </div>

<!-- ACADEMIC Section -->
<div class="nav-section">
    <div class="section-title">ACADEMIC</div>
    <a href="?page=institute" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'institute') ? 'active' : '' ?>">
        <i class="fas fa-university"></i>
        <span>Institutes & Programs</span>
    </a>
</div>

    <!-- SYSTEM Section - Only Logout Remains -->
    <div class="nav-section">
      <div class="section-title">SYSTEM</div>
      <a href="../index.php" class="nav-item logout-item">
        <i class="fas fa-sign-out-alt"></i>
        <span>Logout</span>
      </a>
    </div>
  </nav>
</div>

<!-- Header -->
<div class="header" id="header">
  <div class="header-left">
    <div class="toggle-btn" onclick="toggleSidebar()">
      <i class="fas fa-bars"></i>
    </div>
    <div class="header-title">
      <div class="header-logos">
        <img src="../cpsc-csg.png" alt="CPSC CSG Logo" class="header-logo">
      </div>
      <span>Electronic Voting System For CPSC Student Council</span>
    </div>
  </div>
  <div class="header-right">
    <div class="header-info">
      <div class="role">System Administrator</div>
      <div class="time" id="currentTime"></div>
    </div>
    <div class="admin-badge">
      <i class="fas fa-shield-alt"></i>
      Admin
    </div>
  </div>
</div>

<div class="content" id="content">
  <?php
    $page = $_GET['page'] ?? 'home';
    switch($page) {
      case "students": include("../students.php"); break;
      case "candidates": include("../candidate.php"); break;
      case "elections": include("../election.php"); break;
      case "positions": include("../positions.php"); break;
      case "parties": include("../party.php"); break;
      case "users": include("../user_accounts.php"); break;
      case "ballot": include("../ballot.php"); break;
      case "institute": include("../institute.php"); break;  
      default:
  ?>
        <div class="dashboard-header">
          <h1>Welcome to Your Dashboard</h1>
          <p>Overview of your Electronic Voting System</p>
        </div>

        <div class="stats">
          <div class="stat-card">
            <div class="stat-info">
              <h3>Total Students</h3>
              <p><?= $total_students ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-user-graduate"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Candidates</h3>
              <p><?= $total_candidates ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-users"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Positions</h3>
              <p><?= $total_positions ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-medal"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Active Elections</h3>
              <p><?= $active_elections ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-calendar-check"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Programs</h3>
              <p><?= $total_institutions ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-building"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Parties</h3>
              <p><?= $total_parties ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-flag"></i>
            </div>
          </div>

          <div class="stat-card">
            <div class="stat-info">
              <h3>Total Ballot</h3>
              <p><?= $total_ballots ?></p>
            </div>
            <div class="stat-icon">
              <i class="fas fa-clipboard-list"></i>
            </div>
          </div>
        </div>

        <div class="quick-actions">
          <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
          <div class="action-grid">
            <a href="?page=students" class="action-btn">
              <i class="fas fa-user-plus"></i>
              <span>Add Student</span>
            </a>
            <a href="?page=candidates" class="action-btn">
              <i class="fas fa-user-tie"></i>
              <span>Manage Candidates</span>
            </a>
            <a href="?page=elections" class="action-btn">
              <i class="fas fa-plus-circle"></i>
              <span>Create Election</span>
            </a>
            <a href="?page=positions" class="action-btn">
              <i class="fas fa-list"></i>
              <span>Manage Positions</span>
            </a>
            <a href="?page=ballot" class="action-btn">
              <i class="fas fa-clipboard-list"></i>
              <span>Manage Ballots</span>
            </a>
          </div>
        </div>

<div class="dashboard-sections">
  <!-- Recent Students Section -->
  <div class="recent-students">
    <h2><i class="fas fa-user-clock"></i> Recent Students</h2>
    <?php if (count($recent_students) > 0): ?>
      <?php foreach ($recent_students as $student): 
        $first_name = $student['first_name'] ?? 'Unknown';
        $last_name = $student['last_name'] ?? '';
        $initials = substr($first_name, 0, 1) . substr($last_name, 0, 1);
        $fullName = trim($first_name . ' ' . $last_name);
        $program = $student['program_name'] ?? 'N/A';
        $year_level = $student['year_level'] ?? '';
      ?>
        <div class="student-item">
          <div class="student-avatar"><?= $initials ?></div>
          <div class="student-info">
            <h4><?= htmlspecialchars($fullName) ?></h4>
            <p><?= htmlspecialchars($program) ?></p>
            <?php if ($year_level): ?>
              <span class="info-badge">
                <i class="fas fa-graduation-cap"></i>
                Year <?= htmlspecialchars($year_level) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="empty-list">
        <i class="fas fa-user-graduate"></i>
        <p>No students found</p>
      </div>
    <?php endif; ?>
  </div>

  <!-- Active Candidates Section -->
  <div class="active-candidates">
    <h2><i class="fas fa-user-check"></i> Active Candidates</h2>
    <?php if (count($active_candidates) > 0): ?>
      <?php foreach ($active_candidates as $candidate): 
        $first_name = $candidate['first_name'] ?? 'Unknown';
        $last_name = $candidate['last_name'] ?? '';
        $initials = substr($first_name, 0, 1) . substr($last_name, 0, 1);
        $fullName = trim($first_name . ' ' . $last_name);
        $position = $candidate['position_name'] ?? 'N/A';
        $party = $candidate['party_name'] ?? 'Independent';
      ?>
        <div class="candidate-item">
          <div class="candidate-avatar"><?= $initials ?></div>
          <div class="candidate-info">
            <h4><?= htmlspecialchars($fullName) ?></h4>
            <p><?= htmlspecialchars($position) ?></p>
            <span class="info-badge">
              <i class="fas fa-flag"></i>
              <?= htmlspecialchars($party) ?>
            </span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="empty-list">
        <i class="fas fa-users"></i>
        <p>No candidates found</p>
      </div>
    <?php endif; ?>
  </div>
</div>
  <?php
        break;
    }
  ?>
</div>

<script>
  // Simplified toggle function using root-level class
  function toggleSidebar() {
    const isCollapsed = document.documentElement.classList.toggle('sidebar-collapsed');
    localStorage.setItem('sidebarCollapsed', isCollapsed);
  }
  
  function updateTime() {
    const now = new Date();
    const options = { 
      weekday: 'short', 
      year: 'numeric', 
      month: 'short', 
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit'
    };
    const timeElement = document.getElementById('currentTime');
    if (timeElement) {
      timeElement.textContent = now.toLocaleDateString('en-US', options);
    }
  }

  // Initialize time and mobile behavior
  document.addEventListener('DOMContentLoaded', function() {
    updateTime();
    setInterval(updateTime, 60000);

    // Mobile sidebar toggle
    if (window.innerWidth <= 768) {
      const toggleBtn = document.querySelector('.toggle-btn');
      const sidebar = document.getElementById('sidebar');
      
      if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function(e) {
          e.stopPropagation();
          sidebar.classList.toggle('mobile-open');
        });
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
          if (window.innerWidth <= 768) {
            if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
              sidebar.classList.remove('mobile-open');
            }
          }
        });
      }
    }
  });
</script>

</body>
</html>