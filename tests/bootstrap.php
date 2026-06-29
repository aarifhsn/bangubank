<?php
// Suppress all errors during bootstrap to avoid PHPUnit swallowing output
error_reporting(0);

require_once __DIR__ . '/../vendor/autoload.php';

if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->safeLoad();
}

// Re-enable error reporting for actual tests
error_reporting(E_ALL);

// Set environment to testing
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

// Set the database connection details for testing
putenv('DB_HOST=' . ($_ENV['TEST_DB_HOST'] ?? '127.0.0.1'));
putenv('DB_NAME=' . ($_ENV['TEST_DB_NAME'] ?? 'ownbank_test'));
putenv('DB_USER=' . ($_ENV['TEST_DB_USER'] ?? 'root'));
putenv('DB_PASS=' . ($_ENV['TEST_DB_PASS'] ?? ''));
putenv('STORAGE_METHOD=database');

// Mark DB availability — tests check for this constant in setUp()
// If we can connect to MySQL, it's available; otherwise skip DB tests
try {
    $testPdo = new PDO(
        'mysql:host=' . ($_ENV['TEST_DB_HOST'] ?? '127.0.0.1') . ';dbname=' . ($_ENV['TEST_DB_NAME'] ?? 'ownbank_test') . ';charset=utf8mb4',
        $_ENV['TEST_DB_USER'] ?? 'root',
        $_ENV['TEST_DB_PASS'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
    );
    $testPdo = null;
    // DB is available - do NOT define DB_UNAVAILABLE so tests run
} catch (PDOException $e) {
    define('DB_UNAVAILABLE', true);
}
