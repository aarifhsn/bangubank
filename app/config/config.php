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


try {
    // Connect to MySQL without specifying a database first
    $dsn = "mysql:host=$host;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Create the database if it doesn't exist
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db`");
    $pdo->exec("USE `$db`");

    // Verify that the users table exists (migrations must have been run).
    // If not, the app hasn't been set up yet — point the developer to Phinx.
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = 'users'");
    $stmt->execute([$db]);
    $tableExists = $stmt->fetchColumn();

    if (!$tableExists) {
        echo "<div style='padding: 16px; background-color: #fef3c7; color: #92400e; font-weight: bold; text-align: center; font-family: sans-serif;'>
            Database <code>$db</code> is empty. Run <code>vendor/bin/phinx migrate</code> to set up the schema, then <code>php seed.php</code> for demo data.
        </div>";
        exit();
    }
} catch (PDOException $e) {
    // Log the real error and show a generic message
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
