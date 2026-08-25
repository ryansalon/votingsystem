<?php
require_once __DIR__ . '/../../config/bootstrap.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');

    if ($username && $password) {
        $sql = "SELECT * FROM user WHERE username = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            if (password_verify($password, $user["password_hash"])) {
                if ($user["role"] === "admin") {
                    $_SESSION["admin_id"] = $user["user_id"];
                    $_SESSION["admin_username"] = $user["username"];
                    $_SESSION["role"] = $user["role"];
                    login_session_regenerate();
                    header("Location: admin_index.php"); // Fixed this too
                    exit;
                } else {
                    $error = "Invalid username or password.";
                }
            } else {
                $error = "Invalid username or password.";
            }
        } else {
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
    <title>Admin Login - CPSC Voting System</title>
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
        body {
            font-family: 'Inter', sans-serif;
            background: url('../csg.jpg') center/cover no-repeat fixed; /* FIXED PATH */
            min-height: 100vh;
            position: relative;
        }

        /* Add a dark overlay to improve text readability */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.3);
            z-index: -1;
        }

        /* Make the main card very transparent with white tint */
        .main-card {
            background-color: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
        }
        
        /* Make header semi-transparent with dark tint */
        .header-transparent {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(15px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        /* Button styles that complement the background */
        .btn-primary {
            background: linear-gradient(135deg, rgba(220, 38, 38, 0.9) 0%, rgba(185, 28, 28, 0.9) 100%);
            backdrop-filter: blur(10px);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, rgba(185, 28, 28, 0.9) 0%, rgba(153, 27, 27, 0.9) 100%);
        }

        /* Gold accent for links */
        .gold-link {
            color: rgba(245, 158, 11, 0.9);
        }

        .gold-link:hover {
            color: rgba(245, 158, 11, 1);
        }

        /* Gold accent for icons */
        .gold-icon {
            color: rgba(245, 158, 11, 0.9);
        }
        
        /* Input field styling */
        .input-field {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
        }
        
        .input-field:focus {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        /* Logo container styling */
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
        }
        
        /* Error message styling */
        .error-message {
            background: rgba(220, 38, 38, 0.2);
            border: 1px solid rgba(220, 38, 38, 0.4);
            backdrop-filter: blur(10px);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-gray-800">

    <!-- Main Card -->
    <div class="main-card w-full max-w-md rounded-2xl shadow-2xl overflow-hidden relative">
        
        <!-- Header -->
        <header class="header-transparent text-white p-6 text-center rounded-t-2xl">
            <div class="flex flex-col items-center space-y-4">
                <!-- Logo Section - Side by Side -->
                <div class="logo-container">
                    <img src="../cpsc logo2.png" alt="CPSC Logo" class="logo"> <!-- FIXED PATH -->
                    <img src="../cpsc-csg.png" alt="CPSC CSG Logo" class="logo"> <!-- FIXED PATH -->
                </div>
                
                <h1 class="text-2xl font-extrabold mt-2">
                    Admin Portal
                </h1>
                <p class="text-purple-100 text-sm italic">
                    Camiguin Polytechnic State College
                </p>
                <p class="text-sm font-light pt-1">
                    Secure • Transparent • Efficient
                </p>
            </div>
        </header>

        <!-- Form Container -->
        <div class="p-6">
            <!-- Admin Icon -->
            <div class="flex justify-center mb-4">
                <div class="bg-red-500/20 p-4 rounded-full border border-red-400/30">
                    <i data-lucide="shield-check" class="w-12 h-12 text-red-400"></i>
                </div>
            </div>

            <h2 class="text-xl font-bold text-white text-center mb-6">Administrator Login</h2>
            
            <?php if (!empty($error)): ?>
                <div class="error-message p-3 mb-4 text-red-300 rounded-lg text-sm font-medium">
                    <div class="flex items-center">
                        <i data-lucide="alert-circle" class="w-5 h-5 mr-2"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label for="username" class="block text-sm font-medium text-gray-200 mb-1">Username</label>
                    <div class="relative">
                        <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="text" id="username" name="username" required 
                            class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-red-500 transition">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-200 mb-1">Password</label>
                    <div class="relative">
                        <i data-lucide="lock" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="password" id="password" name="password" required
                            class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-red-500 transition">
                    </div>
                </div>

                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center text-gray-300">
                        <input type="checkbox" id="showPassword" class="rounded bg-gray-700 border-gray-600 text-red-500 focus:ring-red-500">
                        <span class="ml-2">Show Password</span>
                    </label>
                    <a href="../forgot_password.php" class="gold-link font-medium">Forgot Password?</a> <!-- FIXED PATH -->
                </div>

                <button type="submit" class="btn-primary w-full py-3 rounded-lg font-semibold text-white transition duration-300 shadow-lg hover:shadow-xl mt-2 flex items-center justify-center">
                    <i data-lucide="log-in" class="w-5 h-5 mr-2"></i>
                    Login as Admin
                </button>
            </form>

            <!-- Back to Home Link -->
            <div class="mt-6 text-center">
                <a href="../index.php" class="inline-flex items-center text-gray-300 hover:text-white transition"> <!-- FIXED PATH -->
                    <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                    Back to Homepage
                </a>
            </div>
        </div>
    </div>

    <!-- Init Lucide -->
    <script>
        lucide.createIcons();
        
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
    </script>
</body>
</html>