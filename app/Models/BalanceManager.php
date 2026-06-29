<?php

namespace Bangubank\Models;

use PDO;
use PDOException;

class BalanceManager
{
    private $user;
    private $pdo;

    /** Overdraft fee charged when a checking account goes negative */
    public const OVERDRAFT_FEE = 35.00;

    /** Minimum balance that triggers an overdraft fee ($0 = any negative balance) */
    public const OVERDRAFT_FEE_THRESHOLD = 0.00;

    /**
     * @param User $user   The logged-in user instance (to get session data)
     * @param PDO|null $pdo Database connection
     */
    public function __construct(User $user, $pdo = null)
    {
        $this->user = $user;
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
    }

    public function getPdo()
    {
        return $this->pdo;
    }

    /**
     * Check if a transaction would overdraw the account and apply an overdraft fee.
     * Called AFTER the balance has already been updated by $amount (negative).
     * Returns the fee amount charged (0 if no fee), or false on error.
     *
     * @param int $accountId
     * @return float|false  Fee charged, or 0.0 if no fee, or false on error
     */
    public function applyOverdraftFee($accountId)
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT balance, overdraft_limit FROM accounts WHERE id = :id");
            $stmt->execute(['id' => $accountId]);
            $account = $stmt->fetch();
            if (!$account) {
                return false;
            }

            $balance = (float)$account['balance'];
            if ($balance < self::OVERDRAFT_FEE_THRESHOLD) {
                $feeStmt = $this->pdo->prepare("UPDATE accounts SET balance = balance - :fee WHERE id = :id");
                $feeStmt->execute(['fee' => self::OVERDRAFT_FEE, 'id' => $accountId]);
                return self::OVERDRAFT_FEE;
            }
            return 0.0;
        } catch (PDOException $e) {
            error_log("BalanceManager::applyOverdraftFee error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if a withdrawal/transfer would violate the minimum balance rule.
     * Call BEFORE executing the transaction.
     *
     * @param int   $accountId
     * @param float $amount    Amount to withdraw (positive)
     * @return bool True if the transaction is allowed, false if it would violate minimum balance.
     */
    public function checkMinimumBalance($accountId, $amount)
    {
        if (!$this->pdo) {
            return true; // No DB means no check
        }
        try {
            $stmt = $this->pdo->prepare("SELECT balance, minimum_balance FROM accounts WHERE id = :id");
            $stmt->execute(['id' => $accountId]);
            $account = $stmt->fetch();
            if (!$account) {
                return false;
            }
            $balance = (float)$account['balance'];
            $minimum = (float)$account['minimum_balance'];

            // Would the withdrawal bring the balance below the minimum?
            return ($balance - $amount) >= $minimum;
        } catch (PDOException $e) {
            error_log("BalanceManager::checkMinimumBalance error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get the total balance of the logged-in user across all accounts.
     * @return float|null
     */
    public function getBalance()
    {
        if (!$this->user->isLoggedIn() || !$this->pdo) {
            return null;
        }
        $userId = $this->user->getLoggedInUserID();
        if (!$userId) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE user_id = :user_id");
            $stmt->execute(['user_id' => $userId]);
            $result = $stmt->fetch();
            return (float)($result['total'] ?? 0.0);
        } catch (PDOException $e) {
            error_log("BalanceManager::getBalance error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Update the balance of a user identified by name and email.
     * This is used for deposits and credits (e.g., from a transfer).
     * We add the amount to the user's primary checking account.
     *
     * @param string $receiver_name   The name of the user (not used, but kept for compatibility)
     * @param string $email           The email of the user to credit
     * @param float  $amount          Amount to add (can be negative to subtract)
     * @return bool True on success, false on failure.
     */
    public function updateBalance($receiver_name, $email, $amount)
    {
        if (!$this->pdo) {
            return false;
        }
        // Find the user by email
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        if (!$user) {
            error_log("BalanceManager: No user found with email $email");
            return false;
        }
        $userId = $user['id'];

        // Find the user's primary checking account (type = 'checking', lowest id)
        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :user_id AND type = 'checking' ORDER BY id ASC LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        $account = $stmt->fetch();
        if (!$account) {
            // If no checking account, use the first account
            $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :user_id ORDER BY id ASC LIMIT 1");
            $stmt->execute(['user_id' => $userId]);
            $account = $stmt->fetch();
        }
        if (!$account) {
            error_log("BalanceManager: No account found for user $userId");
            return false;
        }
        $accountId = $account['id'];

        try {
            $stmt = $this->pdo->prepare("UPDATE accounts SET balance = balance + :amount WHERE id = :id");
            $stmt->execute(['amount' => $amount, 'id' => $accountId]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("BalanceManager::updateBalance error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update the balance of a specific account by ID.
     * Used internally for transfers and withdrawals where we know the account ID.
     *
     * @param int $accountId
     * @param float $amount
     * @return bool True on success, false on failure.
     */
    public function updateAccountBalance($accountId, $amount)
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("UPDATE accounts SET balance = balance + :amount WHERE id = :id");
            $stmt->execute(['amount' => $amount, 'id' => $accountId]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("BalanceManager::updateAccountBalance error: " . $e->getMessage());
            return false;
        }
    }
}