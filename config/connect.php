<?php


$host     = 'localhost';       
$dbname   = 'votingsystem';   
$username = 'root';            
$password = '';                


$dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";

try {
    // Create PDO instance
    $pdo = new PDO($dsn, $username, $password);

    
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    

} catch (PDOException $e) {
    
    die(" Database connection failed: " . $e->getMessage());
}

