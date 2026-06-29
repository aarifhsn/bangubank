<?php

declare(strict_types=1);

use Bangubank\Models\User;
use Firebase\JWT\JWT;

/**
 * POST /api/v1/auth/login
 */
function handle_login(PDO $pdo): void
{
    $input = get_json_input();
    validate_required($input, ['email', 'password']);

    $user = new User($pdo);
    $appEnv = $_ENV['APP_ENV'] ?? 'development';

    // In production, only allow verified users; in dev/testing, allow all
    $userRecord = $user->getUserByEmail($input['email']);
    if (!$userRecord || !password_verify($input['password'], $userRecord['password'])) {
        json_error('Invalid email or password', 401);
    }

    // Check email verification
    if ($appEnv === 'production' && !$user->isEmailVerified((int) $userRecord['id'])) {
        json_error('Please verify your email before logging in', 403);
    }

    // Issue JWT
    $secret = $_ENV['JWT_SECRET'] ?? 'bangubank-dev-secret-change-in-production';
    $payload = [
        'user_id'  => (int) $userRecord['id'],
        'email'    => $userRecord['email'],
        'role'     => $userRecord['role'],
        'name'     => $userRecord['name'],
        'iat'      => time(),
        'exp'      => time() + 3600 * 24, // 24 hours
    ];

    $token = JWT::encode($payload, $secret, 'HS256');

    json_response([
        'token' => $token,
        'user'  => [
            'id'    => (int) $userRecord['id'],
            'email' => $userRecord['email'],
            'name'  => $userRecord['name'],
            'role'  => $userRecord['role'],
        ],
    ]);
}

/**
 * POST /api/v1/auth/register
 */
function handle_register(PDO $pdo): void
{
    $input = get_json_input();
    validate_required($input, ['name', 'email', 'password']);

    // Validate password strength
    $user = new User($pdo);
    $pwErrors = $user->validatePasswordStrength($input['password']);
    if (!empty($pwErrors)) {
        json_error(implode('; ', $pwErrors), 422);
    }

    // Check email uniqueness
    if ($user->emailExists($input['email'])) {
        json_error('Email already registered', 409);
    }

    // Register
    $result = $user->register($input['name'], $input['email'], $input['password']);
    if (!$result) {
        json_error('Registration failed', 500);
    }

    $userRecord = $user->getUserByEmail($input['email']);

    // Issue JWT
    $secret = $_ENV['JWT_SECRET'] ?? 'bangubank-dev-secret-change-in-production';
    $payload = [
        'user_id'  => (int) $userRecord['id'],
        'email'    => $userRecord['email'],
        'role'     => $userRecord['role'],
        'name'     => $userRecord['name'],
        'iat'      => time(),
        'exp'      => time() + 3600 * 24,
    ];

    $jwt = JWT::encode($payload, $secret, 'HS256');

    // In dev mode, include the verification link
    $devLink = null;
    $appEnv = $_ENV['APP_ENV'] ?? 'development';
    if ($appEnv !== 'production') {
        $vt = $user->getVerificationToken((int) $userRecord['id']);
        if ($vt) {
            $scheme = $_SERVER['REQUEST_SCHEME'] ?? 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $devLink = "{$scheme}://{$host}/verify_email.php?token=" . urlencode($vt);
        }
    }

    json_response([
        'token'             => $jwt,
        'user'              => $userRecord,
        'verification_link' => $devLink,
    ], 201, 'Account created');
}
