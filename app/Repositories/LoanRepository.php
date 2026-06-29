<?php

declare(strict_types=1);

namespace Bangubank\Repositories;

use PDO;

/**
 * Data access layer for loan-related SQL queries.
 */
class LoanRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO loans (user_id, account_id, amount, interest_rate, term_months, purpose, status, outstanding_balance)
             VALUES (:user_id, :account_id, :amount, :interest_rate, :term_months, :purpose, :status, :outstanding_balance)"
        );
        $stmt->execute([
            ':user_id'            => $data['user_id'],
            ':account_id'         => $data['account_id'],
            ':amount'             => $data['amount'],
            ':interest_rate'      => $data['interest_rate'],
            ':term_months'        => $data['term_months'],
            ':purpose'            => $data['purpose'] ?? '',
            ':status'             => 'pending',
            ':outstanding_balance'=> $data['amount'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $loanId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM loans WHERE id = :id");
        $stmt->execute(['id' => $loanId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findByUser(int $userId, ?string $status = null): array
    {
        $sql = "SELECT * FROM loans WHERE user_id = :uid";
        $params = [':uid' => $userId];
        if ($status) {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }
        $sql .= " ORDER BY created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findAll(?string $status = null, int $page = 1, int $perPage = 25): array
    {
        $where = '';
        $params = [];
        if ($status) {
            $where = " WHERE status = :status";
            $params[':status'] = $status;
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM loans{$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("SELECT * FROM loans{$where} ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();

        return [
            'loans'       => $stmt->fetchAll(),
            'total'       => $total,
            'total_pages' => $totalPages,
            'current_page'=> $page,
            'per_page'    => $perPage,
        ];
    }

    public function updateStatus(int $loanId, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE loans SET status = :status WHERE id = :id");
        return $stmt->execute([':status' => $status, ':id' => $loanId]);
    }

    public function updateOutstandingBalance(int $loanId, float $balance): bool
    {
        $stmt = $this->pdo->prepare("UPDATE loans SET outstanding_balance = :bal WHERE id = :id");
        return $stmt->execute([':bal' => $balance, ':id' => $loanId]);
    }

    public function createPayment(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO loan_payments (loan_id, payment_number, due_date, principal_amount, interest_amount, total_amount, status)
             VALUES (:loan_id, :payment_number, :due_date, :principal_amount, :interest_amount, :total_amount, 'pending')"
        );
        $stmt->execute([
            ':loan_id'          => $data['loan_id'],
            ':payment_number'   => $data['payment_number'],
            ':due_date'         => $data['due_date'],
            ':principal_amount' => $data['principal_amount'],
            ':interest_amount'  => $data['interest_amount'],
            ':total_amount'     => $data['total_amount'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getPaymentsByLoan(int $loanId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM loan_payments WHERE loan_id = :id ORDER BY payment_number");
        $stmt->execute([':id' => $loanId]);
        return $stmt->fetchAll();
    }

    public function markPaymentPaid(int $paymentId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE loan_payments SET status = 'paid', paid_at = NOW() WHERE id = :id");
        return $stmt->execute([':id' => $paymentId]);
    }

    public function getPaymentById(int $paymentId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM loan_payments WHERE id = :id");
        $stmt->execute([':id' => $paymentId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function countPaidPayments(int $loanId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM loan_payments WHERE loan_id = :id AND status = 'paid'");
        $stmt->execute([':id' => $loanId]);
        return (int) $stmt->fetchColumn();
    }

    public function getDuePayments(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT lp.*, l.user_id, l.account_id, l.amount as loan_amount
             FROM loan_payments lp
             JOIN loans l ON lp.loan_id = l.id
             WHERE lp.status = 'pending' AND lp.due_date <= NOW() AND l.status = 'active'"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
