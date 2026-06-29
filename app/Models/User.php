<?php

namespace Bangubank\Models;

use PDO;
use PDOException;
use Bangubank\Repositories\UserRepository;

class User
{
    public $filePath = '/../app/config/config.php';
    private $pdo;
    private ?UserRepository $repo = null;

    public function __construct($pdo = null, $filePath = null)
    {
        if ($pdo && !($pdo instanceof PDO)) {
            throw new \Exception("Expected a PDO instance, got " . gettype($pdo));
        }
        $this->pdo = $pdo;
        $this->filePath = $filePath;
        if ($pdo) {
            $this->repo = new UserRepository($pdo);
        }
    }

    /**
     * Get the repository instance (for pages that need direct data access).
     */
    public function getRepository(): ?UserRepository
    {
        return $this->repo;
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
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM accounts WHERE account_number = ?");
            $stmt->execute([$num]);
            if ($stmt->fetchColumn() == 0) {
                return $num;
            }
        }
        return 'BANK-' . strtoupper(bin2hex(random_bytes(8)));
    }

    // -----------------------------------------------------------------------

    public function register($name, $email, $password)
    {
        if ($this->isDatabaseStorage()) {
            // Prevent duplicate email registrations
            if ($this->emailExists($email)) {
                return false;
            }
            // Use 'pending' status — email verification required before login.
            // Existing demo users with 'active' status are unaffected.
            $status = ($_ENV['APP_ENV'] ?? 'development') === 'testing' ? 'active' : 'pending';
            $query = "INSERT INTO users (name, email, password, role, status)
                      VALUES (:name, :email, :password, :role, :status)";
            $stmt = $this->pdo->prepare($query);
            $result = $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'customer',
                ':status' => $status,
            ]);
            if ($result) {
                $userId = $this->pdo->lastInsertId();
                // Generate verification token
                $this->generateVerificationToken($userId);
                // Create a checking account for the user
                $this->createAccount($userId, 'checking', 0.00, 0.0000); // 0% interest for checking
                // Create a savings account for the user
                $this->createAccount($userId, 'savings', 0.00, 0.01); // 1% interest for savings (example)
            }
            return $result;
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

    private function createAccount($userId, $type, $balance, $interestRate)
    {
        $accountNumber = $this->generateAccountNumber();
        // Set overdraft_limit and minimum_balance based on account type
        $overdraftLimit = 0.00;
        $minimumBalance = 0.00;
        if ($type === 'checking') {
            $overdraftLimit = 100.00; // Allow overdraft up to $100
            $minimumBalance = 0.00;   // No minimum balance required
        } elseif ($type === 'savings') {
            $overdraftLimit = 0.00;   // No overdraft allowed
            $minimumBalance = 25.00;  // Minimum balance of $25
        }
        $stmt = $this->pdo->prepare("INSERT INTO accounts (user_id, type, balance, account_number, interest_rate, overdraft_limit, minimum_balance, status)
                                     VALUES (:user_id, :type, :balance, :account_number, :interest_rate, :overdraft_limit, :minimum_balance, :status)");
        return $stmt->execute([
            ':user_id' => $userId,
            ':type' => $type,
            ':balance' => $balance,
            ':account_number' => $accountNumber,
            ':interest_rate' => $interestRate,
            ':overdraft_limit' => $overdraftLimit,
            ':minimum_balance' => $minimumBalance,
            ':status' => 'active',
        ]);
    }

    public function registeredByAdmin($fname, $lname, $email, $password)
    {
        if ($this->isDatabaseStorage()) {
            $fullName = trim($fname . ' ' . $lname);
            $query = "INSERT INTO users (name, email, password, role, status, email_verified_at)
                      VALUES (:name, :email, :password, :role, :status, NOW())";
            $stmt = $this->pdo->prepare($query);
            $result = $stmt->execute([
                ':name' => $fullName,
                ':email' => $email,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'customer',
                ':status' => 'active',
            ]);
            if ($result) {
                $userId = $this->pdo->lastInsertId();
                // Create a checking account for the user
                $this->createAccount($userId, 'checking', 0.00, 0.0000);
                // Create a savings account for the user
                $this->createAccount($userId, 'savings', 0.00, 0.01);
            }
            return $result;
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

        // Audit: password changed
        $audit = new AuditLog($this->pdo);
        $audit->log('password_change', 'Password changed', $userId);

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

    // -----------------------------------------------------------------------
    // 7.3: Email verification
    // -----------------------------------------------------------------------

    /**
     * Generate a verification token for the given user.
     */
    public function generateVerificationToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        if (!$this->pdo) return $token;
        $stmt = $this->pdo->prepare("UPDATE users SET email_verification_token = :token WHERE id = :id");
        $stmt->execute([':token' => $token, ':id' => $userId]);
        return $token;
    }

    /**
     * Mark a user's email as verified directly (by user ID).
     * Used for auto-verification in development mode.
     */
    public function markEmailVerified(int $userId): bool
    {
        if (!$this->pdo) return false;
        $update = $this->pdo->prepare(
            "UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL, status = 'active' WHERE id = :id"
        );
        return $update->execute([':id' => $userId]);
    }

    /**
     * Validate a verification token and mark the user's email as verified.
     */
    public function verifyEmail(string $token): bool
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email_verification_token = :token");
        $stmt->execute([':token' => $token]);
        $user = $stmt->fetch();
        if (!$user) return false;

        // Mark as verified, clear token, activate account
        $update = $this->pdo->prepare(
            "UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL, status = 'active' WHERE id = :id"
        );
        return $update->execute([':id' => $user['id']]);
    }

    /**
     * Check if a user's email has been verified.
     */
    public function isEmailVerified(int $userId): bool
    {
        if (!$this->pdo) return true; // If no DB, assume verified
        $stmt = $this->pdo->prepare("SELECT email_verified_at FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row && $row['email_verified_at'] !== null;
    }

    /**
     * Get the verification token for a user (for display in dev mode).
     */
    public function getVerificationToken(int $userId): ?string
    {
        if (!$this->pdo) return null;
        $stmt = $this->pdo->prepare("SELECT email_verification_token FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row ? $row['email_verification_token'] : null;
    }

    /**
     * Resend (regenerate) the verification token for a user.
     */
    public function resendVerification(string $email): ?string
    {
        if (!$this->pdo) return null;
        $user = $this->getUserByEmail($email);
        if (!$user || $user['email_verified_at'] !== null) return null;
        return $this->generateVerificationToken((int) $user['id']);
    }

    public function login($email, $password)
    {
        if ($this->isLoginThrottled($email)) return false;

        $user = $this->getUserByEmail($email);
        if ($user && password_verify($password, $user['password'])) {
            // Check email verification (except for existing active users in demo mode)
            // In development/testing, allow login even if email_verified_at is null for backwards compatibility
            // In production, require verification
            $isVerified = $this->isEmailVerified($user['id']);
            $appEnv = $_ENV['APP_ENV'] ?? 'development';

            if (!$isVerified && $appEnv === 'production') {
                // Email not verified in production - show specific error
                $this->recordFailedAttempt($email);
                if ($this->pdo) {
                    $audit = new AuditLog($this->pdo);
                    $audit->log('login_failed_email_unverified', "Login attempt with unverified email for {$email}", $user['id']);
                }
                return false;
            }

            $_SESSION['logged_in'] = true;
            $_SESSION['role'] = $user['role'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['name'] = $this->getName();
            $_SESSION['user_id'] = $user['id'];
            $this->clearLoginAttempts($email);

            // Audit: successful login
            if ($this->pdo) {
                $audit = new AuditLog($this->pdo);
                $audit->log('login', 'User logged in successfully', $user['id']);
            }

            return true;
        }
        $this->recordFailedAttempt($email);

        // Audit: failed login (with user_id if found, else null)
        if ($this->pdo) {
            $audit = new AuditLog($this->pdo);
            $audit->log('login_failed', "Failed login attempt for {$email}", $user['id'] ?? null);
        }

        return false;
    }

    public function updateUser($updatedUser)
    {
        if ($this->isDatabaseStorage()) {
            $query = "UPDATE users SET name = :name, email = :email, password = :password WHERE id = :id";
            $stmt = $this->pdo->prepare($query);
            return $stmt->execute([
                ':name' => $updatedUser['name'],
                ':email' => $updatedUser['email'],
                ':password' => $updatedUser['password'],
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

    // New methods for account management
    public function getPrimaryAccountId($userId = null)
    {
        if ($userId === null) {
            $userId = $this->getLoggedInUserID();
        }
        if (!$this->pdo) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :user_id AND type = 'checking' LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        if ($result) {
            return $result['id'];
        }
        // If no checking account, return the first account
        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :user_id LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return $result ? $result['id'] : null;
    }

    public function getTotalBalance()
    {
        $userId = $this->getLoggedInUserID();
        if (!$this->pdo || !$userId) {
            return 0.0;
        }
        $stmt = $this->pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return $result['total'] ?? 0.0;
    }

    public function getAccounts()
    {
        $userId = $this->getLoggedInUserID();
        if (!$this->pdo || !$userId) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Get a single account by ID, verifying it belongs to the given user (or logged-in user).
     */
    public function getAccountById($accountId, $userId = null)
    {
        if ($userId === null) {
            $userId = $this->getLoggedInUserID();
        }
        if (!$this->pdo || !$userId) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE id = :id AND user_id = :user_id");
        $stmt->execute(['id' => $accountId, 'user_id' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Get all accounts for a given user ID (admin use — does not require login).
     */
    public function getAccountsByUserId($userId)
    {
        if (!$this->pdo || !$userId) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id ORDER BY type, id");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Get the total balance for a given user ID (admin use).
     */
    public function getTotalBalanceByUserId($userId)
    {
        if (!$this->pdo || !$userId) {
            return 0.0;
        }
        $stmt = $this->pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return (float)($result['total'] ?? 0.0);
    }

    public function getAccountBalance($accountId)
    {
        if (!$this->pdo || !$accountId) {
            return 0.0;
        }
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE id = :id");
        $stmt->execute(['id' => $accountId]);
        $result = $stmt->fetch();
        return $result['balance'] ?? 0.0;
    }

    /**
     * Get total interest earned across all accounts for a user.
     */
    public function getTotalInterestEarned($userId = null)
    {
        if ($userId === null) {
            $userId = $this->getLoggedInUserID();
        }
        if (!$this->pdo || !$userId) {
            return 0.0;
        }
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM transactions WHERE user_id = :uid AND type = 'interest'");
        $stmt->execute(['uid' => $userId]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Get interest earned per account. Returns [account_id => amount, ...]
     */
    public function getInterestByAccount($userId = null)
    {
        if ($userId === null) {
            $userId = $this->getLoggedInUserID();
        }
        if (!$this->pdo || !$userId) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT account_id, COALESCE(SUM(amount), 0) as total FROM transactions WHERE user_id = :uid AND type = 'interest' AND account_id IS NOT NULL GROUP BY account_id");
        $stmt->execute(['uid' => $userId]);
        $result = [];
        while ($row = $stmt->fetch()) {
            $result[(int)$row['account_id']] = (float)$row['total'];
        }
        return $result;
    }

    public function getPrimaryAccountNumber()
    {
        $userId = $this->getLoggedInUserID();
        if (!$this->pdo || !$userId) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT account_number FROM accounts WHERE user_id = :user_id AND type = 'checking' LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch();
        return $result ? $result['account_number'] : null;
    }

    // Method to accrue interest for all accounts with a positive interest rate.
    public function accrueInterest()
    {
        if (!$this->pdo) {
            return false;
        }
        try {
            // Get all accounts with interest_rate > 0
            $stmt = $this->pdo->prepare("SELECT id, user_id, balance, interest_rate FROM accounts WHERE interest_rate > 0");
            $stmt->execute();
            $accounts = $stmt->fetchAll();

            $totalInterest = 0.0;
            foreach ($accounts as $account) {
                $interest = ($account['balance'] * $account['interest_rate']) / 100; // interest_rate is a percentage
                $newBalance = $account['balance'] + $interest;

                // Update the account balance
                $updateStmt = $this->pdo->prepare("UPDATE accounts SET balance = :balance WHERE id = :id");
                $updateStmt->execute(['balance' => $newBalance, 'id' => $account['id']]);

                // Log an interest transaction
                $txnStmt = $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, type, sender_email, receiver_name, receiver_email, amount, date)
                                                VALUES (:user_id, :account_id, 'interest', :sender_email, 'Interest', :receiver_email, :amount, NOW())");
                // Get the user's email
                $userStmt = $this->pdo->prepare("SELECT email FROM users WHERE id = :user_id");
                $userStmt->execute(['user_id' => $account['user_id']]);
                $user = $userStmt->fetch();
                $txnStmt->execute([
                    'user_id' => $account['user_id'],
                    'account_id' => $account['id'],
                    'sender_email' => $user['email'],
                    'receiver_email' => $user['email'],
                    'amount' => $interest,
                ]);

                $totalInterest += $interest;
            }
            return $totalInterest;
        } catch (PDOException $e) {
            error_log("Interest accrual error: " . $e->getMessage());
            return false;
        }
    }

    public function getPrimaryAccount($userId = null)
    {
        if ($userId === null) {
            $userId = $this->getLoggedInUserID();
        }
        if (!$this->pdo) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id AND type = 'checking' LIMIT 1");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetch();
    }

    // -----------------------------------------------------------------------
    // 7.1: Two-Factor Authentication (TOTP)
    // -----------------------------------------------------------------------

    /**
     * Generate a new TOTP secret for the user. Returns the secret string.
     * The caller should generate a QR code URL from this.
     */
    public function generateTwoFactorSecret($userId)
    {
        if (!$this->pdo) return null;
        $google2fa = new \PragmaRX\Google2FA\Google2FA();
        $secret = $google2fa->generateSecretKey();
        $stmt = $this->pdo->prepare("UPDATE users SET two_factor_secret = :secret WHERE id = :id");
        $stmt->execute(['secret' => $secret, 'id' => $userId]);
        return $secret;
    }

    /**
     * Get the user's current 2FA secret (only if they've started setup).
     */
    public function getTwoFactorSecret($userId)
    {
        if (!$this->pdo) return null;
        $stmt = $this->pdo->prepare("SELECT two_factor_secret FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row ? $row['two_factor_secret'] : null;
    }

    /**
     * Confirm and enable 2FA by verifying a TOTP code.
     * Returns true on success, false if code is invalid.
     */
    public function confirmTwoFactor($userId, $code)
    {
        if (!$this->pdo) return false;
        $secret = $this->getTwoFactorSecret($userId);
        if (!$secret) return false;

        $google2fa = new \PragmaRX\Google2FA\Google2FA();
        if ($google2fa->verifyKey($secret, $code)) {
            // Generate backup codes
            $backupCodes = $this->generateBackupCodesInternal();
            $stmt = $this->pdo->prepare("UPDATE users SET two_factor_enabled = 1, two_factor_backup_codes = :codes WHERE id = :id");
            $stmt->execute(['codes' => json_encode($backupCodes), 'id' => $userId]);
            return $backupCodes; // Return codes so user can save them
        }
        return false;
    }

    /**
     * Disable 2FA after verifying a TOTP code.
     */
    public function disableTwoFactor($userId, $code)
    {
        if (!$this->pdo) return false;
        $secret = $this->getTwoFactorSecret($userId);
        if (!$secret) return false;

        $google2fa = new \PragmaRX\Google2FA\Google2FA();
        if ($google2fa->verifyKey($secret, $code)) {
            $stmt = $this->pdo->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_backup_codes = NULL WHERE id = :id");
            $stmt->execute(['id' => $userId]);
            return true;
        }
        return false;
    }

    /**
     * Check if a user has 2FA enabled.
     */
    public function isTwoFactorEnabled($userId)
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("SELECT two_factor_enabled FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row && (int)$row['two_factor_enabled'] === 1;
    }

    /**
     * Verify a TOTP code during login.
     */
    public function verifyTwoFactor($userId, $code)
    {
        if (!$this->pdo) return false;
        $secret = $this->getTwoFactorSecret($userId);
        if (!$secret) return false;

        $google2fa = new \PragmaRX\Google2FA\Google2FA();
        return $google2fa->verifyKey($secret, $code);
    }

    /**
     * Verify a backup code (single-use).
     * Returns true if valid, false otherwise.
     */
    public function verifyBackupCode($userId, $code)
    {
        if (!$this->pdo) return false;
        $stmt = $this->pdo->prepare("SELECT two_factor_backup_codes FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['two_factor_backup_codes'])) return false;

        $codes = json_decode($row['two_factor_backup_codes'], true) ?: [];
        $codeHash = hash('sha256', $code);

        foreach ($codes as $i => $c) {
            if ($c['hash'] === $codeHash && !$c['used']) {
                // Mark as used
                $codes[$i]['used'] = true;
                $stmt = $this->pdo->prepare("UPDATE users SET two_factor_backup_codes = :codes WHERE id = :id");
                $stmt->execute(['codes' => json_encode($codes), 'id' => $userId]);
                return true;
            }
        }
        return false;
    }

    /**
     * Generate backup codes (internal helper).
     * Returns array of plaintext codes (for display to user).
     */
    private function generateBackupCodesInternal()
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = strtoupper(bin2hex(random_bytes(4))); // 8-char code
            $codes[] = [
                'code' => $code,
                'hash' => hash('sha256', $code),
                'used' => false,
            ];
        }
        return $codes;
    }

    /**
     * Get remaining (unused) backup codes count.
     */
    public function getRemainingBackupCodes($userId)
    {
        if (!$this->pdo) return 0;
        $stmt = $this->pdo->prepare("SELECT two_factor_backup_codes FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['two_factor_backup_codes'])) return 0;

        $codes = json_decode($row['two_factor_backup_codes'], true) ?: [];
        return count(array_filter($codes, fn($c) => !$c['used']));
    }
}