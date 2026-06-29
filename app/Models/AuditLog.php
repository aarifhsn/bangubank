<?php

namespace Bangubank\Models;

use PDO;
use PDOException;

/**
 * AuditLog — records every sensitive action in the system.
 * Banks live and die by audit trails; this is a strong portfolio talking point.
 */
class AuditLog
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
    }

    /**
     * Log an audit event.
     *
     * @param string $action      Short identifier: 'login', 'transfer', 'loan_approve', etc.
     * @param string $description Human-readable detail
     * @param int    $userId      Actor (null for system events)
     * @param array  $metadata    Optional structured data (stored as JSON)
     * @return bool
     */
    public function log($action, $description = '', $userId = null, $metadata = null)
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            // Check if audit_log table exists
            $check = $this->pdo->query("SHOW TABLES LIKE 'audit_log'");
            if ($check->rowCount() === 0) {
                return false; // Table doesn't exist yet (before migrations run)
            }

            $stmt = $this->pdo->prepare("
                INSERT INTO audit_log (user_id, action, description, ip_address, user_agent, metadata)
                VALUES (:user_id, :action, :description, :ip_address, :user_agent, :metadata)
            ");
            return $stmt->execute([
                'user_id'     => $userId,
                'action'      => $action,
                'description' => $description,
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent'  => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                'metadata'    => $metadata ? json_encode($metadata) : null,
            ]);
        } catch (PDOException $e) {
            error_log("AuditLog::log error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get audit logs with optional filtering. Paginated.
     */
    public function getLogs($filters = [], $page = 1, $perPage = 50)
    {
        if (!$this->pdo) {
            return ['logs' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1];
        }
        $offset = ($page - 1) * $perPage;
        $where = '';
        $params = [];

        if (!empty($filters['action'])) {
            $where .= " AND al.action = :action";
            $params['action'] = $filters['action'];
        }
        if (!empty($filters['user_id'])) {
            $where .= " AND al.user_id = :user_id";
            $params['user_id'] = $filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $where .= " AND al.created_at >= :date_from";
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where .= " AND al.created_at <= :date_to";
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM audit_log al WHERE 1=1" . $where);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_log al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE 1=1" . $where . "
                ORDER BY al.created_at DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'logs'        => $stmt->fetchAll() ?: [],
            'total'       => $total,
            'page'        => $page,
            'perPage'     => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * Get recent audit activity.
     */
    public function getRecentActivity($limit = 20)
    {
        if (!$this->pdo) {
            return [];
        }
        $limit = max(1, (int) $limit);
        $stmt = $this->pdo->prepare("
            SELECT al.*, u.name AS user_name, u.email AS user_email
            FROM audit_log al
            LEFT JOIN users u ON al.user_id = u.id
            ORDER BY al.created_at DESC LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get distinct action types (for filter dropdowns).
     */
    public function getActionTypes()
    {
        if (!$this->pdo) {
            return [];
        }
        $stmt = $this->pdo->query("SELECT DISTINCT action FROM audit_log ORDER BY action");
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    /**
     * Check for suspicious activity patterns for a given user.
     * Returns an array of warnings (empty = all clear).
     */
    public function checkSuspiciousActivity($userId)
    {
        if (!$this->pdo || !$userId) {
            return [];
        }
        $warnings = [];

        try {
            // 1. Rapid transactions: >5 in the last 5 minutes
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM audit_log
                WHERE user_id = :uid
                  AND action IN ('deposit', 'withdraw', 'transfer', 'internal_transfer')
                  AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            ");
            $stmt->execute(['uid' => $userId]);
            $rapidCount = (int)$stmt->fetchColumn();
            if ($rapidCount > 5) {
                $warnings[] = [
                    'type'  => 'rapid_transactions',
                    'detail' => "{$rapidCount} transactions in the last 5 minutes",
                ];
            }

            // 2. Multiple failed logins: >3 in the last hour
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM audit_log
                WHERE user_id = :uid
                  AND action = 'login_failed'
                  AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ");
            $stmt->execute(['uid' => $userId]);
            $failedCount = (int)$stmt->fetchColumn();
            if ($failedCount >= 3) {
                $warnings[] = [
                    'type'  => 'multiple_failed_logins',
                    'detail' => "{$failedCount} failed login attempts in the last hour",
                ];
            }

            // 3. Large transaction: >3x user's average transaction amount
            $stmt = $this->pdo->prepare("
                SELECT AVG(amount) as avg_amount
                FROM transactions
                WHERE user_id = :uid
                  AND type IN ('deposit', 'withdraw', 'transfer')
            ");
            $stmt->execute(['uid' => $userId]);
            $avgRow = $stmt->fetch();
            $avgAmount = (float)($avgRow['avg_amount'] ?? 0);

            if ($avgAmount > 0) {
                $stmt = $this->pdo->prepare("
                    SELECT al.description, al.metadata
                    FROM audit_log al
                    WHERE al.user_id = :uid
                      AND al.action IN ('withdraw', 'transfer', 'internal_transfer')
                      AND al.created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                    ORDER BY al.created_at DESC LIMIT 5
                ");
                $stmt->execute(['uid' => $userId]);
                $recentTxns = $stmt->fetchAll() ?: [];
                foreach ($recentTxns as $tx) {
                    $meta = json_decode($tx['metadata'] ?? '{}', true);
                    $txAmount = (float)($meta['amount'] ?? 0);
                    if ($txAmount > $avgAmount * 3) {
                        $warnings[] = [
                            'type'   => 'large_transaction',
                            'detail' => "Transaction of $" . number_format($txAmount, 2) . " is >3x average ($" . number_format($avgAmount, 2) . ")",
                        ];
                        break; // Only report once
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("AuditLog::checkSuspiciousActivity error: " . $e->getMessage());
        }

        return $warnings;
    }

    /**
     * Get a count of recent suspicious activity flags for a user (last 24h).
     */
    public function getSuspiciousActivityCount($userId)
    {
        if (!$this->pdo || !$userId) {
            return 0;
        }
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM audit_log
            WHERE user_id = :uid AND action = 'suspicious_activity'
              AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute(['uid' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    // -----------------------------------------------------------------------
    // 6.5: Admin Analytics Helpers
    // -----------------------------------------------------------------------

    /**
     * Get aggregated monthly stats from the transactions table.
     * Returns deposits, withdrawals, transfers, and active customer count for a given month.
     */
    public function getMonthlyStats($month = null)
    {
        if (!$this->pdo) {
            return ['deposits' => 0, 'withdrawals' => 0, 'transfers' => 0, 'active_customers' => 0, 'total_transactions' => 0];
        }
        if (!$month) {
            $month = date('Y-m');
        }
        $dateFrom = $month . '-01 00:00:00';
        $dateTo = date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59';

        $stmt = $this->pdo->prepare("
            SELECT type, COALESCE(SUM(amount), 0) AS total, COUNT(*) AS cnt
            FROM transactions
            WHERE date >= :from AND date <= :to
            GROUP BY type
        ");
        $stmt->execute(['from' => $dateFrom, 'to' => $dateTo]);
        $rows = $stmt->fetchAll() ?: [];

        $stats = ['deposits' => 0, 'withdrawals' => 0, 'transfers' => 0, 'interest' => 0, 'active_customers' => 0, 'total_transactions' => 0];
        foreach ($rows as $row) {
            $stats['total_transactions'] += (int)$row['cnt'];
            switch ($row['type']) {
                case 'deposit': $stats['deposits'] += (float)$row['total']; break;
                case 'withdraw': $stats['withdrawals'] += (float)$row['total']; break;
                case 'transfer': $stats['transfers'] += (float)$row['total']; break;
                case 'interest': $stats['interest'] += (float)$row['total']; break;
            }
        }

        // Active customers: users who made at least 1 transaction this month
        $stmt = $this->pdo->prepare("
            SELECT COUNT(DISTINCT user_id) FROM transactions WHERE date >= :from AND date <= :to
        ");
        $stmt->execute(['from' => $dateFrom, 'to' => $dateTo]);
        $stats['active_customers'] = (int)$stmt->fetchColumn();

        return $stats;
    }

    /**
     * Get monthly deposit/withdrawal/transfer trend for the last N months.
     */
    public function getMonthlyTrend($months = 6)
    {
        if (!$this->pdo) {
            return [];
        }
        $stmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(date, '%Y-%m') AS month,
                   SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END) AS deposits,
                   SUM(CASE WHEN type = 'withdraw' THEN amount ELSE 0 END) AS withdrawals,
                   SUM(CASE WHEN type = 'transfer' THEN amount ELSE 0 END) AS transfers
            FROM transactions
            WHERE date >= DATE_SUB(NOW(), INTERVAL :months MONTH)
            GROUP BY DATE_FORMAT(date, '%Y-%m')
            ORDER BY month ASC
        ");
        $stmt->execute(['months' => $months]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get top N largest transactions this month.
     */
    public function getTopTransactions($limit = 10, $month = null)
    {
        if (!$this->pdo) {
            return [];
        }
        if (!$month) {
            $month = date('Y-m');
        }
        $dateFrom = $month . '-01 00:00:00';
        $dateTo = date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59';

        $stmt = $this->pdo->prepare("
            SELECT t.*, u.name AS user_name, u.email AS user_email
            FROM transactions t
            LEFT JOIN users u ON t.user_id = u.id
            WHERE t.date >= :from AND t.date <= :to
            ORDER BY t.amount DESC LIMIT :limit
        ");
        $stmt->execute(['from' => $dateFrom, 'to' => $dateTo, 'limit' => $limit]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get top N most active customers this month (by transaction count).
     */
    public function getTopCustomers($limit = 10, $month = null)
    {
        if (!$this->pdo) {
            return [];
        }
        if (!$month) {
            $month = date('Y-m');
        }
        $dateFrom = $month . '-01 00:00:00';
        $dateTo = date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59';

        $stmt = $this->pdo->prepare("
            SELECT u.id, u.name, u.email, COUNT(t.id) AS tx_count, COALESCE(SUM(t.amount), 0) AS total_amount
            FROM transactions t
            JOIN users u ON t.user_id = u.id
            WHERE t.date >= :from AND t.date <= :to AND u.role != 'admin'
            GROUP BY u.id, u.name, u.email
            ORDER BY tx_count DESC LIMIT :limit
        ");
        $stmt->execute(['from' => $dateFrom, 'to' => $dateTo, 'limit' => $limit]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * Get account type distribution (checking vs savings).
     */
    public function getAccountTypeDistribution()
    {
        if (!$this->pdo) {
            return [];
        }
        $stmt = $this->pdo->query("
            SELECT type, COUNT(*) AS count, COALESCE(SUM(balance), 0) AS total_balance
            FROM accounts WHERE status = 'active'
            GROUP BY type ORDER BY type
        ");
        return $stmt->fetchAll() ?: [];
    }
}
