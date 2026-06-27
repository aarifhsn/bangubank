<?php

// Load global helpers (output escaping, etc.)
require_once __DIR__ . '/../helpers.php';

// Load .env file if available (keep backward-compatible defaults)
if (file_exists(__DIR__ . '/../../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
    $dotenv->safeLoad();
}

// Define storage method:
$storageMethod = $_ENV['STORAGE_METHOD'] ?? 'database'; // Option - 'file' or 'database'

$host = $_ENV['DB_HOST'] ?? 'localhost';
$db   = $_ENV['DB_NAME'] ?? 'ownbank';
$user = $_ENV['DB_USER'] ?? 'root';
$pass = $_ENV['DB_PASS'] ?? '';

$filePath = __DIR__ . '/../../storage/users.json';
$transactionLogPath = __DIR__ . '/../../storage/transactions.json';

$filePath = __DIR__ . '/../../storage/users.json';
$transactionLogPath = __DIR__ . '/../../storage/transactions.json';


try {
    // Connect to MySQL without specifying a database first
    $dsn = "mysql:host=$host;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Create the database if it doesn't exist
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db`");
    $pdo->exec("USE `$db`");

    // FIX 1.6: Use prepared statement instead of interpolated string
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = 'users'");
    $stmt->execute([$db]);
    $tableExists = $stmt->fetchColumn();

    if (!$tableExists) {

        // Create users table
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role VARCHAR(255) DEFAULT 'customer',
            balance DECIMAL(10,2) DEFAULT 0,
            account_number VARCHAR(20) UNIQUE DEFAULT NULL,
            status VARCHAR(20) DEFAULT 'active',
            INDEX idx_account_number (account_number)
        )");

        // Create transactions table
        $pdo->exec("CREATE TABLE IF NOT EXISTS transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type ENUM('deposit', 'withdraw', 'transfer'),
            sender_email VARCHAR(255) NOT NULL,
            receiver_name VARCHAR(255) NOT NULL,
            receiver_email VARCHAR(255) NOT NULL,
            amount DECIMAL(15, 2),
            date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )");

        // Create login_attempts table for rate limiting (1.2)
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email (email),
            INDEX idx_ip (ip_address),
            INDEX idx_attempted_at (attempted_at)
        )");

        echo "<div style='padding: 10px; background-color: #4CAF50; color: white; font-weight: bold; text-align: center;'>
         Database and tables set up successfully!
       </div>";
    }

    // Migrations for existing databases — add account_number column if missing
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN account_number VARCHAR(20) UNIQUE DEFAULT NULL AFTER balance");
    } catch (PDOException $e) {
        // Column already exists — ignore
    }
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN status VARCHAR(20) DEFAULT 'active' AFTER account_number");
    } catch (PDOException $e) {
        // Column already exists — ignore
    }
    try {
        $pdo->exec("ALTER TABLE users ADD INDEX idx_account_number (account_number)");
    } catch (PDOException $e) {
        // Index already exists — ignore
    }
    // Add password_resets table if not exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        token VARCHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email (email),
        INDEX idx_token (token)
    )");
} catch (PDOException $e) {
    // FIX 1.7: Log the real error and show a generic message
    error_log("Database connection error: " . $e->getMessage());
    echo "A database error occurred. Please check the server logs or contact support.";
    exit();
}

// Return the configuration array
return [
    'pdo' => $pdo,
    'filePath' => $filePath,
    'transactionLogPath' => $transactionLogPath,
    'storageMethod' => $storageMethod,
];
