<?php

namespace Bangubank\Models;

use PDO;
use PDOException;

/**
 * RecurringTransfer — handles automatic recurring transfers between a user's own accounts.
 * Users can set up, pause, resume, or cancel recurring transfers.
 * A cron script processes due transfers daily.
 */
class RecurringTransfer
{
    private $pdo;
    private $user;
    private $accountManagement;

    public function __construct($pdo, $user, $accountManagement = null)
    {
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
        $this->user = $user;
        $this->accountManagement = $accountManagement;
    }

    /**
     * Create a new recurring transfer.
     *
     * @return int|false Recurring transfer ID on success, false on failure
     */
    public function create($userId, $fromAccountId, $toAccountId, $amount, $frequency = 'monthly')
    {
        if (!$this->pdo || $fromAccountId === $toAccountId || $amount <= 0) {
            return false;
        }
        try {
            // Calculate next run date based on frequency
            $nextRun = $this->calculateNextRunDate($frequency);

            $stmt = $this->pdo->prepare("
                INSERT INTO recurring_transfers (user_id, from_account_id, to_account_id, amount, frequency, next_run_date, status)
                VALUES (:user_id, :from_account_id, :to_account_id, :amount, :frequency, :next_run_date, 'active')
            ");
            $stmt->execute([
                'user_id' => $userId,
                'from_account_id' => $fromAccountId,
                'to_account_id' => $toAccountId,
                'amount' => $amount,
                'frequency' => $frequency,
                'next_run_date' => $nextRun,
            ]);
            $id = (int)$this->pdo->lastInsertId();

            // Audit: recurring transfer created
            $audit = new AuditLog($this->pdo);
            $audit->log('recurring_create', "Set up \${$amount} {$frequency} recurring transfer (ID: {$id})", $userId, ['recurring_id' => $id, 'amount' => $amount, 'frequency' => $frequency]);

            return $id;
        } catch (PDOException $e) {
            error_log("RecurringTransfer::create error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Cancel a recurring transfer (permanent — cannot be resumed).
     */
    public function cancel($id, $userId)
    {
        return $this->updateStatus($id, $userId, 'cancelled');
    }

    /**
     * Pause a recurring transfer.
     */
    public function pause($id, $userId)
    {
        return $this->updateStatus($id, $userId, 'paused');
    }

    /**
     * Resume a paused recurring transfer.
     */
    public function resume($id, $userId)
    {
        if (!$this->pdo) {
            return false;
        }
        // Update next_run_date when resuming
        $transfer = $this->getById($id, $userId);
        if (!$transfer || $transfer['status'] !== 'paused') {
            return false;
        }
        $nextRun = $this->calculateNextRunDate($transfer['frequency']);
        $stmt = $this->pdo->prepare("UPDATE recurring_transfers SET status = 'active', next_run_date = :next WHERE id = :id AND user_id = :uid");
        $stmt->execute(['next' => $nextRun, 'id' => $id, 'uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Get all recurring transfers for a user, optionally filtered by status.
     */
    public function getByUser($userId, $status = null)
    {
        if (!$this->pdo) {
            return [];
        }
        $sql = "SELECT rt.*,
                       fa.account_number AS from_account_number, fa.type AS from_account_type,
                       ta.account_number AS to_account_number, ta.type AS to_account_type
                FROM recurring_transfers rt
                LEFT JOIN accounts fa ON rt.from_account_id = fa.id
                LEFT JOIN accounts ta ON rt.to_account_id = ta.id
                WHERE rt.user_id = :uid";
        $params = ['uid' => $userId];
        if ($status) {
            $sql .= " AND rt.status = :status";
            $params['status'] = $status;
        }
        $sql .= " ORDER BY rt.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get a single recurring transfer by ID, verifying ownership.
     */
    public function getById($id, $userId)
    {
        if (!$this->pdo) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM recurring_transfers WHERE id = :id AND user_id = :uid");
        $stmt->execute(['id' => $id, 'uid' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Process all due recurring transfers. Called by cron.
     *
     * @return array Results for logging
     */
    public function processDueTransfers()
    {
        if (!$this->pdo) {
            return [];
        }
        $results = [];

        // Find all active recurring transfers where next_run_date <= today
        $stmt = $this->pdo->prepare("
            SELECT rt.*, u.email AS user_email
            FROM recurring_transfers rt
            JOIN users u ON rt.user_id = u.id
            WHERE rt.status = 'active' AND rt.next_run_date <= CURDATE()
            ORDER BY rt.next_run_date ASC
        ");
        $stmt->execute();
        $dueTransfers = $stmt->fetchAll() ?: [];

        foreach ($dueTransfers as $transfer) {
            $result = $this->executeTransfer($transfer);
            $results[] = $result;
        }

        return $results;
    }

    /**
     * Execute a single recurring transfer.
     */
    private function executeTransfer(array $transfer): array
    {
        $transferId = (int)$transfer['id'];
        $fromAccountId = (int)$transfer['from_account_id'];
        $toAccountId = (int)$transfer['to_account_id'];
        $amount = (float)$transfer['amount'];
        $userId = (int)$transfer['user_id'];
        $frequency = $transfer['frequency'];

        try {
            // Log in as the user temporarily for the internal transfer
            $originalEmail = $_SESSION['email'] ?? null;
            $_SESSION['email'] = $transfer['user_email'];
            $_SESSION['user_id'] = $userId;

            if ($this->accountManagement) {
                $success = $this->accountManagement->internalTransfer($fromAccountId, $toAccountId, $amount);
            } else {
                $success = false;
            }

            // Restore session
            if ($originalEmail) {
                $_SESSION['email'] = $originalEmail;
            } else {
                unset($_SESSION['email']);
            }

            if ($success) {
                // Update next_run_date
                $nextRun = $this->calculateNextRunDate($frequency);
                $this->pdo->prepare("UPDATE recurring_transfers SET next_run_date = :next WHERE id = :id")
                    ->execute(['next' => $nextRun, 'id' => $transferId]);

                return [
                    'transfer_id' => $transferId,
                    'success' => true,
                    'message' => "Transferred $" . number_format($amount, 2),
                ];
            } else {
                return [
                    'transfer_id' => $transferId,
                    'success' => false,
                    'message' => "Insufficient funds or transfer failed",
                ];
            }
        } catch (\Throwable $e) {
            // Restore session on error
            if (isset($originalEmail) && $originalEmail) {
                $_SESSION['email'] = $originalEmail;
            }
            error_log("RecurringTransfer::executeTransfer error: " . $e->getMessage());
            return [
                'transfer_id' => $transferId,
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Update the status of a recurring transfer.
     */
    private function updateStatus($id, $userId, $newStatus)
    {
        if (!$this->pdo) {
            return false;
        }
        $stmt = $this->pdo->prepare("UPDATE recurring_transfers SET status = :status WHERE id = :id AND user_id = :uid");
        $stmt->execute(['status' => $newStatus, 'id' => $id, 'uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Calculate the next run date based on frequency.
     */
    private function calculateNextRunDate(string $frequency): string
    {
        $today = new \DateTime();
        switch ($frequency) {
            case 'weekly':
                $today->modify('+7 days');
                break;
            case 'biweekly':
                $today->modify('+14 days');
                break;
            case 'monthly':
            default:
                $today->modify('+1 month');
                break;
        }
        return $today->format('Y-m-d');
    }
}
