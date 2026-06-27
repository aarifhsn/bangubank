<?php

namespace Bangubank\Models;
use PDO;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
class User
{
    public $filePath = '/../app/config/config.php';
    private $pdo;

    public function __construct($pdo = null, $filePath = null)
    {
        if ($pdo && !($pdo instanceof PDO)) {
            throw new \Exception("Expected a PDO instance, got " . gettype($pdo));
        }
        $this->pdo = $pdo;
        $this->filePath = $filePath;
    }

    public function getFilePath()
    {
        if ($this->filePath) {
            return $this->filePath;
        }
        throw new \RuntimeException('File storage is not configured.');
    }

    public function isDatabaseStorage()
    {
        return $this->pdo !== null;
    }

    // -----------------------------------------------------------------------
    // 1.2: Rate limiting
    // -----------------------------------------------------------------------

    public function isLoginThrottled($email)
    {
        if (!$this->pdo) return false;
        $maxAttempts = 5;
        $windowMinutes = 15;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE (email = :email OR ip_address = :ip)
               AND attempted_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)"
        );
        $stmt->execute(['email' => $email, 'ip' => $ip, 'window' => $windowMinutes]);
        return $stmt->fetchColumn() >= $maxAttempts;
    }

    public function recordFailedAttempt($email)
    {
        if (!$this->pdo) return;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $this->pdo->prepare("INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)");
        $stmt->execute(['email' => $email, 'ip' => $ip]);
    }

    public function clearLoginAttempts($email)
    {
        if (!$this->pdo) return;
        $stmt = $this->pdo->prepare("DELETE FROM login_attempts WHERE email = :email");
        $stmt->execute(['email' => $email]);
    }

    // -----------------------------------------------------------------------
    // 1.4: Password strength
    // -----------------------------------------------------------------------

    public function validatePasswordStrength($password)
    {
        $errors = [];
        if (strlen($password) < 8) $errors[] = "Password must be at least 8 characters";
        if (!preg_match('/[A-Z]/', $password)) $errors[] = "Password must contain at least one uppercase letter";
        if (!preg_match('/[0-9]/', $password)) $errors[] = "Password must contain at least one number";
        return $errors;
    }

    // -----------------------------------------------------------------------
    // 3.9: Account number generation
    // -----------------------------------------------------------------------

    /**
     * Generate a unique account number in format BANK-XXXX-XXXX-XXXX
     */
    public function generateAccountNumber()
    {
        if (!$this->pdo) return null;
        $maxAttempts = 20;
        for ($i = 0; $i < $maxAttempts; $i++) {
            $num = 'BANK-' . strtoupper(bin2hex(random_bytes(3))) . '-' .
                         strtoupper(bin2hex(random_bytes(3))) . '-' .
                         strtoupper(bin2hex(random_bytes(3)));
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE account_number = ?");
            $stmt->execute([$num]);
            if ($stmt->fetchColumn() == 0) return $num;
        }
        return 'BANK-' . strtoupper(bin2hex(random_bytes(8)));
    }

    // -----------------------------------------------------------------------

    public function register($name, $email, $password)
    {
        if ($this->isDatabaseStorage()) {
            $acctNum = $this->generateAccountNumber();
            $query = "INSERT INTO users (name, email, password, balance, account_number)
                      VALUES (:name, :email, :password, :balance, :account_number)";
            $stmt = $this->pdo->prepare($query);
            return $stmt->execute([
                ':name'           => $name,
                ':email'          => $email,
                ':password'       => password_hash($password, PASSWORD_DEFAULT),
                ':balance'        => 0,
                ':account_number' => $acctNum,
            ]);
        } elseif ($this->filePath) {
            $users = $this->getAllUsers();
            if ($this->emailExists($email)) return false;
            $users[] = [
                'id' => uniqid(), 'name' => $name, 'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT), 'balance' => 0,
                'account_number' => 'BANK-' . strtoupper(uniqid()),
            ];
            return file_put_contents($this->filePath, json_encode($users, JSON_PRETTY_PRINT));
        } else {
            throw new \RuntimeException('File storage is not configured.');
        }
    }

    public function registeredByAdmin($fname, $lname, $email, $password)
    {
        if ($this->isDatabaseStorage()) {
            $acctNum = $this->generateAccountNumber();
            $fullName = trim($fname . ' ' . $lname);
            $query = "INSERT INTO users (name, email, password, balance, account_number)
                      VALUES (:name, :email, :password, :balance, :account_number)";
            $stmt = $this->pdo->prepare($query);
            return $stmt->execute([
                ':name' => $fullName, ':email' => $email,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':balance' => 0, ':account_number' => $acctNum,
            ]);
        } elseif ($this->filePath) {
            $users = $this->getAllUsers();
            if ($this->emailExists($email)) return false;
            $users[] = [
                'id' => uniqid(), 'fname' => $fname, 'lname' => $lname,
                'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
                'balance' => 0,
                'account_number' => 'BANK-' . strtoupper(uniqid()),
            ];
            return file_put_contents($this->filePath, json_encode($users, JSON_PRETTY_PRINT));
        } else {
            throw new \RuntimeException('File storage is not configured.');
        }
    }

    // -----------------------------------------------------------------------
    // 3.1: Profile update & password change
    // -----------------------------------------------------------------------

    /**
     * Update the logged-in user's name and email.
     */
    public function updateProfile($userId, $name, $email)
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("UPDATE users SET name = :name, email = :email WHERE id = :id");
        return $stmt->execute([':name' => $name, ':email' => $email, ':id' => $userId]);
    }

    /**
     * Change password for a user (verify old password first).
     * Returns true on success, or an error message string on failure.
     */
    public function changePassword($userId, $oldPassword, $newPassword)
    {
        if (!$this->pdo) return "Database not available.";

        // Verify old password
        $stmt = $this->pdo->prepare("SELECT password FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($oldPassword, $row['password'])) {
            return "Current password is incorrect.";
        }

        // Check strength
        $pwErrors = $this->validatePasswordStrength($newPassword);
        if (!empty($pwErrors)) return implode('; ', $pwErrors);

        $stmt = $this->pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
        $stmt->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $userId]);
        return true;
    }

    // -----------------------------------------------------------------------
    // 3.2: Password reset via token
    // -----------------------------------------------------------------------

    /**
     * Generate a password reset token for the given email.
     * Returns the token string on success, or null if email not found.
     */
    public function generateResetToken($email)
    {
        if (!$this->pdo) return null;
        $user = $this->getUserByEmail($email);
        if (!$user) return null;

        $token = bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare(
            "INSERT INTO password_resets (email, token, expires_at)
             VALUES (:email, :token, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
        );
        $stmt->execute([':email' => $email, ':token' => $token]);
        return $token;
    }

    /**
     * Validate a reset token and return the associated email, or null.
     */
    public function validateResetToken($token)
    {
        if (!$this->pdo) return null;
        $stmt = $this->pdo->prepare(
            "SELECT email FROM password_resets
             WHERE token = :token AND expires_at > NOW()
             ORDER BY created_at DESC LIMIT 1"
        );
        $stmt->execute([':token' => $token]);
        $row = $stmt->fetch();
        return $row ? $row['email'] : null;
    }

    /**
     * Update password using a valid reset token.
     */
    public function updatePasswordWithToken($token, $newPassword)
    {
        if (!$this->pdo) return "Database not available.";
        $email = $this->validateResetToken($token);
        if (!$email) return "Invalid or expired reset token.";

        $pwErrors = $this->validatePasswordStrength($newPassword);
        if (!empty($pwErrors)) return implode('; ', $pwErrors);

        $stmt = $this->pdo->prepare("UPDATE users SET password = :p WHERE email = :e");
        $stmt->execute([':p' => password_hash($newPassword, PASSWORD_DEFAULT), ':e' => $email]);

        // Invalidate used tokens
        $stmt = $this->pdo->prepare("DELETE FROM password_resets WHERE email = :email");
        $stmt->execute([':email' => $email]);

        return true;
    }

    // -----------------------------------------------------------------------
    // 3.3: Paginated transactions (delegated to AccountManagement)
    // -----------------------------------------------------------------------

    // -----------------------------------------------------------------------
    // 3.7 / 3.8: Admin — search, edit status
    // -----------------------------------------------------------------------

    /**
     * Search customers by name or email (excludes admins).
     */
    public function searchCustomers($query)
    {
        if (!$this->pdo) return [];
        $like = '%' . $query . '%';
        $stmt = $this->pdo->prepare(
            "SELECT * FROM users WHERE role != 'admin'
             AND (name LIKE :q OR email LIKE :q2)
             ORDER BY name ASC"
        );
        $stmt->execute([':q' => $like, ':q2' => $like]);
        return $stmt->fetchAll();
    }

    /**
     * Update user status (active / inactive).
     */
    public function updateUserStatus($userId, $status)
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("UPDATE users SET status = :status WHERE id = :id AND role != 'admin'");
        return $stmt->execute([':status' => $status, ':id' => $userId]);
    }

    /**
     * Update user details by admin (name, email).
     */
    public function updateUserByAdmin($userId, $name, $email)
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("UPDATE users SET name = :name, email = :email WHERE id = :id AND role != 'admin'");
        return $stmt->execute([':name' => $name, ':email' => $email, ':id' => $userId]);
    }

    // -----------------------------------------------------------------------

    public function getLoggedInUserID()
    {
        $user = $this->getLoggedInUser();
        return $user['id'] ?? null;
    }

    public function getAllUsers()
    {
        if ($this->isDatabaseStorage()) {
            $stmt = $this->pdo->prepare("SELECT * FROM users");
            $stmt->execute();
            return $stmt->fetchAll();
        } elseif ($this->filePath) {
            if (file_exists($this->filePath)) {
                return json_decode(file_get_contents($this->filePath), true);
            }
        } else {
            throw new \RuntimeException('File storage is not configured.');
        }
        return [];
    }

    public function getUserByEmail($email)
    {
        if ($this->pdo) {
            $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = :email");
            $stmt->execute(['email' => $email]);
            return $stmt->fetch();
        } elseif ($this->filePath) {
            $users = $this->getAllUsers() ?? [];
            foreach ($users as $user) {
                if ($user['email'] === $email) return $user;
            }
        } else {
            throw new \RuntimeException('File storage is not configured.');
        }
        return null;
    }

    public function getUserById($id)
    {
        if ($this->pdo) {
            $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = :id");
            $stmt->execute(['id' => $id]);
            return $stmt->fetch();
        }
        return null;
    }

    public function getName()
    {
        $user = $this->getLoggedInUser();
        if (isset($user['fname']) && isset($user['lname'])) {
            return $user['fname'] . ' ' . $user['lname'];
        }
        return $user['name'] ?? 'Guest';
    }

    public function getEmail()
    {
        return $_SESSION['email'] ?? '';
    }

    public function emailExists($email)
    {
        $users = $this->getAllUsers();
        foreach ($users as $user) {
            if ($user['email'] === $email) return true;
        }
        return false;
    }

    public function login($email, $password)
    {
        if ($this->isLoginThrottled($email)) return false;

        $user = $this->getUserByEmail($email);
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['logged_in'] = true;
            $_SESSION['role'] = $user['role'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['name'] = $this->getName();
            $_SESSION['user_id'] = $user['id'];
            $this->clearLoginAttempts($email);
            return true;
        }
        $this->recordFailedAttempt($email);
        return false;
    }

    public function updateUser($updatedUser)
    {
        if ($this->isDatabaseStorage()) {
            $query = "UPDATE users SET name = :name, email = :email, password = :password, balance = :balance WHERE id = :id";
            $stmt = $this->pdo->prepare($query);
            return $stmt->execute([
                ':name' => $updatedUser['name'], ':email' => $updatedUser['email'],
                ':password' => $updatedUser['password'], ':balance' => $updatedUser['balance'],
                ':id' => $updatedUser['id']
            ]);
        } elseif ($this->filePath) {
            $users = $this->getAllUsers();
            foreach ($users as &$user) {
                if ($user['id'] === $updatedUser['id']) {
                    $user = $updatedUser;
                    return file_put_contents($this->filePath, json_encode($users, JSON_PRETTY_PRINT)) !== false;
                }
            }
        } else {
            throw new \RuntimeException('File storage is not configured.');
        }
        return false;
    }

    public function getFirstChar($string)
    {
        preg_match_all('/\b\w/', $string, $matches);
        return implode('', $matches[0]);
    }

    public function getLoggedInUser()
    {
        if (isset($_SESSION['email'])) {
            return $this->getUserByEmail($_SESSION['email']);
        }
        return null;
    }

    public function isLoggedIn()
    {
        return isset($_SESSION['email']);
    }

    public function logout()
    {
        session_destroy();
    }
}
