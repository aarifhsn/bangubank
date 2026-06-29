<?php

declare(strict_types=1);

namespace Bangubank\Repositories;

use PDO;

/**
 * Data access layer for user-related SQL queries.
 *
 * All raw SQL for the `users` table lives here.
 * The User model (service layer) calls these methods instead of
 * embedding SQL directly.
 */
class UserRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = :email");
        $stmt->execute(['email' => $email]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findAll(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM users");
        return $stmt->fetchAll();
    }

    public function findAllNonAdmin(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM users WHERE role != 'admin' ORDER BY created_at DESC");
        return $stmt->fetchAll();
    }

    public function search(string $query): array
    {
        $like = '%' . $query . '%';
        $stmt = $this->pdo->prepare(
            "SELECT * FROM users WHERE role != 'admin'
             AND (name LIKE :q OR email LIKE :q2)
             ORDER BY name ASC"
        );
        $stmt->execute([':q' => $like, ':q2' => $like]);
        return $stmt->fetchAll();
    }

    public function findAdminByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = :email AND role = 'admin'");
        $stmt->execute(['email' => $email]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
        $stmt->execute(['email' => $email]);
        return $stmt->fetchColumn() > 0;
    }

    public function create(array $data): int
    {
        $fields = [];
        $params = [];
        foreach ($data as $key => $value) {
            $fields[] = "`{$key}`";
            $params[":{$key}"] = $value;
        }
        $columns = implode(', ', $fields);
        $placeholders = implode(', ', array_keys($params));

        $stmt = $this->pdo->prepare("INSERT INTO users ({$columns}) VALUES ({$placeholders})");
        $stmt->execute($params);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [':id' => $id];
        foreach ($data as $key => $value) {
            $sets[] = "`{$key}` = :{$key}";
            $params[":{$key}"] = $value;
        }
        $setClause = implode(', ', $sets);

        $stmt = $this->pdo->prepare("UPDATE users SET {$setClause} WHERE id = :id");
        return $stmt->execute($params);
    }

    public function updateStatus(int $userId, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET status = :status WHERE id = :id AND role != 'admin'");
        return $stmt->execute([':status' => $status, ':id' => $userId]);
    }

    public function updateByAdmin(int $userId, string $name, string $email): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET name = :name, email = :email WHERE id = :id AND role != 'admin'");
        return $stmt->execute([':name' => $name, ':email' => $email, ':id' => $userId]);
    }

    public function updatePassword(int $userId, string $hashedPassword): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
        return $stmt->execute([':password' => $hashedPassword, ':id' => $userId]);
    }

    public function updatePasswordByEmail(string $email, string $hashedPassword): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET password = :p WHERE email = :e");
        return $stmt->execute([':p' => $hashedPassword, ':e' => $email]);
    }

    // ---- Email verification ----

    public function setVerificationToken(int $userId, string $token): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET email_verification_token = :token WHERE id = :id");
        return $stmt->execute([':token' => $token, ':id' => $userId]);
    }

    public function findByVerificationToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id, email, name, email_verified_at FROM users WHERE email_verification_token = :token");
        $stmt->execute([':token' => $token]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function markEmailVerified(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL, status = 'active' WHERE id = :id"
        );
        return $stmt->execute([':id' => $userId]);
    }

    public function isEmailVerified(int $userId): bool
    {
        $stmt = $this->pdo->prepare("SELECT email_verified_at FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row && $row['email_verified_at'] !== null;
    }

    public function getVerificationToken(int $userId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT email_verification_token FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row ? $row['email_verification_token'] : null;
    }

    // ---- Login attempts ----

    public function isLoginThrottled(string $email, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE (email = :email OR ip_address = :ip)
               AND attempted_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)"
        );
        $stmt->execute(['email' => $email, 'ip' => $ip, 'window' => $windowMinutes]);
        return $stmt->fetchColumn() >= $maxAttempts;
    }

    public function recordFailedAttempt(string $email): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $this->pdo->prepare("INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)");
        $stmt->execute(['email' => $email, 'ip' => $ip]);
    }

    public function clearLoginAttempts(string $email): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM login_attempts WHERE email = :email");
        $stmt->execute(['email' => $email]);
    }

    // ---- Password reset tokens ----

    public function createResetToken(string $email, string $token): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO password_resets (email, token, expires_at)
             VALUES (:email, :token, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
        );
        return $stmt->execute([':email' => $email, ':token' => $token]);
    }

    public function validateResetToken(string $token): ?string
    {
        $stmt = $this->pdo->prepare(
            "SELECT email FROM password_resets
             WHERE token = :token AND expires_at > NOW()
             ORDER BY created_at DESC LIMIT 1"
        );
        $stmt->execute([':token' => $token]);
        $row = $stmt->fetch();
        return $row ? $row['email'] : null;
    }

    public function deleteResetTokensByEmail(string $email): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM password_resets WHERE email = :email");
        $stmt->execute([':email' => $email]);
    }

    // ---- 2FA ----

    public function getTwoFactorSecret(int $userId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT two_factor_secret FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row ? $row['two_factor_secret'] : null;
    }

    public function setTwoFactorSecret(int $userId, string $secret): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET two_factor_secret = :secret WHERE id = :id");
        return $stmt->execute(['secret' => $secret, 'id' => $userId]);
    }

    public function enableTwoFactor(int $userId, string $backupCodesJson): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET two_factor_enabled = 1, two_factor_backup_codes = :codes WHERE id = :id");
        return $stmt->execute(['codes' => $backupCodesJson, 'id' => $userId]);
    }

    public function disableTwoFactor(int $userId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_backup_codes = NULL WHERE id = :id");
        return $stmt->execute(['id' => $userId]);
    }

    public function isTwoFactorEnabled(int $userId): bool
    {
        $stmt = $this->pdo->prepare("SELECT two_factor_enabled FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row && (int) $row['two_factor_enabled'] === 1;
    }

    public function getBackupCodes(int $userId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT two_factor_backup_codes FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row ? $row['two_factor_backup_codes'] : null;
    }

    public function setBackupCodes(int $userId, string $codesJson): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET two_factor_backup_codes = :codes WHERE id = :id");
        return $stmt->execute(['codes' => $codesJson, 'id' => $userId]);
    }

    // ---- Account queries on users table ----

    public function getTotalBalanceByUserId(int $userId): float
    {
        $stmt = $this->pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return (float) ($result['total'] ?? 0.0);
    }
}
