<?php

declare(strict_types=1);

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Send a JSON response with the given status code.
 */
function json_response(mixed $data, int $code = 200, string $message = ''): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    $response = ['success' => $code >= 200 && $code < 300, 'data' => $data];
    if ($message) {
        $response['message'] = $message;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a JSON error response.
 */
function json_error(string $message, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Get the authenticated user from the JWT in the Authorization header.
 *
 * Returns the decoded token payload on success, or sends a 401 and exits.
 */
function get_auth_user(): object
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (empty($authHeader)) {
        json_error('Authorization header is required', 401);
    }

    if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
        json_error('Invalid Authorization header format. Use: Bearer <token>', 401);
    }

    $token = $matches[1];
    $secret = $_ENV['JWT_SECRET'] ?? 'bangubank-dev-secret-change-in-production';

    try {
        $decoded = JWT::decode($token, new Key($secret, 'HS256'));
        return $decoded;
    } catch (\Exception $e) {
        json_error('Invalid or expired token: ' . $e->getMessage(), 401);
    }
}

/**
 * Validate that required fields are present in input data.
 *
 * @param array $data   The input data
 * @param array $fields Field names that are required
 */
function validate_required(array $data, array $fields): void
{
    $missing = [];
    foreach ($fields as $field) {
        if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
            $missing[] = $field;
        }
    }
    if (!empty($missing)) {
        json_error('Missing required fields: ' . implode(', ', $missing), 422);
    }
}

/**
 * Get JSON input from the request body.
 */
function get_json_input(): array
{
    $input = json_decode(file_get_contents('php://input'), true);
    return is_array($input) ? $input : [];
}

/**
 * Get the base path for building API links.
 */
function api_base(): string
{
    $scheme = $_SERVER['REQUEST_SCHEME'] ?? 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return "{$scheme}://{$host}";
}
