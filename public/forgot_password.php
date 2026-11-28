<?php
require_once __DIR__ . '/../config/bootstrap.php';

$isStaff = (($_GET['role'] ?? '') === 'staff');
$subtitle = $isStaff ? 'Admin/Staff password reset' : 'Student password reset';
$message = $isStaff
    ? 'Admin and staff password resets must be performed by another administrator, either by contacting them directly or through the user management page while logged in as an existing administrator.'
    : 'Password resets must be done in person at the CSG/Commissioner office or through your class adviser for identity verification.';
$backUrl = $isStaff ? 'staff_admin_login.php' : 'login_student.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?= $isStaff ? 'Admin/Staff' : 'Student' ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: url('csg.jpg') center/cover no-repeat fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
        }
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.4);
            z-index: -1;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
        }
    </style>
</head>
<body class="text-gray-100">
    <div class="glass-card w-full max-w-md rounded-2xl overflow-hidden">
        <div class="bg-black/50 text-white p-6 text-center">
            <div class="flex items-center justify-center gap-3 mb-3">
                <img src="cpsc logo2.png" alt="CPSC Logo" class="h-12 w-auto object-contain">
                <img src="cpsc-csg.png" alt="CSG Logo" class="h-12 w-auto object-contain">
            </div>
            <h1 class="text-xl font-bold">Forgot Password</h1>
            <p class="text-sm text-gray-300"><?= e($subtitle) ?></p>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-blue-500/15 border border-blue-500/40 text-blue-100 px-3 py-3 rounded-lg text-sm">
                <?= e($message) ?>
            </div>

            <div class="pt-2 border-t border-white/10 text-center text-sm">
                <a href="<?= e($backUrl) ?>" class="text-amber-300 hover:text-amber-200 font-medium">Back to Login</a>
            </div>
        </div>
    </div>
</body>
</html>
