<?php

declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

/**
 * GET /api/v1/transactions
 */
function handle_list(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;

    $page      = max(1, (int) ($_GET['page'] ?? 1));
    $perPage   = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
    $dateFrom  = $_GET['date_from'] ?? null;
    $dateTo    = $_GET['date_to'] ?? null;
    $accountId = isset($_GET['account_id']) ? (int) $_GET['account_id'] : null;
    $categoryId = isset($_GET['category_id']) ? (int) $_GET['category_id'] : null;

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);

    $result = $accountManagement->getTransactions($page, $perPage, $dateFrom, $dateTo, $accountId, $categoryId);

    json_response([
        'transactions' => $result['transactions'],
        'pagination'   => [
            'total'       => $result['total'],
            'total_pages' => $result['total_pages'],
            'page'        => $page,
            'per_page'    => $perPage,
        ],
    ]);
}

/**
 * POST /api/v1/transactions/deposit
 */
function handle_deposit(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;
    $email    = $authUser->email;
    $name     = $authUser->name ?? 'User';
    $input    = get_json_input();

    validate_required($input, ['amount']);

    $amount = (float) $input['amount'];
    if ($amount <= 0) {
        json_error('Amount must be positive', 422);
    }

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);

    $result = $accountManagement->deposit($name, $email, $amount);

    if (!$result) {
        json_error('Deposit failed', 500);
    }

    json_response([
        'amount'      => $amount,
        'new_balance' => $user->getAccountBalance($user->getPrimaryAccountId($userId)),
    ], 201, 'Deposit successful');
}

/**
 * POST /api/v1/transactions/withdraw
 */
function handle_withdraw(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;
    $email    = $authUser->email;
    $name     = $authUser->name ?? 'User';
    $input    = get_json_input();

    validate_required($input, ['amount']);

    $amount = (float) $input['amount'];
    if ($amount <= 0) {
        json_error('Amount must be positive', 422);
    }

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);

    $result = $accountManagement->withdraw($name, $email, $amount);

    if (!$result) {
        json_error('Withdrawal failed — insufficient funds or overdraft limit exceeded', 400);
    }

    json_response([
        'amount'      => $amount,
        'new_balance' => $user->getAccountBalance($user->getPrimaryAccountId($userId)),
    ], 201, 'Withdrawal successful');
}

/**
 * POST /api/v1/transactions/transfer
 */
function handle_transfer(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;
    $email    = $authUser->email;
    $name     = $authUser->name ?? 'User';
    $input    = get_json_input();

    validate_required($input, ['amount', 'receiver_email', 'receiver_name']);

    $amount = (float) $input['amount'];
    if ($amount <= 0) {
        json_error('Amount must be positive', 422);
    }

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);

    $result = $accountManagement->transfer($input['receiver_name'], $input['receiver_email'], $amount);

    if (!$result) {
        json_error('Transfer failed — insufficient funds or recipient not found', 400);
    }

    json_response([
        'amount'          => $amount,
        'receiver_email'  => $input['receiver_email'],
        'receiver_name'   => $input['receiver_name'],
        'new_balance'     => $user->getAccountBalance($user->getPrimaryAccountId($userId)),
    ], 201, 'Transfer successful');
}
