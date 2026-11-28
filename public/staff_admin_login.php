<?php
require_once __DIR__ . '/../config/bootstrap.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');
    $login_type = trim($_POST["login_type"] ?? ''); // 'admin' or 'staff'
    $rl_key = 'user|' . strtolower($username) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local');
    $lock_wait = login_rate_limit_check($rl_key, 5, 600);

    if ($lock_wait !== null) {
        $mins = max(1, (int)ceil($lock_wait / 60));
        $error = "Too many failed login attempts. Please try again in {$mins} minute(s).";
    } elseif (!in_array($login_type, ['admin', 'staff'], true)) {
        $error = "Invalid login type selected.";
    } elseif ($username && $password) {
        $sql = "SELECT * FROM user WHERE username = ? AND role = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username, $login_type]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user["password_hash"])) {
            login_rate_limit_record($rl_key, true);
            if ($login_type === "admin") {
                $_SESSION["admin_id"] = $user["user_id"];
                $_SESSION["admin_username"] = $user["username"];
                $_SESSION["role"] = $user["role"];
                login_session_regenerate();
                header("Location: admin/admin_index.php");
                exit;
            } else {
                $_SESSION["staff_id"] = $user["user_id"];
                $_SESSION["staff_username"] = $user["username"];
                $_SESSION["role"] = $user["role"];
                login_session_regenerate();
                header("Location: staff_index.php");
                exit;
            }
        } else {
            login_rate_limit_record($rl_key, false);
            $error = "Invalid username or password.";
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - CPSC Voting System</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Tailwind config -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                },
            }
        }
    </script>
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        * {
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: url('csg.jpg') center/cover no-repeat fixed;
            min-height: 100vh;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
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
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .input-glass {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .input-glass:focus {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.25);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        .btn-admin {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transition: all 0.3s ease;
        }

        .btn-admin:hover {
            background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.3);
        }

        .btn-staff {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            transition: all 0.3s ease;
        }

        .btn-staff:hover {
            background: linear-gradient(135deg, #047857 0%, #065f46 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.3);
        }

        .role-option {
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .role-option:hover {
            transform: translateY(-3px);
        }

        .role-option.selected {
            border-color: #f59e0b;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
        }

        .logo-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 2rem;
            margin-bottom: 1rem;
        }

        .logo {
            height: 80px;
            width: auto;
            object-fit: contain;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.3));
        }

        .error-message {
            background: rgba(220, 38, 38, 0.15);
            border: 1px solid rgba(220, 38, 38, 0.3);
            backdrop-filter: blur(10px);
        }

        .pulse-glow {
            animation: pulse-glow 2s infinite;
        }

        @keyframes pulse-glow {
            0% {
                box-shadow: 0 0 5px rgba(245, 158, 11, 0.5);
            }
            50% {
                box-shadow: 0 0 20px rgba(245, 158, 11, 0.8);
            }
            100% {
                box-shadow: 0 0 5px rgba(245, 158, 11, 0.5);
            }
        }

        .fade-in {
            animation: fadeIn 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .slide-in {
            animation: slideIn 0.5s ease-out;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-10px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        /* Fix for icon container */
        .icon-container {
            display: flex;
            justify-content: center;
            margin-bottom: 1.5rem;
            position: relative;
            height: 100px;
        }
        
        .login-icon {
            position: absolute;
            top: 0;
            left: 50%;
            transform: translateX(-50%);
            transition: all 0.3s ease;
            opacity: 1;
        }
        
        .login-icon.hidden {
            opacity: 0;
            visibility: hidden;
        }

        .header-transparent {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(15px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
    </style>
</head>
<body class="text-gray-100">

    <!-- Main Card -->
    <div class="glass-card w-full max-w-md rounded-2xl overflow-hidden fade-in">
        
        <!-- Header -->
        <div class="header-transparent text-white p-6 text-center rounded-t-2xl">
            <div class="flex flex-col items-center space-y-4">
                <!-- Logo Section -->
                <div class="logo-container">
                    <img src="cpsc logo2.png" alt="CPSC Logo" class="logo">
                    <img src="cpsc-csg.png" alt="CPSC CSG Logo" class="logo">
                </div>
                
                <h1 class="text-2xl font-bold text-white">
                    Admin/Staff Portal
                </h1>
                <p class="text-gray-300 text-sm">
                    Camiguin Polytechnic State College
                </p>
                <div class="w-16 h-1 bg-gradient-to-r from-amber-400 to-amber-600 rounded-full"></div>
                <p class="text-xs font-light text-gray-400">
                    Secure • Transparent • Efficient
                </p>
            </div>
        </div>

        <!-- Form Container -->
        <div class="p-6">
            <!-- Role Selection -->
            <div class="mb-6">
                <h3 class="text-sm font-medium text-gray-300 mb-3 text-center">Select Login Type</h3>
                <div class="flex gap-3">
                    <div class="role-option glass-card rounded-xl p-4 flex-1 text-center selected" data-role="admin">
                        <div class="bg-red-500/20 p-3 rounded-full inline-flex mb-2">
                            <i data-lucide="shield-check" class="w-6 h-6 text-red-400"></i>
                        </div>
                        <div class="text-white font-medium text-sm">Administrator</div>
                        <div class="text-gray-400 text-xs mt-1">Full System Access</div>
                    </div>
                    <div class="role-option glass-card rounded-xl p-4 flex-1 text-center" data-role="staff">
                        <div class="bg-green-500/20 p-3 rounded-full inline-flex mb-2">
                            <i data-lucide="user-check" class="w-6 h-6 text-green-400"></i>
                        </div>
                        <div class="text-white font-medium text-sm">Staff</div>
                        <div class="text-gray-400 text-xs mt-1">Limited Access</div>
                    </div>
                </div>
            </div>

            <!-- Login Icon - Fixed Container -->
            <div class="icon-container">
                <div id="adminIcon" class="login-icon bg-gradient-to-br from-red-500/20 to-red-600/10 p-5 rounded-full border border-red-500/30 pulse-glow">
                    <i data-lucide="shield-check" class="w-10 h-10 text-red-400"></i>
                </div>
                <div id="staffIcon" class="login-icon hidden bg-gradient-to-br from-green-500/20 to-green-600/10 p-5 rounded-full border border-green-500/30 pulse-glow">
                    <i data-lucide="user-check" class="w-10 h-10 text-green-400"></i>
                </div>
            </div>

            <h2 id="loginTitle" class="text-xl font-bold text-white text-center mb-2">Administrator Login</h2>
            <p id="loginSubtitle" class="text-gray-400 text-sm text-center mb-6">Enter your credentials to access the system</p>
            
            <?php if (!empty($error)): ?>
                <div class="error-message p-3 mb-4 text-red-300 rounded-lg text-sm font-medium slide-in">
                    <div class="flex items-center">
                        <i data-lucide="alert-circle" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" id="login_type" name="login_type" value="admin">
                
                <div>
                    <label for="username" class="block text-sm font-medium text-gray-300 mb-2">Username</label>
                    <div class="relative">
                        <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="text" id="username" name="username" required 
                            class="input-glass w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-500 focus:outline-none transition-all duration-300"
                            placeholder="Enter your username">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-300 mb-2">Password</label>
                    <div class="relative">
                        <i data-lucide="lock" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="password" id="password" name="password" required
                            class="input-glass w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-500 focus:outline-none transition-all duration-300"
                            placeholder="Enter your password">
                    </div>
                </div>

                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center text-gray-400 cursor-pointer">
                        <input type="checkbox" id="showPassword" class="rounded bg-gray-700 border-gray-600 text-amber-500 focus:ring-amber-500 mr-2">
                        <span>Show Password</span>
                    </label>
                    <a href="forgot_password.php?role=staff" class="text-amber-400 hover:text-amber-300 font-medium transition-colors">Forgot Password?</a>
                </div>

                <button type="submit" id="submitButton" class="btn-admin w-full py-3.5 rounded-lg font-semibold text-white shadow-lg mt-2 flex items-center justify-center">
                    <i data-lucide="log-in" class="w-5 h-5 mr-2"></i>
                    Login as Administrator
                </button>
            </form>

            <!-- Back to Home Link -->
            <div class="mt-6 text-center pt-4 border-t border-gray-700/50">
                <a href="index.php" class="inline-flex items-center text-gray-400 hover:text-white transition-colors">
                    <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                    Back to Homepage
                </a>
            </div>
        </div>
    </div>

    <!-- Init Lucide -->
    <script>
        lucide.createIcons();
        
        // Role selection functionality
        const roleOptions = document.querySelectorAll('.role-option');
        const loginTypeInput = document.getElementById('login_type');
        const adminIcon = document.getElementById('adminIcon');
        const staffIcon = document.getElementById('staffIcon');
        const loginTitle = document.getElementById('loginTitle');
        const loginSubtitle = document.getElementById('loginSubtitle');
        const submitButton = document.getElementById('submitButton');

        function updateUIForRole(role) {
            // Update selected state
            roleOptions.forEach(opt => opt.classList.remove('selected'));
            document.querySelector(`.role-option[data-role="${role}"]`).classList.add('selected');
            
            // Update hidden input
            loginTypeInput.value = role;
            
            // Update UI based on role
            if (role === 'admin') {
                adminIcon.classList.remove('hidden');
                staffIcon.classList.add('hidden');
                loginTitle.textContent = 'Administrator Login';
                loginSubtitle.textContent = 'Enter your credentials to access the system';
                submitButton.innerHTML = '<i data-lucide="log-in" class="w-5 h-5 mr-2"></i>Login as Administrator';
                submitButton.className = 'btn-admin w-full py-3.5 rounded-lg font-semibold text-white shadow-lg mt-2 flex items-center justify-center';
            } else {
                adminIcon.classList.add('hidden');
                staffIcon.classList.remove('hidden');
                loginTitle.textContent = 'Staff Login';
                loginSubtitle.textContent = 'Enter your credentials to access the system';
                submitButton.innerHTML = '<i data-lucide="log-in" class="w-5 h-5 mr-2"></i>Login as Staff';
                submitButton.className = 'btn-staff w-full py-3.5 rounded-lg font-semibold text-white shadow-lg mt-2 flex items-center justify-center';
            }
            
            // Refresh icons
            lucide.createIcons();
        }

        roleOptions.forEach(option => {
            option.addEventListener('click', function() {
                const role = this.getAttribute('data-role');
                updateUIForRole(role);
            });
        });
        
        // Show/Hide Password functionality
        document.getElementById('showPassword').addEventListener('change', function() {
            const passwordField = document.getElementById('password');
            passwordField.type = this.checked ? 'text' : 'password';
        });
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
                return false;
            }
        });

        // Add some interactive effects
        document.querySelectorAll('.input-glass').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('ring-2', 'ring-amber-500/30', 'rounded-lg');
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.classList.remove('ring-2', 'ring-amber-500/30', 'rounded-lg');
            });
        });
    </script>
</body>
</html>
