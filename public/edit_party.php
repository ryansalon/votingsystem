<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/requests.php';
require_role(['admin', 'staff']);

$current_user_role = $_SESSION['role'] ?? null;
$current_user_id = $current_user_role === 'admin'
    ? ($_SESSION['admin_id'] ?? null)
    : ($_SESSION['staff_id'] ?? null);
$partiesListUrl = app_url(($current_user_role === 'admin' ? 'admin/admin_index.php' : 'staff_index.php') . '?page=parties');

// Handle Edit Party form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_party'])) {
    verify_csrf();
    $party_id = (int)$_POST['party_id'];
    $name = trim((string)$_POST['party_name']);
    $acronym = trim((string)$_POST['acronym']);
    $platform_text = trim((string)$_POST['platform_text']);

    try {
        if ($current_user_role === 'staff') {
            submit_pending_request($pdo, 'update', 'party', $party_id, [
                'party_name' => $name,
                'acronym' => $acronym,
                'platform_text' => $platform_text,
            ], $current_user_id);
            echo "<div class='alert success'><i class='fas fa-clock'></i> Party update request submitted for admin approval.</div>";
        } else {
            $stmt = $pdo->prepare("
                UPDATE party 
                SET party_name = :party_name, 
                    acronym = :acronym, 
                    platform_text = :platform_text
                WHERE party_id = :party_id
            ");
            $stmt->execute([
                'party_name' => $name,
                'acronym' => $acronym,
                'platform_text' => $platform_text,
                'party_id' => $party_id
            ]);

            echo "<div class='alert success'><i class='fas fa-check-circle'></i> Party updated successfully!</div>";
        }
    } catch (PDOException $e) {
        error_log('edit_party.php: ' . $e->getMessage());
        if ($e->getCode() == 23000) {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Party name or acronym already exists!</div>";
        } else {
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
        }
    }
}

// Get party data for editing
$party = null;
if (isset($_GET['id'])) {
    $party_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("
        SELECT party_id, party_name, acronym, platform_text
        FROM party 
        WHERE party_id = ?
    ");
    $stmt->execute([$party_id]);
    $party = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Redirect if no party found
if (!$party) {
    header('Location: ' . $partiesListUrl . '&error=not_found');
    exit();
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 30px 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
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
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid #059669;
        }
        .alert.danger {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid #dc2626;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header */
        .page-header {
            background: white;
            padding: 24px 32px;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .page-header h1 {
            font-size: 28px;
            color: #1f2937;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: #667eea;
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
            margin-bottom: 40px;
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

        .form-card h2 {
            font-size: 24px;
            color: #1f2937;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .form-card h2 i {
            color: #667eea;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            margin-bottom: 24px;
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

        input[type="text"],
        textarea {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        textarea {
            min-height: 200px;
            resize: vertical;
            line-height: 1.6;
        }

        input:hover, textarea:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus, textarea:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            background: #fff;
        }

        .char-counter {
            font-size: 12px;
            color: #6b7280;
            text-align: right;
            margin-top: 4px;
        }

        .submit-btn {
            width: 100%;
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

        .cancel-btn {
            width: 100%;
            padding: 16px 32px;
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
            transition: all 0.3s ease;
            margin-top: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }

        .cancel-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(107, 114, 128, 0.5);
        }

        .button-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        /* Party Info Preview */
        .info-preview {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            border-left: 6px solid #0ea5e9;
        }

        .info-preview h3 {
            font-size: 18px;
            font-weight: 700;
            color: #0369a1;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .preview-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #475569;
            font-size: 14px;
        }

        .preview-item strong {
            color: #1e40af;
            font-weight: 600;
        }

        .party-icon-preview {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 700;
            color: white;
            margin-bottom: 12px;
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

            .button-group {
                grid-template-columns: 1fr;
            }

            .preview-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-edit"></i> Edit Party</h1>
            <a href="<?= e($partiesListUrl) ?>" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Parties
            </a>
        </div>

        <form class="form-card" method="POST">
            <?= csrf_field() ?>
            <h2><i class="fas fa-edit"></i> Edit Party Information</h2>
            
            <input type="hidden" name="party_id" value="<?= (int)$party['party_id'] ?>">

            <!-- Party Info Preview -->
            <div class="info-preview">
                <h3><i class="fas fa-info-circle"></i> Current Party Information</h3>
                <div class="preview-grid">
                    <div class="preview-item">
                        <i class="fas fa-hashtag"></i>
                        <span><strong>Party ID:</strong> #<?= htmlspecialchars((string)$party['party_id']) ?></span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-flag"></i>
                        <span><strong>Current Name:</strong> <?= htmlspecialchars($party['party_name']) ?></span>
                    </div>
                    <div class="preview-item">
                        <i class="fas fa-font"></i>
                        <span><strong>Current Acronym:</strong> <?= htmlspecialchars($party['acronym']) ?></span>
                    </div>
                    <div class="preview-item">
                        <div class="party-icon-preview">
                            <?= strtoupper(substr($party['acronym'], 0, 3)) ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-grid">
                <div class="form-group">
                    <label><i class="fas fa-flag"></i> Party Name</label>
                    <input type="text" name="party_name" placeholder="Enter party name" 
                           value="<?= htmlspecialchars($party['party_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-font"></i> Acronym</label>
                    <input type="text" name="acronym" placeholder="e.g., DEM, REP" 
                           value="<?= htmlspecialchars($party['acronym']) ?>" style="text-transform: uppercase;" required>
                </div>

                <div class="form-group full-width">
                    <label><i class="fas fa-file-alt"></i> Party Platform</label>
                    <textarea name="platform_text" id="platform_text" placeholder="Enter the party's platform, mission, and vision..." required><?= htmlspecialchars($party['platform_text']) ?></textarea>
                    <div class="char-counter">
                        <span id="charCount"><?= strlen($party['platform_text']) ?></span> characters
                    </div>
                </div>
            </div>

            <div class="button-group">
                <button type="submit" name="edit_party" class="submit-btn">
                    <i class="fas fa-save"></i>
                    Update Party
                </button>
                <a href="<?= e($partiesListUrl) ?>" class="cancel-btn">
                    <i class="fas fa-times"></i>
                    Cancel
                </a>
            </div>
        </form>
    </div>

    <script>
        // Character counter
        const platformText = document.getElementById('platform_text');
        const charCount = document.getElementById('charCount');

        platformText.addEventListener('input', function() {
            charCount.textContent = this.value.length;
        });

        // Acronym auto-uppercase
        const acronymInput = document.querySelector('input[name="acronym"]');
        acronymInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const partyName = document.querySelector('input[name="party_name"]').value.trim();
            const acronym = document.querySelector('input[name="acronym"]').value.trim();
            const platform = document.querySelector('textarea[name="platform_text"]').value.trim();
            
            if (partyName.length < 2) {
                e.preventDefault();
                alert('Party name must be at least 2 characters long.');
                return false;
            }

            if (acronym.length < 2 || acronym.length > 10) {
                e.preventDefault();
                alert('Acronym must be between 2 and 10 characters long.');
                return false;
            }

            if (platform.length < 10) {
                e.preventDefault();
                alert('Platform text must be at least 10 characters long.');
                return false;
            }
        });

        // Update icon preview when acronym changes
        acronymInput.addEventListener('input', function() {
            const iconPreview = document.querySelector('.party-icon-preview');
            if (this.value.length >= 3) {
                iconPreview.textContent = this.value.substring(0, 3).toUpperCase();
            } else if (this.value.length > 0) {
                iconPreview.textContent = this.value.toUpperCase();
            } else {
                iconPreview.textContent = '<?= strtoupper(substr($party['acronym'], 0, 3)) ?>';
            }
        });
    </script>
</body>
</html>