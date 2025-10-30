<?php
require_once __DIR__ . '/../config/connect.php';

// ✅ Initialize variables to avoid "undefined" warnings
$institute_name = '';
$program_name = '';

// Handle Add Student form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $student_id   = $_POST['student_id'] ?? '';
    $first_name   = $_POST['first_name'] ?? '';
    $middle_name  = $_POST['middle_name'] ?? '';
    $last_name    = $_POST['last_name'] ?? '';
    $year_level   = $_POST['year_level'] ?? '';
    $semester     = $_POST['semester'] ?? '1st';
    $school_year  = $_POST['school_year'] ?? ''; // ✅ Added school year
    $password     = password_hash($_POST['password'] ?? '', PASSWORD_DEFAULT);

    // ✅ Extract institute_name and program_name from combined dropdown
    $combo = explode('|', $_POST['institute_program'] ?? '');
    $institute_name = $combo[0] ?? '';
    $program_name   = $combo[1] ?? '';

    // ✅ Validate dropdown selection
    if (empty($institute_name) || empty($program_name)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Please select a valid institute and program.</div>";
    } else {
        // Check for duplicate student_id
        $check = $pdo->prepare("SELECT COUNT(*) FROM student WHERE student_id = :id");
        $check->execute(['id' => $student_id]);

        if ($check->fetchColumn() > 0) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Student ID already exists. Please use a unique ID.</div>";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO student 
                    (student_id, first_name, middle_name, last_name, institute_name, program_name, year_level, semester, school_year, password_hash, status) 
                    VALUES 
                    (:student_id, :first_name, :middle_name, :last_name, :institute_name, :program_name, :year_level, :semester, :school_year, :password_hash, 'active')"); // ✅ Added school_year
                $stmt->execute([
                    'student_id'     => $student_id,
                    'first_name'     => $first_name,
                    'middle_name'    => $middle_name,
                    'last_name'      => $last_name,
                    'institute_name' => $institute_name,
                    'program_name'   => $program_name,
                    'year_level'     => $year_level,
                    'semester'       => $semester,
                    'school_year'    => $school_year, // ✅ Added school_year
                    'password_hash'  => $password
                ]);
                echo "<div class='alert success'><i class='fas fa-check-circle'></i> Student added successfully!</div>";
            } catch (PDOException $e) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-triangle'></i> Error: " . $e->getMessage() . "</div>";
            }
        }
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM student WHERE student_id = :id");
    $stmt->execute(['id' => $id]);
    echo "<div class='alert danger'><i class='fas fa-trash'></i> Student deleted successfully!</div>";
}

// ✅ Fetch institutes for dropdown (no need for institute_id anymore)
$institutes = $pdo->query("SELECT institute_name, program_name FROM institute ORDER BY institute_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// ✅ Fetch students (no join needed) - ✅ Added semester and school_year
$stmt = $pdo->query("SELECT student_id, first_name, middle_name, last_name, institute_name, program_name, year_level, semester, school_year 
                     FROM student
                     ORDER BY last_name ASC, first_name ASC");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count unique institutes for stats
$uniqueInstitutes = array_unique(array_column($institutes, 'institute_name'));

// Generate school year distribution for report - filter out NULL values
$school_years = array_column($students, 'school_year');
$school_year_distribution = [];
foreach ($school_years as $year) {
    if ($year !== null && $year !== '') {
        if (isset($school_year_distribution[$year])) {
            $school_year_distribution[$year]++;
        } else {
            $school_year_distribution[$year] = 1;
        }
    }
}

// Generate statistics for report
$stats = [
    'total_students' => count($students),
    'institutes_count' => count($uniqueInstitutes),
    'programs_count' => count($institutes),
    'year_levels' => array_count_values(array_column($students, 'year_level')),
    'school_years' => $school_year_distribution, // ✅ Added school year distribution
    'institute_distribution' => array_count_values(array_column($students, 'institute_name')),
    'program_distribution' => array_count_values(array_column($students, 'program_name'))
];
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

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header - Connected to Sidebar */
        .page-header {
            background: #0f766e;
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

        /* Print Button */
        .print-btn {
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

        .print-btn:hover {
            background: rgba(255,255,255,0.25);
            transform: translateY(-1px);
        }

        .header-actions {
            display: flex;
            gap: 12px;
            align-items: center;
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
            border-left: 4px solid #0f766e;
        }

        .form-card h2 {
            font-size: 20px;
            color: #0f766e;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-card h2 i {
            color: #0f766e;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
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
            color: #0f766e;
            font-size: 16px;
        }

        input[type="text"],
        input[type="number"],
        input[type="password"],
        select {
            width: 100%;
            padding: 12px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        input:hover, select:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus, select:focus {
            border-color: #0f766e;
            outline: none;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.1);
            background: #fff;
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 14px;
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
            color: #0f766e;
        }

        .submit-btn {
            width: 100%;
            padding: 14px 28px;
            background: #0f766e;
            color: white;
            font-size: 15px;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .submit-btn:hover {
            background: #115e59;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(15, 118, 110, 0.3);
        }

        /* Table Section */
        .table-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .table-header {
            padding: 20px 24px;
            background: #0f766e;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .table-title {
            font-size: 18px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-controls {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .search-box {
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
        }

        #searchInput {
            padding: 8px 12px 8px 36px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            width: 220px;
            background: white;
        }

        #filterInstitute {
            padding: 8px 12px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            cursor: pointer;
        }

        /* ✅ Added School Year Filter */
        #filterSchoolYear {
            padding: 8px 12px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            cursor: pointer;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f9fafb;
            border-bottom: 2px solid #e5e7eb;
        }

        thead th {
            padding: 14px 20px;
            text-align: left;
            font-size: 12px;
            font-weight: 600;
            color: #374151;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody td {
            padding: 16px 20px;
            border-bottom: 1px solid #f3f4f6;
            font-size: 14px;
            color: #374151;
        }

        tbody tr {
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: #f0fdfa;
        }

        .student-name {
            font-weight: 600;
            color: #111827;
        }

        .student-id {
            font-family: 'Courier New', monospace;
            background: #f0fdfa;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 13px;
            color: #0f766e;
            font-weight: 600;
        }

        .program-badge {
            display: inline-block;
            padding: 6px 12px;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #99f6e4;
        }

        .year-badge {
            display: inline-block;
            padding: 6px 12px;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }

        /* ✅ Added semester badge styling */
        .semester-badge {
            display: inline-block;
            padding: 6px 12px;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }

        /* ✅ Added school year badge styling */
        .school-year-badge {
            display: inline-block;
            padding: 6px 12px;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #99f6e4;
        }

        .actions {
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
            border: 1px solid transparent;
        }

        .action-btn.edit {
            background: #f0fdfa;
            color: #0f766e;
            border-color: #99f6e4;
        }

        .action-btn.edit:hover {
            background: #ccfbf1;
            transform: translateY(-1px);
        }

        .action-btn.delete {
            background: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.3s ease;
            border-left: 4px solid #0f766e;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.12);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            background: #0f766e;
            color: white;
        }

        .stat-content h3 {
            font-size: 24px;
            color: #0f766e;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .stat-content p {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
        }

        /* Enhanced Print Styles */
        @media print {
            /* Remove browser headers and footers */
            @page {
                margin: 0.5in;
                size: letter;
            }
            
            /* Hide the admin header and sidebar during printing */
            .header,
            .sidebar {
                display: none !important;
            }
            
            /* Hide title element to prevent browser from showing it */
            title {
                display: none !important;
            }
            
            /* Adjust content for full width printing */
            .content {
                margin-left: 0 !important;
                padding: 0 !important;
                width: 100% !important;
            }
            
            body {
                background: white !important;
                padding: 15px !important;
                font-family: 'Georgia', 'Times New Roman', serif;
                line-height: 1.4;
                color: #000;
                font-size: 12px;
                margin: 0 !important;
            }
            
            .container {
                max-width: none !important;
                margin: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
            
            .page-header,
            .stats-grid,
            .form-card,
            .table-header .table-controls,
            .actions,
            .back-btn,
            .print-btn,
            .no-print {
                display: none !important;
            }
            
            .table-section {
                box-shadow: none !important;
                border-radius: 0 !important;
                border: none !important;
                margin-top: 0 !important;
            }
            
            /* Enhanced Report Header */
            .report-header {
                display: block !important;
                text-align: center;
                margin-bottom: 25px;
                padding: 20px 0;
                border-bottom: 2px solid #333;
                page-break-after: avoid;
            }
            
            .report-title {
                font-size: 22px;
                font-weight: bold;
                margin-bottom: 8px;
                color: #000;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
            
            .report-summary {
                margin: 20px 0;
                padding: 15px;
                background: #f8f8f8;
                border: 1px solid #ddd;
                border-radius: 4px;
                page-break-after: avoid;
            }
            
            .summary-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 15px;
                margin-top: 10px;
            }
            
            .summary-item {
                padding: 8px;
                background: white;
                border-left: 3px solid #0f766e;
            }
            
            .summary-item h4 {
                font-size: 11px;
                color: #666;
                margin-bottom: 5px;
                text-transform: uppercase;
            }
            
            .summary-item .value {
                font-size: 14px;
                font-weight: bold;
                color: #000;
            }
            
            .year-distribution {
                margin-top: 10px;
            }
            
            .year-distribution h4 {
                font-size: 11px;
                color: #666;
                margin-bottom: 8px;
                text-transform: uppercase;
            }
            
            .year-stats {
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
            }
            
            .year-stat {
                padding: 5px 10px;
                background: #f0f0f0;
                border-radius: 3px;
                font-size: 10px;
            }
            
            /* Enhanced Table Styles for Print */
            table {
                width: 100% !important;
                border: 1px solid #333 !important;
                border-collapse: collapse;
                margin-top: 15px;
                page-break-inside: auto;
            }
            
            thead {
                display: table-header-group;
                background: #f0f0f0 !important;
            }
            
            th, td {
                padding: 8px 10px !important;
                border: 1px solid #ddd !important;
                color: #000 !important;
                font-size: 11px;
                text-align: left;
            }
            
            th {
                background: #e0e0e0 !important;
                color: #000 !important;
                font-weight: bold;
                border-bottom: 2px solid #333 !important;
            }
            
            tbody tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
            
            tbody tr:nth-child(even) {
                background: #f9f9f9 !important;
            }
            
            .student-id,
            .program-badge,
            .year-badge,
            .semester-badge,
            .school-year-badge {
                background: none !important;
                color: #000 !important;
                padding: 0 !important;
                font-weight: normal;
            }
            
            .student-name {
                font-weight: normal !important;
                color: #000 !important;
            }
            
            /* Page breaks */
            .page-break {
                page-break-before: always;
            }
            
            /* Footer */
            .report-footer {
                margin-top: 20px;
                padding-top: 10px;
                border-top: 1px solid #ddd;
                font-size: 10px;
                color: #666;
                text-align: center;
            }
        }

        /* Enhanced Report Header (Hidden by default) */
        .report-header {
            display: none;
        }

        .report-footer {
            display: none;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .header-actions {
                flex-direction: column;
                width: 100%;
            }

            .print-btn,
            .back-btn {
                width: 100%;
                justify-content: center;
            }

            .table-header {
                flex-direction: column;
                align-items: stretch;
            }

            .table-controls {
                flex-direction: column;
            }

            #searchInput,
            #filterInstitute,
            #filterSchoolYear {
                width: 100%;
            }

            .actions {
                flex-direction: column;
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
            <h1><i class="fas fa-user-graduate"></i> Student Management</h1>
            <div class="header-actions">
                <button class="print-btn" onclick="generateReport()">
                    <i class="fas fa-print"></i> Print Student Report
                </button>
                <a href="admin_index.php?page=home" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <div class="main-content">
            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= count($students) ?></h3>
                        <p>Total Students</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= count($uniqueInstitutes) ?></h3>
                        <p>Institutes</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-book"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?= count($institutes) ?></h3>
                        <p>Programs</p>
                    </div>
                </div>
            </div>

            <!-- Add Student Form -->
            <form class="form-card" method="POST">
                <h2><i class="fas fa-user-plus"></i> Add New Student</h2>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label><i class="fas fa-id-card"></i> Student ID</label>
                        <input type="text" name="student_id" placeholder="Enter student ID" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-building"></i> Institute & Program</label>
                        <select name="institute_program" required>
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
                            ?>
                                <option value="<?= htmlspecialchars($inst['institute_name']) ?>|<?= htmlspecialchars($inst['program_name'] ?? '') ?>">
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
                        <label><i class="fas fa-user"></i> First Name</label>
                        <input type="text" name="first_name" placeholder="Enter first name" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Middle Name</label>
                        <input type="text" name="middle_name" placeholder="Enter middle name (optional)">
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Last Name</label>
                        <input type="text" name="last_name" placeholder="Enter last name" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-graduation-cap"></i> Year Level</label>
                        <input type="number" name="year_level" min="1" max="6" placeholder="1-6" required>
                    </div>

                    <!-- ✅ Added Semester Dropdown -->
                    <div class="form-group">
                        <label><i class="fas fa-calendar-alt"></i> Semester</label>
                        <select name="semester" required>
                            <option value="1st">1st Semester</option>
                            <option value="2nd">2nd Semester</option>
                        </select>
                    </div>

                    <!-- ✅ Added School Year Input -->
                    <div class="form-group">
                        <label><i class="fas fa-calendar"></i> School Year</label>
                        <input type="text" name="school_year" placeholder="e.g., 2024-2025 or 1995-1996" required>
                    </div>

                    <div class="form-group full-width">
                        <label><i class="fas fa-lock"></i> Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" placeholder="Enter password" required>
                            <button type="button" class="password-toggle" onclick="togglePassword()">
                                <i class="fas fa-eye" id="toggleIcon"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="submit" name="add_student" class="submit-btn">
                    <i class="fas fa-user-plus"></i>
                    Add Student
                </button>
            </form>

            <!-- Students Table -->
            <div class="table-section">
                <div class="table-header">
                    <div class="table-title">
                        <i class="fas fa-list"></i>
                        Students
                    </div>
                    <div class="table-controls">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" id="searchInput" placeholder="Search by name...">
                        </div>
                        <select id="filterInstitute">
                            <option value="">All Institutes</option>
                            <?php 
                            $displayedInstitutes = [];
                            foreach ($institutes as $inst): 
                                if (!in_array($inst['institute_name'], $displayedInstitutes)):
                                    $displayedInstitutes[] = $inst['institute_name'];
                            ?>
                                <option value="<?= htmlspecialchars($inst['institute_name']) ?>">
                                    <?= htmlspecialchars($inst['institute_name']) ?>
                                </option>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </select>
                        <!-- ✅ Added School Year Filter -->
                        <select id="filterSchoolYear">
                            <option value="">All School Years</option>
                            <?php 
                            $uniqueSchoolYears = array_unique(array_column($students, 'school_year'));
                            sort($uniqueSchoolYears);
                            foreach ($uniqueSchoolYears as $year): 
                                if (!empty($year)):
                            ?>
                                <option value="<?= htmlspecialchars($year) ?>">
                                    <?= htmlspecialchars($year) ?>
                                </option>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </select>
                    </div>
                </div>

                <div class="table-wrapper">
                    <!-- Enhanced Report Header (Hidden until print) -->
                    <div class="report-header" id="reportHeader">
                        <div class="report-title">STUDENT REGISTRATION REPORT</div>
                        
                        <div class="report-summary">
                            <h3 style="margin: 0 0 15px 0; font-size: 14px; color: #000;">EXECUTIVE SUMMARY</h3>
                            
                            <div class="summary-grid">
                                <div class="summary-item">
                                    <h4>Total Students</h4>
                                    <div class="value"><?= $stats['total_students'] ?></div>
                                </div>
                                <div class="summary-item">
                                    <h4>Institutes</h4>
                                    <div class="value"><?= $stats['institutes_count'] ?></div>
                                </div>
                                <div class="summary-item">
                                    <h4>Programs</h4>
                                    <div class="value"><?= $stats['programs_count'] ?></div>
                                </div>
                                <div class="summary-item">
                                    <h4>Active Records</h4>
                                    <div class="value"><?= $stats['total_students'] ?></div>
                                </div>
                            </div>
                            
                            <div class="year-distribution">
                                <h4>Year Level Distribution</h4>
                                <div class="year-stats">
                                    <?php 
                                    ksort($stats['year_levels']);
                                    foreach($stats['year_levels'] as $year => $count): 
                                    ?>
                                        <div class="year-stat">
                                            Year <?= $year ?>: <?= $count ?> students
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- ✅ Added School Year Distribution -->
                            <div class="year-distribution">
                                <h4>School Year Distribution</h4>
                                <div class="year-stats">
                                    <?php 
                                    ksort($stats['school_years']);
                                    foreach($stats['school_years'] as $year => $count): 
                                    ?>
                                        <div class="year-stat">
                                            <?= $year ?>: <?= $count ?> students
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <table id="studentsTable">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Institute</th>
                                <th>Program</th>
                                <th>Year Level</th>
                                <th>Semester</th> <!-- ✅ Added Semester Column -->
                                <th>School Year</th> <!-- ✅ Added School Year Column -->
                                <th class="no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr>
                                    <td colspan="8"> <!-- ✅ Updated colspan to 8 -->
                                        <div class="empty-state">
                                            <i class="fas fa-user-graduate"></i>
                                            <p>No students registered yet.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                            <?php foreach ($students as $s): ?>
                                    <tr>
                                        <td><span class="student-id"><?= htmlspecialchars($s['student_id'] ?? '') ?></span></td>
                                        <td><span class="student-name"><?= htmlspecialchars(($s['last_name'] ?? '') . ", " . ($s['first_name'] ?? '') . " " . ($s['middle_name'] ?? '')) ?></span></td>
                                        <td><?= htmlspecialchars($s['institute_name'] ?? '') ?></td>
                                        <td><span class="program-badge"><?= htmlspecialchars($s['program_name'] ?? '') ?></span></td>
                                        <td><span class="year-badge">Year <?= htmlspecialchars($s['year_level'] ?? '') ?></span></td>
                                        <td><span class="semester-badge"><?= htmlspecialchars($s['semester'] ?? '1st') ?> Sem</span></td> <!-- ✅ Added Semester Cell -->
                                        <td><span class="school-year-badge"><?= htmlspecialchars($s['school_year'] ?? '') ?></span></td> <!-- ✅ Added School Year Cell -->
                                        <td class="actions no-print">
                                            <a href="edit_student.php?id=<?= urlencode($s['student_id'] ?? '') ?>" class="action-btn edit">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="?page=students&delete=<?= urlencode($s['student_id'] ?? '') ?>"
                                            onclick="return confirm('Are you sure you want to delete this student?')"
                                            class="action-btn delete">
                                                <i class="fas fa-trash"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <!-- Report Footer -->
                    <div class="report-footer" id="reportFooter">
                        <p>Student Registration Report - Page 1 of 1 | Confidential Document</p>
                    </div>
                </div>
            </div>
        </div>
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

        // Live search and filter
        const searchInput = document.getElementById('searchInput');
        const filterInstitute = document.getElementById('filterInstitute');
        const filterSchoolYear = document.getElementById('filterSchoolYear');
        const table = document.getElementById('studentsTable').getElementsByTagName('tbody')[0];

        function filterTable() {
            const search = searchInput.value.toLowerCase();
            const instituteFilter = filterInstitute.value.toLowerCase();
            const schoolYearFilter = filterSchoolYear.value.toLowerCase();

            for (let row of table.rows) {
                if (row.cells.length < 8) continue; // ✅ Updated to 8 columns
                
                const name = row.cells[1].textContent.toLowerCase();
                const institute = row.cells[2].textContent.toLowerCase();
                const schoolYear = row.cells[6].textContent.toLowerCase(); // ✅ Added school year filter

                const matchesSearch = name.includes(search);
                const matchesInstitute = instituteFilter === "" || institute.includes(instituteFilter);
                const matchesSchoolYear = schoolYearFilter === "" || schoolYear.includes(schoolYearFilter);

                row.style.display = (matchesSearch && matchesInstitute && matchesSchoolYear) ? "" : "none";
            }
        }

        searchInput.addEventListener('keyup', filterTable);
        filterInstitute.addEventListener('change', filterTable);
        filterSchoolYear.addEventListener('change', filterTable);

        // Enhanced Print Report Function
        function generateReport() {
            // Store original title
            const originalTitle = document.title;
            
            // Remove the title for printing
            document.title = "Student Report";
            
            // Show report header and footer for printing
            document.getElementById('reportHeader').style.display = 'block';
            document.getElementById('reportFooter').style.display = 'block';
            
            // Add page break class to every 20th row for better pagination
            const rows = document.querySelectorAll('#studentsTable tbody tr');
            rows.forEach((row, index) => {
                if (index > 0 && index % 20 === 0) {
                    row.classList.add('page-break');
                }
            });
            
            // Print the page
            window.print();
            
            // Restore original title
            document.title = originalTitle;
            
            // Hide report header and footer after printing
            setTimeout(() => {
                document.getElementById('reportHeader').style.display = 'none';
                document.getElementById('reportFooter').style.display = 'none';
                
                // Remove page break classes
                rows.forEach(row => {
                    row.classList.remove('page-break');
                });
            }, 500);
        }

        // Add no-print class to action column header
        document.addEventListener('DOMContentLoaded', function() {
            const headers = document.querySelectorAll('thead th');
            headers[7].classList.add('no-print'); // ✅ Updated to 7th column (actions)
        });
    </script>
</body>
</html>