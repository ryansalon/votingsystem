<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

// Fetch position statistics
$position_stats = $pdo->query("
    SELECT 
        p.position_id,
        p.position_name,
        p.seats,
        p.sort_order,
        COUNT(c.candidate_id) AS candidate_count
    FROM positions p
    LEFT JOIN candidate c ON p.position_id = c.position_id
    WHERE p.position_name IN ('President', 'Vice President', 'Governor', 'Vice Governor', 'Senator')
    GROUP BY p.position_id, p.position_name, p.seats, p.sort_order
    ORDER BY p.sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Get detailed candidate information for each position
$president_candidates = [];
$vice_president_candidates = [];
$governor_candidates = [];
$vice_governor_candidates = [];
$senator_candidates = [];

// Get ALL candidates for the total candidates modal
$all_candidates = $pdo->query("
    SELECT 
        c.candidate_id,
        c.photo_url,
        c.platform_text,
        c.approved,
        s.first_name,
        s.middle_name,
        s.last_name,
        s.student_id,
        pr.party_name,
        pr.party_id,
        e.name AS election_name,
        e.election_id,
        p.position_name,
        p.position_id
    FROM candidate c
    JOIN student s ON c.student_id = s.student_id
    JOIN party pr ON c.party_id = pr.party_id
    JOIN election e ON c.election_id = e.election_id
    JOIN positions p ON c.position_id = p.position_id
    ORDER BY p.sort_order ASC, s.last_name ASC, s.first_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($position_stats as $position) {
    $position_name = $position['position_name'];
    $candidates_query = $pdo->prepare("
        SELECT 
            c.candidate_id,
            c.photo_url,
            c.platform_text,
            c.approved,
            s.first_name,
            s.middle_name,
            s.last_name,
            s.student_id,
            pr.party_name,
            pr.party_id,
            e.name AS election_name,
            e.election_id,
            p.position_name,
            p.position_id
        FROM candidate c
        JOIN student s ON c.student_id = s.student_id
        JOIN party pr ON c.party_id = pr.party_id
        JOIN election e ON c.election_id = e.election_id
        JOIN positions p ON c.position_id = p.position_id
        WHERE p.position_name = ?
        ORDER BY s.last_name ASC, s.first_name ASC
    ");
    $candidates_query->execute([$position_name]);
    
        switch ($position_name) {
            case 'President':
                $president_candidates = $candidates_query->fetchAll(PDO::FETCH_ASSOC);
                break;
            case 'Vice President':
                $vice_president_candidates = $candidates_query->fetchAll(PDO::FETCH_ASSOC);
                break;
            case 'Governor':
                $governor_candidates = $candidates_query->fetchAll(PDO::FETCH_ASSOC);
                break;
            case 'Vice Governor':
                $vice_governor_candidates = $candidates_query->fetchAll(PDO::FETCH_ASSOC);
                break;
            case 'Senator':
                $senator_candidates = $candidates_query->fetchAll(PDO::FETCH_ASSOC);
                break;
        }
}

// Calculate totals
$total_president_candidates = count($president_candidates);
$total_vice_president_candidates = count($vice_president_candidates);
$total_governor_candidates = count($governor_candidates);
$total_vice_governor_candidates = count($vice_governor_candidates);
$total_senator_candidates = count($senator_candidates);
$total_candidates = count($all_candidates);

// Get position details
$president_position = null;
$vice_president_position = null;
$governor_position = null;
$vice_governor_position = null;
$senator_position = null;

foreach ($position_stats as $position) {
    switch ($position['position_name']) {
        case 'President':
            $president_position = $position;
            break;
        case 'Vice President':
            $vice_president_position = $position;
            break;
        case 'Governor':
            $governor_position = $position;
            break;
        case 'Vice Governor':
            $vice_governor_position = $position;
            break;
        case 'Senator':
            $senator_position = $position;
            break;
    }
}

// Handle View Profile request
if (isset($_GET['view_profile'])) {
    $candidate_id = $_GET['view_profile'];
    $stmt = $pdo->prepare("
        SELECT 
            c.*,
            s.first_name,
            s.middle_name,
            s.last_name,
            s.student_id,
            pr.party_name,
            pr.party_id,
            pr.platform_text AS party_platform,
            e.name AS election_name,
            e.election_id,
            e.start_at,
            e.end_at,
            p.position_name,
            p.position_id,
            p.seats
        FROM candidate c
        JOIN student s ON c.student_id = s.student_id
        JOIN party pr ON c.party_id = pr.party_id
        JOIN election e ON c.election_id = e.election_id
        JOIN positions p ON c.position_id = p.position_id
        WHERE c.candidate_id = ?
    ");
    $stmt->execute([$candidate_id]);
    $viewing_candidate = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to fix photo paths
function fixPhotoPath($photo_path) {
    if (empty($photo_path)) {
        return '../uploads/default.png';
    } elseif (strpos($photo_path, '../uploads/') === false) {
        // If it doesn't have the ../ prefix, add it
        return '../' . ltrim($photo_path, '/');
    }
    return $photo_path;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            padding: 0;
        }

        .container {
            max-width: 100%;
            margin: 0;
        }

        /* Header */
        .page-header {
            background: #059669;
            padding: 24px 32px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        .page-header h1 {
            font-size: 28px;
            color: white;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: #a7f3d0;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            backdrop-filter: blur(10px);
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(255, 255, 255, 0.2);
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
            padding: 0 32px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 20px;
            transition: all 0.3s ease;
            cursor: pointer;
            border: 3px solid transparent;
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 16px 40px rgba(0,0,0,0.15);
        }

        .stat-card.president:hover {
            border-color: #dc2626;
        }

        .stat-card.vice-president:hover {
            border-color: #7c3aed;
        }

        .stat-card.governor:hover {
            border-color: #2563eb;
        }

        .stat-card.vice-governor:hover {
            border-color: #0ea5e9;
        }

        .stat-card.senator:hover {
            border-color: #059669;
        }

        .stat-card.total:hover {
            border-color: #059669;
        }

        .stat-icon {
            width: 80px;
            height: 80px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: white;
            flex-shrink: 0;
        }

        .stat-icon.president {
            background: #dc2626;
            box-shadow: 0 8px 24px rgba(220, 38, 38, 0.3);
        }
        .stat-icon.vice-president {
            background: #7c3aed;
            box-shadow: 0 8px 24px rgba(124, 58, 237, 0.3);
        }
        .stat-icon.governor {
            background: #2563eb;
            box-shadow: 0 8px 24px rgba(37, 99, 235, 0.3);
        }
        .stat-icon.vice-governor {
            background: #0ea5e9;
            box-shadow: 0 8px 24px rgba(14, 165, 233, 0.3);
        }
        .stat-icon.senator {
            background: #059669;
            box-shadow: 0 8px 24px rgba(5, 150, 105, 0.3);
        }
        .stat-icon.total {
            background: #059669;
            box-shadow: 0 8px 24px rgba(5, 150, 105, 0.3);
        }

        .stat-content h3 {
            font-size: 42px;
            color: #1f2937;
            font-weight: 800;
            margin-bottom: 8px;
            line-height: 1;
        }

        .stat-content p {
            font-size: 16px;
            color: #6b7280;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .stat-subtitle {
            font-size: 14px;
            color: #9ca3af;
            font-weight: 500;
        }

        /* Position Dashboard */
        .dashboard-section {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow: hidden;
            margin-bottom: 32px;
            display: none;
            margin: 0 32px 32px 32px;
        }

        .dashboard-section.active {
            display: block;
        }

        .dashboard-header {
            padding: 24px 32px;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .dashboard-header.president {
            background: #dc2626;
        }

        .dashboard-header.vice-president {
            background: #7c3aed;
        }

        .dashboard-header.governor {
            background: #2563eb;
        }

        .dashboard-header.vice-governor {
            background: #0ea5e9;
        }

        .dashboard-header.senator {
            background: #059669;
        }

        .dashboard-title {
            font-size: 24px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .position-info {
            display: flex;
            gap: 20px;
            align-items: center;
        }

        .info-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: rgba(255,255,255,0.2);
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            color: white;
            backdrop-filter: blur(10px);
        }

        .candidates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 24px;
            padding: 32px;
        }

        .candidate-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 24px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .candidate-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
            border-color: #059669;
        }

        .candidate-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .candidate-card.president::before {
            background: #dc2626;
        }
        .candidate-card.vice-president::before {
            background: #7c3aed;
        }
        .candidate-card.governor::before {
            background: #2563eb;
        }
        .candidate-card.vice-governor::before {
            background: #0ea5e9;
        }
        .candidate-card.senator::before {
            background: #059669;
        }

        .candidate-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .candidate-photo {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #e0e7ff 0%, #ddd6fe 100%);
            border: 4px solid #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            flex-shrink: 0;
        }

        .candidate-basic-info {
            flex: 1;
        }

        .candidate-name {
            font-size: 18px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 4px;
        }

        .candidate-party {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #f3f4f6;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            color: #6b7280;
        }

        .candidate-election {
            font-size: 12px;
            color: #9ca3af;
            margin-top: 4px;
        }

        .candidate-platform {
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 16px;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .candidate-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 16px;
            border-top: 1px solid #f3f4f6;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .badge.approved {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            color: #166534;
        }

        .badge.pending {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
        }

        .view-profile {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            cursor: pointer;
            border: none;
            font-family: inherit;
        }

        .view-profile:hover {
            background: linear-gradient(135deg, #bfdbfe 0%, #93c5fd 100%);
            transform: translateY(-2px);
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #9ca3af;
            grid-column: 1 / -1;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }

        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 8px;
            color: #6b7280;
        }

        .empty-state p {
            font-size: 14px;
            color: #9ca3af;
        }

        /* Navigation */
        .nav-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            background: white;
            padding: 16px;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            margin: 0 32px 32px 32px;
        }

        .nav-tab {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 16px 24px;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            color: #6b7280;
        }

        .nav-tab:hover {
            background: #f3f4f6;
            color: #374151;
        }

        .nav-tab.active {
            background: #059669;
            color: white;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        /* Profile Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
            backdrop-filter: blur(8px);
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            max-width: 800px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 32px 64px rgba(0,0,0,0.4);
            animation: modalSlideIn 0.3s ease;
        }

        .modal-content.large {
            max-width: 1200px;
            max-height: 95vh;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            padding: 32px 32px 0 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
        }

        .modal-title {
            font-size: 28px;
            font-weight: 800;
            color: #1f2937;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            color: #6b7280;
            cursor: pointer;
            padding: 8px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .close-modal:hover {
            background: #f3f4f6;
            color: #374151;
        }

        .profile-content {
            padding: 0 32px 32px 32px;
        }

        .profile-header {
            display: grid;
            grid-template-columns: 200px 1fr;
            gap: 32px;
            margin-bottom: 32px;
            align-items: start;
        }

        .profile-photo {
            width: 200px;
            height: 200px;
            border-radius: 20px;
            object-fit: cover;
            background: linear-gradient(135deg, #e0e7ff 0%, #ddd6fe 100%);
            border: 6px solid #fff;
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
        }

        .profile-info {
            flex: 1;
        }

        .profile-name {
            font-size: 32px;
            font-weight: 800;
            color: #1f2937;
            margin-bottom: 8px;
            line-height: 1.2;
        }

        .profile-position {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            background: #059669;
            color: white;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 16px;
        }

        .profile-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px;
            background: #f9fafb;
            border-radius: 12px;
            border-left: 4px solid #059669;
        }

        .detail-icon {
            width: 40px;
            height: 40px;
            background: #059669;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 16px;
            flex-shrink: 0;
        }

        .detail-content h4 {
            font-size: 12px;
            color: #6b7280;
            font-weight: 600;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .detail-content p {
            font-size: 16px;
            color: #1f2937;
            font-weight: 600;
        }

        .platform-section {
            background: #f9fafb;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .section-title {
            font-size: 20px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .platform-text {
            color: #4b5563;
            font-size: 16px;
            line-height: 1.7;
            white-space: pre-line;
        }

        .election-info {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 16px;
            padding: 24px;
            border-left: 6px solid #0ea5e9;
        }

        .election-info h3 {
            font-size: 18px;
            font-weight: 700;
            color: #0369a1;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .election-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .election-detail {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #475569;
            font-size: 14px;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid #e5e7eb;
        }

        .action-button {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 16px 24px;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .action-button.edit {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
        }

        .action-button.edit:hover {
            background: linear-gradient(135deg, #bfdbfe 0%, #93c5fd 100%);
            transform: translateY(-2px);
        }

        .action-button.close {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            color: #374151;
        }

        .action-button.close:hover {
            background: linear-gradient(135deg, #e5e7eb 0%, #d1d5db 100%);
            transform: translateY(-2px);
        }

        /* All Candidates Modal Styles */
        .all-candidates-header {
            padding: 32px;
            background: #059669;
            color: white;
            border-radius: 24px 24px 0 0;
        }

        .all-candidates-title {
            font-size: 32px;
            font-weight: 800;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .all-candidates-subtitle {
            font-size: 16px;
            opacity: 0.9;
            margin-bottom: 20px;
        }

        .candidates-count {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: rgba(255,255,255,0.2);
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            backdrop-filter: blur(10px);
        }

        .all-candidates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            padding: 32px;
            max-height: 60vh;
            overflow-y: auto;
        }

        .all-candidate-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 20px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .all-candidate-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
            border-color: #059669;
        }

        .all-candidate-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .all-candidate-card.president::before {
            background: #dc2626;
        }
        .all-candidate-card.vice-president::before {
            background: #7c3aed;
        }
        .all-candidate-card.governor::before {
            background: #2563eb;
        }
        .all-candidate-card.vice-governor::before {
            background: #0ea5e9;
        }
        .all-candidate-card.senator::before {
            background: #059669;
        }

        .all-candidate-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .all-candidate-photo {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #e0e7ff 0%, #ddd6fe 100%);
            border: 3px solid #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            flex-shrink: 0;
        }

        .all-candidate-info {
            flex: 1;
        }

        .all-candidate-name {
            font-size: 16px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 4px;
        }

        .all-candidate-position {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            color: white;
            margin-bottom: 4px;
        }

        .all-candidate-position.president {
            background: #dc2626;
        }
        .all-candidate-position.vice-president {
            background: #7c3aed;
        }
        .all-candidate-position.governor {
            background: #2563eb;
        }
        .all-candidate-position.vice-governor {
            background: #0ea5e9;
        }
        .all-candidate-position.senator {
            background: #059669;
        }

        .all-candidate-party {
            font-size: 12px;
            color: #6b7280;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .all-candidate-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 12px;
            border-top: 1px solid #f3f4f6;
        }

        .all-candidate-election {
            font-size: 11px;
            color: #9ca3af;
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .candidates-grid {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .stat-card {
                padding: 20px;
            }

            .stat-icon {
                width: 60px;
                height: 60px;
                font-size: 24px;
            }

            .stat-content h3 {
                font-size: 32px;
            }

            .nav-tabs {
                flex-direction: column;
            }

            .position-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .candidate-header {
                flex-direction: column;
                text-align: center;
            }

            .candidate-basic-info {
                text-align: center;
            }

            .profile-header {
                grid-template-columns: 1fr;
                text-align: center;
            }

            .profile-details {
                grid-template-columns: 1fr;
            }

            .modal-actions {
                flex-direction: column;
            }

            .all-candidates-grid {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .modal-content.large {
                margin: 10px;
            }

            .stats-grid,
            .nav-tabs,
            .dashboard-section {
                margin-left: 20px;
                margin-right: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-chart-bar"></i> Position Candidates Dashboard</h1>
            <a href="admin_index.php?page=home" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card president" onclick="showPosition('president')">
                <div class="stat-icon president">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_president_candidates ?></h3>
                    <p>President Candidates</p>
                    <div class="stat-subtitle">
                        <?= $president_position ? $president_position['seats'] : '1' ?> seat<?= ($president_position && $president_position['seats'] > 1) ? 's' : '' ?> available
                    </div>
                </div>
            </div>

            <div class="stat-card vice-president" onclick="showPosition('vice-president')">
                <div class="stat-icon vice-president">
                    <i class="fas fa-user-friends"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_vice_president_candidates ?></h3>
                    <p>Vice President Candidates</p>
                    <div class="stat-subtitle">
                        <?= $vice_president_position ? $vice_president_position['seats'] : '1' ?> seat<?= ($vice_president_position && $vice_president_position['seats'] > 1) ? 's' : '' ?> available
                    </div>
                </div>
            </div>

            <div class="stat-card governor" onclick="showPosition('governor')">
                <div class="stat-icon governor">
                    <i class="fas fa-landmark"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_governor_candidates ?></h3>
                    <p>Governor Candidates</p>
                    <div class="stat-subtitle">
                        <?= $governor_position ? $governor_position['seats'] : '1' ?> seat<?= ($governor_position && $governor_position['seats'] > 1) ? 's' : '' ?> available
                    </div>
                </div>
            </div>

            <div class="stat-card vice-governor" onclick="showPosition('vice-governor')">
                <div class="stat-icon vice-governor">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_vice_governor_candidates ?></h3>
                    <p>Vice Governor Candidates</p>
                    <div class="stat-subtitle">
                        <?= $vice_governor_position ? $vice_governor_position['seats'] : '1' ?> seat<?= ($vice_governor_position && $vice_governor_position['seats'] > 1) ? 's' : '' ?> available
                    </div>
                </div>
            </div>

            <div class="stat-card senator" onclick="showPosition('senator')">
                <div class="stat-icon senator">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_senator_candidates ?></h3>
                    <p>Senator Candidates</p>
                    <div class="stat-subtitle">
                        <?= $senator_position ? $senator_position['seats'] : '2' ?> seat<?= ($senator_position && $senator_position['seats'] > 1) ? 's' : '' ?> available per institute
                    </div>
                </div>
            </div>

            <div class="stat-card total" onclick="showAllCandidatesModal()">
                <div class="stat-icon total">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_candidates ?></h3>
                    <p>Total Candidates</p>
                    <div class="stat-subtitle">Across all positions</div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="nav-tabs">
            <button class="nav-tab active" data-position="president" onclick="showPosition('president')">
                <i class="fas fa-crown"></i>
                President (<?= $total_president_candidates ?>)
            </button>
            <button class="nav-tab" data-position="vice-president" onclick="showPosition('vice-president')">
                <i class="fas fa-user-friends"></i>
                Vice President (<?= $total_vice_president_candidates ?>)
            </button>
            <button class="nav-tab" data-position="governor" onclick="showPosition('governor')">
                <i class="fas fa-landmark"></i>
                Governor (<?= $total_governor_candidates ?>)
            </button>
            <button class="nav-tab" data-position="vice-governor" onclick="showPosition('vice-governor')">
                <i class="fas fa-user-shield"></i>
                Vice Governor (<?= $total_vice_governor_candidates ?>)
            </button>
            <button class="nav-tab" data-position="senator" onclick="showPosition('senator')">
                <i class="fas fa-users"></i>
                Senator (<?= $total_senator_candidates ?>)
            </button>
        </div>

        <!-- President Dashboard -->
        <div class="dashboard-section active" id="president-dashboard">
            <div class="dashboard-header president">
                <div class="dashboard-title">
                    <i class="fas fa-crown"></i>
                    Presidential Candidates
                </div>
                <div class="position-info">
                    <div class="info-badge">
                        <i class="fas fa-users"></i>
                        <?= $total_president_candidates ?> Candidate<?= $total_president_candidates != 1 ? 's' : '' ?>
                    </div>
                    <div class="info-badge">
                        <i class="fas fa-chair"></i>
                        <?= $president_position ? $president_position['seats'] : '1' ?> Seat<?= ($president_position && $president_position['seats'] > 1) ? 's' : '' ?> Available
                    </div>
                </div>
            </div>
            <div class="candidates-grid">
                <?php if (empty($president_candidates)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Presidential Candidates</h3>
                        <p>No students have registered for the President position yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($president_candidates as $candidate): ?>
                        <div class="candidate-card president">
                            <div class="candidate-header">
                                <img class="candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="candidate-basic-info">
                                    <div class="candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name'] . ' ' . $candidate['middle_name']) ?>
                                    </div>
                                    <div class="candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                    <div class="candidate-election">
                                        Election: <?= htmlspecialchars($candidate['election_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="candidate-platform">
                                <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                            </div>
                            <div class="candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending Approval' ?>
                                </span>
                                <button class="view-profile" onclick="viewProfile(<?= $candidate['candidate_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    View Profile
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Vice President Dashboard -->
        <div class="dashboard-section" id="vice-president-dashboard">
            <div class="dashboard-header vice-president">
                <div class="dashboard-title">
                    <i class="fas fa-user-friends"></i>
                    Vice Presidential Candidates
                </div>
                <div class="position-info">
                    <div class="info-badge">
                        <i class="fas fa-users"></i>
                        <?= $total_vice_president_candidates ?> Candidate<?= $total_vice_president_candidates != 1 ? 's' : '' ?>
                    </div>
                    <div class="info-badge">
                        <i class="fas fa-chair"></i>
                        <?= $vice_president_position ? $vice_president_position['seats'] : '1' ?> Seat<?= ($vice_president_position && $vice_president_position['seats'] > 1) ? 's' : '' ?> Available
                    </div>
                </div>
            </div>
            <div class="candidates-grid">
                <?php if (empty($vice_president_candidates)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Vice Presidential Candidates</h3>
                        <p>No students have registered for the Vice President position yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($vice_president_candidates as $candidate): ?>
                        <div class="candidate-card vice-president">
                            <div class="candidate-header">
                                <img class="candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="candidate-basic-info">
                                    <div class="candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name'] . ' ' . $candidate['middle_name']) ?>
                                    </div>
                                    <div class="candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                    <div class="candidate-election">
                                        Election: <?= htmlspecialchars($candidate['election_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="candidate-platform">
                                <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                            </div>
                            <div class="candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending Approval' ?>
                                </span>
                                <button class="view-profile" onclick="viewProfile(<?= $candidate['candidate_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    View Profile
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Governor Dashboard -->
        <div class="dashboard-section" id="governor-dashboard">
            <div class="dashboard-header governor">
                <div class="dashboard-title">
                    <i class="fas fa-landmark"></i>
                    Governor Candidates
                </div>
                <div class="position-info">
                    <div class="info-badge">
                        <i class="fas fa-users"></i>
                        <?= $total_governor_candidates ?> Candidate<?= $total_governor_candidates != 1 ? 's' : '' ?>
                    </div>
                    <div class="info-badge">
                        <i class="fas fa-chair"></i>
                        <?= $governor_position ? $governor_position['seats'] : '1' ?> Seat<?= ($governor_position && $governor_position['seats'] > 1) ? 's' : '' ?> Available
                    </div>
                </div>
            </div>
            <div class="candidates-grid">
                <?php if (empty($governor_candidates)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Governor Candidates</h3>
                        <p>No students have registered for the Governor position yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($governor_candidates as $candidate): ?>
                        <div class="candidate-card governor">
                            <div class="candidate-header">
                                <img class="candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="candidate-basic-info">
                                    <div class="candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name'] . ' ' . $candidate['middle_name']) ?>
                                    </div>
                                    <div class="candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                    <div class="candidate-election">
                                        Election: <?= htmlspecialchars($candidate['election_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="candidate-platform">
                                <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                            </div>
                            <div class="candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending Approval' ?>
                                </span>
                                <button class="view-profile" onclick="viewProfile(<?= $candidate['candidate_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    View Profile
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Vice Governor Dashboard -->
        <div class="dashboard-section" id="vice-governor-dashboard">
            <div class="dashboard-header vice-governor">
                <div class="dashboard-title">
                    <i class="fas fa-user-shield"></i>
                    Vice Governor Candidates
                </div>
                <div class="position-info">
                    <div class="info-badge">
                        <i class="fas fa-users"></i>
                        <?= $total_vice_governor_candidates ?> Candidate<?= $total_vice_governor_candidates != 1 ? 's' : '' ?>
                    </div>
                    <div class="info-badge">
                        <i class="fas fa-chair"></i>
                        <?= $vice_governor_position ? $vice_governor_position['seats'] : '1' ?> Seat<?= ($vice_governor_position && $vice_governor_position['seats'] > 1) ? 's' : '' ?> Available
                    </div>
                </div>
            </div>
            <div class="candidates-grid">
                <?php if (empty($vice_governor_candidates)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Vice Governor Candidates</h3>
                        <p>No students have registered for the Vice Governor position yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($vice_governor_candidates as $candidate): ?>
                        <div class="candidate-card vice-governor">
                            <div class="candidate-header">
                                <img class="candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="candidate-basic-info">
                                    <div class="candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name'] . ' ' . $candidate['middle_name']) ?>
                                    </div>
                                    <div class="candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                    <div class="candidate-election">
                                        Election: <?= htmlspecialchars($candidate['election_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="candidate-platform">
                                <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                            </div>
                            <div class="candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending Approval' ?>
                                </span>
                                <button class="view-profile" onclick="viewProfile(<?= $candidate['candidate_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    View Profile
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Senator Dashboard -->
        <div class="dashboard-section" id="senator-dashboard">
            <div class="dashboard-header senator">
                <div class="dashboard-title">
                    <i class="fas fa-users"></i>
                    Senatorial Candidates
                </div>
                <div class="position-info">
                    <div class="info-badge">
                        <i class="fas fa-users"></i>
                        <?= $total_senator_candidates ?> Candidate<?= $total_senator_candidates != 1 ? 's' : '' ?>
                    </div>
                    <div class="info-badge">
                        <i class="fas fa-chair"></i>
                        <?= $senator_position ? $senator_position['seats'] : '2' ?> Seat<?= ($senator_position && $senator_position['seats'] > 1) ? 's' : '' ?> Available per institute
                    </div>
                </div>
            </div>
            <div class="candidates-grid">
                <?php if (empty($senator_candidates)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Senatorial Candidates</h3>
                        <p>No students have registered for the Senator position yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($senator_candidates as $candidate): ?>
                        <div class="candidate-card senator">
                            <div class="candidate-header">
                                <img class="candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="candidate-basic-info">
                                    <div class="candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name'] . ' ' . $candidate['middle_name']) ?>
                                    </div>
                                    <div class="candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                    <div class="candidate-election">
                                        Election: <?= htmlspecialchars($candidate['election_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="candidate-platform">
                                <?= nl2br(htmlspecialchars($candidate['platform_text'])) ?>
                            </div>
                            <div class="candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending Approval' ?>
                                </span>
                                <button class="view-profile" onclick="viewProfile(<?= $candidate['candidate_id'] ?>)">
                                    <i class="fas fa-eye"></i>
                                    View Profile
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Profile Modal -->
    <div class="modal" id="profileModal">
        <div class="modal-content">
            <?php if (isset($viewing_candidate)): ?>
            <div class="modal-header">
                <h2 class="modal-title">
                    <i class="fas fa-user-tie"></i>
                    Candidate Profile
                </h2>
                <button class="close-modal" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="profile-content">
                <div class="profile-header">
                    <img class="profile-photo" src="<?= htmlspecialchars(fixPhotoPath($viewing_candidate['photo_url'])) ?>" alt="Candidate Photo">
                    <div class="profile-info">
                        <h1 class="profile-name">
                            <?= htmlspecialchars($viewing_candidate['last_name'] . ', ' . $viewing_candidate['first_name'] . ' ' . $viewing_candidate['middle_name']) ?>
                        </h1>
                        <div class="profile-position">
                            <i class="fas fa-medal"></i>
                            <?= htmlspecialchars($viewing_candidate['position_name']) ?>
                        </div>
                        <div class="profile-details">
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-id-card"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Student ID</h4>
                                    <p><?= htmlspecialchars($viewing_candidate['student_id']) ?></p>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-flag"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Political Party</h4>
                                    <p><?= htmlspecialchars($viewing_candidate['party_name']) ?></p>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-vote-yea"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Election</h4>
                                    <p><?= htmlspecialchars($viewing_candidate['election_name']) ?></p>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Status</h4>
                                    <p><?= $viewing_candidate['approved'] ? 'Approved' : 'Pending Approval' ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="platform-section">
                    <h3 class="section-title">
                        <i class="fas fa-file-alt"></i>
                        Platform & Vision
                    </h3>
                    <div class="platform-text">
                        <?= nl2br(htmlspecialchars($viewing_candidate['platform_text'])) ?>
                    </div>
                </div>

                <div class="election-info">
                    <h3>
                        <i class="fas fa-calendar-alt"></i>
                        Election Information
                    </h3>
                    <div class="election-details">
                        <div class="election-detail">
                            <i class="fas fa-vote-yea"></i>
                            <span><strong>Election:</strong> <?= htmlspecialchars($viewing_candidate['election_name']) ?></span>
                        </div>
                        <div class="election-detail">
                            <i class="fas fa-play-circle"></i>
                            <span><strong>Starts:</strong> <?= date('M j, Y g:i A', strtotime($viewing_candidate['start_at'])) ?></span>
                        </div>
                        <div class="election-detail">
                            <i class="fas fa-stop-circle"></i>
                            <span><strong>Ends:</strong> <?= date('M j, Y g:i A', strtotime($viewing_candidate['end_at'])) ?></span>
                        </div>
                        <div class="election-detail">
                            <i class="fas fa-chair"></i>
                            <span><strong>Seats Available:</strong> <?= htmlspecialchars($viewing_candidate['seats']) ?></span>
                        </div>
                    </div>
                </div>

                <div class="modal-actions">
                    <a href="?page=candidates&edit=<?= $viewing_candidate['candidate_id'] ?>" class="action-button edit">
                        <i class="fas fa-edit"></i>
                        Edit Candidate
                    </a>
                    <button class="action-button close" onclick="closeModal()">
                        <i class="fas fa-times"></i>
                        Close Profile
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- All Candidates Modal -->
    <div class="modal" id="allCandidatesModal">
        <div class="modal-content large">
            <div class="all-candidates-header">
                <h1 class="all-candidates-title">
                    <i class="fas fa-users"></i>
                    All Candidates
                </h1>
                <p class="all-candidates-subtitle">Complete list of all registered candidates across all positions</p>
                <div class="candidates-count">
                    <i class="fas fa-user-tie"></i>
                    <?= $total_candidates ?> Total Candidate<?= $total_candidates != 1 ? 's' : '' ?>
                </div>
            </div>
            <div class="all-candidates-grid">
                <?php if (empty($all_candidates)): ?>
                    <div class="empty-state" style="grid-column: 1 / -1;">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Candidates Found</h3>
                        <p>No students have registered as candidates yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($all_candidates as $candidate): 
                        $position_class = strtolower(str_replace(' ', '-', $candidate['position_name']));
                        $position_icon = 'users';
                        if ($position_class === 'president') {
                            $position_icon = 'crown';
                        } elseif ($position_class === 'vice-president') {
                            $position_icon = 'user-friends';
                        } elseif ($position_class === 'governor') {
                            $position_icon = 'landmark';
                        } elseif ($position_class === 'vice-governor') {
                            $position_icon = 'user-shield';
                        }
                    ?>
                        <div class="all-candidate-card <?= $position_class ?>">
                            <div class="all-candidate-header">
                                <img class="all-candidate-photo" src="<?= htmlspecialchars(fixPhotoPath($candidate['photo_url'])) ?>" alt="Candidate Photo">
                                <div class="all-candidate-info">
                                    <div class="all-candidate-name">
                                        <?= htmlspecialchars($candidate['last_name'] . ', ' . $candidate['first_name']) ?>
                                    </div>
                                    <div class="all-candidate-position <?= $position_class ?>">
                                        <i class="fas fa-<?= $position_icon ?>"></i>
                                        <?= htmlspecialchars($candidate['position_name']) ?>
                                    </div>
                                    <div class="all-candidate-party">
                                        <i class="fas fa-flag"></i>
                                        <?= htmlspecialchars($candidate['party_name']) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="all-candidate-footer">
                                <span class="badge <?= $candidate['approved'] ? 'approved' : 'pending' ?>">
                                    <i class="fas fa-<?= $candidate['approved'] ? 'check' : 'clock' ?>"></i>
                                    <?= $candidate['approved'] ? 'Approved' : 'Pending' ?>
                                </span>
                                <div class="all-candidate-election">
                                    <?= htmlspecialchars($candidate['election_name']) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div style="padding: 0 32px 32px 32px; text-align: center;">
                <button class="action-button close" onclick="closeAllCandidatesModal()" style="display: inline-flex; width: auto; padding: 12px 24px;">
                    <i class="fas fa-times"></i>
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        function showPosition(position) {
            // Hide all dashboards
            document.querySelectorAll('.dashboard-section').forEach(section => {
                section.classList.remove('active');
            });
            
            // Show selected dashboard
            document.getElementById(position + '-dashboard').classList.add('active');
            
            // Update active tab
            document.querySelectorAll('.nav-tab').forEach(tab => {
                tab.classList.toggle('active', tab.dataset.position === position);
            });
            
            // Scroll to the dashboard
            document.getElementById(position + '-dashboard').scrollIntoView({ 
                behavior: 'smooth', 
                block: 'start' 
            });
        }

        function showAllCandidatesModal() {
            document.getElementById('allCandidatesModal').classList.add('active');
        }

        function closeAllCandidatesModal() {
            document.getElementById('allCandidatesModal').classList.remove('active');
        }

        function viewProfile(candidateId) {
            // Redirect to the same page with view_profile parameter
            window.location.href = '?page=positions&view_profile=' + candidateId;
        }

        function closeModal() {
            // Remove the view_profile parameter and reload
            window.location.href = '?page=positions';
        }

        // Show modal if viewing_candidate is set
        <?php if (isset($viewing_candidate)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('profileModal').classList.add('active');
        });
        <?php endif; ?>

        // Close modals when clicking outside
        document.addEventListener('click', function(event) {
            const profileModal = document.getElementById('profileModal');
            const allCandidatesModal = document.getElementById('allCandidatesModal');
            
            if (event.target === profileModal) {
                closeModal();
            }
            if (event.target === allCandidatesModal) {
                closeAllCandidatesModal();
            }
        });

        // Close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
                closeAllCandidatesModal();
            }
        });

        // Initialize with president dashboard
        document.addEventListener('DOMContentLoaded', function() {
            showPosition('president');
        });
    </script>
</body>
</html>
