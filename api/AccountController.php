<?php

declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Repositories\AccountRepository;

/**
 * GET /api/v1/accounts
 */
function handle_list(PDO $pdo): void
{
    $authUser  = $_REQUEST['_auth_user'];
    $userId    = (int) $authUser->user_id;

    $repo = new AccountRepository($pdo);
    $accounts = $repo->findByUserId($userId);

    json_response($accounts);
}

/**
 * GET /api/v1/accounts/{id}
 */
function handle_show(PDO $pdo): void
{
    $authUser  = $_REQUEST['_auth_user'];
    $userId    = (int) $authUser->user_id;
    $params    = $_REQUEST['_route_params'];
    $accountId = (int) ($params['id'] ?? 0);

    $repo = new AccountRepository($pdo);
    $account = $repo->findById($accountId, $userId);

    if (!$account) {
        json_error('Account not found', 404);
    }

    json_response($account);
}
