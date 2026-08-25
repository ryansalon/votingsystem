<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

// Fetch all institutes and programs
$institutes = $pdo->query("SELECT * FROM institute ORDER BY institute_name ASC, program_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Group programs by institute for better organization
$instituteGroups = [];
foreach ($institutes as $inst) {
    $instituteName = $inst['institute_name'];
    if (!isset($instituteGroups[$instituteName])) {
        $instituteGroups[$instituteName] = [];
    }
    $instituteGroups[$instituteName][] = $inst['program_name'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Institutes & Programs List</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #ffffff;
            min-height: 100vh;
        }

        .page-header {
            margin-bottom: 32px;
            animation: fadeInDown 0.6s ease;
        }

        .page-header h1 {
            font-size: 32px;
            color: #1e293b;
            font-weight: 700;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header p {
            font-size: 16px;
            color: #64748b;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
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

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #0f766e, #14b8a6);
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
            background: linear-gradient(135deg, #0f766e, #14b8a6);
            box-shadow: 0 8px 16px rgba(15, 118, 110, 0.3);
        }

        .table-section {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            margin-bottom: 32px;
            animation: fadeInUp 0.6s ease 0.4s both;
            border: 1px solid #e2e8f0;
        }

        .table-header {
            padding: 28px;
            border-bottom: 1px solid #e2e8f0;
        }

        .table-title {
            font-size: 20px;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-title i {
            color: #0f766e;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f8fafc;
        }

        thead th {
            padding: 16px 28px;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e2e8f0;
        }

        tbody td {
            padding: 20px 28px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 15px;
            color: #475569;
        }

        tbody tr {
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        .institute-name {
            font-weight: 600;
            color: #0f766e;
            font-size: 16px;
        }

        .program-badge {
            display: inline-block;
            padding: 8px 14px;
            background: linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%);
            color: #0f766e;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #99f6e4;
            margin: 4px;
            transition: all 0.2s ease;
        }

        .program-badge:hover {
            background: linear-gradient(135deg, #ccfbf1 0%, #99f6e4 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(15, 118, 110, 0.2);
        }

        .empty-state {
            padding: 80px 20px;
            text-align: center;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
            color: #cbd5e1;
        }

        .empty-state p {
            font-size: 16px;
            color: #64748b;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .page-header h1 { font-size: 24px; }
            .stats-grid { grid-template-columns: 1fr; }
            thead th, tbody td { padding: 12px 16px; }
        }
    </style>
</head>
<body>
    <div class="page-header">
        <h1><i class="fas fa-university"></i> Institutes & Programs</h1>
        <p>Manage academic institutes and their programs</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-info">
                <h3>Total Institutes</h3>
                <p><?= count($instituteGroups) ?></p>
            </div>
            <div class="stat-icon">
                <i class="fas fa-building"></i>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <h3>Total Programs</h3>
                <p><?= count($institutes) ?></p>
            </div>
            <div class="stat-icon">
                <i class="fas fa-book"></i>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <h3>Avg per Institute</h3>
                <p><?= count($instituteGroups) > 0 ? round(count($institutes) / count($instituteGroups), 1) : 0 ?></p>
            </div>
            <div class="stat-icon">
                <i class="fas fa-chart-pie"></i>
            </div>
        </div>
    </div>

    <!-- Institutes & Programs Table -->
    <div class="table-section">
        <div class="table-header">
            <div class="table-title">
                <i class="fas fa-list"></i>
                Institutes & Programs Directory
            </div>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Institute Name</th>
                        <th>Programs Offered</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($instituteGroups)): ?>
                        <tr>
                            <td colspan="2">
                                <div class="empty-state">
                                    <i class="fas fa-university"></i>
                                    <p>No institutes and programs found.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($instituteGroups as $instituteName => $programs): ?>
                            <tr>
                                <td class="institute-name"><?= htmlspecialchars($instituteName) ?></td>
                                <td>
                                    <?php foreach ($programs as $program): ?>
                                        <span class="program-badge"><?= htmlspecialchars($program) ?></span>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>