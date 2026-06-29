<?php

declare(strict_types=1);

/**
 * BanguBank REST API — Front Controller
 *
 * Routes all /api/v1/* requests to the appropriate handler.
 * Auth: JWT Bearer tokens via firebase/php-jwt.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// Load config and bootstrap
$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];

// CORS headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/helpers.php';

// Parse the route
$uri      = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method   = $_SERVER['REQUEST_METHOD'];
$path     = rtrim($uri, '/');

// Route map: [method, path_pattern, handler_file]
$routes = [
    // Auth
    ['POST', '/api/v1/auth/login',      __DIR__ . '/AuthController.php',   'handle_login'],
    ['POST', '/api/v1/auth/register',   __DIR__ . '/AuthController.php',   'handle_register'],

    // Accounts
    ['GET',  '/api/v1/accounts',         __DIR__ . '/AccountController.php', 'handle_list'],
    ['GET',  '/api/v1/accounts/{id}',    __DIR__ . '/AccountController.php', 'handle_show'],

    // Transactions
    ['GET',  '/api/v1/transactions',             __DIR__ . '/TransactionController.php', 'handle_list'],
    ['POST', '/api/v1/transactions/deposit',     __DIR__ . '/TransactionController.php', 'handle_deposit'],
    ['POST', '/api/v1/transactions/withdraw',    __DIR__ . '/TransactionController.php', 'handle_withdraw'],
    ['POST', '/api/v1/transactions/transfer',    __DIR__ . '/TransactionController.php', 'handle_transfer'],

    // Loans
    ['GET',  '/api/v1/loans',            __DIR__ . '/LoanController.php',   'handle_list'],
    ['POST', '/api/v1/loans/apply',      __DIR__ . '/LoanController.php',   'handle_apply'],
];

$matched = false;

foreach ($routes as [$routeMethod, $routePattern, $handlerFile, $handlerFn]) {
    // Convert {id} pattern to regex
    $regex = preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', $routePattern);
    $regex = '#^' . $regex . '$#';

    if ($method === $routeMethod && preg_match($regex, $path, $matches)) {
        $matched = true;

        // Only call get_auth_user() for protected routes (not auth/*)
        if (!str_contains($routePattern, '/auth/')) {
            $authUser = get_auth_user();
            $_REQUEST['_auth_user'] = $authUser;
        }

        // Extract path params
        $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
        $_REQUEST['_route_params'] = $params;

        require $handlerFile;
        $handlerFn($pdo);
        break;
    }
}

if (!$matched) {
    json_error('Route not found. Available endpoints: /api/v1/auth/login, /api/v1/accounts, /api/v1/transactions, /api/v1/loans', 404);
}
