<?php

/**
 * BanguBank Session Bootstrap
 *
 * Centralizes session configuration, timeout checks,
 * CSRF token initialization, and security headers.
 *
 * IMPORTANT: Include this AFTER loading config, but BEFORE any output.
 * Usage: require __DIR__ . '/bootstrap.php';
 */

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
