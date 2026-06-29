<?php

namespace Bangubank\Models;

use PDO;
use PDOException;

/**
 * LoanManager — handles the full loan lifecycle:
 *   Apply → Approve/Reject → Disburse → Track Repayments → Pay Off
 *
 * Uses standard amortization formula:
 *   M = P * [r(1+r)^n] / [(1+r)^n - 1]
 * where P = principal, r = monthly rate, n = number of months.
 */
class LoanManager
{
    private $pdo;
    private $user;
    private $balanceManager;
    private $accountManagement;
    private $auditLog;

    public function __construct($pdo, $user, $balanceManager, $accountManagement = null)
    {
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
        $this->user = $user;
        $this->balanceManager = $balanceManager;
        $this->accountManagement = $accountManagement;
        $this->auditLog = new AuditLog($pdo);
    }

    // ================================================================
    // CUSTOMER-FACING METHODS
    // ================================================================

    /**
     * Apply for a loan. Creates the loan record and generates the repayment schedule.
     *
     * @return int|false Loan ID on success, false on failure
     */
    public function apply($userId, $accountId, $principal, $annualRate, $termMonths, $purpose = '')
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            // Calculate monthly payment using amortization formula
            $monthlyPayment = $this->calculateMonthlyPayment($principal, $annualRate, $termMonths);

            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO loans (user_id, account_id, principal, interest_rate, term_months, monthly_payment, outstanding_balance, status, purpose, applied_at)
                VALUES (:user_id, :account_id, :principal, :interest_rate, :term_months, :monthly_payment, :outstanding_balance, 'pending', :purpose, NOW())
            ");
            $stmt->execute([
                'user_id' => $userId,
                'account_id' => $accountId,
                'principal' => $principal,
                'interest_rate' => $annualRate,
                'term_months' => $termMonths,
                'monthly_payment' => $monthlyPayment,
                'outstanding_balance' => $principal,
                'purpose' => $purpose,
            ]);

            $loanId = (int)$this->pdo->lastInsertId();

            // Generate the repayment schedule
            $this->generateSchedule($loanId, $principal, $annualRate, $termMonths, new \DateTime());

            $this->pdo->commit();
            return $loanId;
        } catch (\Exception $e) {
            if ($this->pdo) {
                $this->pdo->rollBack();
            }
            error_log("LoanManager::apply error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all loans for a user.
     */
    public function getLoansByUser($userId, $status = null)
    {
        if (!$this->pdo) {
            return [];
        }
        $sql = "SELECT l.*, a.account_number FROM loans l
                LEFT JOIN accounts a ON l.account_id = a.id
                WHERE l.user_id = :user_id";
        $params = ['user_id' => $userId];

        if ($status) {
            $sql .= " AND l.status = :status";
            $params['status'] = $status;
        }
        $sql .= " ORDER BY l.applied_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get a single loan by ID. If $userId is provided, verify ownership.
     */
    public function getLoanById($loanId, $userId = null)
    {
        if (!$this->pdo) {
            return null;
        }
        $sql = "SELECT l.*, a.account_number, u.name AS user_name, u.email AS user_email
                FROM loans l
                LEFT JOIN accounts a ON l.account_id = a.id
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.id = :id";
        $params = ['id' => $loanId];

        if ($userId) {
            $sql .= " AND l.user_id = :user_id";
            $params['user_id'] = $userId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    /**
     * Get the repayment schedule for a loan.
     */
    public function getPaymentSchedule($loanId)
    {
        if (!$this->pdo) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM loan_payments WHERE loan_id = :loan_id ORDER BY payment_number ASC");
        $stmt->execute(['loan_id' => $loanId]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Make a payment on the next due installment of a loan.
     * Debits the user's account and marks the payment as paid.
     *
     * @return bool|string True on success, error message string on failure
     */
    public function makePayment($loanId, $userId)
    {
        if (!$this->pdo) {
            return 'Database not available.';
        }

        try {
            $loan = $this->getLoanById($loanId, $userId);
            if (!$loan) {
                return 'Loan not found.';
            }
            if ($loan['status'] !== 'active') {
                return 'This loan is not active.';
            }

            // Find the next upcoming payment
            $stmt = $this->pdo->prepare("SELECT * FROM loan_payments WHERE loan_id = :loan_id AND status = 'upcoming' ORDER BY payment_number ASC LIMIT 1");
            $stmt->execute(['loan_id' => $loanId]);
            $payment = $stmt->fetch();
            if (!$payment) {
                return 'No upcoming payments found.';
            }

            $totalAmount = (float)$payment['total_amount'];
            $principalAmount = (float)$payment['principal_amount'];
            $interestAmount = (float)$payment['interest_amount'];

            // Check if user has enough balance
            $accountBalance = (float)$this->balanceManager->getBalance();
            if ($accountBalance < $totalAmount) {
                return "Insufficient balance. Payment requires $" . number_format($totalAmount, 2) . ", but balance is $" . number_format($accountBalance, 2) . ".";
            }

            $this->pdo->beginTransaction();

            // Debit from the loan's linked account
            $this->balanceManager->updateAccountBalance((int)$loan['account_id'], -$totalAmount);

            // Mark the payment as paid
            $stmt = $this->pdo->prepare("UPDATE loan_payments SET status = 'paid', paid_at = NOW() WHERE id = :id");
            $stmt->execute(['id' => $payment['id']]);

            // Update outstanding balance
            $newOutstanding = (float)$loan['outstanding_balance'] - $principalAmount;
            if ($newOutstanding <= 0) {
                $newOutstanding = 0;
            }

            $stmt = $this->pdo->prepare("UPDATE loans SET outstanding_balance = :bal WHERE id = :id");
            $stmt->execute(['bal' => $newOutstanding, 'id' => $loanId]);

            // Log the loan payment transaction
            if ($this->accountManagement) {
                $this->accountManagement->addTransaction([
                    'user_id' => $userId,
                    'account_id' => (int)$loan['account_id'],
                    'type' => 'loan_payment',
                    'sender_email' => $loan['user_email'] ?? '',
                    'receiver_name' => 'Loan Payment',
                    'receiver_email' => $loan['user_email'] ?? '',
                    'amount' => $totalAmount,
                ]);
            }

            // Check if loan is fully paid
            $this->checkIfPaidOff($loanId);

            $this->pdo->commit();

            // Audit: loan payment
            $this->auditLog->log('loan_payment', "Loan #{$loanId} payment #" . ($payment['payment_number'] ?? '?') . " of $" . number_format($totalAmount, 2), $userId, ['loan_id' => $loanId, 'amount' => $totalAmount]);

            return true;
        } catch (\Exception $e) {
            if ($this->pdo) {
                $this->pdo->rollBack();
            }
            error_log("LoanManager::makePayment error: " . $e->getMessage());
            return 'Payment failed: ' . $e->getMessage();
        }
    }

    // ================================================================
    // ADMIN-FACING METHODS
    // ================================================================

    /**
     * Get all loans, optionally filtered by status. Paginated.
     */
    public function getAllLoans($status = null, $page = 1, $perPage = 25)
    {
        if (!$this->pdo) {
            return ['loans' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1];
        }
        $offset = ($page - 1) * $perPage;
        $where = '';
        $params = [];
        if ($status) {
            $where = " WHERE l.status = :status";
            $params['status'] = $status;
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM loans l" . $where);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT l.*, u.name AS user_name, u.email AS user_email, a.account_number
                FROM loans l
                LEFT JOIN users u ON l.user_id = u.id
                LEFT JOIN accounts a ON l.account_id = a.id" . $where . "
                ORDER BY l.applied_at DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $loans = $stmt->fetchAll() ?: [];

        return [
            'loans' => $loans,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * Approve a loan — disburses funds to the linked account and activates it.
     */
    public function approveLoan($loanId, $adminId)
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            $loan = $this->getLoanById($loanId);
            if (!$loan || $loan['status'] !== 'pending') {
                return false;
            }

            $this->pdo->beginTransaction();

            // Update loan status
            $stmt = $this->pdo->prepare("UPDATE loans SET status = 'active', approved_at = NOW(), approved_by = :admin_id WHERE id = :id");
            $stmt->execute(['admin_id' => $adminId, 'id' => $loanId]);

            // Disburse funds to the linked account
            $this->balanceManager->updateAccountBalance((int)$loan['account_id'], (float)$loan['principal']);

            // Log the disbursement transaction
            $stmt = $this->pdo->prepare("SELECT email FROM users WHERE id = :id");
            $stmt->execute(['id' => $loan['user_id']]);
            $user = $stmt->fetch();
            $email = $user['email'] ?? '';

            if ($this->accountManagement) {
                $this->accountManagement->addTransaction([
                    'user_id' => (int)$loan['user_id'],
                    'account_id' => (int)$loan['account_id'],
                    'type' => 'loan_disbursement',
                    'sender_email' => 'BanguBank',
                    'receiver_name' => 'Loan Disbursement',
                    'receiver_email' => $email,
                    'amount' => (float)$loan['principal'],
                ]);
            }

            $this->pdo->commit();

            // Audit: loan approved
            $this->auditLog->log('loan_approve', "Approved loan #{$loanId} for $" . number_format((float)$loan['principal'], 2) . " (applicant: {$email})", $adminId, ['loan_id' => $loanId, 'principal' => (float)$loan['principal'], 'applicant_email' => $email]);

            return true;
        } catch (\Exception $e) {
            if ($this->pdo) {
                $this->pdo->rollBack();
            }
            error_log("LoanManager::approveLoan error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Reject a pending loan.
     */
    public function rejectLoan($loanId, $adminId)
    {
        if (!$this->pdo) {
            return false;
        }
        $stmt = $this->pdo->prepare("UPDATE loans SET status = 'rejected', approved_by = :admin_id WHERE id = :id AND status = 'pending'");
        $stmt->execute(['admin_id' => $adminId, 'id' => $loanId]);
        if ($stmt->rowCount() > 0) {
            $this->auditLog->log('loan_reject', "Rejected loan #{$loanId}", $adminId, ['loan_id' => $loanId]);
            return true;
        }
        return false;
    }

    /**
     * Process all due loan payments (called by cron).
     * Returns an array of results for logging.
     */
    public function processDuePayments()
    {
        if (!$this->pdo) {
            return [];
        }
        $results = [];

        // Find all due payments for active loans
        $stmt = $this->pdo->prepare("
            SELECT lp.*, l.user_id, l.account_id, l.id AS loan_id
            FROM loan_payments lp
            JOIN loans l ON lp.loan_id = l.id
            WHERE l.status = 'active' AND lp.status = 'upcoming' AND lp.due_date <= CURDATE()
            ORDER BY lp.due_date ASC
        ");
        $stmt->execute();
        $duePayments = $stmt->fetchAll() ?: [];

        foreach ($duePayments as $payment) {
            $result = $this->makePayment((int)$payment['loan_id'], (int)$payment['user_id']);
            $results[] = [
                'loan_id' => (int)$payment['loan_id'],
                'payment_number' => (int)$payment['payment_number'],
                'success' => $result === true,
                'message' => $result === true ? 'Paid' : $result,
            ];
        }

        // Mark late payments (due before today, still upcoming — makePayment failed)
        $this->pdo->exec("UPDATE loan_payments SET status = 'late' WHERE status = 'upcoming' AND due_date < CURDATE()");

        return $results;
    }

    // ================================================================
    // INTERNAL HELPERS
    // ================================================================

    /**
     * Calculate monthly payment using the standard amortization formula:
     * M = P * [r(1+r)^n] / [(1+r)^n - 1]
     *
     * @param float $principal   Loan amount
     * @param float $annualRate  Annual interest rate (e.g., 8.5 for 8.5%)
     * @param int   $termMonths  Number of monthly payments
     * @return float             Monthly payment amount
     */
    public function calculateMonthlyPayment($principal, $annualRate, $termMonths)
    {
        if ($annualRate == 0) {
            return $principal / $termMonths;
        }
        $r = ($annualRate / 100) / 12; // Monthly rate
        $n = $termMonths;
        return $principal * ($r * pow(1 + $r, $n)) / (pow(1 + $r, $n) - 1);
    }

    /**
     * Generate the amortization schedule for a loan.
     */
    private function generateSchedule($loanId, $principal, $annualRate, $termMonths, \DateTime $startDate)
    {
        $monthlyPayment = $this->calculateMonthlyPayment($principal, $annualRate, $termMonths);
        $balance = $principal;
        $monthlyRate = ($annualRate / 100) / 12;

        $stmt = $this->pdo->prepare("
            INSERT INTO loan_payments (loan_id, payment_number, due_date, principal_amount, interest_amount, total_amount, status)
            VALUES (:loan_id, :payment_number, :due_date, :principal_amount, :interest_amount, :total_amount, 'upcoming')
        ");

        for ($i = 1; $i <= $termMonths; $i++) {
            $interestPortion = $balance * $monthlyRate;
            $principalPortion = $monthlyPayment - $interestPortion;

            // Last payment adjusts for rounding
            if ($i === $termMonths) {
                $principalPortion = $balance;
                $monthlyPayment = $principalPortion + $interestPortion;
            }

            $balance -= $principalPortion;
            if ($balance < 0) {
                $balance = 0;
            }

            $dueDate = clone $startDate;
            $dueDate->modify("+{$i} months");

            $stmt->execute([
                'loan_id' => $loanId,
                'payment_number' => $i,
                'due_date' => $dueDate->format('Y-m-d'),
                'principal_amount' => round($principalPortion, 2),
                'interest_amount' => round($interestPortion, 2),
                'total_amount' => round($monthlyPayment, 2),
            ]);
        }
    }

    /**
     * Check if all payments are paid and mark loan as paid_off.
     */
    private function checkIfPaidOff($loanId)
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM loan_payments WHERE loan_id = :id AND status != 'paid'");
        $stmt->execute(['id' => $loanId]);
        $remaining = (int)$stmt->fetchColumn();

        if ($remaining === 0) {
            $stmt = $this->pdo->prepare("UPDATE loans SET status = 'paid_off', outstanding_balance = 0 WHERE id = :id");
            $stmt->execute(['id' => $loanId]);
        }
    }
}
