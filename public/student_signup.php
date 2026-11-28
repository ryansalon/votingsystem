<?php
require_once __DIR__ . '/../config/bootstrap.php';

$errors = [];
$success = '';

// ✅ Fetch institutes for dropdown
$institutes = $pdo->query("SELECT institute_name, program_name FROM institute ORDER BY institute_name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $student_id  = mb_substr(trim($_POST['student_id'] ?? ''), 0, 10);
    $first       = mb_substr(trim($_POST['first_name'] ?? ''), 0, 50);
    $middle      = mb_substr(trim($_POST['middle_name'] ?? ''), 0, 50);
    $last        = mb_substr(trim($_POST['last_name'] ?? ''), 0, 50);
    $year_level  = trim($_POST['year_level'] ?? '');
    $school_year = mb_substr(trim($_POST['school_year'] ?? ''), 0, 100);
    $semester    = mb_substr(trim($_POST['semester'] ?? ''), 0, 100);
    $password    = $_POST['password'] ?? '';
    $confirm     = $_POST['confirm_password'] ?? '';

    // ✅ Extract institute_name and program_name from combined dropdown
    $combo = explode('|', $_POST['institute_program'] ?? '');
    $institute_name = isset($combo[0]) ? mb_substr(trim($combo[0]), 0, 100) : '';
    $program_name   = isset($combo[1]) ? mb_substr(trim($combo[1]), 0, 100) : '';

    // Validation
    if (!$student_id || !$first || !$last || !$institute_name || !$program_name || !$year_level || !$school_year || !$semester || !$password) {
        $errors[] = "All fields are required.";
    }

    if ($student_id && !preg_match('/^[0-9]{2}-[0-9]{4}$/', $student_id)) {
        $errors[] = "Student ID must be in the format NN-NNNN (e.g., 23-0001).";
    }

    // Validate school year format (YYYY-YYYY)
    if ($school_year && !preg_match('/^[0-9]{4}-[0-9]{4}$/', $school_year)) {
        $errors[] = "School Year must be in the format YYYY-YYYY (e.g., 2024-2025).";
    }

    if ($semester && !in_array($semester, ['1st', '2nd'], true)) {
        $errors[] = "Invalid semester selected.";
    }

    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }

    // Insert if valid (accounts start as 'pending' until an admin approves)
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT student_id FROM student WHERE student_id = :id");
        $stmt->execute(['id' => $student_id]);

        if ($stmt->fetch()) {
            $errors[] = "Student ID already registered.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $insert = $pdo->prepare("
                INSERT INTO student 
                (student_id, first_name, middle_name, last_name, institute_name, program_name, year_level, school_year, semester, password_hash, status) 
                VALUES (:id, :first, :middle, :last, :institute, :program, :year, :school_year, :semester, :pass, 'pending')
            ");

            try {
                $insert->execute([
                    'id'          => $student_id,
                    'first'       => $first,
                    'middle'      => $middle,
                    'last'        => $last,
                    'institute'   => $institute_name,
                    'program'     => $program_name,
                    'year'        => $year_level,
                    'school_year' => $school_year,
                    'semester'    => $semester,
                    'pass'        => $hash
                ]);

                $success = "Registration submitted! Your account is pending administrator approval before you can <a href='login_student.php' class='text-green-400 underline'>log in</a>.";
            } catch (PDOException $ex) {
                error_log('Student signup failed: ' . $ex->getMessage());
                $errors[] = "Registration failed. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Sign Up - CPSC Voting System</title>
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
            background: url('csg.jpg') center/cover no-repeat fixed;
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
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.9) 0%, rgba(4, 120, 87, 0.9) 100%);
            backdrop-filter: blur(10px);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, rgba(4, 120, 87, 0.9) 0%, rgba(6, 95, 70, 0.9) 100%);
        }

        /* Gold accent for links */
        .gold-link {
            color: rgba(245, 158, 11, 0.9);
        }

        .gold-link:hover {
            color: rgba(245, 158, 11, 1);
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

        /* Form grid styling */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-gray-800">

    <!-- Main Card -->
    <div class="main-card w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden relative">
        
        <!-- Header -->
        <header class="header-transparent text-white p-6 text-center rounded-t-2xl">
            <div class="flex flex-col items-center space-y-4">
                <!-- Logo Section - Side by Side -->
                <div class="logo-container">
                    <img src="cpsc logo2.png" alt="CPSC Logo" class="logo">
                    <img src="cpsc-csg.png" alt="CPSC CSG Logo" class="logo">
                </div>
                
                <h1 class="text-2xl font-extrabold mt-2">
                    Student Registration
                </h1>
                <p class="text-purple-100 text-sm italic">
                    Camiguin Polytechnic State College
                </p>
                <p class="text-sm font-light pt-1">
                    Create your voting account
                </p>
            </div>
        </header>

        <!-- Form Container -->
        <div class="p-6">
            <!-- Student Icon -->
            <div class="flex justify-center mb-4">
                <div class="bg-green-500/20 p-4 rounded-full border border-green-400/30">
                    <i data-lucide="user-plus" class="w-12 h-12 text-green-400"></i>
                </div>
            </div>

            <h2 class="text-xl font-bold text-white text-center mb-6">Create Your Account</h2>
            
            <?php if (!empty($errors)): ?>
                <?php foreach ($errors as $error): ?>
                    <div class="error-message p-3 mb-4 text-red-300 rounded-lg text-sm font-medium">
                        <div class="flex items-center">
                            <i data-lucide="alert-circle" class="w-5 h-5 mr-2"></i>
                            <?= htmlspecialchars($error) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="bg-green-500/20 p-3 mb-4 text-green-300 rounded-lg text-sm font-medium border border-green-400/30">
                    <div class="flex items-center">
                        <i data-lucide="check-circle" class="w-5 h-5 mr-2"></i>
                        <?= $success ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Registration Form -->
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <!-- Student ID -->
                    <div>
                        <label for="student_id" class="block text-sm font-medium text-gray-200 mb-1">Student ID <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="id-card" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="text" id="student_id" name="student_id" required 
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="23-0001"
                                pattern="[0-9]{2}-[0-9]{4}"
                                title="Format: NN-NNNN (e.g., 23-0001)"
                                value="<?= htmlspecialchars($_POST['student_id'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Year Level -->
                    <div>
                        <label for="year_level" class="block text-sm font-medium text-gray-200 mb-1">Year Level <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="graduation-cap" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <select id="year_level" name="year_level" required
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white focus:outline-none focus:ring-2 focus:ring-green-500 transition appearance-none">
                                <option value="" class="text-gray-800">Select Year Level</option>
                                <option value="1" <?= (($_POST['year_level'] ?? '') === '1') ? 'selected' : '' ?> class="text-gray-800">1st Year</option>
                                <option value="2" <?= (($_POST['year_level'] ?? '') === '2') ? 'selected' : '' ?> class="text-gray-800">2nd Year</option>
                                <option value="3" <?= (($_POST['year_level'] ?? '') === '3') ? 'selected' : '' ?> class="text-gray-800">3rd Year</option>
                                <option value="4" <?= (($_POST['year_level'] ?? '') === '4') ? 'selected' : '' ?> class="text-gray-800">4th Year</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <!-- School Year -->
                    <div>
                        <label for="school_year" class="block text-sm font-medium text-gray-200 mb-1">School Year <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="calendar" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="text" id="school_year" name="school_year" required 
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="2024-2025"
                                pattern="[0-9]{4}-[0-9]{4}"
                                title="Format: YYYY-YYYY (e.g., 2024-2025)"
                                value="<?= htmlspecialchars($_POST['school_year'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Semester -->
                    <div>
                        <label for="semester" class="block text-sm font-medium text-gray-200 mb-1">Semester <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="calendar" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <select id="semester" name="semester" required
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white focus:outline-none focus:ring-2 focus:ring-green-500 transition appearance-none">
                                <option value="" class="text-gray-800">Select Semester</option>
                                <option value="1st" <?= (($_POST['semester'] ?? '') === '1st') ? 'selected' : '' ?> class="text-gray-800">1st Semester</option>
                                <option value="2nd" <?= (($_POST['semester'] ?? '') === '2nd') ? 'selected' : '' ?> class="text-gray-800">2nd Semester</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Institute and Program -->
                <div>
                    <label for="institute_program" class="block text-sm font-medium text-gray-200 mb-1">Institute and Program <span class="text-red-400">*</span></label>
                    <div class="relative">
                        <i data-lucide="building" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <select id="institute_program" name="institute_program" required
                            class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white focus:outline-none focus:ring-2 focus:ring-green-500 transition appearance-none">
                            <option value="" class="text-gray-800">-- Select Institute & Program --</option>
                            <?php
                            $currentInstitute = '';
                            foreach ($institutes as $inst):
                                if ($currentInstitute !== $inst['institute_name']) {
                                    if ($currentInstitute !== '') {
                                        echo '</optgroup>';
                                    }
                                    echo '<optgroup label="' . htmlspecialchars($inst['institute_name']) . '" class="text-gray-800">';
                                    $currentInstitute = $inst['institute_name'];
                                }

                                $value = $inst['institute_name'] . '|' . $inst['program_name'];
                                $selected = (($_POST['institute_program'] ?? '') === $value) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= $selected ?> class="text-gray-800">
                                    <?= htmlspecialchars($inst['program_name'] ?? '(No Program)') ?>
                                </option>
                            <?php
                            endforeach;
                            if ($currentInstitute !== '') {
                                echo '</optgroup>';
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid">
                    <!-- First Name -->
                    <div>
                        <label for="first_name" class="block text-sm font-medium text-gray-200 mb-1">First Name <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="text" id="first_name" name="first_name" required 
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="Enter first name"
                                value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Last Name -->
                    <div>
                        <label for="last_name" class="block text-sm font-medium text-gray-200 mb-1">Last Name <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="text" id="last_name" name="last_name" required 
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="Enter last name"
                                value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <!-- Middle Name -->
                <div>
                    <label for="middle_name" class="block text-sm font-medium text-gray-200 mb-1">Middle Name</label>
                    <div class="relative">
                        <i data-lucide="user" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                        <input type="text" id="middle_name" name="middle_name"
                            class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                            placeholder="Enter middle name (optional)"
                            value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-grid">
                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-200 mb-1">Password <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="lock" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="password" id="password" name="password" required
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="Enter password">
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-300" onclick="togglePassword('password', 'passwordToggle')">
                                <i data-lucide="eye" id="passwordToggle" class="w-5 h-5"></i>
                            </button>
                        </div>
                        <p class="text-gray-400 text-xs mt-1">Must be at least 8 characters</p>
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-200 mb-1">Confirm Password <span class="text-red-400">*</span></label>
                        <div class="relative">
                            <i data-lucide="lock" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400"></i>
                            <input type="password" id="confirm_password" name="confirm_password" required
                                class="input-field w-full pl-10 pr-4 py-3 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 transition"
                                placeholder="Confirm password">
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-300" onclick="togglePassword('confirm_password', 'confirmPasswordToggle')">
                                <i data-lucide="eye" id="confirmPasswordToggle" class="w-5 h-5"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-primary w-full py-3 rounded-lg font-semibold text-white transition duration-300 shadow-lg hover:shadow-xl mt-4 flex items-center justify-center">
                    <i data-lucide="user-plus" class="w-5 h-5 mr-2"></i>
                    Create Account
                </button>
            </form>

            <!-- Additional Links -->
            <div class="mt-6 space-y-3 text-center">
                <div>
                    <p class="text-gray-300 text-sm">
                        Already have an account? 
                        <a href="login_student.php" class="gold-link font-medium hover:underline">Login here</a>
                    </p>
                </div>
                <div>
                    <a href="index.php" class="inline-flex items-center text-gray-300 hover:text-white transition">
                        <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                        Back to Homepage
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Init Lucide -->
    <script>
        lucide.createIcons();
        
        // Show/Hide Password functionality
        function togglePassword(fieldId, toggleIconId) {
            const passwordField = document.getElementById(fieldId);
            const toggleIcon = document.getElementById(toggleIconId);
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.setAttribute('data-lucide', 'eye-off');
            } else {
                passwordField.type = 'password';
                toggleIcon.setAttribute('data-lucide', 'eye');
            }
            lucide.createIcons();
        }
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const studentId = document.getElementById('student_id').value;
            const schoolYear = document.getElementById('school_year').value;
            const semester = document.getElementById('semester').value;
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (!studentId || !schoolYear || !semester || !password || !confirmPassword) {
                e.preventDefault();
                alert('Please fill in all required fields');
                return false;
            }
            
            // Validate Student ID format
            if (!/^[0-9]{2}-[0-9]{4}$/.test(studentId)) {
                e.preventDefault();
                alert('Student ID must be in the format NN-NNNN (e.g., 23-0001)');
                return false;
            }
            
            // Validate School Year format (YYYY-YYYY)
            if (!/^[0-9]{4}-[0-9]{4}$/.test(schoolYear)) {
                e.preventDefault();
                alert('School Year must be in the format YYYY-YYYY (e.g., 2024-2025)');
                return false;
            }
            
            // Validate password match
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            // Validate password length
            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long!');
                return false;
            }
        });
    </script>
</body>
</html>
