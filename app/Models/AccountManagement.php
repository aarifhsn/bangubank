<?php

namespace Bangubank\Models;

use PDO;
use PDOException;

class AccountManagement
{
    private $pdo;
    private $user;
    private $balanceManager;
    private $auditLog;

    public function __construct($user, $pdo, $balanceManager)
    {
        $this->user = $user;
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
        $this->balanceManager = $balanceManager;
        $this->auditLog = new AuditLog($pdo);
    }

    public function deposit($receiver_name, $email, $amount, $accountId = null)
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            if ($this->user->isDatabaseStorage()) {
                try {
                    if ($this->pdo) {
                        $this->pdo->beginTransaction();

                        // Update the balance of the receiver's specified or primary account
                        $receiver = $this->user->getUserByEmail($email);
                        if (!$receiver) {
                            throw new \Exception('Receiver not found');
                        }
                        if ($accountId) {
                            $receiverAccountId = $accountId;
                        } else {
                            $receiverAccountId = $this->user->getPrimaryAccountId($receiver['id']);
                        }
                        if (!$receiverAccountId) {
                            throw new \Exception('Receiver account not found');
                        }

                        $success = $this->balanceManager->updateAccountBalance($receiverAccountId, $amount);
                        if (!$success) {
                            throw new \Exception('Failed to update balance');
                        }

                        // Log the transaction
                        $this->addTransaction([
                            'user_id' => $receiver['id'], // The user who received the deposit
                            'account_id' => $receiverAccountId,
                            'type' => 'deposit',
                            'sender_email' => $user['email'],
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);

                        $this->pdo->commit();

                        // Audit: deposit
                        $this->auditLog->log('deposit', "Deposited \$$amount to {$receiver_name}", $receiver['id'], ['amount' => $amount, 'receiver_email' => $email]);

                        return true;
                    }
                } catch (\Exception $e) {
                    if ($this->pdo) {
                        $this->pdo->rollBack();
                    }
                    error_log("Deposit failed: " . $e->getMessage());
                    return false;
                }
            } else {
                // File storage logic (unchanged for now)
                $result = $this->user->updateUser($user);
                if ($result) {
                    $result = $this->balanceManager->updateBalance($receiver_name, $email, $amount);
                    if ($result) {
                        $this->addTransaction([
                            'type' => 'deposit',
                            'sender_email' => $user['email'],
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);
                    }
                }
                return $result;
            }
        }
        return false;
    }

    public function withdraw($receiver_name, $email, $amount, $accountId = null)
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            if ($this->user->isDatabaseStorage()) {
                try {
                    if ($this->pdo) {
                        $this->pdo->beginTransaction();

                        // Get the specified account or fall back to primary
                        if ($accountId) {
                            $account = $this->user->getAccountById($accountId, $user['id']);
                        } else {
                            $account = $this->user->getPrimaryAccount($user['id']);
                        }
                        if (!$account) {
                            throw new \Exception('Account not found');
                        }

                        // Check against available balance (balance + overdraft_limit)
                        $availableBalance = $account['balance'] + $account['overdraft_limit'];
                        if ($amount > $availableBalance) {
                            throw new \Exception('Insufficient funds (including overdraft limit)');
                        }

                        // Check minimum balance rule
                        if (!$this->balanceManager->checkMinimumBalance($account['id'], $amount)) {
                            $minBal = (float)$account['minimum_balance'];
                            throw new \Exception("Withdrawal would violate the minimum balance requirement of $" . number_format($minBal, 2));
                        }

                        // Update balance (we are going to subtract the amount)
                        $success = $this->balanceManager->updateAccountBalance($account['id'], -$amount);
                        if (!$success) {
                            throw new \Exception('Failed to update balance');
                        }

                        // Log the transaction
                        $this->addTransaction([
                            'user_id' => $user['id'],
                            'account_id' => $account['id'],
                            'type' => 'withdraw',
                            'sender_email' => $email,
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);

                        // Apply overdraft fee if balance went negative
                        $fee = $this->balanceManager->applyOverdraftFee($account['id']);
                        if ($fee > 0) {
                            $this->addTransaction([
                                'user_id' => $user['id'],
                                'account_id' => $account['id'],
                                'type' => 'overdraft_fee',
                                'sender_email' => $email,
                                'receiver_name' => $receiver_name,
                                'receiver_email' => $email,
                                'amount' => $fee,
                                'date' => date('d M Y, h:i A')
                            ]);
                        }

                        $this->pdo->commit();

                        // Audit: withdrawal
                        $this->auditLog->log('withdraw', "Withdrew \$$amount", $user['id'], ['amount' => $amount]);

                        // Check for suspicious activity
                        $warnings = $this->auditLog->checkSuspiciousActivity($user['id']);
                        if (!empty($warnings)) {
                            foreach ($warnings as $w) {
                                $this->auditLog->log('suspicious_activity', $w['detail'], $user['id'], ['warning_type' => $w['type']]);
                            }
                        }

                        return true;
                    }
                } catch (\Exception $e) {
                    if ($this->pdo) {
                        $this->pdo->rollBack();
                    }
                    error_log("Withdrawal failed: " . $e->getMessage());
                    return false;
                }
            } else {
                // File storage logic (unchanged for now)
                if ($user['balance'] >= $amount) {
                    $user['balance'] -= $amount;
                    $result = $this->user->updateUser($user);

                    if ($result) {
                        $this->addTransaction([
                            'type' => 'withdraw',
                            'sender_email' => $email,
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);
                    }
                    return $result;
                } else {
                    error_log('Insufficient balance for withdrawal.');
                    return false;
                }
            }
        }
        return false;
    }

    /**
     * FIX 0.3: Wrapped in database transaction to prevent race conditions.
     * If debit succeeds but credit fails, the transaction is rolled back
     * so no money is lost.
     */
    public function transfer($receiver_name, $email, $amount)
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            if ($this->user->isDatabaseStorage()) {
                try {
                    if ($this->pdo) {
                        $this->pdo->beginTransaction();

                        // Get the sender's primary account
                        $senderAccount = $this->user->getPrimaryAccount($user['id']);
                        if (!$senderAccount) {
                            throw new \Exception('Sender account not found');
                        }

                        // Check sender's available balance (balance + overdraft_limit)
                        $senderAvailableBalance = $senderAccount['balance'] + $senderAccount['overdraft_limit'];
                        if ($amount > $senderAvailableBalance) {
                            throw new \Exception('Insufficient funds (including overdraft limit)');
                        }

                        // Get the receiver's primary account
                        $receiver = $this->user->getUserByEmail($email);
                        if (!$receiver) {
                            throw new \Exception('Receiver not found');
                        }
                        $receiverAccountId = $this->user->getPrimaryAccountId($receiver['id']);
                        if (!$receiverAccountId) {
                            throw new \Exception('Receiver account not found');
                        }

                        // Debit sender
                        $debitSuccess = $this->balanceManager->updateAccountBalance($senderAccount['id'], -$amount);
                        if (!$debitSuccess) {
                            throw new \Exception('Failed to debit sender');
                        }

                        // Credit recipient
                        $creditSuccess = $this->balanceManager->updateAccountBalance($receiverAccountId, $amount);
                        if (!$creditSuccess) {
                            throw new \Exception('Failed to credit receiver');
                        }

                        $this->addTransaction([
                            'user_id' => $user['id'],
                            'account_id' => $senderAccount['id'],
                            'type' => 'transfer',
                            'sender_email' => $user['email'],
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);

                        // Apply overdraft fee if sender's balance went negative
                        $fee = $this->balanceManager->applyOverdraftFee($senderAccount['id']);
                        if ($fee > 0) {
                            $this->addTransaction([
                                'user_id' => $user['id'],
                                'account_id' => $senderAccount['id'],
                                'type' => 'overdraft_fee',
                                'sender_email' => $user['email'],
                                'receiver_name' => 'Overdraft Fee',
                                'receiver_email' => $user['email'],
                                'amount' => $fee,
                                'date' => date('d M Y, h:i A')
                            ]);
                        }

                        $this->pdo->commit();

                        // Audit: transfer
                        $this->auditLog->log('transfer', "Transferred \$$amount to {$receiver_name} ({$email})", $user['id'], ['amount' => $amount, 'receiver_email' => $email]);

                        // Check for suspicious activity
                        $warnings = $this->auditLog->checkSuspiciousActivity($user['id']);
                        if (!empty($warnings)) {
                            foreach ($warnings as $w) {
                                $this->auditLog->log('suspicious_activity', $w['detail'], $user['id'], ['warning_type' => $w['type']]);
                            }
                        }

                        return true;

                    }
                } catch (\Exception $e) {
                    $this->pdo->rollBack();
                    error_log("Transfer failed: " . $e->getMessage());
                    return false;
                }
            } else {
                // File storage — deduct sender
                if ($user['balance'] >= $amount) {
                    $user['balance'] -= $amount;
                    $result = $this-> $this->user->updateUser($user);

                    if ($result) {
                        $result = $this->balanceManager->updateBalance($receiver_name, $email, $amount);
                        $this->addTransaction([
                            'type' => 'transfer',
                            'sender_email' => $user['email'],
                            'receiver_name' => $receiver_name,
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);
                    }
                    return $result;
                } else {
                    error_log('Insufficient balance for transfer.');
                    return false;
                }
            }
        }
        return false;
    }

    /**
     * Transfer money between two accounts belonging to the same user.
     * Uses a DB transaction for atomicity.
     */
    public function internalTransfer($fromAccountId, $toAccountId, $amount)
    {
        $user = $this->user->getLoggedInUser();
        if (!$user || !$this->pdo) {
            return false;
        }
        if ($fromAccountId === $toAccountId) {
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // Verify both accounts belong to the logged-in user
            $fromAccount = $this->user->getAccountById($fromAccountId, $user['id']);
            $toAccount = $this->user->getAccountById($toAccountId, $user['id']);
            if (!$fromAccount || !$toAccount) {
                throw new \Exception('One or both accounts not found');
            }

            // Check available balance on source
            $available = (float)$fromAccount['balance'] + (float)$fromAccount['overdraft_limit'];
            if ($amount > $available) {
                throw new \Exception('Insufficient funds (including overdraft limit)');
            }

            // Check minimum balance rule on source
            if (!$this->balanceManager->checkMinimumBalance($fromAccountId, $amount)) {
                $minBal = (float)$fromAccount['minimum_balance'];
                throw new \Exception("Transfer would violate the minimum balance requirement of $" . number_format($minBal, 2));
            }

            // Debit source
            $debitSuccess = $this->balanceManager->updateAccountBalance($fromAccountId, -$amount);
            if (!$debitSuccess) {
                throw new \Exception('Failed to debit source account');
            }

            // Credit destination
            $creditSuccess = $this->balanceManager->updateAccountBalance($toAccountId, $amount);
            if (!$creditSuccess) {
                throw new \Exception('Failed to credit destination account');
            }

            // Log outgoing transaction on source account
            $typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
            $fromLabel = $typeLabels[$fromAccount['type']] ?? ucfirst($fromAccount['type']);
            $toLabel = $typeLabels[$toAccount['type']] ?? ucfirst($toAccount['type']);

            $this->addTransaction([
                'user_id' => $user['id'],
                'account_id' => $fromAccountId,
                'type' => 'transfer',
                'sender_email' => $user['email'],
                'receiver_name' => "To {$toLabel} (" . substr($toAccount['account_number'], -4) . ")",
                'receiver_email' => $user['email'],
                'amount' => $amount,
            ]);

            // Apply overdraft fee on source if needed
            $fee = $this->balanceManager->applyOverdraftFee($fromAccountId);
            if ($fee > 0) {
                $this->addTransaction([
                    'user_id' => $user['id'],
                    'account_id' => $fromAccountId,
                    'type' => 'overdraft_fee',
                    'sender_email' => $user['email'],
                    'receiver_name' => 'Overdraft Fee',
                    'receiver_email' => $user['email'],
                    'amount' => $fee,
                ]);
            }

            $this->pdo->commit();

            // Audit: internal transfer
            $typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
            $fromLabel = $typeLabels[$fromAccount['type']] ?? ucfirst($fromAccount['type']);
            $toLabel = $typeLabels[$toAccount['type']] ?? ucfirst($toAccount['type']);
            $this->auditLog->log('internal_transfer', "Moved \$$amount from {$fromLabel} to {$toLabel}", $user['id'], ['amount' => $amount, 'from_account_id' => $fromAccountId, 'to_account_id' => $toAccountId]);

            // Check for suspicious activity
            $warnings = $this->auditLog->checkSuspiciousActivity($user['id']);
            if (!empty($warnings)) {
                foreach ($warnings as $w) {
                    $this->auditLog->log('suspicious_activity', $w['detail'], $user['id'], ['warning_type' => $w['type']]);
                }
            }

            return true;
        } catch (\Exception $e) {
            if ($this->pdo) {
                $this->pdo->rollBack();
            }
            error_log("Internal transfer failed: " . $e->getMessage());
            return false;
        }
    }

    public function getTransactions($page = 1, $perPage = 25, $dateFrom = null, $dateTo = null, $accountId = null, $categoryId = null)
    {
        if ($this->user->isDatabaseStorage()) {
            $offset = ($page - 1) * $perPage;

            // Build WHERE clause for date + account + category filtering
            $where = '';
            $params = [];
            if ($dateFrom) {
                $where .= ' AND t.date >= :date_from';
                $params[':date_from'] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo) {
                $where .= ' AND t.date <= :date_to';
                $params[':date_to'] = $dateTo . ' 23:59:59';
            }
            if ($accountId) {
                $where .= ' AND t.account_id = :account_id';
                $params[':account_id'] = $accountId;
            }
            if ($categoryId) {
                $where .= ' AND t.category_id = :category_id';
                $params[':category_id'] = $categoryId;
            }

            // Count total
            $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions t WHERE 1=1" . $where);
            $countStmt->execute($params);
            $total = $countStmt->fetchColumn();

            // Fetch page with category and account JOINs
            $sql = "SELECT t.*, c.name AS category_name, c.icon AS category_icon, c.color AS category_color,
                           a.account_number
                    FROM transactions t
                    LEFT JOIN categories c ON t.category_id = c.id
                    LEFT JOIN accounts a ON t.account_id = a.id
                    WHERE 1=1" . $where . " ORDER BY t.date DESC LIMIT :limit OFFSET :offset";
            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':limit', $perPage, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $transactions = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $totalPages = max(1, (int)ceil($total / $perPage));
            return ['transactions' => $transactions ?: [], 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'total_pages' => $totalPages, 'dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'accountId' => $accountId];
        } else {
            $transactions = json_decode(file_get_contents($this->user->getFilePath()), true);
            if ($transactions === null) {
                error_log("Failed to retrieve transactions from file");
                return ['transactions' => [], 'total' => 0, 'page' => $page, 'perPage' => $perPage];
            }

            usort($transactions, function ($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });

            $total = count($transactions);
            $offset = ($page - 1) * $perPage;
            $transactions = array_slice($transactions, $offset, $perPage);

            $totalPages = max(1, (int)ceil($total / $perPage));
            return ['transactions' => $transactions, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'total_pages' => $totalPages];
        }
    }

    /**
     * Get all categories from the categories table.
     */
    public function getCategories()
    {
        if (!$this->pdo) {
            return [];
        }
        $stmt = $this->pdo->query("SELECT * FROM categories ORDER BY name");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function addTransaction($transaction)
    {
        if ($this->user->isDatabaseStorage()) {
            $accountId = $transaction['account_id'] ?? null;
            $categoryId = $transaction['category_id'] ?? null;
            $stmt = $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, sender_email, receiver_name, receiver_email, amount, date) VALUES (:user_id, :account_id, :category_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)");
            $stmt->execute([
                'user_id' => $transaction['user_id'] ?? $this->user->getLoggedInUserID(),
                'account_id' => $accountId,
                'category_id' => $categoryId,
                'type' => $transaction['type'],
                'sender_email' => $transaction['sender_email'],
                'receiver_name' => $transaction['receiver_name'],
                'receiver_email' => $transaction['receiver_email'],
                'amount' => $transaction['amount'],
                'date' => date('Y-m-d H:i:s')
            ]);
            return $stmt->rowCount() > 0;
        } else {
            $transactions = json_decode(file_get_contents($this->user->getFilePath()), true);
            if ($transactions === null) {
                error_log("Failed to retrieve transactions from file");
                $transactions = [];
            }
            $transactions[] = $transaction;
            $result = file_put_contents($this->user->getFilePath(), json_encode($transactions, JSON_PRETTY_PRINT));
            return $result;
        }
    }

    /**
     * Update the category of a transaction. Verifies ownership first.
     */
    public function updateTransactionCategory($transactionId, $categoryId)
    {
        if (!$this->pdo) {
            return false;
        }
        $userId = $this->user->getLoggedInUserID();
        if (!$userId) {
            return false;
        }
        // Verify the transaction belongs to the logged-in user
        $stmt = $this->pdo->prepare("UPDATE transactions SET category_id = :cat_id WHERE id = :id AND user_id = :uid");
        $stmt->execute(['cat_id' => $categoryId ?: null, 'id' => $transactionId, 'uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function getUserTransactionsByEmail($email, $page = 1, $perPage = 25)
    {
        if ($this->user->isDatabaseStorage()) {
            $offset = ($page - 1) * $perPage;

            $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions WHERE sender_email = :email OR receiver_email = :email");
            $countStmt->execute(['email' => $email]);
            $total = $countStmt->fetchColumn();

            $stmt = $this->pdo->prepare("SELECT * FROM transactions WHERE sender_email = :email OR receiver_email = :email ORDER BY date DESC LIMIT :limit OFFSET :offset");
            $stmt->bindValue(':limit', $perPage, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->bindValue(':email', $email);
            $stmt->execute();
            return ['transactions' => $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'total' => $total, 'page' => $page, 'perPage' => $perPage];
        } else {
            $transactions = json_decode(file_get_contents($this->user->getFilePath()), true);
            if ($transactions === null) {
                error_log("Failed to retrieve transactions from file");
                return ['transactions' => [], 'total' => 0, 'page' => $page, 'perPage' => $perPage];
            }

            $userTransactions = [];

            foreach ($transactions['transactions'] as $transaction) {
                if ($transaction['sender_email'] === $email || $transaction['receiver_email'] === $email) {
                    $userTransactions[] = $transaction;
                }
            }

            $total = count($userTransactions);
            $offset = ($page - 1) * $perPage;
            $userTransactions = array_slice($userTransactions, $offset, $perPage);

            return ['transactions' => $userTransactions, 'total' => $total, 'page' => $page, 'perPage' => $perPage];
        }
    }

    // -----------------------------------------------------------------------
    // 6: Reporting & Analytics Helpers
    // -----------------------------------------------------------------------

    /**
     * Get a summary of transaction totals by type for a date range.
     * Used for PDF statements and analytics.
     */
    public function getTransactionSummary($userId, $dateFrom, $dateTo)
    {
        if (!$this->pdo || !$userId) {
            return ['deposits' => 0, 'withdrawals' => 0, 'transfers' => 0, 'interest' => 0, 'overdraft_fees' => 0, 'loan_disbursements' => 0, 'loan_payments' => 0, 'count' => 0];
        }
        $stmt = $this->pdo->prepare("
            SELECT type, COALESCE(SUM(amount), 0) as total, COUNT(*) as count
            FROM transactions
            WHERE user_id = :uid AND date >= :from AND date <= :to
            GROUP BY type
        ");
        $stmt->execute(['uid' => $userId, 'from' => $dateFrom . ' 00:00:00', 'to' => $dateTo . ' 23:59:59']);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $summary = ['deposits' => 0, 'withdrawals' => 0, 'transfers' => 0, 'interest' => 0, 'overdraft_fees' => 0, 'loan_disbursements' => 0, 'loan_payments' => 0, 'count' => 0];
        foreach ($rows as $row) {
            $summary['count'] += (int)$row['count'];
            switch ($row['type']) {
                case 'deposit':           $summary['deposits'] += (float)$row['total']; break;
                case 'withdraw':          $summary['withdrawals'] += (float)$row['total']; break;
                case 'transfer':          $summary['transfers'] += (float)$row['total']; break;
                case 'interest':          $summary['interest'] += (float)$row['total']; break;
                case 'overdraft_fee':     $summary['overdraft_fees'] += (float)$row['total']; break;
                case 'loan_disbursement': $summary['loan_disbursements'] += (float)$row['total']; break;
                case 'loan_payment':      $summary['loan_payments'] += (float)$row['total']; break;
            }
        }
        return $summary;
    }

    /**
     * Get spending broken down by category for a user.
     * Returns outgoing transactions grouped by category.
     */
    public function getSpendingByCategory($userId, $dateFrom = null, $dateTo = null, $accountId = null)
    {
        if (!$this->pdo || !$userId) {
            return [];
        }
        $where = " AND t.user_id = :uid AND t.type IN ('withdraw', 'transfer', 'overdraft_fee', 'loan_payment')";
        $params = ['uid' => $userId];
        if ($dateFrom) {
            $where .= " AND t.date >= :from";
            $params['from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo) {
            $where .= " AND t.date <= :to";
            $params['to'] = $dateTo . ' 23:59:59';
        }
        if ($accountId) {
            $where .= " AND t.account_id = :aid";
            $params['aid'] = $accountId;
        }

        $stmt = $this->pdo->prepare("
            SELECT COALESCE(c.name, 'Uncategorized') AS name,
                   COALESCE(c.icon, '📌') AS icon,
                   COALESCE(c.color, '#9CA3AF') AS color,
                   COALESCE(SUM(t.amount), 0) AS total
            FROM transactions t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE 1=1" . $where . "
            GROUP BY c.id, c.name, c.icon, c.color
            ORDER BY total DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get monthly spending totals for the last N months.
     */
    public function getMonthlySpending($userId, $months = 6)
    {
        if (!$this->pdo || !$userId) {
            return [];
        }
        $stmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(date, '%Y-%m') AS month, COALESCE(SUM(amount), 0) AS total
            FROM transactions
            WHERE user_id = :uid
              AND type IN ('withdraw', 'transfer', 'overdraft_fee', 'loan_payment')
              AND date >= DATE_SUB(NOW(), INTERVAL :months MONTH)
            GROUP BY DATE_FORMAT(date, '%Y-%m')
            ORDER BY month ASC
        ");
        $stmt->execute(['uid' => $userId, 'months' => $months]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }
}