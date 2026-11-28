<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/requests.php';
require_role(['admin', 'staff']);

// Determine user role
$current_user_role = $_SESSION['role'] ?? null;
$current_user_id = null;
if ($current_user_role === 'admin' && isset($_SESSION['admin_id'])) {
    $current_user_id = $_SESSION['admin_id'];
} elseif ($current_user_role === 'staff' && isset($_SESSION['staff_id'])) {
    $current_user_id = $_SESSION['staff_id'];
}

$dashboardUrl = app_url(($current_user_role === 'admin' ? 'admin/admin_index.php' : 'staff_index.php') . '?page=home');

// Initialize variables
$editing_candidate = null;
$error_message = '';

// Fetch data
$students = $pdo->query("SELECT student_id, first_name, middle_name, last_name, school_year FROM student ORDER BY last_name")->fetchAll();
$positions = $pdo->query("SELECT position_id, position_name FROM positions")->fetchAll(PDO::FETCH_ASSOC);
$order_map = [
    'president' => 1,
    'vice president' => 2,
    'senator' => 3,
    'governor' => 4,
    'vice governor' => 5
];
usort($positions, function ($a, $b) use ($order_map) {
    $a_key = strtolower(trim($a['position_name']));
    $b_key = strtolower(trim($b['position_name']));
    $a_order = $order_map[$a_key] ?? 99;
    $b_order = $order_map[$b_key] ?? 99;
    if ($a_order === $b_order) {
        return strcasecmp($a['position_name'], $b['position_name']);
    }
    return $a_order <=> $b_order;
});
$parties = $pdo->query("SELECT party_id, party_name FROM party ORDER BY party_name")->fetchAll();
$elections = $pdo->query("SELECT election_id, name, start_at, end_at, school_year FROM election ORDER BY start_at DESC")->fetchAll();

$defaultPhoto = 'uploads/default.png';

// Handle POST Delete or Toggle Approval before candidate form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_candidate_id'])) {
    verify_csrf();
    $delId = (int)$_POST['delete_candidate_id'];
    if ($current_user_role === 'staff') {
        submit_pending_request($pdo, 'delete', 'candidate', $delId, [], $current_user_id);
        echo "<script>alert('Candidate deletion request submitted for admin approval.'); window.location='?page=candidates';</script>";
        exit;
    } else {
        $stmt = $pdo->prepare("DELETE FROM candidate WHERE candidate_id=?");
        $stmt->execute([$delId]);
        echo "<script>alert('Candidate deleted successfully!'); window.location='?page=candidates';</script>";
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_approval_id'])) {
    verify_csrf();
    $toggleId = (int)$_POST['toggle_approval_id'];
    if ($current_user_role === 'staff') {
        submit_pending_request($pdo, 'update', 'candidate', $toggleId, ['toggle_approval' => true], $current_user_id);
        echo "<script>alert('Approval toggle request submitted for admin approval.'); window.location='?page=candidates';</script>";
        exit;
    } else {
        $stmt = $pdo->prepare("UPDATE candidate SET approved = CASE WHEN approved = 1 THEN 0 ELSE 1 END WHERE candidate_id = ?");
        $stmt->execute([$toggleId]);
        echo "<script>window.location='?page=candidates';</script>";
        exit;
    }
}

// 🔹 Handle Promote or Edit Candidate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['promote']) || isset($_POST['edit_candidate']))) {
    verify_csrf();
    $student_id = $_POST['student_id'];
    $position_id = $_POST['position_id'];
    $party_id = $_POST['party_id'];
    $election_id = $_POST['election_id'];
    $platform_text = $_POST['platform_text'];
    $approved = isset($_POST['approved']) ? 1 : 0;
    
    // Get student and election school years for validation
    $student_school_year = '';
    $election_school_year = '';
    
    // Get student's school year
    foreach ($students as $student) {
        if ($student['student_id'] == $student_id) {
            $student_school_year = $student['school_year'];
            break;
        }
    }
    
    // Get election's school year
    foreach ($elections as $election) {
        if ($election['election_id'] == $election_id) {
            $election_school_year = $election['school_year'];
            break;
        }
    }
    
    // 🔹 DUPLICATE PREVENTION: Check for duplicate candidate (same student + same election)
    if (isset($_POST['promote'])) {
        $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM candidate WHERE student_id = ? AND election_id = ?");
        $check_stmt->execute([$student_id, $election_id]);
        $exists = $check_stmt->fetchColumn();
        
        if ($exists > 0) {
            $error_message = "This student is already a candidate in this election! A student cannot be promoted to multiple positions in the same election.";
        }
        
        // 🔹 SCHOOL YEAR VALIDATION: Check if student's school year matches election's school year
        if (empty($error_message)) {
            if ($student_school_year !== $election_school_year) {
                $error_message = "Cannot promote student! The student is registered for school year <strong>$student_school_year</strong> but the election is for school year <strong>$election_school_year</strong>. Students can only be promoted in elections of the same school year.";
            }
        }
    }
    
    // 🔹 DUPLICATE PREVENTION: Check for duplicate candidate when editing (exclude current candidate)
    if (isset($_POST['edit_candidate'])) {
        $candidate_id = $_POST['candidate_id'];
        $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM candidate WHERE student_id = ? AND election_id = ? AND candidate_id != ?");
        $check_stmt->execute([$student_id, $election_id, $candidate_id]);
        $exists = $check_stmt->fetchColumn();
        
        if ($exists > 0) {
            $error_message = "This student is already a candidate in this election! A student cannot be promoted to multiple positions in the same election.";
        }
        
        // 🔹 SCHOOL YEAR VALIDATION: Check if student's school year matches election's school year
        if (empty($error_message)) {
            if ($student_school_year !== $election_school_year) {
                $error_message = "Cannot update candidate! The student is registered for school year <strong>$student_school_year</strong> but the election is for school year <strong>$election_school_year</strong>. Students can only be promoted in elections of the same school year.";
            }
        }
    }

    // Prevent multiple candidates from the same party for the same position/election
    if (empty($error_message)) {
        if (isset($_POST['edit_candidate'])) {
            $party_stmt = $pdo->prepare("SELECT COUNT(*) FROM candidate WHERE party_id = ? AND position_id = ? AND election_id = ? AND candidate_id != ?");
            $party_stmt->execute([$party_id, $position_id, $election_id, $candidate_id]);
        } else {
            $party_stmt = $pdo->prepare("SELECT COUNT(*) FROM candidate WHERE party_id = ? AND position_id = ? AND election_id = ?");
            $party_stmt->execute([$party_id, $position_id, $election_id]);
        }
        $party_exists = $party_stmt->fetchColumn();
        if ($party_exists > 0) {
            $error_message = "This party already has a candidate for this position in the selected election.";
        }
    }

    // If no duplicate error and school year matches, proceed with file upload and database operation
    if (empty($error_message)) {
        // Initialize photo_url based on context
        if (isset($_POST['edit_candidate']) && !empty($_POST['current_photo'])) {
            $photo_url = $_POST['current_photo']; // Use current photo when editing
        } else {
            $photo_url = $defaultPhoto; // Use default only for new candidates
        }

        // Handle file upload only if a new file was selected
        if (!empty($_FILES['photo']['name'])) {
            // Reject any upload that did not complete cleanly
            if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                echo "<script>alert('File upload failed. Please try again.'); window.history.back();</script>";
                exit;
            }

            // Reject files larger than 5 MB
            if ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
                echo "<script>alert('File too large. Maximum allowed size is 5 MB.'); window.history.back();</script>";
                exit;
            }

            // ✅ Adjusted to save into /public/uploads/
            $targetDir = __DIR__ . '/../public/uploads/';

            // Ensure the folder exists
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            // Verify the real MIME type of the uploaded file
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['photo']['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedMimes[$mime])) {
                echo "<script>alert('Invalid file type. Allowed: JPG, JPEG, PNG, GIF, WEBP.'); window.history.back();</script>";
                exit;
            }

            // Generate a safe random filename; extension comes from the MIME mapping
            $fileName = 'cand_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
            $targetFilePath = $targetDir . $fileName;

            if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetFilePath)) {
                // Store relative path; asset_url() resolves base path for all directories
                $photo_url = 'uploads/' . $fileName;
            } else {
                echo "<script>alert('Failed to move uploaded file. Check folder permissions.'); window.history.back();</script>";
                exit;
            }
        }

        if (isset($_POST['promote'])) {
            if ($current_user_role === 'staff') {
                $data = [
                    'student_id' => $student_id,
                    'position_id' => $position_id,
                    'party_id' => $party_id,
                    'election_id' => $election_id,
                    'platform_text' => $platform_text,
                    'photo_url' => $photo_url,
                    'approved' => $approved
                ];
                submit_pending_request($pdo, 'create', 'candidate', null, $data, $current_user_id);
                echo "<script>alert('Candidate promotion request submitted for admin approval.'); window.location='?page=candidates';</script>";
                exit;
            } else {
                $stmt = $pdo->prepare("INSERT INTO candidate (student_id, position_id, party_id, election_id, platform_text, photo_url, approved)
                                       VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student_id, $position_id, $party_id, $election_id, $platform_text, $photo_url, $approved]);
                echo "<script>alert('Candidate successfully promoted!'); window.location='?page=candidates';</script>";
                exit;
            }
        }

        if (isset($_POST['edit_candidate'])) {
            $candidate_id = $_POST['candidate_id'];
            if ($current_user_role === 'staff') {
                $data = [
                    'student_id' => $student_id,
                    'position_id' => $position_id,
                    'party_id' => $party_id,
                    'election_id' => $election_id,
                    'platform_text' => $platform_text,
                    'photo_url' => $photo_url,
                    'approved' => $approved
                ];
                submit_pending_request($pdo, 'update', 'candidate', $candidate_id, $data, $current_user_id);
                echo "<script>alert('Candidate update request submitted for admin approval.'); window.location='?page=candidates';</script>";
                exit;
            } else {
                $stmt = $pdo->prepare("UPDATE candidate 
                                       SET student_id=?, position_id=?, party_id=?, election_id=?, platform_text=?, photo_url=?, approved=? 
                                       WHERE candidate_id=?");
                $stmt->execute([$student_id, $position_id, $party_id, $election_id, $platform_text, $photo_url, $approved, $candidate_id]);
                echo "<script>alert('Candidate updated successfully!'); window.location='?page=candidates';</script>";
                exit;
            }
        }
    }
}
// Edit handler
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM candidate WHERE candidate_id=?");
    $stmt->execute([$_GET['edit']]);
    $editing_candidate = $stmt->fetch();
}
// Fetch all candidates with school year information
$candidates = $pdo->query("SELECT c.*, s.first_name, s.middle_name, s.last_name, s.school_year as student_school_year,
                                  p.position_name, pr.party_name, e.name AS election_name, e.school_year as election_school_year
                           FROM candidate c
                           JOIN student s ON c.student_id = s.student_id
                           JOIN positions p ON c.position_id = p.position_id
                           JOIN party pr ON c.party_id = pr.party_id
                           JOIN election e ON c.election_id = e.election_id
                           ORDER BY c.candidate_id DESC")->fetchAll();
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
            padding: 0;
        }

        /* Alerts */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .alert.success {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            color: #166534;
            border-left: 4px solid #22c55e;
        }
        .alert.danger {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            color: #991b1b;
            border-left: 4px solid #dc2626;
        }
        .alert.error {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            color: #991b1b;
            border-left: 4px solid #dc2626;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header - Connected to Sidebar */
        .page-header {
            background: #4a6fa5;
            padding: 20px 32px;
            margin-bottom: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .page-header h1 {
            font-size: 24px;
            color: white;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: #ffffff;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: rgba(255,255,255,0.15);
            color: white;
            font-size: 14px;
            font-weight: 500;
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.25);
            transform: translateY(-1px);
        }

        /* Main Content Area */
        .main-content {
            padding: 30px;
            background: #f8fafc;
            min-height: calc(100vh - 80px);
        }

        /* Form Card */
        .form-card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
            border-left: 4px solid #4a6fa5;
        }

        .form-card h2 {
            font-size: 20px;
            color: #4a6fa5;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-card h2 i {
            color: #4a6fa5;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            font-weight: 600;
            display: block;
            margin-bottom: 8px;
            color: #374151;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        label i {
            color: #4a6fa5;
            font-size: 16px;
        }

        select, input[type="text"], input[type="file"], textarea {
            width: 100%;
            padding: 12px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        select:hover, input:hover, textarea:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        select:focus, input:focus, textarea:focus {
            border-color: #4a6fa5;
            outline: none;
            box-shadow: 0 0 0 3px rgba(74, 111, 165, 0.1);
            background: #fff;
        }

        textarea {
            min-height: 120px;
            resize: vertical;
            line-height: 1.6;
        }

        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper input[type=file] {
            position: absolute;
            left: -9999px;
        }

        .file-input-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 12px 14px;
            background: #f9fafb;
            border: 2px dashed #d1d5db;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            color: #6b7280;
            font-weight: 500;
        }

        .file-input-label:hover {
            background: #fff;
            border-color: #4a6fa5;
            color: #4a6fa5;
        }

        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px;
            background: #f0f7ff;
            border-radius: 8px;
            border: 2px solid #c2d9ff;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .checkbox-wrapper:hover {
            background: #e1efff;
            border-color: #a8caff;
        }

        .checkbox-wrapper input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #4a6fa5;
        }

        .checkbox-wrapper label {
            margin: 0;
            cursor: pointer;
            font-weight: 500;
            color: #4a6fa5;
        }

        .submit-btn {
            width: 100%;
            padding: 14px 28px;
            background: #4a6fa5;
            color: white;
            font-size: 15px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .submit-btn:hover {
            background: #3a5a8a;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(74, 111, 165, 0.3);
        }

        .submit-btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .cancel-btn {
            width: 100%;
            padding: 14px 28px;
            background: #6b7280;
            color: white;
            font-size: 15px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .cancel-btn:hover {
            background: #4b5563;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(107, 114, 128, 0.3);
        }

        .button-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        /* School year validation styling */
        .school-year-validation {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 1px solid #bae6fd;
            border-radius: 8px;
            padding: 12px 16px;
            margin: 10px 0;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
        }

        .school-year-validation.valid {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border-color: #bbf7d0;
            color: #166534;
        }

        .school-year-validation.invalid {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border-color: #fecaca;
            color: #991b1b;
        }

        .school-year-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #99f6e4;
            margin: 0 4px;
        }

        /* Candidates List */
        .list-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .list-header {
            padding: 20px 24px;
            background: #4a6fa5;
            color: white;
            font-weight: 600;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .candidate-item {
            display: grid;
            grid-template-columns: 80px 1fr auto auto;
            gap: 16px;
            align-items: center;
            padding: 20px 24px;
            border-bottom: 1px solid #f3f4f6;
            transition: all 0.3s ease;
        }

        .candidate-item:hover {
            background: #f8fafc;
        }

        .candidate-item:last-child {
            border-bottom: none;
        }

        .cand-photo {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
            background: #f0f7ff;
            border: 3px solid #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .cand-info h4 {
            margin: 0 0 6px 0;
            font-size: 16px;
            color: #111827;
            font-weight: 600;
        }

        .cand-info p {
            margin: 4px 0;
            font-size: 13px;
            color: #6b7280;
            line-height: 1.5;
        }

        .cand-info p strong {
            color: #374151;
            font-weight: 600;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            box-shadow: 0 1px 4px rgba(0,0,0,0.1);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .badge.approved {
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .badge.pending {
            background: #fffbeb;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .badge:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
        }

        .action-btn.edit {
            background: #f0f7ff;
            color: #4a6fa5;
            border: 1px solid #c2d9ff;
        }

        .action-btn.edit:hover {
            background: #e1efff;
            transform: translateY(-1px);
        }

        .action-btn.delete {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .action-btn.delete:hover {
            background: #fee2e2;
            transform: translateY(-1px);
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }

        .current-photo {
            text-align: center;
            margin-bottom: 16px;
        }

        .current-photo img {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #e5e7eb;
        }

        .current-photo p {
            margin-top: 8px;
            font-size: 12px;
            color: #6b7280;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .candidate-item {
                grid-template-columns: 60px 1fr;
                gap: 12px;
            }

            .cand-photo {
                width: 60px;
                height: 60px;
            }

            .badge, .action-buttons {
                grid-column: 2;
            }

            .action-buttons {
                justify-content: flex-start;
            }

            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .button-group {
                grid-template-columns: 1fr;
            }

            .main-content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1><i class="fas fa-user-tie"></i> Candidate Management</h1>
        <a href="<?= e($dashboardUrl) ?>" class="back-btn">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>

    <div class="main-content">
        <!-- Display Error Message -->
        <?php if (!empty($error_message)): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-triangle"></i>
                <?= $error_message ?>
            </div>
        <?php endif; ?>

        <form class="form-card" method="POST" enctype="multipart/form-data" id="candidateForm">
            <?= csrf_field() ?>
            <h2>
                <i class="fas fa-<?= $editing_candidate ? 'edit' : 'user-plus' ?>"></i>
                <?= $editing_candidate ? 'Edit Candidate' : 'Promote Student to Candidate' ?>
            </h2>

            <?php if ($current_user_role === 'staff'): ?>
            <div style="background:#f0f4ff;border:1px solid #c7d2fe;color:#1e3a8a;padding:12px 14px;border-radius:10px;font-weight:600;margin-bottom:14px;display:flex;gap:10px;align-items:flex-start;">
                <i class="fas fa-info-circle" style="margin-top:2px;"></i>
                <span>As a staff member, your candidate creation and edits will be submitted for admin approval. No changes will apply until an admin approves.</span>
            </div>
            <?php endif; ?>

            <!-- School Year Validation Notice -->
            <div class="school-year-validation" id="schoolYearValidation">
                <i class="fas fa-info-circle"></i>
                <span>Students can only be promoted in elections of the same school year. A student cannot be a candidate for multiple positions in the same election.</span>
            </div>

            <?php if ($editing_candidate): ?>
                <input type="hidden" name="candidate_id" value="<?= $editing_candidate['candidate_id'] ?>">
                <input type="hidden" name="current_photo" value="<?= $editing_candidate['photo_url'] ?>">

                <div class="current-photo">
                    <img src="<?= e(asset_url($editing_candidate['photo_url'] ?: 'uploads/default.png')) ?>" alt="Current Photo" onerror="this.src='<?= e(asset_url('uploads/default.png')) ?>'">
                    <p>Current Photo</p>
                </div>
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Student</label>
                    <select name="student_id" id="student_id" required>
                        <option value="">-- Choose Student --</option>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= $s['student_id'] ?>" 
                                data-school-year="<?= htmlspecialchars($s['school_year']) ?>"
                                <?= ($editing_candidate && $editing_candidate['student_id'] == $s['student_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['last_name'] . ", " . $s['first_name'] . " " . $s['middle_name']) ?>
                                (<?= htmlspecialchars($s['school_year']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="student-school-year" id="studentSchoolYear" style="margin-top: 5px; font-size: 12px; color: #6b7280; display: none;">
                        School Year: <span class="school-year-badge" id="studentYearBadge"></span>
                    </div>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-vote-yea"></i> Election</label>
                    <select name="election_id" id="election_id" required>
                        <option value="">-- Choose Election --</option>
                        <?php foreach ($elections as $e): ?>
                            <option value="<?= $e['election_id'] ?>"
                                data-school-year="<?= htmlspecialchars($e['school_year']) ?>"
                                <?= ($editing_candidate && $editing_candidate['election_id'] == $e['election_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($e['name']) ?> 
                                (<?= date('M j, Y', strtotime($e['start_at'])) ?> - <?= date('M j, Y', strtotime($e['end_at'])) ?>)
                                - <?= htmlspecialchars($e['school_year']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="election-school-year" id="electionSchoolYear" style="margin-top: 5px; font-size: 12px; color: #6b7280; display: none;">
                        School Year: <span class="school-year-badge" id="electionYearBadge"></span>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-medal"></i> Position</label>
                    <select name="position_id" required>
                        <option value="">-- Choose Position --</option>
                        <?php foreach ($positions as $p): ?>
                            <option value="<?= $p['position_id'] ?>"
                                <?= ($editing_candidate && $editing_candidate['position_id'] == $p['position_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['position_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-flag"></i> Party</label>
                    <select name="party_id" required>
                        <option value="">-- Choose Party --</option>
                        <?php foreach ($parties as $pr): ?>
                            <option value="<?= $pr['party_id'] ?>"
                                <?= ($editing_candidate && $editing_candidate['party_id'] == $pr['party_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($pr['party_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label><i class="fas fa-file-alt"></i> Platform Text</label>
                <textarea name="platform_text" placeholder="Enter candidate's platform and goals..." required><?= $editing_candidate ? htmlspecialchars($editing_candidate['platform_text']) : '' ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-camera"></i> Photo</label>
                    <div class="file-input-wrapper">
                        <input type="file" name="photo" id="photo" accept="image/*">
                        <label for="photo" class="file-input-label">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <span><?= $editing_candidate ? 'Change Photo' : 'Choose Photo' ?></span>
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label style="margin-bottom: 8px;"><i class="fas fa-check-circle"></i> Approval Status</label>
                    <div class="checkbox-wrapper">
                        <input type="checkbox" id="approved" name="approved" value="1" <?= ($editing_candidate && $editing_candidate['approved']) ? 'checked' : '' ?>>
                        <label for="approved">Mark as approved</label>
                    </div>
                </div>
            </div>

            <div class="button-group">
                <?php if ($editing_candidate): ?>
                    <button type="submit" name="edit_candidate" class="submit-btn" id="submitBtn">
                        <i class="fas fa-save"></i>
                        Update Candidate
                    </button>
                    <a href="?page=candidates" class="cancel-btn">
                        <i class="fas fa-times"></i>
                        Cancel Edit
                    </a>
                <?php else: ?>
                    <button type="submit" name="promote" class="submit-btn" id="submitBtn">
                        <i class="fas fa-paper-plane"></i>
                        Promote to Candidate
                    </button>
                <?php endif; ?>
            </div>
        </form>

        <div class="list-card">
            <div class="list-header">
                <i class="fas fa-list"></i>
                All Candidates
            </div>
            <?php if (empty($candidates)): ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No candidates yet. Start by promoting a student above.</p>
                </div>
            <?php else: ?>
                <?php foreach ($candidates as $c): ?>
                    <?php 
                    $photo_path = asset_url($c['photo_url'] ?: 'uploads/default.png');
                    $school_year_match = $c['student_school_year'] === $c['election_school_year'];
                    ?>
                    <div class="candidate-item">
                        <img class="cand-photo" src="<?= e($photo_path) ?>" alt="Candidate Photo" onerror="this.src='<?= e(asset_url('uploads/default.png')) ?>'">
                        <div class="cand-info">
                            <h4>
                                <?= htmlspecialchars($c['last_name'] . ", " . $c['first_name']) ?>
                                <?php if (!$school_year_match): ?>
                                    <span style="color: #dc2626; font-size: 12px;" title="School Year Mismatch">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </span>
                                <?php endif; ?>
                            </h4>
                            <p>
                                <strong>Position:</strong> <?= htmlspecialchars($c['position_name']) ?> · 
                                <strong>Party:</strong> <?= htmlspecialchars($c['party_name']) ?> · 
                                <strong>Election:</strong> <?= htmlspecialchars($c['election_name']) ?>
                            </p>
                            <p>
                                <strong>Student SY:</strong> <span class="school-year-badge"><?= htmlspecialchars($c['student_school_year']) ?></span> · 
                                <strong>Election SY:</strong> <span class="school-year-badge"><?= htmlspecialchars($c['election_school_year']) ?></span>
                                <?php if (!$school_year_match): ?>
                                    <span style="color: #dc2626; margin-left: 8px;">
                                        <i class="fas fa-exclamation-circle"></i> School Year Mismatch
                                    </span>
                                <?php endif; ?>
                            </p>
                            <p><?= nl2br(htmlspecialchars($c['platform_text'])) ?></p>
                        </div>
                        <form method="POST" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="toggle_approval_id" value="<?= (int)$c['candidate_id'] ?>">
                            <button type="submit" class="badge <?= $c['approved'] ? 'approved' : 'pending' ?>" style="border:none; cursor:pointer;">
                                <i class="fas fa-<?= $c['approved'] ? 'check-circle' : 'clock' ?>"></i>
                                <?= $c['approved'] ? 'Approved' : 'Pending' ?>
                            </button>
                        </form>
                        <div class="action-buttons">
                            <a href="?page=candidates&edit=<?= (int)$c['candidate_id'] ?>" class="action-btn edit">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this candidate?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="delete_candidate_id" value="<?= (int)$c['candidate_id'] ?>">
                                <button type="submit" class="action-btn delete" style="border:none; cursor:pointer;">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.getElementById('photo')?.addEventListener('change', function(e) {
    const label = document.querySelector('.file-input-label span');
    if (e.target.files.length > 0) {
        label.textContent = e.target.files[0].name;
    } else {
        label.textContent = '<?= $editing_candidate ? "Change Photo" : "Choose Photo" ?>';
    }
});

// School year validation
function validateSchoolYear() {
    const studentSelect = document.getElementById('student_id');
    const electionSelect = document.getElementById('election_id');
    const validationDiv = document.getElementById('schoolYearValidation');
    const submitBtn = document.getElementById('submitBtn');
    const studentYearDisplay = document.getElementById('studentSchoolYear');
    const electionYearDisplay = document.getElementById('electionSchoolYear');
    const studentYearBadge = document.getElementById('studentYearBadge');
    const electionYearBadge = document.getElementById('electionYearBadge');

    const selectedStudent = studentSelect.options[studentSelect.selectedIndex];
    const selectedElection = electionSelect.options[electionSelect.selectedIndex];

    if (selectedStudent.value && selectedElection.value) {
        const studentYear = selectedStudent.getAttribute('data-school-year');
        const electionYear = selectedElection.getAttribute('data-school-year');

        // Show school year badges
        studentYearDisplay.style.display = 'block';
        electionYearDisplay.style.display = 'block';
        studentYearBadge.textContent = studentYear;
        electionYearBadge.textContent = electionYear;

        if (studentYear === electionYear) {
            // School years match
            validationDiv.className = 'school-year-validation valid';
            validationDiv.innerHTML = '<i class="fas fa-check-circle"></i> School years match! Student can be promoted in this election.';
            submitBtn.disabled = false;
        } else {
            // School years don't match
            validationDiv.className = 'school-year-validation invalid';
            validationDiv.innerHTML = `<i class="fas fa-exclamation-triangle"></i> School years don't match! Student (${studentYear}) cannot be promoted in election (${electionYear}).`;
            submitBtn.disabled = true;
        }
    } else {
        // Reset to default state
        validationDiv.className = 'school-year-validation';
        validationDiv.innerHTML = '<i class="fas fa-info-circle"></i> Students can only be promoted in elections of the same school year. A student cannot be a candidate for multiple positions in the same election.';
        submitBtn.disabled = false;
        studentYearDisplay.style.display = 'none';
        electionYearDisplay.style.display = 'none';
    }
}

// Add event listeners for school year validation
document.getElementById('student_id').addEventListener('change', validateSchoolYear);
document.getElementById('election_id').addEventListener('change', validateSchoolYear);

// Run validation on page load if editing
document.addEventListener('DOMContentLoaded', function() {
    validateSchoolYear();
});

// Form validation
document.getElementById('candidateForm').addEventListener('submit', function(e) {
    const studentSelect = document.getElementById('student_id');
    const electionSelect = document.getElementById('election_id');
    
    const selectedStudent = studentSelect.options[studentSelect.selectedIndex];
    const selectedElection = electionSelect.options[electionSelect.selectedIndex];

    if (selectedStudent.value && selectedElection.value) {
        const studentYear = selectedStudent.getAttribute('data-school-year');
        const electionYear = selectedElection.getAttribute('data-school-year');

        if (studentYear !== electionYear) {
            e.preventDefault();
            alert('Cannot proceed: Student and election school years do not match!');
            return false;
        }
    }
});
</script>
</body>
</html>
