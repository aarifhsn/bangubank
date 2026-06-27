<?php

namespace Bangubank\Models;

use PDO;

date_default_timezone_set('Asia/Dhaka');

class AccountManagement
{
    private $transactionLogPath = __DIR__ . '/../../storage/transactions.json';
    protected $pdo;
    protected $user;
    protected $balanceManager;

    public function __construct($user, $pdo, $balanceManager)
    {
        $this->user = $user;
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
        $this->balanceManager = $balanceManager;
    }

    public function deposit($receiver_name, $email, $amount)
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            if ($this->user->isDatabaseStorage()) {
                try {
                    if ($this->pdo) {
                        $this->pdo->beginTransaction();
                    }

                    // Update the balance
                    $stmt = $this->pdo->prepare("UPDATE users SET balance = balance + :amount WHERE email = :email");
                    $stmt->execute(['amount' => $amount, 'email' => $email]);

                    if ($stmt->rowCount() === 0) {
                        $stmt = $this->pdo->prepare("INSERT INTO users (name, email, balance) VALUES (:name, :email, :balance)");
                        $stmt->execute(['name' => $receiver_name, 'email' => $email, 'balance' => $amount]);
                    }

                    // Log the transaction
                    $this->addTransaction([
                        'type' => 'deposit',
                        'sender_email' => $user['email'],
                        'receiver_name' => $receiver_name,
                        'receiver_email' => $email,
                        'amount' => $amount,
                        'date' => date('d M Y, h:i A')
                    ]);

                    if ($this->pdo) {
                        $this->pdo->commit();
                    }
                    return true;
                } catch (\Exception $e) {
                    if ($this->pdo) {
                        $this->pdo->rollBack();
                    }
                    error_log("Deposit failed: " . $e->getMessage());
                    return false;
                }
            } else {
                // File storage logic
                $result = $this->user->updateUser($user);
                if ($result) {
                    $result = $this->balanceManager->updateBalance($receiver_name, $email, $amount);
                    if ($result) {
                        $this->addTransaction([
                            'type' => 'deposit',
                            'sender_email' => $user['email'],
                            'receiver_name' => $user['name'],
                            'receiver_email' => $email,
                            'amount' => $amount,
                            'date' => date('d M Y, h:i A')
                        ]);
                        return true;
                    }
                }
            }
        }
        return false;
    }

    public function withdraw($receiver_name, $email, $amount)
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            if ($this->user->isDatabaseStorage()) {
                try {
                    if ($this->pdo) {
                        $this->pdo->beginTransaction();
                    }

                    // Check if balance is sufficient
                    $stmt = $this->pdo->prepare("SELECT balance FROM users WHERE email = :email FOR UPDATE");
                    $stmt->execute(['email' => $email]);
                    $userData = $stmt->fetch();

                    if (!$userData || $userData['balance'] < $amount) {
                        if ($this->pdo) {
                            $this->pdo->rollBack();
                        }
                        error_log('Insufficient balance for withdrawal.');
                        return false;
                    }

                    // Update balance
                    $stmt = $this->pdo->prepare("UPDATE users SET balance = balance - :amount WHERE email = :email");
                    $stmt->execute(['amount' => $amount, 'email' => $email]);

                    // Log transaction
                    $this->addTransaction([
                        'type' => 'withdraw',
                        'sender_email' => $email,
                        'receiver_name' => $receiver_name,
                        'receiver_email' => $email,
                        'amount' => $amount,
                        'date' => date('d M Y, h:i A')
                    ]);

                    if ($this->pdo) {
                        $this->pdo->commit();
                    }
                    return true;

                } catch (\Exception $e) {
                    if ($this->pdo) {
                        $this->pdo->rollBack();
                    }
                    error_log("Withdrawal failed: " . $e->getMessage());
                    return false;
                }
            } else {
                if ($user['balance'] >= $amount) {
                    $user['balance'] -= $amount;
                    $result = $this->user->updateUser($user);

                    if ($result) {
                        $this->addTransaction([
                            'type' => 'withdraw',
                            'sender_email' => $user['email'],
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
            if ($user['balance'] < $amount) {
                return false;
            }

            if ($this->user->isDatabaseStorage()) {
                try {
                    $this->pdo->beginTransaction();

                    // Lock the sender's row to prevent race conditions
                    $stmt = $this->pdo->prepare("SELECT balance FROM users WHERE email = :email FOR UPDATE");
                    $stmt->execute(['email' => $user['email']]);
                    $senderData = $stmt->fetch();

                    if (!$senderData || $senderData['balance'] < $amount) {
                        $this->pdo->rollBack();
                        return false;
                    }

                    // Debit sender
                    $stmt = $this->pdo->prepare("UPDATE users SET balance = balance - :amount WHERE email = :email");
                    $stmt->execute(['amount' => $amount, 'email' => $user['email']]);

                    // Credit recipient
                    $result = $this->balanceManager->updateBalance($receiver_name, $email, $amount);

                    if (!$result) {
                        $this->pdo->rollBack();
                        return false;
                    }

                    $this->addTransaction([
                        'type' => 'transfer',
                        'sender_email' => $user['email'],
                        'receiver_name' => $receiver_name,
                        'receiver_email' => $email,
                        'amount' => $amount,
                        'date' => date('d M Y, h:i A')
                    ]);

                    $this->pdo->commit();
                    return $result;

                } catch (\Exception $e) {
                    $this->pdo->rollBack();
                    error_log("Transfer failed: " . $e->getMessage());
                    return false;
                }
            } else {
                // File storage — deduct sender
                $user['balance'] -= $amount;
                $result = $this->user->updateUser($user);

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
            }
        }
        return false;
    }

    public function getTransactions($page = 1, $perPage = 25)
    {
        if ($this->user->isDatabaseStorage()) {
            $offset = ($page - 1) * $perPage;
            // Count total
            $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions");
            $countStmt->execute();
            $total = $countStmt->fetchColumn();

            // Fetch page
            $stmt = $this->pdo->prepare("SELECT * FROM transactions ORDER BY date DESC LIMIT :limit OFFSET :offset");
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return ['transactions' => $transactions ?: [], 'total' => $total, 'page' => $page, 'perPage' => $perPage];
        } else {
            $transactions = json_decode(file_get_contents($this->transactionLogPath), true);
            if ($transactions === null) {
                error_log("Failed to retrieve transactions from file");
                return ['transactions' => [], 'total' => 0, 'page' => 1, 'perPage' => $perPage];
            }

            usort($transactions, function ($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });

            $total = count($transactions);
            $offset = ($page - 1) * $perPage;
            $transactions = array_slice($transactions, $offset, $perPage);

            return ['transactions' => $transactions, 'total' => $total, 'page' => $page, 'perPage' => $perPage];
        }
    }

    public function addTransaction($transaction)
    {
        if ($this->user->isDatabaseStorage()) {
            $stmt = $this->pdo->prepare("INSERT INTO transactions (user_id, type, sender_email, receiver_name, receiver_email, amount, date) VALUES (:user_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)");
            $stmt->execute([
                'user_id' => $this->user->getLoggedInUserID(),
                'type' => $transaction['type'],
                'sender_email' => $transaction['sender_email'],
                'receiver_name' => $transaction['receiver_name'],
                'receiver_email' => $transaction['receiver_email'],
                'amount' => $transaction['amount'],
                'date' => date('Y-m-d H:i:s')
            ]);
            return $stmt->rowCount() > 0;
        } else {
            $transactions = $this->getTransactions();
            $transactions[] = $transaction;
            $result = file_put_contents($this->transactionLogPath, json_encode($transactions, JSON_PRETTY_PRINT));
            return $result;
        }
    }

    public function getUserTransactionsByEmail($email, $page = 1, $perPage = 25)
    {
        if ($this->user->isDatabaseStorage()) {
            $offset = ($page - 1) * $perPage;

            $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions WHERE sender_email = :email OR receiver_email = :email");
            $countStmt->execute(['email' => $email]);
            $total = $countStmt->fetchColumn();

            $stmt = $this->pdo->prepare("SELECT * FROM transactions WHERE sender_email = :email OR receiver_email = :email ORDER BY date DESC LIMIT :limit OFFSET :offset");
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':email', $email);
            $stmt->execute();
            return ['transactions' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total, 'page' => $page, 'perPage' => $perPage];
        } else {
            $transactions = $this->getTransactions();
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
}
