<?php

declare(strict_types=1);

namespace Bangubank\Repositories;

use PDO;

/**
 * Data access layer for account-related SQL queries.
 */
class AccountRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findByUserId(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id ORDER BY type, id");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function findById(int $accountId, ?int $userId = null): ?array
    {
        if ($userId) {
            $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE id = :id AND user_id = :user_id");
            $stmt->execute(['id' => $accountId, 'user_id' => $userId]);
        } else {
            $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE id = :id");
            $stmt->execute(['id' => $accountId]);
        }
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findPrimary(int $userId, string $type = 'checking'): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id AND type = :type LIMIT 1");
        $stmt->execute(['user_id' => $userId, ':type' => $type]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findPrimaryId(int $userId, string $type = 'checking'): ?int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :user_id AND type = :type LIMIT 1");
        $stmt->execute(['user_id' => $userId, 'type' => $type]);
        $result = $stmt->fetchColumn();
        return $result ? (int) $result : null;
    }

    public function getBalance(int $accountId): float
    {
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE id = :id");
        $stmt->execute(['id' => $accountId]);
        $result = $stmt->fetch();
        return (float) ($result['balance'] ?? 0.0);
    }

    public function getSumByUserId(int $userId): float
    {
        $stmt = $this->pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return (float) ($result['total'] ?? 0.0);
    }

    public function updateBalance(int $accountId, float $newBalance): bool
    {
        $stmt = $this->pdo->prepare("UPDATE accounts SET balance = :balance WHERE id = :id");
        return $stmt->execute(['balance' => $newBalance, 'id' => $accountId]);
    }

    public function create(int $userId, string $type, float $balance, float $interestRate, float $overdraftLimit = 0.00, float $minimumBalance = 0.00, string $accountNumber = ''): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO accounts (user_id, type, balance, account_number, interest_rate, overdraft_limit, minimum_balance, status)
             VALUES (:user_id, :type, :balance, :account_number, :interest_rate, :overdraft_limit, :minimum_balance, :status)"
        );
        $stmt->execute([
            ':user_id'        => $userId,
            ':type'           => $type,
            ':balance'        => $balance,
            ':account_number' => $accountNumber,
            ':interest_rate'  => $interestRate,
            ':overdraft_limit'=> $overdraftLimit,
            ':minimum_balance'=> $minimumBalance,
            ':status'         => 'active',
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function accountNumberExists(string $number): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM accounts WHERE account_number = ?");
        $stmt->execute([$number]);
        return $stmt->fetchColumn() > 0;
    }

    public function getPrimaryAccountNumber(int $userId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT account_number FROM accounts WHERE user_id = :user_id AND type = 'checking' LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetchColumn();
        return $result ?: null;
    }

    public function updateInterestAccounts(): array
    {
        $stmt = $this->pdo->query("SELECT id, user_id, balance, interest_rate FROM accounts WHERE interest_rate > 0");
        return $stmt->fetchAll();
    }
}
