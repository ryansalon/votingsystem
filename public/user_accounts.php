<?php
require_once __DIR__ . '/../config/bootstrap.php';

require_admin();

// Handle Add User form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    verify_csrf();
    $username     = $_POST['username'];
    $email        = $_POST['email'];
    $password     = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role         = $_POST['role'];

    $allowed_roles = ['admin', 'staff'];
    if (!in_array($_POST['role'], $allowed_roles, true)) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Invalid role selected!</div>";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO user (username, email, password_hash, role)
                                   VALUES (:username, :email, :password_hash, :role)");
            $stmt->execute([
                'username'      => $username,
                'email'         => $email,
                'password_hash' => $password,
                'role'          => $role
            ]);
            echo "<div class='alert success'><i class='fas fa-check-circle'></i> User account created successfully!</div>";
        } catch (PDOException $e) {
            error_log("Create user error: " . $e->getMessage());
            if ($e->getCode() == 23000) {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Username or email already exists!</div>";
            } else {
                echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
            }
        }
    }
}

// Handle Delete (POST-only with CSRF; protect against deleting self or last remaining admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user_id'])) {
    verify_csrf();
    $id = (int)$_POST['delete_user_id'];
    $currentAdminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($id === $currentAdminId) {
        echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> You cannot delete your own account while logged in.</div>";
    } else {
        try {
            $targetStmt = $pdo->prepare("SELECT role FROM user WHERE user_id = :id");
            $targetStmt->execute(['id' => $id]);
            $targetRole = $targetStmt->fetchColumn();
            if ($targetRole === 'admin') {
                $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM user WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> Cannot delete the last remaining administrator account.</div>";
                    $id = 0;
                }
            }
            if ($id > 0) {
                $stmt = $pdo->prepare("DELETE FROM user WHERE user_id = :id");
                $stmt->execute(['id' => $id]);
                echo "<div class='alert success'><i class='fas fa-trash'></i> User account deleted successfully!</div>";
            }
        } catch (PDOException $e) {
            error_log("Delete user error: " . $e->getMessage());
            echo "<div class='alert danger'><i class='fas fa-exclamation-circle'></i> An error occurred. Please try again.</div>";
        }
    }
}

// Fetch all users
$stmt = $pdo->query("SELECT user_id, username, email, role 
                     FROM user
                     ORDER BY user_id DESC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count users by role
$total_users = count($users);
$admin_count = 0;
$staff_count = 0;

foreach ($users as $user) {
    if ($user['role'] === 'admin') {
        $admin_count++;
    } elseif ($user['role'] === 'staff') {
        $staff_count++;
    }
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
            background: #ea580c;
            padding: 24px 32px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(234, 88, 12, 0.3);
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
            color: #fdba74;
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
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
            padding: 0 32px;
        }

        .stat-card {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.3s ease;
            border-left: 4px solid #ea580c;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }

        .stat-icon.total {
            background: #ea580c;
        }
        .stat-icon.admin {
            background: #dc2626;
        }
        .stat-icon.moderator {
            background: #7c3aed;
        }
        .stat-icon.staff {
            background: #059669;
        }
        .stat-icon.user {
            background: #3b82f6;
        }

        .stat-content h3 {
            font-size: 28px;
            color: #1f2937;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .stat-content p {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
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
            margin: 0 32px 40px 32px;
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: #ea580c;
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
            color: #ea580c;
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
            color: #ea580c;
            font-size: 16px;
        }

        input[type="text"],
        input[type="email"],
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
            border-color: #ea580c;
            outline: none;
            box-shadow: 0 0 0 4px rgba(234, 88, 12, 0.1);
            background: #fff;
        }

        .password-strength {
            height: 6px;
            background: #e5e7eb;
            border-radius: 3px;
            margin-top: 8px;
            overflow: hidden;
        }

        .strength-meter {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: all 0.3s ease;
        }

        .strength-meter.weak {
            background: #dc2626;
            width: 33%;
        }
        .strength-meter.medium {
            background: #d97706;
            width: 66%;
        }
        .strength-meter.strong {
            background: #059669;
            width: 100%;
        }

        .submit-btn {
            width: 100%;
            padding: 16px 32px;
            background: #ea580c;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(234, 88, 12, 0.4);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(234, 88, 12, 0.5);
            background: #c2410c;
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        /* Users Grid */
        .users-section {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow: hidden;
            margin: 0 32px 32px 32px;
        }

        .users-header {
            padding: 24px 32px;
            background: #ea580c;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .users-title {
            font-size: 20px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .search-box {
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
        }

        #searchInput {
            padding: 10px 14px 10px 40px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            width: 250px;
            background: white;
        }

        .users-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 24px;
            padding: 32px;
        }

        .user-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 24px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .user-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .user-card.admin::before {
            background: #dc2626;
        }
        .user-card.moderator::before {
            background: #7c3aed;
        }
        .user-card.staff::before {
            background: #059669;
        }
        .user-card.user::before {
            background: #3b82f6;
        }

        .user-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            border-color: #ea580c;
        }

        .user-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 700;
            color: #9a3412;
            flex-shrink: 0;
        }

        .user-info h3 {
            font-size: 18px;
            color: #1f2937;
            margin-bottom: 4px;
            font-weight: 700;
        }

        .user-email {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
        }

        .user-role {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .role-admin {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
        }
        .role-moderator {
            background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%);
            color: #7c3aed;
        }
        .role-staff {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
        }
        .role-user {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
        }

        .user-actions {
            display: flex;
            gap: 8px;
            padding-top: 16px;
            border-top: 1px solid #f3f4f6;
        }

        .action-btn {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .action-btn.edit {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            color: #1e40af;
        }

        .action-btn.edit:hover {
            background: linear-gradient(135deg, #bfdbfe 0%, #93c5fd 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(59, 130, 246, 0.3);
        }

        .action-btn.delete {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
        }

        .action-btn.delete:hover {
            background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220, 38, 38, 0.3);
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

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .users-header {
                flex-direction: column;
                align-items: stretch;
            }

            #searchInput {
                width: 100%;
            }

            .users-grid {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .stats-grid,
            .form-card,
            .users-section {
                margin-left: 20px;
                margin-right: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-users"></i> User Account Management</h1>
            <a href="<?= e(app_url('admin/admin_index.php?page=home')) ?>" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $total_users ?></h3>
                    <p>Total Users</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon admin">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $admin_count ?></h3>
                    <p>Administrators</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon staff">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="stat-content">
                    <h3><?= $staff_count ?></h3>
                    <p>Staff Members</p>
                </div>
            </div>
        </div>

        <!-- Add User Form -->
        <form class="form-card" method="POST">
            <?= csrf_field() ?>
            <h2><i class="fas fa-user-plus"></i> Create New User Account</h2>
            
            <div class="form-grid">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username</label>
                    <input type="text" name="username" placeholder="Enter username" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email Address</label>
                    <input type="email" name="email" placeholder="Enter email address" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <input type="password" name="password" id="password" placeholder="Enter password" required>
                    <div class="password-strength">
                        <div class="strength-meter" id="strengthMeter"></div>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-user-tag"></i> Role</label>
                    <select name="role" required>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>

            <button type="submit" name="add_user" class="submit-btn">
                <i class="fas fa-user-plus"></i>
                Create User Account
            </button>
        </form>

        <!-- Users Grid -->
        <div class="users-section">
            <div class="users-header">
                <div class="users-title">
                    <i class="fas fa-list"></i>
                    All User Accounts
                </div>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search users...">
                </div>
            </div>

            <?php if (empty($users)): ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No user accounts created yet. Create your first user above!</p>
                </div>
            <?php else: ?>
                <div class="users-grid" id="usersGrid">
                    <?php foreach ($users as $user): ?>
                        <div class="user-card <?= $user['role'] ?>" data-username="<?= strtolower(htmlspecialchars($user['username'])) ?>" data-email="<?= strtolower(htmlspecialchars($user['email'])) ?>">
                            <div class="user-header">
                                <div class="user-avatar">
                                    <?= strtoupper(substr($user['username'], 0, 2)) ?>
                                </div>
                                <div class="user-info">
                                    <h3><?= htmlspecialchars($user['username']) ?></h3>
                                    <div class="user-email"><?= htmlspecialchars($user['email']) ?></div>
                                    <span class="user-role role-<?= $user['role'] ?>">
                                        <i class="fas fa-<?= 
                                            $user['role'] === 'admin' ? 'crown' : 
                                            ($user['role'] === 'moderator' ? 'user-shield' : 
                                            ($user['role'] === 'staff' ? 'user-tie' : 'user')) 
                                        ?>"></i>
                                        <?= ucfirst($user['role']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="user-actions">
                                <a href="<?= e(app_url('edit_user.php?id=' . urlencode((string)$user['user_id']))) ?>" class="action-btn edit">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <?php if ((int)$user['user_id'] !== (int)($_SESSION['admin_id'] ?? 0)): ?>
                                    <form method="POST" style="display:inline; flex:1;" onsubmit="return confirm('Are you sure you want to delete this user account? This action cannot be undone.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="delete_user_id" value="<?= (int)$user['user_id'] ?>">
                                        <button type="submit" class="action-btn delete" style="width:100%;">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Password strength meter
        const passwordInput = document.getElementById('password');
        const strengthMeter = document.getElementById('strengthMeter');

        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;

            // Check password strength
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]+/)) strength++;
            if (password.match(/[A-Z]+/)) strength++;
            if (password.match(/[0-9]+/)) strength++;
            if (password.match(/[!@#$%^&*(),.?":{}|<>]+/)) strength++;

            // Update strength meter
            strengthMeter.className = 'strength-meter';
            if (password.length > 0) {
                if (strength <= 2) {
                    strengthMeter.classList.add('weak');
                } else if (strength <= 4) {
                    strengthMeter.classList.add('medium');
                } else {
                    strengthMeter.classList.add('strong');
                }
            }
        });

        // Live search
        const searchInput = document.getElementById('searchInput');
        const usersGrid = document.getElementById('usersGrid');

        if (searchInput && usersGrid) {
            searchInput.addEventListener('keyup', function() {
                const search = this.value.toLowerCase();
                const userCards = usersGrid.querySelectorAll('.user-card');

                userCards.forEach(card => {
                    const username = card.getAttribute('data-username');
                    const email = card.getAttribute('data-email');

                    if (username.includes(search) || email.includes(search)) {
                        card.style.display = '';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        }
    </script>
</body>
</html>