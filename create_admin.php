<?php
require_once __DIR__ . '/config/connect.php'; // adjust path if needed

$username = "admin";             // your desired username
$password = "admin123";          // your desired password
$email    = "admin@example.com"; // optional email
$role     = "admin";

// Hash the password securely
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("
        INSERT INTO user (username, password_hash, role, email)
        VALUES (:username, :password_hash, :role, :email)
    ");

    $stmt->execute([
        ':username'      => $username,
        ':password_hash' => $hash,
        ':role'          => $role,
        ':email'         => $email
    ]);

    echo "✅ Admin account created successfully!<br>";
    echo "Username: {$username}<br>";
    echo "Password: {$password} (hashed in DB)";
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
