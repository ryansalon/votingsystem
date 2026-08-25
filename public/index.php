<?php
require_once __DIR__ . '/../config/bootstrap.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CPSC Voting System - Home</title>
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

        .main-card {
            background-color: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }
        
        .header-transparent {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(15px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.9) 0%, rgba(4, 120, 87, 0.9) 100%);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, rgba(4, 120, 87, 0.9) 0%, rgba(6, 95, 70, 0.9) 100%);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
        }

        .gold-link {
            color: rgba(245, 158, 11, 0.9);
        }

        .gold-link:hover {
            color: rgba(245, 158, 11, 1);
        }
        
        .admin-icon {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: rgba(0, 0, 0, 0.5);
            border-radius: 50%;
            padding: 0.75rem;
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .admin-icon:hover {
            background: rgba(0, 0, 0, 0.7);
            transform: scale(1.1);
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
        }
        
        /* Animated elements */
        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
            100% { transform: translateY(0px); }
        }
        
        .floating {
            animation: float 6s ease-in-out infinite;
        }
        
        /* Text glow effect */
        .text-glow {
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.5);
        }
        
        /* Pulse animation for CTA */
        @keyframes pulse-glow {
            0% { box-shadow: 0 0 0 0 rgba(5, 150, 105, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(5, 150, 105, 0); }
            100% { box-shadow: 0 0 0 0 rgba(5, 150, 105, 0); }
        }
        
        .pulse-glow {
            animation: pulse-glow 2s infinite;
        }

        .inspiration-text {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1) 0%, rgba(255, 255, 255, 0.05) 100%);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-gray-800">
    <!-- Admin Icon -->
    <a href="staff_admin_login.php" class="admin-icon text-white z-10">
        <i data-lucide="shield-check" class="w-6 h-6"></i>
    </a>

    <!-- Main Card -->
    <div class="main-card w-full max-w-4xl rounded-2xl shadow-2xl overflow-hidden relative">
        
        <!-- Header -->
        <header class="header-transparent text-white p-6 text-center rounded-t-2xl">
            <div class="flex flex-col items-center space-y-4">
                <!-- Logo Section - Side by Side -->
                <div class="logo-container">
                    <img src="cpsc logo2.png" alt="CPSC Logo" class="logo">
                    <img src="cpsc-csg.png" alt="CPSC CSG Logo" class="logo">
                </div>
                
                <h1 class="text-4xl md:text-5xl font-extrabold mt-2 text-glow">
                    CPSC Central Student Government Voting System
                </h1>
                <p class="text-purple-100 text-lg italic">
                    Camiguin Polytechnic State College
                </p>
                <p class="text-purple-100 text-lg italic">
                    Balbagon, Mambajao, Camiguin
                </p>
                <p class="text-xl font-light pt-1">
                    Your Voice, Your Future
                </p>
            </div>
        </header>

        <!-- Main Content -->
        <div class="p-8 md:p-10">
            <!-- Hero Section -->
            <div class="text-center mb-12">
                <div class="floating mb-8">
                    <i data-lucide="vote" class="w-24 h-24 mx-auto text-white"></i>
                </div>
                
                <h2 class="text-3xl md:text-4xl font-bold text-white mb-6">
                    Shape Your Campus Destiny
                </h2>
                
                <!-- Inspiration Text -->
                <div class="inspiration-text rounded-2xl p-8 mb-8 text-left max-w-3xl mx-auto">
                    <div class="space-y-6">
                        <div class="flex items-start space-x-4">
                            <i data-lucide="star" class="w-6 h-6 text-yellow-400 mt-1 flex-shrink-0"></i>
                            <p class="text-gray-200 text-lg">
                                <span class="font-semibold text-white">Every vote counts</span> - Your single ballot can shape policies, 
                                create opportunities, and build a better campus community for everyone.
                            </p>
                        </div>
                        
                        <div class="flex items-start space-x-4">
                            <i data-lucide="users" class="w-6 h-6 text-blue-400 mt-1 flex-shrink-0"></i>
                            <p class="text-gray-200 text-lg">
                                <span class="font-semibold text-white">Be the change</span> - This is your chance to elect leaders who 
                                will represent your interests, amplify your voice, and work towards the CPSC you envision.
                            </p>
                        </div>
                        
                        <div class="flex items-start space-x-4">
                            <i data-lucide="target" class="w-6 h-6 text-green-400 mt-1 flex-shrink-0"></i>
                            <p class="text-gray-200 text-lg">
                                <span class="font-semibold text-white">Your legacy matters</span> - The decisions made today will impact 
                                future generations of students. Help create a lasting positive impact on our college.
                            </p>
                        </div>
                    </div>
                </div>
                
                <!-- Vote Now Button -->
                <div class="space-y-4">
                    <a href="login_student.php" class="inline-block">
                        <button class="btn-primary px-12 py-4 rounded-full font-bold text-white text-xl pulse-glow">
                            <i data-lucide="check-circle" class="w-6 h-6 inline-block mr-3 align-text-bottom"></i>
                            VOTE NOW
                        </button>
                    </a>
                    
                    <p class="text-gray-300 text-sm mt-4">
                        Secure • Anonymous • Transparent
                    </p>
                </div>
            </div>
            
            <!-- Quick Stats/Features -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-12">
                <div class="text-center p-6 rounded-xl bg-white/5 backdrop-blur-sm border border-white/10">
                    <i data-lucide="shield" class="w-12 h-12 mx-auto mb-4 text-green-400"></i>
                    <h3 class="text-lg font-bold text-white mb-2">Secure Voting</h3>
                    <p class="text-gray-300 text-sm">
                        Your vote is completely anonymous and encrypted
                    </p>
                </div>
                
                <div class="text-center p-6 rounded-xl bg-white/5 backdrop-blur-sm border border-white/10">
                    <i data-lucide="clock" class="w-12 h-12 mx-auto mb-4 text-green-400"></i>
                    <h3 class="text-lg font-bold text-white mb-2">Quick Process</h3>
                    <p class="text-gray-300 text-sm">
                        Cast your vote in just a few minutes
                    </p>
                </div>
                
                <div class="text-center p-6 rounded-xl bg-white/5 backdrop-blur-sm border border-white/10">
                    <i data-lucide="award" class="w-12 h-12 mx-auto mb-4 text-green-400"></i>
                    <h3 class="text-lg font-bold text-white mb-2">Make Impact</h3>
                    <p class="text-gray-300 text-sm">
                        Help elect leaders who represent you
                    </p>
                </div>
            </div>
            

            <!-- Sign Up Link -->
            <div class="mt-8 text-center">
                <p class="text-gray-300">
                    Don't have an account yet? 
                    <a href="student_signup.php" class="gold-link font-semibold hover:underline ml-1">
                        Register here to vote
                    </a>
                </p>
            </div>
        </div>
    </div>

    <!-- Init Lucide -->
    <script>
        lucide.createIcons();
    </script>
</body>
</html>