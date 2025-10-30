<?php
session_start();

require_once __DIR__ . '/../config/connect.php';

if (!isset($_SESSION["staff_id"]) || $_SESSION["role"] !== "staff") {
    header("Location: staff_login.php");
    exit;
}

// Fetch stats for dashboard (staff might have limited access)
$total_students     = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
$total_candidates   = $pdo->query("SELECT COUNT(*) FROM candidate")->fetchColumn();
$total_positions    = $pdo->query("SELECT COUNT(*) FROM positions")->fetchColumn();
$active_elections   = $pdo->query("SELECT COUNT(*) FROM election WHERE status='active'")->fetchColumn();
$total_institutions = $pdo->query("SELECT COUNT(*) FROM institute")->fetchColumn();
$total_parties      = $pdo->query("SELECT COUNT(*) FROM party")->fetchColumn();
$total_ballots      = $pdo->query("SELECT COUNT(*) FROM ballot")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Staff Dashboard - Electronic Voting System</title>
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
      transition: all 0.3s ease;
      overflow-y: auto;
      box-shadow: 4px 0 24px rgba(0,0,0,0.2);
      z-index: 1000;
    }

    .sidebar.collapsed { width: 80px; }

    .sidebar-header {
      padding: 0 24px 24px;
      border-bottom: 1px solid rgba(255,255,255,0.1);
      margin-bottom: 24px;
      transition: all 0.3s ease;
    }

    .sidebar.collapsed .sidebar-header {
      padding: 0 16px 24px;
    }

    .logo {
      display: flex;
      align-items: center;
      gap: 12px;
      transition: all 0.3s ease;
    }

    .logo-icon {
      width: 48px;
      height: 48px;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      flex-shrink: 0;
    }

    .logo-text {
      transition: all 0.3s ease;
    }

    .logo-text h2 {
      font-size: 20px;
      font-weight: 700;
      margin-bottom: 4px;
    }

    .logo-text p {
      font-size: 12px;
      color: #94a3b8;
    }

    .sidebar.collapsed .logo-text {
      display: none;
    }

    .welcome-card {
      margin: 0 16px 24px;
      padding: 16px;
      background: rgba(16, 185, 129, 0.15);
      border-radius: 12px;
      border: 1px solid rgba(16, 185, 129, 0.3);
      transition: all 0.3s ease;
    }

    .sidebar.collapsed .welcome-card {
      margin: 0 12px 24px;
      padding: 12px;
    }

    .welcome-card .avatar {
      width: 48px;
      height: 48px;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
      margin-bottom: 12px;
      transition: all 0.3s ease;
    }

    .sidebar.collapsed .welcome-card .avatar {
      width: 40px;
      height: 40px;
      margin: 0 auto;
    }

    .welcome-card .user-info {
      transition: all 0.3s ease;
    }

    .welcome-card .user-name {
      font-size: 14px;
      font-weight: 600;
      margin-bottom: 4px;
    }

    .welcome-card .user-role {
      font-size: 12px;
      color: #94a3b8;
    }

    .sidebar.collapsed .welcome-card .user-info {
      display: none;
    }

    .nav-menu {
      padding: 0 16px;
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
      transition: all 0.3s ease;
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
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      transform: translateX(-100%);
      transition: transform 0.3s ease;
    }

    .nav-item:hover {
      background: rgba(16, 185, 129, 0.15);
      color: #fff;
      transform: translateX(4px);
    }

    .nav-item:hover::before {
      transform: translateX(0);
    }

    .nav-item.active {
      background: linear-gradient(135deg, rgba(16, 185, 129, 0.2) 0%, rgba(5, 150, 105, 0.2) 100%);
      color: #fff;
      border-left: 4px solid #10b981;
    }

    .nav-item i {
      font-size: 20px;
      width: 24px;
      text-align: center;
      flex-shrink: 0;
    }

    .nav-item span {
      transition: all 0.3s ease;
    }

    .sidebar.collapsed .nav-item span {
      display: none;
    }

    .sidebar.collapsed .nav-item {
      justify-content: center;
      padding: 14px;
    }

    .nav-divider {
      height: 1px;
      background: rgba(255,255,255,0.1);
      margin: 16px 0;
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
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      border-bottom: 1px solid rgba(0,0,0,0.06);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 32px;
      position: sticky;
      top: 0;
      z-index: 100;
      transition: all 0.3s ease;
      box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    }

    .header.collapsed { margin-left: 80px; }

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
      color: #475569;
      border-radius: 10px;
      transition: all 0.3s ease;
      background: #f8fafc;
    }

    .toggle-btn:hover {
      background: #e2e8f0;
      color: #10b981;
      transform: scale(1.05);
    }

    .header-title {
      font-size: 24px;
      font-weight: 700;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .header-title i {
      color: #10b981;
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
      color: #64748b;
    }

    .header-info .time {
      font-size: 12px;
      color: #94a3b8;
    }

    .staff-badge {
      padding: 8px 16px;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      color: white;
      border-radius: 20px;
      font-size: 13px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 6px;
    }

    /* Content */
    .content {
      margin-left: 280px;
      padding: 32px;
      transition: all 0.3s ease;
      min-height: calc(100vh - 70px);
      background: #ffffff;
    }

    .content.collapsed { margin-left: 80px; }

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
      color: #10b981;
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
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      color: white;
      border-color: #10b981;
      transform: translateY(-4px);
      box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3);
    }

    .action-btn i {
      font-size: 24px;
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
      .sidebar { transform: translateX(-100%); }
      .sidebar.mobile-open { transform: translateX(0); }
      .header, .content { margin-left: 0; }
      .stats { grid-template-columns: 1fr; }
      .dashboard-header h1 { font-size: 24px; }
    }
  </style>
</head>
<body>

<div class="sidebar" id="sidebar">
  <div class="sidebar-header">
    <div class="logo">
      <div class="logo-icon"><i class="fas fa-vote-yea"></i></div>
      <div class="logo-text">
        <h2>Voting System</h2>
        <p>Staff Panel</p>
      </div>
    </div>
  </div>

  <div class="welcome-card">
    <div class="avatar">
      <i class="fas fa-user-tie"></i>
    </div>
    <div class="user-info">
      <div class="user-name"><?= htmlspecialchars($_SESSION["staff_username"]) ?></div>
      <div class="user-role">Staff Member</div>
    </div>
  </div>

  <nav class="nav-menu">
    <a href="?page=home" class="nav-item <?= (!isset($_GET['page']) || $_GET['page'] === 'home') ? 'active' : '' ?>">
      <i class="fas fa-home"></i>
      <span>Dashboard</span>
    </a>
    <a href="?page=students" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'students') ? 'active' : '' ?>">
      <i class="fas fa-user-graduate"></i>
      <span>Students</span>
    </a>
    <a href="?page=candidates" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'candidates') ? 'active' : '' ?>">
      <i class="fas fa-users"></i>
      <span>Candidates</span>
    </a>
    <a href="?page=elections" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'elections') ? 'active' : '' ?>">
      <i class="fas fa-calendar-check"></i>
      <span>Elections</span>
    </a>
    <a href="?page=positions" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'positions') ? 'active' : '' ?>">
      <i class="fas fa-medal"></i>
      <span>Positions</span>
    </a>
    <a href="?page=ballot" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'ballot') ? 'active' : '' ?>">
      <i class="fas fa-clipboard-list"></i>
      <span>Ballot</span>
    </a>
    
    <div class="nav-divider"></div>
    
    <a href="../index.php" class="nav-item logout-item">
      <i class="fas fa-sign-out-alt"></i>
      <span>Logout</span>
    </a>
  </nav>
</div>

<div class="header" id="header">
  <div class="header-left">
    <div class="toggle-btn" onclick="toggleSidebar()">
      <i class="fas fa-bars"></i>
    </div>
    <div class="header-title">
      <i class="fas fa-chart-line"></i>
      <span>Electronic Voting System For CPSC Student Council</span>
    </div>
  </div>
  <div class="header-right">
    <div class="header-info">
      <div class="role">Staff Member</div>
      <div class="time" id="currentTime"></div>
    </div>
    <div class="staff-badge">
      <i class="fas fa-user-tie"></i>
      Staff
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
      case "ballot": include("../ballot.php"); break;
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
  <?php
        break;
    }
  ?>
</div>

<script>
  function toggleSidebar() {
    document.getElementById("sidebar").classList.toggle("collapsed");
    document.getElementById("header").classList.toggle("collapsed");
    document.getElementById("content").classList.toggle("collapsed");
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
    document.getElementById('currentTime').textContent = now.toLocaleDateString('en-US', options);
  }
  
  updateTime();
  setInterval(updateTime, 60000);

  // Mobile sidebar toggle
  if (window.innerWidth <= 768) {
    document.querySelector('.toggle-btn').addEventListener('click', function() {
      document.getElementById('sidebar').classList.toggle('mobile-open');
    });
  }
</script>

</body>
</html>