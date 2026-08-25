<?php
require_once __DIR__ . '/../../config/bootstrap.php';

require_role(['admin']);

// Fetch admin username for greeting
$admin_username = $_SESSION["admin_username"] ?? "Administrator";

// Fetch stats for dashboard
$total_students     = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
$total_candidates   = $pdo->query("SELECT COUNT(*) FROM candidate")->fetchColumn();
$total_positions    = $pdo->query("SELECT COUNT(*) FROM positions")->fetchColumn();
$active_elections   = $pdo->query("SELECT COUNT(*) FROM election WHERE status='active'")->fetchColumn();
$total_institutions = $pdo->query("SELECT COUNT(*) FROM institute")->fetchColumn();
$total_parties      = $pdo->query("SELECT COUNT(*) FROM party")->fetchColumn();
$total_ballots      = $pdo->query("SELECT COUNT(*) FROM ballot")->fetchColumn();

// Notifications removed from UI
$pending_requests_count = 0;

// Fetch approval history from pending_requests table - FIXED QUERY
try {
    $approval_history = $pdo->query("
        SELECT 
            pr.*,
            s.username as staff_username,
            a.username as admin_username,
            CASE 
                WHEN pr.status = 'approved' THEN 'success'
                WHEN pr.status = 'rejected' THEN 'error'
                ELSE 'warning'
            END as status_type
        FROM pending_requests pr
        LEFT JOIN staff s ON pr.requested_by = s.staff_id
        LEFT JOIN admin a ON pr.approved_by = a.admin_id
        WHERE pr.status IN ('approved', 'rejected')
        ORDER BY pr.approved_at DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Approval history query error: " . $e->getMessage());
    $approval_history = [];
}

// ✅ FIXED: Fetch unread notifications for admin - CORRECTED QUERY
// Notifications removed from UI
$notifications = [];
$unread_notifications_count = 0;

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

// Live tally: timezone-aligned detection (Asia/Manila) with multiple fallbacks
$now = new DateTime('now', new DateTimeZone('Asia/Manila'));
$current_time = $now->format('Y-m-d H:i:s');
$active_election = null;

try {
    // Prioritize explicit active/ongoing statuses first
    $stmtActive = $pdo->query("
        SELECT * FROM election
        WHERE LOWER(status) IN ('active','live','ongoing','started')
        ORDER BY start_at DESC
        LIMIT 1
    ");
    $active_election = $stmtActive->fetch(PDO::FETCH_ASSOC);

    // If none, fall back to time-window check
    if (!$active_election) {
        $stmtTime = $pdo->prepare("
            SELECT * FROM election
            WHERE :now BETWEEN start_at AND end_at
            ORDER BY start_at DESC
            LIMIT 1
        ");
        $stmtTime->execute(['now' => $current_time]);
        $active_election = $stmtTime->fetch(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log("Active election query error: " . $e->getMessage());
    $active_election = null;
}

// Fallback: if no active/time-based election, grab the most recent election that has ballots or candidates
if (!$active_election) {
    try {
        $active_election = $pdo->query("
            SELECT e.*
            FROM election e
            WHERE EXISTS (SELECT 1 FROM ballot b WHERE b.election_id = e.election_id)
               OR EXISTS (SELECT 1 FROM candidate c WHERE c.election_id = e.election_id)
            ORDER BY e.end_at DESC, e.start_at DESC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Election fallback query error: " . $e->getMessage());
        $active_election = null;
    }
}

// Final fallback: show the most recent election even if no ballots yet
if (!$active_election) {
    try {
        $active_election = $pdo->query("
            SELECT * FROM election
            ORDER BY end_at DESC, start_at DESC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Election last fallback error: " . $e->getMessage());
        $active_election = null;
    }
}

$dashboard_tally = [];
if ($active_election) {
    $election_id = $active_election['election_id'];
    try {
        $stmt = $pdo->prepare("
            SELECT 
                p.position_name,
                c.candidate_id,
                CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) AS candidate_name,
                pt.party_name,
                COUNT(v.vote_id) AS vote_count
            FROM positions p
            JOIN candidate c ON p.position_id = c.position_id AND c.election_id = :election_id
            LEFT JOIN student s ON c.student_id = s.student_id
            LEFT JOIN party pt ON c.party_id = pt.party_id
            LEFT JOIN vote v ON c.candidate_id = v.candidate_id
            LEFT JOIN ballot b ON v.ballot_id = b.ballot_id AND b.election_id = :election_id
            WHERE c.approved = 1
            GROUP BY p.position_id, c.candidate_id, p.position_name, candidate_name, pt.party_name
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
        $stmt->execute(['election_id' => $election_id]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($results as $row) {
            $position_name = $row['position_name'];
            if (!isset($dashboard_tally[$position_name])) {
                $dashboard_tally[$position_name] = [];
            }
            // Ensure candidate_name is not null
            $row['candidate_name'] = $row['candidate_name'] ?: 'Unknown Candidate';
            $dashboard_tally[$position_name][] = $row;
        }
    } catch (PDOException $e) {
        error_log("Dashboard tally query error: " . $e->getMessage());
        $dashboard_tally = [];
    }
}

// Recent winners (completed or with votes), one per position
try {
    $recent_winners = $pdo->query("
        SELECT
            e.election_id,
            e.name AS election_name,
            e.end_at,
            p.position_name,
            c.candidate_id,
            CONCAT(s.first_name, ' ', s.last_name) AS candidate_name,
            pt.party_name,
            COALESCE(vc.vote_count, 0) AS vote_count
        FROM election e
        JOIN candidate c ON e.election_id = c.election_id
        JOIN positions p ON c.position_id = p.position_id
        JOIN student s ON c.student_id = s.student_id
        LEFT JOIN party pt ON c.party_id = pt.party_id
        LEFT JOIN (
            SELECT v.candidate_id, COUNT(*) AS vote_count
            FROM vote v
            JOIN ballot b ON v.ballot_id = b.ballot_id
            GROUP BY v.candidate_id
        ) vc ON vc.candidate_id = c.candidate_id
        WHERE 
            (
                LOWER(e.status) IN ('completed','ended')
                OR e.end_at < NOW()
                OR EXISTS (
                    SELECT 1 FROM vote v2 
                    JOIN ballot b2 ON v2.ballot_id = b2.ballot_id
                    WHERE b2.election_id = e.election_id
                )
            )
            AND NOT EXISTS (
                SELECT 1
                FROM candidate c2
                LEFT JOIN (
                    SELECT v3.candidate_id, COUNT(*) AS vote_count
                    FROM vote v3
                    JOIN ballot b3 ON v3.ballot_id = b3.ballot_id
                    GROUP BY v3.candidate_id
                ) vc2 ON vc2.candidate_id = c2.candidate_id
                WHERE c2.election_id = e.election_id
                  AND c2.position_id = p.position_id
                  AND COALESCE(vc2.vote_count, 0) > COALESCE(vc.vote_count, 0)
            )
        ORDER BY e.end_at DESC, e.start_at DESC, p.position_name
        LIMIT 50
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Recent winners query error: " . $e->getMessage());
    $recent_winners = [];
}

$election_winners = [];
if (count($recent_winners) > 0) {
    $current_election = null;
    foreach ($recent_winners as $winner) {
        if ($winner['election_id'] != $current_election) {
            $current_election = $winner['election_id'];
            $election_winners[$current_election] = [
                'election_name' => $winner['election_name'],
                'end_at' => $winner['end_at'],
                'winners' => []
            ];
        }
        $election_winners[$current_election]['winners'][] = $winner;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard - Electronic Voting System</title>
  
  <!-- CRITICAL: Apply sidebar state BEFORE page renders -->
  <script>
    (function() {
      const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
      if (isCollapsed) {
        document.documentElement.classList.add('sidebar-collapsed');
      }
    })();
  </script>
  
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
      background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
      transform: translateX(-100%);
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .nav-item:hover {
      background: rgba(59, 130, 246, 0.15);
      color: #fff;
      transform: translateX(4px);
    }

    .nav-item:hover::before {
      transform: translateX(0);
    }

    .nav-item.active {
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.2) 0%, rgba(37, 99, 235, 0.2) 100%);
      color: #fff;
      border-left: 4px solid #3b82f6;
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
      height: 70px;
      background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
      border-bottom: 1px solid rgba(255,255,255,0.1);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 32px;
      position: fixed;
      top: 0;
      left: 280px;
      width: calc(100% - 280px);
      z-index: 100;
      transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      box-shadow: 0 2px 12px rgba(0,0,0,0.2);
    }

    .sidebar-collapsed .header {
      left: 80px;
      width: calc(100% - 80px);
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
      background: rgba(59, 130, 246, 0.3);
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

    .notification-message {
      color: #64748b;
      font-size: 13px;
      margin-bottom: 4px;
    }

    .notification-time {
      color: #94a3b8;
      font-size: 11px;
    }

    .notification-empty {
      padding: 40px 20px;
      text-align: center;
      color: #94a3b8;
    }

    .notification-empty i {
      font-size: 32px;
      margin-bottom: 8px;
      opacity: 0.5;
    }

    .notification-empty p {
      margin: 0;
      font-size: 14px;
    }

    .notifications-footer {
      padding: 16px 20px;
      border-top: 1px solid #e2e8f0;
      text-align: center;
    }

    .view-all-btn {
      color: #3b82f6;
      text-decoration: none;
      font-weight: 600;
      font-size: 14px;
      transition: color 0.2s ease;
    }

    .view-all-btn:hover {
      color: #2563eb;
    }


    .view-all-btn {
      color: #3b82f6;
      text-decoration: none;
      font-weight: 600;
      font-size: 14px;
      transition: color 0.2s ease;
    }

    .view-all-btn:hover {
      color: #2563eb;
    }

    .admin-badge {
      padding: 8px 16px;
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.3) 0%, rgba(37, 99, 235, 0.3) 100%);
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
      padding: 100px 32px 32px;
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

    /* Greeting Section */
    .greeting-card {
      background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
      border-radius: 16px;
      padding: 32px;
      margin-bottom: 32px;
      color: white;
      box-shadow: 0 8px 32px rgba(59, 130, 246, 0.3);
      animation: fadeInDown 0.6s ease;
      position: relative;
      overflow: hidden;
    }

    .greeting-card::before {
      content: '';
      position: absolute;
      top: 0;
      right: 0;
      width: 200px;
      height: 200px;
      background: rgba(255, 255, 255, 0.1);
      border-radius: 50%;
      transform: translate(60px, -60px);
    }

    .greeting-card::after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      width: 150px;
      height: 150px;
      background: rgba(255, 255, 255, 0.1);
      border-radius: 50%;
      transform: translate(-40px, 40px);
    }

    .greeting-content {
      position: relative;
      z-index: 2;
    }

    .greeting-content h2 {
      font-size: 28px;
      margin-bottom: 8px;
      font-weight: 700;
    }

    .greeting-content p {
      font-size: 16px;
      opacity: 0.9;
      margin: 0;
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
    .stat-card:nth-child(5) { --gradient-start: #0f766e; --gradient-end: #14b8a6; --shadow-color: rgba(15, 118, 110, 0.3); }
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
      color: #3b82f6;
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
      background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
      color: white;
      border-color: #3b82f6;
      transform: translateY(-4px);
      box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3);
    }

    .action-btn i {
      font-size: 24px;
    }

    /* Dashboard Sections */
    .dashboard-sections {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
      margin-bottom: 32px;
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

    /* Approval History Styles */
    .approval-history {
      background: white;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      margin-bottom: 32px;
      border: 1px solid #e2e8f0;
    }

    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 24px;
    }

    .section-header h2 {
      font-size: 20px;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 0;
    }

    .section-header h2 i {
      color: #3b82f6;
    }

    .header-actions {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .total-records {
      background: #f1f5f9;
      color: #475569;
      padding: 6px 12px;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
    }

    .table-container {
      overflow-x: auto;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
    }

    .history-table {
      width: 100%;
      border-collapse: collapse;
      background: white;
    }

    .history-table th {
      background: #f8fafc;
      padding: 16px 12px;
      text-align: left;
      font-weight: 600;
      color: #374151;
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      border-bottom: 1px solid #e2e8f0;
    }

    .history-table td {
      padding: 16px 12px;
      border-bottom: 1px solid #f1f5f9;
      font-size: 14px;
    }

    .history-table tr:last-child td {
      border-bottom: none;
    }

    .history-table tr:hover {
      background: #f8fafc;
    }

    .request-type-badge {
      background: #f1f5f9;
      color: #475569;
      padding: 4px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .status-badge {
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .status-pending .status-badge {
      background: #fef3c7;
      color: #d97706;
    }

    .status-approved .status-badge {
      background: #d1fae5;
      color: #065f46;
    }

    .status-rejected .status-badge {
      background: #fee2e2;
      color: #dc2626;
    }

    .admin-notes {
      max-width: 200px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .btn-view-details {
      background: #3b82f6;
      color: white;
      border: none;
      padding: 8px 12px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .btn-view-details:hover {
      background: #2563eb;
      transform: translateY(-1px);
    }

    .no-data {
      text-align: center;
      padding: 40px 20px;
      color: #94a3b8;
    }

    .no-data i {
      font-size: 32px;
      margin-bottom: 8px;
      opacity: 0.5;
    }

    .no-data p {
      margin: 0;
      font-size: 14px;
    }

    /* FIXED: Live Tally Section Styles */
    .live-tally-section {
      background: white;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      margin-bottom: 32px;
      border: 1px solid #e2e8f0;
      animation: fadeInUp 0.6s ease 0.9s both;
    }
    
    .tally-container {
      margin-top: 16px;
    }
    
    .tally-card {
      background: #f8fafc;
      border-radius: 12px;
      padding: 20px;
      border: 1px solid #e2e8f0;
      transition: all 0.3s ease;
      height: 100%;
    }
    
    .tally-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    
    .tally-card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      padding-bottom: 10px;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .tally-card-header h6 {
      margin: 0;
      color: #1e293b;
      font-weight: 600;
    }
    
    .total-votes {
      background: #3b82f6;
      color: white;
      padding: 4px 8px;
      border-radius: 12px;
      font-size: 11px;
      font-weight: 600;
    }
    
    .leading-candidate {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 10px;
    }
    
    .candidate-avatar-sm {
      width: 36px;
      height: 36px;
      border-radius: 8px;
      background: linear-gradient(135deg, #3b82f6, #2563eb);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 700;
      font-size: 14px;
      flex-shrink: 0;
    }
    
    .candidate-info-sm {
      flex: 1;
    }
    
    .candidate-info-sm strong {
      display: block;
      font-size: 14px;
      color: #1e293b;
    }
    
    .candidate-info-sm small {
      font-size: 11px;
    }
    
    .vote-count-sm {
      background: #10b981;
      color: white;
      padding: 6px 10px;
      border-radius: 8px;
      font-weight: 700;
      font-size: 14px;
    }
    
    .progress {
      background: #e2e8f0;
      border-radius: 4px;
      overflow: hidden;
      margin-bottom: 10px;
    }
    
    .progress-bar {
      background: linear-gradient(135deg, #3b82f6, #2563eb);
      transition: width 0.6s ease;
    }
    
    .other-candidates {
      margin-top: 15px;
    }
    
    .other-candidate {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 8px 0;
      border-bottom: 1px solid #f1f5f9;
      font-size: 12px;
    }
    
    .other-candidate:last-child {
      border-bottom: none;
    }
    
    .more-candidates {
      text-align: center;
      padding: 8px;
      color: #64748b;
      font-size: 11px;
      font-style: italic;
    }

    /* FIXED: Winners Dashboard Section Styles */
    .winners-dashboard-section {
      background: white;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      margin-bottom: 32px;
      border: 1px solid #e2e8f0;
      animation: fadeInUp 0.6s ease 1s both;
    }
    
    .winners-container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 20px;
    }
    
    .election-winners-card {
      background: #f8fafc;
      border-radius: 12px;
      padding: 20px;
      border: 1px solid #e2e8f0;
    }
    
    .election-header {
      margin-bottom: 15px;
      padding-bottom: 10px;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .election-header h6 {
      margin: 0 0 5px 0;
      color: #1e293b;
      font-weight: 600;
    }
    
    .winners-list {
      space-y: 10px;
    }
    
    .winner-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px;
      background: white;
      border-radius: 8px;
      margin-bottom: 8px;
      border-left: 3px solid #f59e0b;
    }
    
    .winner-avatar-sm {
      width: 32px;
      height: 32px;
      border-radius: 6px;
      background: #f59e0b;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 12px;
      flex-shrink: 0;
    }
    
    .winner-details {
      flex: 1;
    }
    
    .winner-details strong {
      display: block;
      font-size: 13px;
      color: #1e293b;
    }
    
    .winner-details small {
      font-size: 11px;
      color: #64748b;
    }
    
    .party-badge-sm {
      background: #e2e8f0;
      color: #475569;
      padding: 3px 8px;
      border-radius: 10px;
      font-size: 10px;
      font-weight: 600;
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
        left: 0;
        width: 100%;
      }
      .sidebar-collapsed .header,
      .sidebar-collapsed .content {
        margin-left: 0;
        left: 0;
        width: 100%;
      }
      .stats { grid-template-columns: 1fr; }
      .dashboard-header h1 { font-size: 24px; }
      .header-logos { display: none; }
      .header-title span { font-size: 16px; }
      .dashboard-sections { grid-template-columns: 1fr; }
      .greeting-card { padding: 24px; }
      .greeting-content h2 { font-size: 24px; }
      .notifications-dropdown {
        width: 300px;
        right: -50px;
      }
      .winners-container {
        grid-template-columns: 1fr;
      }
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
      <a href="?page=vote_tally" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'vote_tally') ? 'active' : '' ?>">
        <i class="fas fa-chart-bar"></i>
        <span>Vote Tally</span>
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

    <!-- SYSTEM Section -->
    <div class="nav-section">
      <div class="section-title">SYSTEM</div>
      <a href="?page=pending_requests" class="nav-item <?= (isset($_GET['page']) && $_GET['page'] === 'pending_requests') ? 'active' : '' ?>">
        <i class="fas fa-clock"></i>
        <span>Pending Requests</span>
        <?php if ($pending_requests_count > 0): ?>
          <span class="notification-badge"><?= $pending_requests_count ?></span>
        <?php endif; ?>
      </a>
      <a href="../logout.php" class="nav-item logout-item">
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
      <?= htmlspecialchars($admin_username) ?>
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
      case "pending_requests": include("../pending_requests.php"); break;
      case "vote_tally": include("../vote_tally.php"); break;
      default:
  ?>
        <!-- Greeting Card -->
        <div class="greeting-card">
          <div class="greeting-content">
            <h2>Welcome back, <?= htmlspecialchars($admin_username) ?>! 👋</h2>
            <p>Here's what's happening with your Electronic Voting System today.</p>
          </div>
        </div>

        <div class="dashboard-header">
          <h1>Dashboard Overview</h1>
          <p>Monitor and manage your voting system efficiently</p>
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

        <!-- ✅ FIXED: Approval History Section with better error handling -->
        <div class="approval-history">
          <div class="section-header">
            <h2><i class="fas fa-history"></i> Approval History</h2>
            <div class="header-actions">
              <span class="total-records">Total: <?= count($approval_history) ?> records</span>
            </div>
          </div>
          
          <div class="table-container">
            <table class="history-table">
              <thead>
                <tr>
                  <th>Request Type</th>
                  <th>Staff Member</th>
                  <th>Target Table</th>
                  <th>Submitted</th>
                  <th>Status</th>
                  <th>Processed By</th>
                  <th>Processed At</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($approval_history) > 0): ?>
                  <?php foreach ($approval_history as $history): ?>
                    <tr class="status-<?= $history['status'] ?>">
                      <td>
                        <span class="request-type-badge"><?= ucfirst($history['action_type']) ?></span>
                      </td>
                      <td><?= htmlspecialchars($history['staff_username'] ?? 'Staff #' . $history['requested_by']) ?></td>
                      <td><?= htmlspecialchars($history['target_table']) ?></td>
                      <td><?= date('M j, Y g:i A', strtotime($history['created_at'])) ?></td>
                      <td>
                        <span class="status-badge status-<?= $history['status'] ?>">
                          <?= ucfirst($history['status']) ?>
                        </span>
                      </td>
                      <td><?= $history['admin_username'] ? htmlspecialchars($history['admin_username']) : '—' ?></td>
                      <td><?= $history['approved_at'] ? date('M j, Y g:i A', strtotime($history['approved_at'])) : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="7" class="no-data">
                      <i class="fas fa-inbox"></i>
                      <p>No approval history found</p>
                      <small>Approved or rejected requests will appear here</small>
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- FIXED: Live Vote Tally Section -->
        <div class="live-tally-section">
          <div class="section-header">
            <h2><i class="fas fa-chart-line"></i> Live Election Tally</h2>
            <div class="header-actions">
              <span class="total-records">Real-time Updates</span>
            </div>
          </div>
          
          <div class="tally-container">
            <?php if ($active_election): ?>
              <div class="election-info mb-4 p-3 bg-light rounded d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                  <h5 class="mb-1 text-primary"><?= htmlspecialchars($active_election['name']) ?></h5>
                  <small class="text-muted">
                    <i class="far fa-calendar-alt me-1"></i> Active Election - Ends: <?= date('M j, Y g:i A', strtotime($active_election['end_at'])) ?>
                  </small>
                </div>
                <a href="?page=vote_tally&election_id=<?= $active_election['election_id'] ?>" class="btn btn-primary btn-sm">
                  <i class="fas fa-external-link-alt me-1"></i> Full Tally
                </a>
              </div>
              
              <div class="row">
                <?php 
                if (!empty($dashboard_tally)): 
                  foreach ($dashboard_tally as $position_name => $candidates): 
                    if (empty($candidates)) continue;
                    
                    $total_votes = array_sum(array_column($candidates, 'vote_count'));
                    
                    // Check for draw
                    $highest_vote = $candidates[0]['vote_count'];
                    $draw_candidates = [];
                    if ($highest_vote > 0) {
                        foreach ($candidates as $c) {
                            if ($c['vote_count'] == $highest_vote) {
                                $draw_candidates[] = $c;
                            } else {
                                break; 
                            }
                        }
                    } else {
                        $draw_candidates[] = $candidates[0]; // No votes, just show first
                    }
                    
                    $is_draw = count($draw_candidates) > 1;
                    $top_candidate = $draw_candidates[0];
                ?>
                  <div class="col-md-6 col-lg-4 mb-4">
                    <div class="tally-card">
                      <div class="tally-card-header">
                        <h6 class="text-truncate" title="<?= htmlspecialchars($position_name) ?>"><?= htmlspecialchars($position_name) ?></h6>
                        <div>
                            <?php if ($is_draw): ?>
                                <span class="badge bg-warning text-dark me-1">DRAW</span>
                            <?php endif; ?>
                            <span class="total-votes"><?= $total_votes ?> total</span>
                        </div>
                      </div>
                      
                      <?php if ($top_candidate): ?>
                        
                        <?php 
                        // If draw, show all tied candidates
                        $leaders_to_show = $is_draw ? $draw_candidates : [$top_candidate];
                        
                        foreach ($leaders_to_show as $leader):
                        ?>
                            <div class="leading-candidate mb-3">
                              <div class="candidate-avatar-sm" style="<?= $is_draw ? 'width:32px;height:32px;font-size:12px;' : '' ?>">
                                <?php 
                                  $name_parts = explode(' ', trim($leader['candidate_name']));
                                  $initials = strtoupper(substr($name_parts[0] ?? '?', 0, 1) . (count($name_parts) > 1 ? substr(end($name_parts), 0, 1) : ''));
                                  echo $initials;
                                ?>
                              </div>
                              <div class="candidate-info-sm">
                                <strong class="text-truncate d-block" style="<?= $is_draw ? 'font-size:13px;' : '' ?>"><?= htmlspecialchars($leader['candidate_name']) ?></strong>
                                <?php if ($leader['party_name']): ?>
                                  <small class="text-muted d-block text-truncate"><?= htmlspecialchars($leader['party_name']) ?></small>
                                <?php endif; ?>
                              </div>
                              <div class="vote-count-sm" style="<?= $is_draw ? 'padding:4px 8px;font-size:12px;' : '' ?>">
                                <?= $leader['vote_count'] ?>
                              </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php
                        $top_percentage = $total_votes > 0 ? ($top_candidate['vote_count'] / $total_votes) * 100 : 0;
                        ?>
                        <div class="progress mb-3" style="height: 10px; border-radius: 5px;">
                          <div class="progress-bar <?= $is_draw ? 'bg-warning' : '' ?>" style="width: <?= $top_percentage ?>%; border-radius: 5px;"></div>
                        </div>
                        
                        <div class="other-candidates border-top pt-2">
                          <?php 
                          // Start after the leaders
                          $start_index = count($leaders_to_show);
                          $max_others = 2;
                          $shown_others = 0;
                          
                          for ($i = $start_index; $i < count($candidates); $i++): 
                            if ($shown_others >= $max_others) break;
                            
                            $candidate = $candidates[$i];
                            $candidate_percentage = $total_votes > 0 ? ($candidate['vote_count'] / $total_votes) * 100 : 0;
                            $shown_others++;
                          ?>
                            <div class="other-candidate flex-column align-items-start mb-2">
                              <div class="d-flex justify-content-between w-100 mb-1">
                                <span class="text-truncate small" style="max-width: 70%;"><?= htmlspecialchars($candidate['candidate_name']) ?></span>
                                <span class="small fw-bold"><?= $candidate['vote_count'] ?> (<?= round($candidate_percentage, 1) ?>%)</span>
                              </div>
                              <div class="progress w-100" style="height: 4px;">
                                <div class="progress-bar bg-info" style="width: <?= $candidate_percentage ?>%"></div>
                              </div>
                            </div>
                          <?php endfor; ?>
                          
                          <?php 
                            $remaining = count($candidates) - $start_index - $shown_others;
                            if ($remaining > 0): 
                          ?>
                            <div class="more-candidates mt-1">
                              <i class="fas fa-ellipsis-h me-1"></i> <?= $remaining ?> more candidates
                            </div>
                          <?php endif; ?>
                        </div>
                      <?php else: ?>
                        <div class="text-center text-muted py-3">
                          <i class="fas fa-users fa-2x mb-2"></i>
                          <p>No candidates</p>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php 
                  endforeach; 
                else: 
                ?>
                  <div class="col-12">
                    <div class="text-center py-4">
                      <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                      <h5>No Votes Yet</h5>
                      <p class="text-muted">No votes have been cast in this election yet.</p>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
              
            <?php else: ?>
              <div class="text-center py-4">
                <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                <h5>No Active Election</h5>
                <p class="text-muted">There are no ongoing elections at the moment.</p>
                <a href="?page=elections" class="btn btn-outline-primary btn-sm">
                  Manage Elections
                </a>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- FIXED: Recent Winners Section -->
        <div class="winners-dashboard-section">
          <div class="section-header">
            <h2><i class="fas fa-trophy"></i> Recent Election Winners</h2>
            <div class="header-actions">
              <a href="?page=vote_tally" class="btn btn-outline-primary btn-sm">View All</a>
            </div>
          </div>
          
          <div class="winners-container">
            <?php if (!empty($election_winners)): ?>
              <?php foreach (array_slice($election_winners, 0, 2) as $election_id => $election_data): ?>
                <div class="election-winners-card">
                  <div class="election-header">
                    <h6><?= htmlspecialchars($election_data['election_name']) ?></h6>
                    <small class="text-muted">
                      Ended: <?= date('M j, Y', strtotime($election_data['end_at'])) ?>
                    </small>
                  </div>
                  
                  <div class="winners-list">
                    <?php foreach (array_slice($election_data['winners'], 0, 3) as $winner): ?>
                      <div class="winner-item">
                        <div class="winner-avatar-sm">
                          <i class="fas fa-crown"></i>
                        </div>
                        <div class="winner-details">
                          <strong><?= htmlspecialchars($winner['candidate_name']) ?></strong>
                          <small><?= htmlspecialchars($winner['position_name']) ?></small>
                        </div>
                        <?php if ($winner['party_name']): ?>
                          <span class="party-badge-sm"><?= $winner['party_name'] ?></span>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="text-center py-4 w-100">
                <i class="fas fa-trophy fa-3x text-muted mb-3"></i>
                <h5>No Election Winners Yet</h5>
                <p class="text-muted">Completed election results will appear here.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
  <?php
        break;
    }
  ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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

  // ✅ FIXED: Notification toggle with proper event handling
  function toggleNotifications() {
    const dropdown = document.getElementById('notificationsDropdown');
    if (dropdown) {
      dropdown.classList.toggle('show');
    }
  }

  // ✅ FIXED: Close notifications when clicking outside
  document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notificationsDropdown');
    const bell = document.querySelector('.notification-bell');
    
    if (dropdown && bell && !dropdown.contains(event.target) && !bell.contains(event.target)) {
      dropdown.classList.remove('show');
    }
  });

  // ✅ NEW: Mark notification as read
  function markNotificationAsRead(notificationId) {
    // You can implement AJAX call to mark notification as read
    fetch('mark_notification_read.php?id=' + notificationId)
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          // Remove the notification from UI or update badge
          location.reload(); // Simple reload for demo
        }
      })
      .catch(error => console.error('Error:', error));
  }

  // View request details
  function viewRequestDetails(requestId) {
    // You can implement a modal or redirect to details page
    alert('Viewing details for request ID: ' + requestId);
    // Example: window.location.href = `request_details.php?id=${requestId}`;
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
