<?php
// --- Student Login ---
require_once __DIR__ . '/../config/bootstrap.php';

$error = "";
$student_school_year = '';
$student_semester = '';
$current_time = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    verify_csrf();
    $student_id = trim($_POST["student_id"] ?? '');
    $password   = trim($_POST["password"] ?? '');
    $rl_key     = 'student|' . strtolower($student_id) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local');
    $lock_wait  = login_rate_limit_check($rl_key, 5, 600);

    if ($lock_wait !== null) {
        $mins = max(1, (int)ceil($lock_wait / 60));
        $error = "Too many failed login attempts. Please try again in {$mins} minute(s).";
    } elseif ($student_id && $password) {
        $sql  = "SELECT * FROM student WHERE student_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student && password_verify($password, $student["password_hash"])) {
            login_rate_limit_record($rl_key, true);
            if ($student['status'] === 'pending') {
                $error = "Your registration is pending administrator approval. Please check back later.";
            } elseif ($student['status'] !== 'active') {
                $error = "Your account is not active. Please contact administrator.";
            } else {
                $student_school_year = $student['school_year'];
                $student_semester = $student['semester'] ?? '';
                $current_time = date('Y-m-d H:i:s');

                $check_election_sql = "
                    SELECT e.*
                    FROM election e
                    WHERE e.school_year = ?
                    AND e.semester = ?
                    AND e.start_at <= ?
                    AND e.end_at >= ?
                    LIMIT 1
                ";

                $check_stmt = $pdo->prepare($check_election_sql);
                $check_stmt->execute([$student_school_year, $student_semester, $current_time, $current_time]);
                $active_election = $check_stmt->fetch(PDO::FETCH_ASSOC);

                $_SESSION["student_id"] = $student["student_id"];
                $_SESSION["student_name"] = $student["first_name"] . " " . $student["last_name"];
                $_SESSION["student_school_year"] = $student_school_year;
                $_SESSION["student_semester"] = $student_semester;
                $_SESSION["student_institute"] = $student["institute_name"];
                $_SESSION["student_program"] = $student["program_name"];

                if ($active_election) {
                    $_SESSION["election_id"] = $active_election["election_id"];
                    $_SESSION["election_name"] = $active_election["name"];
                    $_SESSION["election_semester"] = $active_election["semester"];
                    unset($_SESSION["alignment_notice"]);
                } else {
                    unset($_SESSION["election_id"], $_SESSION["election_name"], $_SESSION["election_semester"]);
                    $_SESSION["alignment_notice"] = "No active election matches your registered term ({$student_school_year} {$student_semester}). Contact an administrator if your term needs correction.";
                }

                login_session_regenerate();
                header("Location: student_dashboard.php");
                exit;
            }
        } else {
            login_rate_limit_record($rl_key, false);
            $error = "Invalid Student ID or Password.";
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
    <title>Student Login - CPSC Voting System</title>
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

        /* Add a dark overlay to improve text readability */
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

        .btn-student {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            transition: all 0.3s ease;
        }

        .btn-student:hover {
            background: linear-gradient(135deg, #047857 0%, #065f46 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.3);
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

        .info-message {
            background: rgba(59, 130, 246, 0.15);
            border: 1px solid rgba(59, 130, 246, 0.3);
            backdrop-filter: blur(10px);
        }

        .pulse-glow {
            animation: pulse-glow 2s infinite;
        }

        @keyframes pulse-glow {
            0% {
                box-shadow: 0 0 5px rgba(5, 150, 105, 0.5);
            }
            50% {
                box-shadow: 0 0 20px rgba(5, 150, 105, 0.8);
            }
            100% {
                box-shadow: 0 0 5px rgba(5, 150, 105, 0.5);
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
        
        /* Gold accent for links */
        .gold-link {
            color: rgba(245, 158, 11, 0.9);
        }

        .gold-link:hover {
            color: rgba(245, 158, 11, 1);
        }
    </style>
</head>
<body class="text-gray-100">

    <!-- Main Card -->
    <div class="glass-card w-full max-w-md rounded-2xl overflow-hidden fade-in">
        
        <!-- Header -->
        <div class="header-transparent text-white p-6 text-center rounded-t-2xl">
            <div class="flex flex-col items-center space-y-4">
                <!-- Logo Section - Side by Side -->
                <div class="logo-container">
                    <img src="cpsc logo2.png" alt="CPSC Logo" class="logo">
                    <img src="cpsc-csg.png" alt="CPSC CSG Logo" class="logo">
                </div>
                
                <h1 class="text-2xl font-bold text-white">
                    Student Portal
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
            <!-- Student Icon - Fixed Container -->
            <div class="icon-container">
                <div id="studentIcon" class="login-icon bg-gradient-to-br from-green-500/20 to-green-600/10 p-5 rounded-full border border-green-500/30 pulse-glow">
                    <i data-lucide="graduation-cap" class="w-10 h-10 text-green-400"></i>
                </div>
            </div>

            <h2 id="loginTitle" class="text-xl font-bold text-white text-center mb-2">Student Login</h2>
            <p id="loginSubtitle" class="text-gray-400 text-sm text-center mb-6">Enter your credentials to vote</p>
            
            <?php if (!empty($error)): ?>
                <div class="error-message p-3 mb-4 text-red-300 rounded-lg text-sm font-medium slide-in">
                    <div class="flex items-center">
                        <i data-lucide="alert-circle" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                        <div>
                            <?= htmlspecialchars($error) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label for="student_id" class="block text-sm font-medium text-gray-300 mb-2">Student ID</label>
                    <div class="relative">
                        <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="text" id="student_id" name="student_id" required 
                            class="input-glass w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-500 focus:outline-none transition-all duration-300"
                            placeholder="23-0001"
                            pattern="[0-9]{2}-[0-9]{4}"
                            title="Format: NN-NNNN (e.g., 23-0001)">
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
                    <a href="forgot_password.php" class="gold-link font-medium">Forgot Password?</a>
                </div>

                <button type="submit" id="submitButton" class="btn-student w-full py-3.5 rounded-lg font-semibold text-white shadow-lg mt-2 flex items-center justify-center">
                    <i data-lucide="log-in" class="w-5 h-5 mr-2"></i>
                    Login to Vote
                </button>
            </form>

            <!-- Additional Links -->
            <div class="mt-6 space-y-3 text-center pt-4 border-t border-gray-700/50">
                <div>
                    <p class="text-gray-300 text-sm">
                        Don't have an account? 
                        <a href="student_signup.php" class="gold-link font-medium hover:underline">Sign up here</a>
                    </p>
                </div>
                <div>
                    <a href="index.php" class="inline-flex items-center text-gray-400 hover:text-white transition-colors">
                        <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                        Back to Homepage
                    </a>
                </div>
            </div>

            <!-- Active Elections Info -->
            <?php
            // Show current active elections for information (using time-based check)
            $active_elections_info_sql = "
                SELECT DISTINCT school_year, semester, name
                FROM election 
                WHERE start_at <= NOW() 
                AND end_at >= NOW()
                ORDER BY school_year, semester
            ";
            $active_elections_info = $pdo->query($active_elections_info_sql)->fetchAll(PDO::FETCH_ASSOC);
            
            if (!empty($active_elections_info)): 
            ?>
                <div class="info-message p-3 mt-4 text-blue-300 rounded-lg text-sm">
                    <div class="flex items-center">
                        <i data-lucide="info" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                        <div>
                            <strong>Currently Active Elections (Time-Based):</strong><br>
                            <?php foreach ($active_elections_info as $election): ?>
                                • <?= htmlspecialchars($election['name']) ?> (<?= htmlspecialchars($election['school_year']) ?> <?= htmlspecialchars($election['semester']) ?>)<br>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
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
            const studentId = document.getElementById('student_id').value;
            const password = document.getElementById('password').value;
            
            if (!studentId || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
                return false;
            }
            
            // Validate Student ID format
            if (!/^[0-9]{2}-[0-9]{4}$/.test(studentId)) {
                e.preventDefault();
                alert('Student ID must be in the format NN-NNNN (e.g., 23-0001)');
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
