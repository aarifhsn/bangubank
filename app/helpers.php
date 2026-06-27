<?php

/**
 * Global helpers for BanguBank
 *
 * FIX 0.4: Output-escaping helper to prevent stored XSS.
 * Use h($var) instead of echo $var everywhere user-supplied
 * or DB-retrieved values are rendered.
 */

if (!function_exists('h')) {
    function h($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('he')) {
    function he($value)
    {
        echo h($value);
    }
}

// ---------------------------------------------------------------------------
// 1.1: CSRF Protection helpers
// ---------------------------------------------------------------------------

/**
 * Returns the current CSRF token from the session.
 */
if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        return $_SESSION['csrf_token'] ?? '';
    }
}

/**
 * Echoes a hidden input field with the CSRF token.
 * Place inside any <form> that performs a state-changing POST.
 */
if (!function_exists('csrf_field')) {
    function csrf_field()
    {
        echo '<input type="hidden" name="_csrf_token" value="' . h(csrf_token()) . '">';
    }
}

/**
 * Validates the CSRF token from the POST data against the session token.
 * Call this at the top of every POST handler BEFORE processing the form.
 *
 * @param  string  $errorMessage  Optional custom error message.
 * @return bool                   True if valid, false otherwise.
 */
if (!function_exists('csrf_validate')) {
    function csrf_validate(&$errorMessage = null)
    {
        $token = $_POST['_csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            $errorMessage = $errorMessage ?: 'Invalid or expired form token. Please try again.';
            error_log('CSRF validation failed — possible cross-site request forgery attempt.');
            return false;
        }
        // Regenerate token after successful validation to prevent replay
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return true;
    }
}

// ---------------------------------------------------------------------------
// 3.10: Flash Message System — session-based, auto-clearing messages
// ---------------------------------------------------------------------------

/**
 * Store a flash message in the session.
 */
if (!function_exists('flash_set')) {
    function flash_set($key, $message)
    {
        $_SESSION['_flash'][$key] = $message;
    }
}

/**
 * Retrieve and clear a flash message from the session.
 */
if (!function_exists('flash_get')) {
    function flash_get($key)
    {
        if (isset($_SESSION['_flash'][$key])) {
            $msg = $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            return $msg;
        }
        return '';
    }
}

/**
 * Check if a flash message exists without consuming it.
 */
if (!function_exists('flash_has')) {
    function flash_has($key)
    {
        return isset($_SESSION['_flash'][$key]);
    }
}
