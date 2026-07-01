<?php

declare(strict_types=1);

namespace Bangubank\Models;

use PDO;

/**
 * Lightweight notification model.
 * Manages user-facing notifications (deposit/withdraw/transfer confirmations, loan updates).
 */
class Notification
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function create(int $userId, string $type, string $message, ?string $link = null): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, type, message, link, is_read)
             VALUES (:user_id, :type, :message, :link, 0)"
        );
        return $stmt->execute([
            ':user_id' => $userId,
            ':type'    => $type,
            ':message' => $message,
            ':link'    => $link,
        ]);
    }

    public function getRecent(int $userId, int $limit = 10): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT :lim"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getUnreadCount(int $userId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0");
        $stmt->execute([':uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function markAllRead(int $userId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0");
        return $stmt->execute([':uid' => $userId]);
    }
}
