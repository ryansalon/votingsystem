
<?php
require_once __DIR__ . '/../../config/bootstrap.php';

require_role(['admin', 'staff']);

// Check authentication and get user info
$is_authenticated = true;
$current_user_role = current_user_role();
$current_user_id = null;

if ($current_user_role === 'admin' && isset($_SESSION['admin_id'])) {
    $current_user_id = $_SESSION['admin_id'];
} elseif ($current_user_role === 'staff' && isset($_SESSION['staff_id'])) {
    $current_user_id = $_SESSION['staff_id'];
}

// Get student ID from URL
$student_id = $_GET['id'] ?? null;

// FIXED: Use proper redirect
if (!$student_id) {
    header("Location: " . ($current_user_role === 'admin' ? 'admin_index.php' : 'staff_index.php') . "?page=students");
    exit;
}

// ✅ Enhanced function to check for pending requests by specific staff
function hasPendingRequests($student_id, $pdo, $staff_id = null) {
    $sql = "SELECT COUNT(*) FROM pending_requests 
            WHERE target_table = 'student' 
            AND target_id = ? 
            AND status = 'pending'";
    
    $params = [$student_id];
    
    if ($staff_id) {
        $sql .= " AND requested_by = ?";
        $params[] = $staff_id;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() > 0;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_student'])) {
    verify_csrf();
    $first_name   = $_POST['first_name'] ?? '';
    $middle_name  = $_POST['middle_name'] ?? '';
    $last_name    = $_POST['last_name'] ?? '';
    $year_level   = $_POST['year_level'] ?? '';
    $semester     = $_POST['semester'] ?? '1st';
    $school_year  = $_POST['school_year'] ?? ''; 
    $status       = $_POST['status'] ?? '';

    // ✅ Extract institute_name and program_name from combined dropdown
    $combo = explode('|', $_POST['institute_program'] ?? '');
    $institute_name = $combo[0] ?? '';
    $program_name   = $combo[1] ?? '';

    // ADMIN: Direct update
    if ($current_user_role === 'admin') {
        // Update password only if provided
        if (!empty($_POST['password'])) {
            $password_hash = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE student 
                SET first_name = :first_name, 
                    middle_name = :middle_name, 
                    last_name = :last_name, 
                    institute_name = :institute_name, 
                    program_name = :program_name, 
                    year_level = :year_level,
                    semester = :semester,
                    school_year = :school_year, 
                    status = :status,
                    password_hash = :password_hash
                WHERE student_id = :student_id");
            $stmt->execute([
                'first_name'     => $first_name,
                'middle_name'    => $middle_name,
                'last_name'      => $last_name,
                'institute_name' => $institute_name,
                'program_name'   => $program_name,
                'year_level'     => $year_level,
                'semester'       => $semester,
                'school_year'    => $school_year, 
                'status'         => $status,
                'password_hash'  => $password_hash,
                'student_id'     => $student_id
            ]);
        } else {
            $stmt = $pdo->prepare("UPDATE student 
                SET first_name = :first_name, 
                    middle_name = :middle_name, 
                    last_name = :last_name, 
                    institute_name = :institute_name, 
                    program_name = :program_name, 
                    year_level = :year_level,
                    semester = :semester,
                    school_year = :school_year, 
                    status = :status
                WHERE student_id = :student_id");
            $stmt->execute([
                'first_name'     => $first_name,
                'middle_name'    => $middle_name,
                'last_name'      => $last_name,
                'institute_name' => $institute_name,
                'program_name'   => $program_name,
                'year_level'     => $year_level,
                'semester'       => $semester,
                'school_year'    => $school_year, 
                'status'         => $status,
                'student_id'     => $student_id
            ]);
        }
        $success_message = "Student information updated successfully!";
    } 
    // STAFF: Create pending request
    else {
        $request_data = [
            'first_name'     => $first_name,
            'middle_name'    => $middle_name,
            'last_name'      => $last_name,
            'institute_name' => $institute_name,
            'program_name'   => $program_name,
            'year_level'     => $year_level,
            'semester'       => $semester,
            'school_year'    => $school_year,
            'status'         => $status
        ];

        // Include password if provided
        if (!empty($_POST['password'])) {
            $request_data['password_hash'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        }

        $stmt = $pdo->prepare("INSERT INTO pending_requests 
            (action_type, target_table, target_id, request_data, requested_by, status, created_at) 
            VALUES 
            ('update', 'student', :target_id, :request_data, :requested_by, 'pending', NOW())");
        $stmt->execute([
            'target_id'    => $student_id,
            'request_data' => json_encode($request_data),
            'requested_by' => $current_user_id
        ]);

        $success_message = "Student update request submitted! Waiting for admin approval.";
    }
}

// Fetch student data
$stmt = $pdo->prepare("SELECT * FROM student WHERE student_id = :student_id");
$stmt->execute(['student_id' => $student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// FIXED: Use proper redirect
if (!$student) {
    header("Location: " . ($current_user_role === 'admin' ? 'admin_index.php' : 'staff_index.php') . "?page=students");
    exit;
}

// ✅ Check for pending requests for this student by current staff (STAFF ONLY)
$pending_requests = [];
$canEdit = true;

if ($current_user_role === 'staff') {
    $pending_stmt = $pdo->prepare("SELECT * FROM pending_requests 
                                  WHERE target_table = 'student' 
                                  AND target_id = ? 
                                  AND requested_by = ?
                                  AND status = 'pending'");
    $pending_stmt->execute([$student_id, $current_user_id]);
    $pending_requests = $pending_stmt->fetchAll();
    
    // Staff can only edit if they have no pending requests
    $canEdit = empty($pending_requests);
} else {
    // Admin can always edit regardless of pending requests
    $canEdit = true;
}

// ✅ Fetch institutes for dropdown
$institutes = $pdo->query("SELECT institute_name, program_name FROM institute ORDER BY institute_name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $current_user_role === 'admin' ? 'Edit' : 'Request Edit for' ?> Student - <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 30px 20px;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        /* Alert */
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
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid #059669;
        }

        .alert.warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border-left: 4px solid #f59e0b;
        }

        .alert.info {
            background: linear-gradient(135deg, #dbeafe 0%, #93c5fd 100%);
            color: #1e40af;
            border-left: 4px solid #3b82f6;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header Card */
        .page-header {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            margin-bottom: 32px;
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .student-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: white;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .header-info h1 {
            font-size: 28px;
            color: #1f2937;
            margin-bottom: 8px;
        }

        .student-id-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #f3f4f6;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            color: #667eea;
            font-family: 'Courier New', monospace;
        }

        /* ✅ Pending Request Badge */
        .pending-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #fef3c7;
            color: #92400e;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(102, 126, 234, 0.5);
        }

        /* Form Card */
        .form-card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            position: relative;
            overflow: hidden;
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
        }

        .form-section {
            margin-bottom: 40px;
        }

        .form-section:last-child {
            margin-bottom: 0;
        }

        .section-title {
            font-size: 20px;
            color: #1f2937;
            margin-bottom: 24px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f3f4f6;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #667eea;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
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
            color: #667eea;
            font-size: 16px;
        }

        label .required {
            color: #ef4444;
        }

        input[type="text"],
        input[type="number"],
        input[type="password"],
        select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        input:hover, select:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus, select:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            background: #fff;
        }

        input:disabled {
            background: #e5e7eb;
            cursor: not-allowed;
            color: #9ca3af;
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6b7280;
            cursor: pointer;
            padding: 4px;
            transition: color 0.2s;
        }

        .password-toggle:hover {
            color: #667eea;
        }

        .password-hint {
            font-size: 12px;
            color: #6b7280;
            margin-top: 6px;
            font-style: italic;
        }

        .status-toggle {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .status-option {
            position: relative;
        }

        .status-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .status-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 14px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            background: #f9fafb;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 600;
            color: #6b7280;
        }

        .status-option input[type="radio"]:checked + .status-label {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%);
            color: #667eea;
        }

        .status-label:hover {
            border-color: #667eea;
        }

        .button-group {
            display: flex;
            gap: 12px;
            margin-top: 32px;
        }

        .submit-btn {
            flex: 1;
            padding: 16px 32px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.5);
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        .submit-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .cancel-btn {
            flex: 1;
            padding: 16px 32px;
            background: #f3f4f6;
            color: #374151;
            font-size: 16px;
            font-weight: 700;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }

        .cancel-btn:hover {
            background: #e5e7eb;
            border-color: #d1d5db;
            transform: translateY(-2px);
        }

        .info-card {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-left: 4px solid #f59e0b;
            padding: 16px 20px;
            border-radius: 10px;
            margin-bottom: 24px;
            display: flex;
            align-items: start;
            gap: 12px;
        }

        .info-card i {
            color: #d97706;
            font-size: 20px;
            margin-top: 2px;
        }

        .info-card p {
            color: #92400e;
            font-size: 14px;
            line-height: 1.6;
            margin: 0;
        }

        /* Staff Notice */
        .staff-notice {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-left: 4px solid #f59e0b;
            padding: 16px 20px;
            border-radius: 10px;
            margin-bottom: 24px;
            display: flex;
            align-items: start;
            gap: 12px;
        }
        
        .staff-notice i {
            color: #d97706;
            font-size: 20px;
            margin-top: 2px;
        }
        
        .staff-notice p {
            color: #92400e;
            font-size: 14px;
            line-height: 1.6;
            margin: 0;
        }

        /* Pending Warning */
        .pending-warning {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-left: 4px solid #ef4444;
            padding: 16px 20px;
            border-radius: 10px;
            margin-bottom: 24px;
            display: flex;
            align-items: start;
            gap: 12px;
        }
        
        .pending-warning i {
            color: #dc2626;
            font-size: 20px;
            margin-top: 2px;
        }
        
        .pending-warning p {
            color: #991b1b;
            font-size: 14px;
            line-height: 1.6;
            margin: 0;
        }

        /* Semester Badge Styles */
        .semester-badge {
            display: inline-block;
            padding: 6px 12px;
            background: linear-gradient(135deg, #c7d2fe 0%, #a5b4fc 100%);
            color: #3730a3;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        /* ✅ Added School Year Badge Styles */
        .school-year-badge {
            display: inline-block;
            padding: 6px 12px;
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            color: #0369a1;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #bae6fd;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .header-content {
                flex-direction: column;
                align-items: stretch;
            }

            .header-left {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .button-group {
                flex-direction: column;
            }

            .status-toggle {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (isset($success_message)): ?>
            <div class="alert <?= $current_user_role === 'admin' ? '' : 'warning' ?>">
                <i class="fas <?= $current_user_role === 'admin' ? 'fa-check-circle' : 'fa-clock' ?>"></i>
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>

        <div class="page-header">
            <div class="header-content">
                <div class="header-left">
                    <div class="student-avatar">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div class="header-info">
                        <h1><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></h1>
                        <div>
                            <span class="student-id-badge">
                                <i class="fas fa-id-card"></i>
                                <?= htmlspecialchars($student['student_id']) ?>
                            </span>
                            <!-- Only show pending badge for staff users with pending requests -->
                            <?php if ($current_user_role === 'staff' && !$canEdit): ?>
                                <span class="pending-badge">
                                    <i class="fas fa-clock"></i> Pending Changes
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if ($current_user_role === 'staff'): ?>
                            <span style="display: block; margin-top: 8px; color: #f59e0b; font-weight: 600;">
                                <i class="fas fa-clock"></i> Changes require admin approval
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- FIXED: Use proper routing -->
                <a href="<?= $current_user_role === 'admin' ? 'admin_index.php' : 'staff_index.php' ?>?page=students" class="back-btn">
                    <i class="fas fa-arrow-left"></i>
                    Back to Students
                </a>
            </div>
        </div>

        <!-- FIXED: Form action with proper routing -->
        <form class="form-card" method="POST" action="<?= $current_user_role === 'admin' ? 'admin_index.php' : 'staff_index.php' ?>?page=edit_student&id=<?= htmlspecialchars($student_id) ?>">
            <?= csrf_field() ?>
            <?php if ($current_user_role === 'staff'): ?>
                <div class="staff-notice">
                    <i class="fas fa-info-circle"></i>
                    <p>As a staff member, your changes will be submitted for admin approval. The student record will not be updated until an admin approves your request.</p>
                </div>
            <?php endif; ?>

            <!-- Only show pending warning for staff users who cannot edit -->
            <?php if ($current_user_role === 'staff' && !$canEdit): ?>
                <div class="pending-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p><strong>Request Pending:</strong> You have a pending edit request for this student. Please wait for admin approval before making additional changes. You can edit again once your current request is processed.</p>
                </div>
            <?php endif; ?>

            <div class="info-card">
                <i class="fas fa-info-circle"></i>
                <p>
                    <?php if ($current_user_role === 'admin'): ?>
                        Update the student's personal information below. Fields marked with <span style="color: #ef4444;">*</span> are required. School year should be in format like '2024-2025' or '1995-1996'. Leave the password field empty if you don't want to change it.
                    <?php else: ?>
                        Request changes to the student's information. Fields marked with <span style="color: #ef4444;">*</span> are required. Your changes will be submitted for admin approval. Leave the password field empty if you don't want to change it.
                    <?php endif; ?>
                </p>
            </div>

            <!-- Personal Information Section -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-user"></i>
                    Personal Information
                </h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>
                            <i class="fas fa-id-card"></i>
                            Student ID
                        </label>
                        <input type="text" value="<?= htmlspecialchars($student['student_id']) ?>" disabled>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-building"></i>
                            Institute and Program <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <select name="institute_program" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                            <option value="">-- Select Institute & Program --</option>
                            <?php
                            $currentInstitute = '';
                            foreach ($institutes as $inst):
                                if ($currentInstitute !== $inst['institute_name']) {
                                    if ($currentInstitute !== '') {
                                        echo '</optgroup>';
                                    }
                                    echo '<optgroup label="' . htmlspecialchars($inst['institute_name']) . '">';
                                    $currentInstitute = $inst['institute_name'];
                                }

                                $value = $inst['institute_name'] . '|' . $inst['program_name'];
                                $selected = ($student['institute_name'] === $inst['institute_name'] && $student['program_name'] === $inst['program_name']) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= $selected ?>>
                                    <?= htmlspecialchars($inst['program_name'] ?? '(No Program)') ?>
                                </option>
                            <?php
                            endforeach;
                            if ($currentInstitute !== '') {
                                echo '</optgroup>';
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            First Name <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="text" name="first_name" value="<?= htmlspecialchars($student['first_name']) ?>" placeholder="Enter first name" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            Middle Name
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="text" name="middle_name" value="<?= htmlspecialchars($student['middle_name']) ?>" placeholder="Enter middle name" <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            Last Name <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="text" name="last_name" value="<?= htmlspecialchars($student['last_name']) ?>" placeholder="Enter last name" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-graduation-cap"></i>
                            Year Level <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="number" name="year_level" value="<?= htmlspecialchars($student['year_level']) ?>" min="1" max="6" placeholder="1-6" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-calendar-alt"></i>
                            Semester <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <select name="semester" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                            <option value="1st" <?= $student['semester'] === '1st' ? 'selected' : '' ?>>1st Semester</option>
                            <option value="2nd" <?= $student['semester'] === '2nd' ? 'selected' : '' ?>>2nd Semester</option>
                        </select>
                    </div>

                    <!-- ✅ Added School Year Field -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-calendar"></i>
                            School Year <span class="required">*</span>
                        </label>
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="text" name="school_year" value="<?= htmlspecialchars($student['school_year'] ?? '') ?>" placeholder="e.g., 2024-2025 or 1995-1996" required <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                    </div>
                </div>
            </div>

            <!-- Account Status Section -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-toggle-on"></i>
                    Account Status
                </h3>
                <div class="form-group">
                    <label>
                        <i class="fas fa-user-check"></i>
                        Status <span class="required">*</span>
                    </label>
                    <div class="status-toggle">
                        <div class="status-option">
                            <!-- Only disable form for staff users with pending requests -->
                            <input type="radio" id="status_active" name="status" value="active" 
                                <?= $student['status'] === 'active' ? 'checked' : '' ?> <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                            <label for="status_active" class="status-label">
                                <i class="fas fa-check-circle"></i>
                                Active
                            </label>
                        </div>
                        <div class="status-option">
                            <!-- Only disable form for staff users with pending requests -->
                            <input type="radio" id="status_inactive" name="status" value="inactive" 
                                <?= $student['status'] === 'inactive' ? 'checked' : '' ?> <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                            <label for="status_inactive" class="status-label">
                                <i class="fas fa-times-circle"></i>
                                Inactive
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Security Section -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-lock"></i>
                    Security
                </h3>
                <div class="form-group full-width">
                    <label>
                        <i class="fas fa-key"></i>
                        New Password
                    </label>
                    <div class="password-wrapper">
                        <!-- Only disable form for staff users with pending requests -->
                        <input type="password" id="password" name="password" placeholder="Leave empty to keep current password" <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>>
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                    <p class="password-hint">Only fill this field if you want to change the student's password.</p>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="button-group">
                <!-- FIXED: Use proper routing -->
                <a href="<?= $current_user_role === 'admin' ? 'admin_index.php' : 'staff_index.php' ?>?page=students" class="cancel-btn">
                    <i class="fas fa-times"></i>
                    Cancel
                </a>
                <!-- Only disable submit button for staff users with pending requests -->
                <button type="submit" name="update_student" class="submit-btn" 
                        <?= ($current_user_role === 'staff' && !$canEdit) ? 'disabled' : '' ?>
                        <?= ($current_user_role === 'staff' && !$canEdit) ? 'onclick="return false;"' : '' ?>>
                    <i class="fas <?= $current_user_role === 'admin' ? 'fa-save' : 'fa-paper-plane' ?>"></i>
                    <?= $current_user_role === 'admin' ? 'Save Changes' : 
                         (($current_user_role === 'staff' && !$canEdit) ? 'Request Pending...' : 'Submit for Approval') ?>
                </button>
            </div>
        </form>
    </div>

    <script>
        // Password toggle
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Confirm before leaving with unsaved changes
        let formChanged = false;
        const formInputs = document.querySelectorAll('input, select, textarea');
        
        formInputs.forEach(input => {
            input.addEventListener('change', () => {
                formChanged = true;
            });
        });

        window.addEventListener('beforeunload', (e) => {
            if (formChanged) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        document.querySelector('form').addEventListener('submit', () => {
            formChanged = false;
        });
    </script>
</body>
</html>
