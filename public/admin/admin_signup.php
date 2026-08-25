<?php
require_once __DIR__ . '/../../config/bootstrap.php';

// Only authenticated admins may create accounts
require_admin();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $role     = $_POST['role'] ?? '';

    // Whitelist roles; never trust posted role blindly
    if (!in_array($role, ['admin', 'staff'], true)) {
        $errors[] = "Invalid role selected.";
        $role = '';
    }

    if (!$username || !$email || !$password || !$role) {
        $errors[] = "All fields are required.";
    }

    if ($password && strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }

    if ($password && $password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT user_id FROM user WHERE username = :u");
        $stmt->execute(['u' => $username]);

        if ($stmt->fetch()) {
            $errors[] = "Username already taken.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $insert = $pdo->prepare(
                "INSERT INTO user (username, password_hash, role, email)
                 VALUES (:u, :p, :r, :e)"
            );

            try {
                $insert->execute([
                    'u' => $username,
                    'p' => $hash,
                    'r' => $role,
                    'e' => $email
                ]);

                $success = "✅ Account created! <a href='admin_login.php' class='text-indigo-600 font-medium hover:underline'>Login here</a>.";
            } catch (PDOException $ex) {
                error_log('Admin signup failed: ' . $ex->getMessage());
                $errors[] = "Account creation failed. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Sign Up</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
  <style>
    body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }
  </style>
</head>
<body class="flex items-center justify-center p-4">

<div class="w-full max-w-md bg-white/90 backdrop-blur-sm rounded-xl shadow-2xl p-6 md:p-8">
    
    <div class="flex flex-col items-center mb-6 text-center">
        <i data-lucide="user-plus" class="w-10 h-10 text-indigo-600 mb-2"></i>
        <h2 class="text-2xl font-extrabold text-indigo-800">Admin Sign Up</h2>
        <p class="text-sm text-gray-500">Create an admin or user account for the system.</p>
    </div>

    <?php foreach ($errors as $e): ?>
        <div class="p-3 mb-4 bg-red-100 border border-red-400 text-red-700 rounded-lg text-sm font-medium">
            <?= htmlspecialchars($e) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($success): ?>
        <div class="p-3 mb-4 bg-green-100 border border-green-400 text-green-700 rounded-lg text-sm font-medium">
            <?= $success ?>
        </div>
    <?php endif; ?>

    <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <!-- Username -->
        <div class="text-left">
            <label for="username" class="block text-sm font-medium text-gray-700 mb-1">Username</label>
            <div class="relative">
                <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"></i>
                <input type="text" id="username" name="username" required 
                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 transition">
            </div>
        </div>

        <!-- Email -->
        <div class="text-left">
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <div class="relative">
                <i data-lucide="mail" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"></i>
                <input type="email" id="email" name="email" required 
                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 transition">
            </div>
        </div>

        <!-- Password -->
        <div class="text-left">
            <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
            <div class="relative">
                <i data-lucide="lock" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"></i>
                <input type="password" id="password" name="password" required 
                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 transition">
            </div>
        </div>

        <!-- Confirm Password -->
        <div class="text-left">
            <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
            <div class="relative">
                <i data-lucide="check-circle" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"></i>
                <input type="password" id="confirm_password" name="confirm_password" required 
                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 transition">
            </div>
        </div>

        <!-- Role Dropdown -->
        <div class="form-group text-left">
            <label for="role" class="block text-sm font-medium text-gray-700 mb-1">Role:</label>
            <div class="relative">
                <i data-lucide="users" class="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"></i>
                <select 
                    id="role" 
                    name="role" 
                    required
                    class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-cpsc-blue focus:border-cpsc-blue transition duration-150 appearance-none"
                >
                    <option value="staff" <?= (($_POST['role'] ?? '') === 'staff') ? 'selected' : '' ?>>Staff</option>
                    <option value="admin" <?= (($_POST['role'] ?? '') === 'admin') ? 'selected' : '' ?>>Admin</option>
                </select>
                <i data-lucide="chevron-down" class="absolute right-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"></i>
            </div>
        </div>

        <button type="submit" class="w-full py-2.5 rounded-lg font-semibold text-white bg-gradient-to-r from-indigo-500 to-purple-600 hover:from-indigo-600 hover:to-purple-700 transition shadow-md flex items-center justify-center">
            <i data-lucide="user-check" class="w-5 h-5 mr-2"></i> Sign Up
        </button>
    </form>

    <div class="mt-6 text-sm text-center text-gray-500">
        <p>
            <a href="admin_login.php" class="inline-flex items-center text-gray-600 hover:text-indigo-700">
                <i data-lucide="arrow-left" class="w-4 h-4 mr-1"></i> Back to Login
            </a>
        </p>
    </div>
</div>

<script>
    lucide.createIcons();
</script>
</body>
</html>
