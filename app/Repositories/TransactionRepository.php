<?php

declare(strict_types=1);

namespace Bangubank\Repositories;

use PDO;

/**
 * Data access layer for transaction-related SQL queries.
 * All raw SQL for the `transactions` table lives here.
 */
class TransactionRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO transactions (user_id, account_id, category_id, type, sender_email, receiver_name, receiver_email, amount, date)
             VALUES (:user_id, :account_id, :category_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)"
        );
        $stmt->execute([
            ':user_id'       => $data['user_id'],
            ':account_id'    => $data['account_id'] ?? null,
            ':category_id'   => $data['category_id'] ?? null,
            ':type'          => $data['type'],
            ':sender_email'  => $data['sender_email'],
            ':receiver_name' => $data['receiver_name'],
            ':receiver_email'=> $data['receiver_email'],
            ':amount'        => $data['amount'],
            ':date'          => $data['date'] ?? date('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Get paginated transactions for a user, with optional filters.
     */
    public function findByUser(int $userId, int $page = 1, int $perPage = 25, ?string $dateFrom = null, ?string $dateTo = null, ?int $accountId = null, ?int $categoryId = null): array
    {
        $where = 'WHERE user_id = :user_id';
        $params = [':user_id' => $userId];

        if ($dateFrom) {
            $where .= ' AND date >= :date_from';
            $params[':date_from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo) {
            $where .= ' AND date <= :date_to';
            $params[':date_to'] = $dateTo . ' 23:59:59';
        }
        if ($accountId) {
            $where .= ' AND account_id = :account_id';
            $params[':account_id'] = $accountId;
        }
        if ($categoryId) {
            $where .= ' AND category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        // Total count
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));

        // Data
        $offset = ($page - 1) * $perPage;
        $dataStmt = $this->pdo->prepare(
            "SELECT t.*, c.name as category_name, c.icon as category_icon, c.color as category_color
             FROM transactions t
             LEFT JOIN categories c ON t.category_id = c.id
             {$where}
             ORDER BY t.date DESC
             LIMIT :limit OFFSET :offset"
        );
        $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $dataStmt->bindValue($k, $v);
        }
        $dataStmt->execute();

        return [
            'transactions' => $dataStmt->fetchAll(),
            'total'        => $total,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
    }

    /**
     * Get transactions by user email (admin view).
     */
    public function findByEmail(string $email, int $page = 1, int $perPage = 25): array
    {
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM transactions WHERE sender_email = :email");
        $countStmt->execute([':email' => $email]);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare(
            "SELECT t.*, c.name as category_name, c.icon as category_icon, c.color as category_color
             FROM transactions t
             LEFT JOIN categories c ON t.category_id = c.id
             WHERE sender_email = :email
             ORDER BY t.date DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'transactions' => $stmt->fetchAll(),
            'total'        => $total,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
    }

    public function findAll(int $page = 1, int $perPage = 25): array
    {
        $countStmt = $this->pdo->query("SELECT COUNT(*) FROM transactions");
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare(
            "SELECT t.*, c.name as category_name, c.icon as category_icon, c.color as category_color
             FROM transactions t
             LEFT JOIN categories c ON t.category_id = c.id
             ORDER BY t.date DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'transactions' => $stmt->fetchAll(),
            'total'        => $total,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
    }

    public function updateCategory(int $transactionId, ?int $categoryId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE transactions SET category_id = :cat WHERE id = :id");
        return $stmt->execute([':cat' => $categoryId, ':id' => $transactionId]);
    }

    public function getSummary(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END), 0) as total_deposits,
                COALESCE(SUM(CASE WHEN type = 'withdraw' THEN amount ELSE 0 END), 0) as total_withdrawals,
                COALESCE(SUM(CASE WHEN type = 'transfer' AND sender_email = (SELECT email FROM users WHERE id = :uid) THEN amount ELSE 0 END), 0) as total_transfers_out,
                COUNT(*) as transaction_count
             FROM transactions WHERE user_id = :uid2"
        );
        $stmt->execute([':uid' => $userId, ':uid2' => $userId]);
        return $stmt->fetch();
    }

    public function getSpendingByCategory(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.name, c.icon, c.color, COALESCE(SUM(t.amount), 0) as total
             FROM transactions t
             LEFT JOIN categories c ON t.category_id = c.id
             WHERE t.user_id = :uid AND t.amount > 0
             GROUP BY t.category_id
             ORDER BY total DESC"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function getMonthlySpending(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE_FORMAT(date, '%Y-%m') as month,
                    COALESCE(SUM(CASE WHEN type IN ('withdraw', 'transfer') THEN amount ELSE 0 END), 0) as expenses,
                    COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END), 0) as income
             FROM transactions
             WHERE user_id = :uid AND date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY month ORDER BY month"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function getCategories(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM categories ORDER BY name");
        return $stmt->fetchAll();
    }
}
