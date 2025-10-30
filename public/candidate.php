<?php

require_once __DIR__ . '/../config/connect.php';

// Initialize variables
$editing_candidate = null;

// Fetch data
$students = $pdo->query("SELECT student_id, first_name, middle_name, last_name FROM student ORDER BY last_name")->fetchAll();
$positions = $pdo->query("SELECT position_id, position_name FROM positions ORDER BY position_name")->fetchAll();
$parties = $pdo->query("SELECT party_id, party_name FROM party ORDER BY party_name")->fetchAll();
$elections = $pdo->query("SELECT election_id, name, start_at, end_at FROM election ORDER BY start_at DESC")->fetchAll();

$defaultPhoto = '/uploads/default.png';

// 🔹 Handle Promote or Edit Candidate
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Initialize photo_url based on context
    if (isset($_POST['edit_candidate']) && !empty($_POST['current_photo'])) {
        $photo_url = $_POST['current_photo']; // Use current photo when editing
    } else {
        $photo_url = $defaultPhoto; // Use default only for new candidates
    }

    // Handle file upload only if a new file was selected
    if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        // ✅ Adjusted to save into /public/uploads/
        $targetDir = __DIR__ . '/../public/uploads/';

        // Ensure the folder exists
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $fileName = time() . '_' . basename($_FILES['photo']['name']);
        $targetFilePath = $targetDir . $fileName;
        $fileType = strtolower(pathinfo($targetFilePath, PATHINFO_EXTENSION));
        $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (in_array($fileType, $allowedTypes)) {
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetFilePath)) {
                // ✅ Use web-accessible URL path
                $photo_url = '/uploads/' . $fileName;
            } else {
                echo "<script>alert('Failed to move uploaded file. Check folder permissions.'); window.history.back();</script>";
                exit;
            }
        } else {
            echo "<script>alert('Invalid file type. Allowed: JPG, JPEG, PNG, GIF, WEBP.'); window.history.back();</script>";
            exit;
        }
    }
    // If no new file is uploaded during edit, $photo_url already contains the current_photo
    // If no new file is uploaded during promote, $photo_url already contains the default

    $student_id = $_POST['student_id'];
    $position_id = $_POST['position_id'];
    $party_id = $_POST['party_id'];
    $election_id = $_POST['election_id'];
    $platform_text = $_POST['platform_text'];
    $approved = isset($_POST['approved']) ? 1 : 0;

    if (isset($_POST['promote'])) {
        $stmt = $pdo->prepare("INSERT INTO candidate (student_id, position_id, party_id, election_id, platform_text, photo_url, approved)
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$student_id, $position_id, $party_id, $election_id, $platform_text, $photo_url, $approved]);
        echo "<script>alert('Candidate successfully promoted!'); window.location='?page=candidates';</script>";
        exit;
    }

    if (isset($_POST['edit_candidate'])) {
        $candidate_id = $_POST['candidate_id'];
        $stmt = $pdo->prepare("UPDATE candidate 
                               SET student_id=?, position_id=?, party_id=?, election_id=?, platform_text=?, photo_url=?, approved=? 
                               WHERE candidate_id=?");
        $stmt->execute([$student_id, $position_id, $party_id, $election_id, $platform_text, $photo_url, $approved, $candidate_id]);
        echo "<script>alert('Candidate updated successfully!'); window.location='?page=candidates';</script>";
        exit;
    }
}

// 🔹 Edit handler
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM candidate WHERE candidate_id=?");
    $stmt->execute([$_GET['edit']]);
    $editing_candidate = $stmt->fetch();
}

// 🔹 Delete handler
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM candidate WHERE candidate_id=?");
    $stmt->execute([$_GET['delete']]);
    echo "<script>alert('Candidate deleted successfully!'); window.location='?page=candidates';</script>";
    exit;
}

// 🔹 Toggle approval
if (isset($_GET['toggle_approval'])) {
    $id = $_GET['toggle_approval'];
    $pdo->query("UPDATE candidate SET approved = IF(approved = 1, 0, 1) WHERE candidate_id = $id");
    echo "<script>window.location='?page=candidates';</script>";
    exit;
}

// 🔹 Fetch all candidates
$candidates = $pdo->query("SELECT c.*, s.first_name, s.middle_name, s.last_name, 
                                  p.position_name, pr.party_name, e.name AS election_name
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
        <a href="admin_index.php?page=home" class="back-btn">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>

    <div class="main-content">
        <form class="form-card" method="POST" enctype="multipart/form-data">
            <h2>
                <i class="fas fa-<?= $editing_candidate ? 'edit' : 'user-plus' ?>"></i>
                <?= $editing_candidate ? 'Edit Candidate' : 'Promote Student to Candidate' ?>
            </h2>

            <?php if ($editing_candidate): ?>
                <input type="hidden" name="candidate_id" value="<?= $editing_candidate['candidate_id'] ?>">
                <input type="hidden" name="current_photo" value="<?= $editing_candidate['photo_url'] ?>">

                <div class="current-photo">
                    <img src="<?= htmlspecialchars($editing_candidate['photo_url'] ?: '../uploads/default.png') ?>" alt="Current Photo">
                    <p>Current Photo</p>
                </div>
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Student</label>
                    <select name="student_id" required>
                        <option value="">-- Choose Student --</option>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= $s['student_id'] ?>" 
                                <?= ($editing_candidate && $editing_candidate['student_id'] == $s['student_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['last_name'] . ", " . $s['first_name'] . " " . $s['middle_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-vote-yea"></i> Election</label>
                    <select name="election_id" required>
                        <option value="">-- Choose Election --</option>
                        <?php foreach ($elections as $e): ?>
                            <option value="<?= $e['election_id'] ?>"
                                <?= ($editing_candidate && $editing_candidate['election_id'] == $e['election_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($e['name']) ?> 
                                (<?= date('M j, Y', strtotime($e['start_at'])) ?> - <?= date('M j, Y', strtotime($e['end_at'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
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
                    <button type="submit" name="edit_candidate" class="submit-btn">
                        <i class="fas fa-save"></i>
                        Update Candidate
                    </button>
                    <a href="?page=candidates" class="cancel-btn">
                        <i class="fas fa-times"></i>
                        Cancel Edit
                    </a>
                <?php else: ?>
                    <button type="submit" name="promote" class="submit-btn">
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
                    <?php $photo_path = $c['photo_url'] ?: '../uploads/default.png'; ?>
                    <div class="candidate-item">
                        <img class="cand-photo" src="<?= htmlspecialchars($photo_path) ?>" alt="Candidate Photo" onerror="this.src='../uploads/default.png'">
                        <div class="cand-info">
                            <h4><?= htmlspecialchars($c['last_name'] . ", " . $c['first_name']) ?></h4>
                            <p>
                                <strong>Position:</strong> <?= htmlspecialchars($c['position_name']) ?> · 
                                <strong>Party:</strong> <?= htmlspecialchars($c['party_name']) ?> · 
                                <strong>Election:</strong> <?= htmlspecialchars($c['election_name']) ?>
                            </p>
                            <p><?= nl2br(htmlspecialchars($c['platform_text'])) ?></p>
                        </div>
                        <a href="?page=candidates&toggle_approval=<?= $c['candidate_id'] ?>" class="badge <?= $c['approved'] ? 'approved' : 'pending' ?>">
                            <i class="fas fa-<?= $c['approved'] ? 'check-circle' : 'clock' ?>"></i>
                            <?= $c['approved'] ? 'Approved' : 'Pending' ?>
                        </a>
                        <div class="action-buttons">
                            <a href="?page=candidates&edit=<?= $c['candidate_id'] ?>" class="action-btn edit">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <a href="?page=candidates&delete=<?= $c['candidate_id'] ?>" 
                            onclick="return confirm('Are you sure you want to delete this candidate?')" 
                            class="action-btn delete">
                                <i class="fas fa-trash"></i> Delete
                            </a>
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
</script>
</body>
</html>