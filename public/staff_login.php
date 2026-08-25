<?php
// --- Staff Login ---
require_once __DIR__ . '/../config/bootstrap.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    verify_csrf();
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');

    if ($username && $password) {
        // Query the user table for staff users
        $sql = "SELECT * FROM user WHERE username = ? AND role = 'staff'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username]);
        $staff = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($staff && password_verify($password, $staff["password_hash"])) {
            // Set session variables for staff
            $_SESSION["staff_id"] = $staff["user_id"];
            $_SESSION["staff_username"] = $staff["username"];
            $_SESSION["staff_email"] = $staff["email"];
            $_SESSION["role"] = $staff["role"];

            login_session_regenerate();

            // Redirect to staff dashboard
            header("Location: staff_dashboard.php");
            exit;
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
    <title>Staff Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="card shadow">
    <h3 class="text-center mb-3">
        <i class="fas fa-user-tie me-2"></i>Staff Login
    </h3>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-custom"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <div class="form-floating mb-3">
            <input type="text"
                   name="username"
                   id="username"
                   placeholder=" "
                   class="form-control"
                   required>
            <label for="username">Username</label>
        </div>

        <div class="form-floating mb-3">
            <input type="password"
                   name="password"
                   id="password"
                   placeholder=" "
                   class="form-control"
                   required>
            <label for="password">Password</label>
        </div>

        <button type="submit" class="btn btn-primary w-100 mb-3">
            <i class="fas fa-sign-in-alt me-2"></i>Login
        </button>
    </form>

    <div class="text-center">
        <small class="text-muted">
            <i class="fas fa-users me-1"></i>
            Staff access only
        </small>
    </div>
</div>

<style>
/* Staff-themed gradient background */
body {
    height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0;
    background: linear-gradient(135deg, #2d5a27, #4a7c59, #5d9cec);
    background-size: 400% 400%;
    animation: gradient 20s ease infinite;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}

@keyframes gradient {
    0% {background-position: 0% 50%;}
    25% {background-position: 100% 50%;}
    50% {background-position: 100% 100%;}
    75% {background-position: 0% 100%;}
    100% {background-position: 0% 50%;}
}

.card {
    width: 400px;
    padding: 2.5rem;
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(15px);
    -webkit-backdrop-filter: blur(15px);
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 1.5rem;
    box-shadow: 
        0 8px 32px rgba(0, 0, 0, 0.3),
        0 0 0 1px rgba(255, 255, 255, 0.1),
        inset 0 1px 0 rgba(255, 255, 255, 0.2);
    color: #fff;
    position: relative;
    overflow: hidden;
}

.card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, #4CAF50, #81C784, #A5D6A7);
    border-radius: 1.5rem 1.5rem 0 0;
}

.card h3 {
    color: #fff;
    font-weight: 600;
    text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
}

.form-floating .form-control {
    background: rgba(255, 255, 255, 0.15);
    border: 1px solid rgba(255, 255, 255, 0.3);
    color: #fff;
    transition: all 0.3s ease;
    height: 58px;
    padding: 1rem 0.75rem 0.25rem 0.75rem;
}

.form-floating .form-control:focus {
    background: rgba(255, 255, 255, 0.2);
    border-color: rgba(255, 255, 255, 0.5);
    box-shadow: 0 0 0 0.25rem rgba(255, 255, 255, 0.1);
    color: #fff;
}

.form-floating .form-control:focus ~ label,
.form-floating .form-control:not(:placeholder-shown) ~ label {
    opacity: 0.65;
    transform: scale(0.85) translateY(-0.5rem) translateX(0.15rem);
    color: rgba(255, 255, 255, 0.9);
}

.form-floating .form-control::placeholder {
    color: transparent;
}

.form-floating label {
    color: rgba(255, 255, 255, 0.8);
    padding: 1rem 0.75rem;
    pointer-events: none;
    transform-origin: 0 0;
    transition: opacity 0.1s ease-in-out, transform 0.1s ease-in-out;
}

.btn-primary {
    background: linear-gradient(45deg, #4CAF50, #66BB6A);
    border: none;
    color: #fff;
    font-weight: 600;
    padding: 0.8rem;
    border-radius: 0.8rem;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
}

.btn-primary:hover {
    background: linear-gradient(45deg, #388E3C, #4CAF50);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
}

.btn-primary:active {
    transform: translateY(0);
}

.alert-custom {
    background: rgba(220, 53, 69, 0.2);
    border: 1px solid rgba(220, 53, 69, 0.3);
    color: #fff;
    border-radius: 0.8rem;
    backdrop-filter: blur(10px);
}

.text-muted {
    color: rgba(255, 255, 255, 0.6) !important;
}

/* Font Awesome icons */
@import url('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css');

/* Responsive design */
@media (max-width: 480px) {
    .card {
        width: 90%;
        padding: 2rem;
        margin: 1rem;
    }
}
</style>

</body>
</html>