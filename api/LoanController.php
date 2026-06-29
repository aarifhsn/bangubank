<?php

declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\LoanManager;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;

/**
 * GET /api/v1/loans
 */
function handle_list(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);
    $loanManager = new LoanManager($pdo, $user, $balanceManager, $accountManagement);

    $statusFilter = $_GET['status'] ?? null;
    $loans = $loanManager->getLoansByUser($userId, $statusFilter);

    json_response($loans);
}

/**
 * POST /api/v1/loans/apply
 */
function handle_apply(PDO $pdo): void
{
    $authUser = $_REQUEST['_auth_user'];
    $userId   = (int) $authUser->user_id;
    $input    = get_json_input();

    validate_required($input, ['amount', 'interest_rate', 'term_months']);

    $amount        = (float) $input['amount'];
    $interestRate  = (float) $input['interest_rate'];
    $termMonths    = (int) $input['term_months'];
    $purpose       = $input['purpose'] ?? '';

    if ($amount <= 0 || $amount > 100000) {
        json_error('Amount must be between $1 and $100,000', 422);
    }
    if ($interestRate <= 0 || $interestRate > 50) {
        json_error('Interest rate must be between 0.1% and 50%', 422);
    }
    if ($termMonths < 1 || $termMonths > 60) {
        json_error('Term must be between 1 and 60 months', 422);
    }

    $user = new User($pdo);
    $balanceManager = new BalanceManager($user, $pdo);
    $accountManagement = new AccountManagement($user, $pdo, $balanceManager);
    $loanManager = new LoanManager($pdo, $user, $balanceManager, $accountManagement);

    $accountId = $user->getPrimaryAccountId($userId);
    if (!$accountId) {
        json_error('No checking account found', 400);
    }

    $loanId = $loanManager->apply($userId, $accountId, $amount, $interestRate, $termMonths, $purpose);

    if (!$loanId) {
        json_error('Loan application failed', 500);
    }

    $loan = $loanManager->getLoanById($loanId);

    json_response($loan, 201, 'Loan application submitted');
}
