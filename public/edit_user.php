<?php
require_once __DIR__ . '/../config/bootstrap.php';

require_admin();

$usersListUrl = app_url('admin/admin_index.php?page=users');

// Get user ID from URL
$user_id = $_GET['id'] ?? null;

if (!$user_id) {
    header('Location: ' . $usersListUrl);
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    verify_csrf();
    $username = trim((string)$_POST['username']);
    $email    = trim((string)$_POST['email']);
    $role     = (string)$_POST['role'];

    $allowed_roles = ['admin', 'staff'];
    if (!in_array($role, $allowed_roles, true)) {
        $error_message = "Invalid role selected!";
    } else {
        try {
            // Update password only if provided
            if (!empty($_POST['password'])) {
                $password_hash = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE user
                    SET username = :username,
                        email = :email,
                        role = :role,
                        password_hash = :password_hash
                    WHERE user_id = :user_id");
                $stmt->execute([
                    'username'      => $username,
                    'email'         => $email,
                    'role'          => $role,
                    'password_hash' => $password_hash,
                    'user_id'       => $user_id
                ]);
            } else {
                $stmt = $pdo->prepare("UPDATE user
                    SET username = :username,
                        email = :email,
                        role = :role
                    WHERE user_id = :user_id");
                $stmt->execute([
                    'username' => $username,
                    'email'    => $email,
                    'role'     => $role,
                    'user_id'  => $user_id
                ]);
            }

            $success_message = "User account updated successfully!";
        } catch (PDOException $e) {
            error_log("Update user error: " . $e->getMessage());
            if ($e->getCode() == 23000) {
                $error_message = "Username or email already exists!";
            } else {
                $error_message = "An error occurred. Please try again.";
            }
        }
    }
}

// Fetch user data
$stmt = $pdo->prepare("SELECT * FROM user WHERE user_id = :user_id");
$stmt->execute(['user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: ' . $usersListUrl);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - <?= htmlspecialchars($user['username']) ?></title>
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

        .user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: white;
            font-weight: 700;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .user-avatar.admin {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .user-avatar.staff {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }

        .header-info h1 {
            font-size: 28px;
            color: #1f2937;
            margin-bottom: 8px;
        }

        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
        }

        .role-badge.admin {
            background: linear-gradient(135deg, #ddd6fe 0%, #e0e7ff 100%);
            color: #5b21b6;
        }

        .role-badge.staff {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            color: #166534;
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
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 15px;
            background: #f9fafb;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        input:hover {
            border-color: #d1d5db;
            background: #fff;
        }

        input:focus {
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

        .role-select {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .role-option {
            position: relative;
        }

        .role-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .role-label {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            background: #f9fafb;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .role-label i {
            font-size: 32px;
            color: #6b7280;
            transition: all 0.3s ease;
        }

        .role-label .role-name {
            font-weight: 700;
            font-size: 16px;
            color: #374151;
        }

        .role-label .role-desc {
            font-size: 12px;
            color: #6b7280;
            text-align: center;
        }

        .role-option input[type="radio"]:checked + .role-label {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%);
        }

        .role-option input[type="radio"]:checked + .role-label i {
            color: #667eea;
        }

        .role-label:hover {
            border-color: #667eea;
            transform: translateY(-4px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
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

            .role-select {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (isset($success_message)): ?>
            <div class="alert success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
            <div class="alert danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <div class="page-header">
            <div class="header-content">
                <div class="header-left">
                    <div class="user-avatar <?= htmlspecialchars($user['role']) ?>">
                        <?= strtoupper(substr($user['username'], 0, 2)) ?>
                    </div>
                    <div class="header-info">
                        <h1><?= htmlspecialchars($user['username']) ?></h1>
                        <span class="role-badge <?= htmlspecialchars($user['role']) ?>">
                            <i class="fas fa-<?= $user['role'] === 'admin' ? 'shield-alt' : 'user-tie' ?>"></i>
                            <?= ucfirst(htmlspecialchars($user['role'])) ?>
                        </span>
                    </div>
                </div>
                <a href="<?= e($usersListUrl) ?>" class="back-btn">
                    <i class="fas fa-arrow-left"></i>
                    Back to Users
                </a>
            </div>
        </div>

        <form class="form-card" method="POST">
            <?= csrf_field() ?>
            <div class="info-card">
                <i class="fas fa-info-circle"></i>
                <p>Update the user account information below. Fields marked with <span style="color: #ef4444;">*</span> are required. Leave the password field empty if you don't want to change it.</p>
            </div>

            <!-- Account Information Section -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-user"></i>
                    Account Information
                </h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>
                            <i class="fas fa-id-badge"></i>
                            User ID
                        </label>
                        <input type="text" value="<?= htmlspecialchars($user['user_id']) ?>" disabled>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            Username <span class="required">*</span>
                        </label>
                        <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" placeholder="Enter username" required>
                    </div>

                    <div class="form-group full-width">
                        <label>
                            <i class="fas fa-envelope"></i>
                            Email Address <span class="required">*</span>
                        </label>
                        <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" placeholder="Enter email address" required>
                    </div>
                </div>
            </div>

            <!-- Role Section -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-user-tag"></i>
                    Account Role
                </h3>
                <div class="form-group">
                    <label>
                        <i class="fas fa-shield-alt"></i>
                        Role <span class="required">*</span>
                    </label>
                    <div class="role-select">
                        <div class="role-option">
                            <input type="radio" id="role_admin" name="role" value="admin" 
                                <?= $user['role'] === 'admin' ? 'checked' : '' ?>>
                            <label for="role_admin" class="role-label">
                                <i class="fas fa-user-shield"></i>
                                <span class="role-name">Administrator</span>
                                <span class="role-desc">Full system access</span>
                            </label>
                        </div>
                        <div class="role-option">
                            <input type="radio" id="role_staff" name="role" value="staff" 
                                <?= $user['role'] === 'staff' ? 'checked' : '' ?>>
                            <label for="role_staff" class="role-label">
                                <i class="fas fa-user-tie"></i>
                                <span class="role-name">Staff</span>
                                <span class="role-desc">Limited access</span>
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
                        <input type="password" id="password" name="password" placeholder="Leave empty to keep current password">
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                    <p class="password-hint">Only fill this field if you want to change the user's password.</p>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="button-group">
                <a href="<?= e($usersListUrl) ?>" class="cancel-btn">
                    <i class="fas fa-times"></i>
                    Cancel
                </a>
                <button type="submit" name="update_user" class="submit-btn">
                    <i class="fas fa-save"></i>
                    Save Changes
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