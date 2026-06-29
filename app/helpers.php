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

// ---------------------------------------------------------------------------
// 7.5: RBAC helpers
// ---------------------------------------------------------------------------

/**
 * Require that the currently logged-in user has the given permission.
 * Redirects to an "unauthorized" notice or login if not permitted.
 *
 * Usage:  require_permission($pdo, 'view_customers');
 */
if (!function_exists('require_permission')) {
    function require_permission(PDO $pdo, string $permission): void
    {
        // Must be logged in at all
        if (!isset($_SESSION['email'])) {
            header('Location: ../login.php');
            exit;
        }

        $role = new \Bangubank\Models\Role($pdo);
        if (!$role->currentUserHasPermission($permission)) {
            // Show a clean 403 unauthorized page
            http_response_code(403);
            echo <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head><meta charset="UTF-8"><title>Access Denied</title>
            <script src="https://cdn.tailwindcss.com"></script>
            <style>* { font-family: 'Inter', system-ui, sans-serif; }</style>
            </head>
            <body class="h-full bg-slate-100">
              <div class="flex flex-col items-center justify-center min-h-screen">
                <h1 class="text-6xl font-bold text-red-600">403</h1>
                <p class="mt-4 text-xl text-gray-700">You do not have permission to access this page.</p>
                <p class="mt-2 text-gray-500">Contact an administrator if you believe this is an error.</p>
                <a href="../logout.php" class="mt-6 text-emerald-600 hover:underline">Log out</a>
              </div>
            </body>
            </html>
            HTML;
            exit;
        }
    }
}

/**
 * Get the Role model instance for the current user's permissions.
 * Useful for permission-aware template rendering (e.g., conditionally showing nav items).
 */
if (!function_exists('get_role_model')) {
    function get_role_model(PDO $pdo): \Bangubank\Models\Role
    {
        static $role = null;
        if ($role === null) {
            $role = new \Bangubank\Models\Role($pdo);
        }
        return $role;
    }
}

/**
 * Check if the current user has a permission — shorthand for use in templates.
 */
if (!function_exists('user_can')) {
    function user_can(PDO $pdo, string $permission): bool
    {
        $role = get_role_model($pdo);
        return $role->currentUserHasPermission($permission);
    }
}
