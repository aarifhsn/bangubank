<?php

/**
 * BanguBank Session Bootstrap
 *
 * Centralizes session configuration, timeout checks,
 * CSRF token initialization, security headers, and error handling.
 *
 * IMPORTANT: Include this AFTER loading config, but BEFORE any output.
 * Usage: require __DIR__ . '/bootstrap.php';
 */

// ─── Global Error Handler ──────────────────────────────────────────────────
// Captures ALL PHP errors/exceptions, logs them to storage/php_error.log,
// and (in dev mode) renders a styled banner on the page where the error occurred.
error_reporting(E_ALL);
ini_set('display_errors', 0);         // Don't show raw PHP errors — our handler displays styled ones
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../storage/php_error.log');

// Fatal errors (shutdown)
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        error_log("[FATAL] {$error['message']} in {$error['file']}:{$error['line']}");
        // Collect for dev bar if session is active
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_dev_errors'][] = [
                'type' => 'FATAL',
                'message' => $error['message'],
                'file' => basename($error['file']),
                'line' => $error['line'],
            ];
        }
    }
});

// Uncaught exceptions
set_exception_handler(function (Throwable $e) {
    error_log("[EXCEPTION] {$e->getMessage()} in {$e->getFile()}:{$e->getLine()}");
    if (($_ENV['APP_ENV'] ?? 'development') !== 'production') {
        echo '<div style="background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:12px 16px;margin:8px;border-radius:8px;font-size:13px;font-family:monospace;white-space:pre-wrap">'
            . htmlspecialchars("EXCEPTION: {$e->getMessage()}\nFile: {$e->getFile()}:{$e->getLine()}") . '</div>';
    } else {
        http_response_code(500);
        echo '<h1>Something went wrong.</h1>';
    }
    exit;
});

// Warnings, notices, deprecated
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    if (!(error_reporting() & $errno)) return true; // Respect @ suppression
    $levels = [E_WARNING => 'WARNING', E_NOTICE => 'NOTICE', E_DEPRECATED => 'DEPRECATED', E_USER_ERROR => 'USER_ERROR', E_USER_WARNING => 'USER_WARNING', E_USER_NOTICE => 'USER_NOTICE'];
    $level = $levels[$errno] ?? "ERROR($errno)";
    error_log("[{$level}] {$errstr} in {$errfile}:{$errline}");
    // Collect for dev bar
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_dev_errors'][] = [
            'type' => $level,
            'message' => $errstr,
            'file' => basename($errfile),
            'line' => $errline,
        ];
    }
    // In dev mode, also render a visible banner immediately
    if (($_ENV['APP_ENV'] ?? 'development') !== 'production') {
        echo '<div style="background:#fef9c3;border:1px solid #fde047;color:#854d0e;padding:8px 12px;margin:4px 8px;border-radius:6px;font-size:12px;font-family:monospace;white-space:pre-wrap">'
            . htmlspecialchars("[{$level}] {$errstr} in {$errfile}:{$errline}") . '</div>';
    }
    return true;
});

// --- 7.6: Security Headers ---
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:;");

// --- 1.3: Session cookie hardening ---
// Set HttpOnly, SameSite=Strict before session starts
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,             // session cookie (expires on browser close)
        'path'     => '/',
        'domain'   => '',
        'secure'   => isset($_SERVER['HTTPS']), // true if HTTPS
        'httponly' => true,           // not accessible via JS
        'samesite' => 'Strict',       // prevents CSRF via cross-site requests
    ]);
    session_start();
}

// --- 1.5: Session inactivity timeout (30 minutes) ---
$sessionTimeout = 1800; // 30 minutes
$currentPage   = basename($_SERVER['PHP_SELF']);

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $sessionTimeout)) {
    $_SESSION = [];
    session_destroy();
    // Don't redirect if already on login page (avoids loops)
    if ($currentPage !== 'login.php') {
        header('Location: login.php');
        exit;
    }
}
$_SESSION['last_activity'] = time();

// --- 1.3: Regenerate session ID periodically (every 30 min) to prevent fixation ---
if (!isset($_SESSION['last_regeneration'])) {
    $_SESSION['last_regeneration'] = time();
} elseif (time() - $_SESSION['last_regeneration'] > 1800) {
    session_regenerate_id(true);
    $_SESSION['last_regeneration'] = time();
}

// --- CSRF: Seed token if not present ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
