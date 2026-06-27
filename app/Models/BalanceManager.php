<?php

namespace Bangubank\Models;

use Bangubank\Models\User;
use PDO;
use PDOException;

class BalanceManager
{

    private $user;
    private $pdo;

    /**
     * FIX 0.2: Constructor now accepts optional PDO instance directly
     * instead of storing a boolean from isDatabaseStorage().
     */
    public function __construct(User $user, $pdo = null)
    {
        $this->user = $user;
        $this->pdo = $pdo instanceof PDO ? $pdo : null;
    }

    public function getPdo()
    {
        return $this->pdo;
    }

    public function getBalance()
    {
        $user = $this->user->getLoggedInUser();
        if ($user) {
            return $user['balance'];
        }
        return 0;
    }

    /**
     * FIX 0.1: Updates the `users` table instead of `transactions`.
     * The old code incorrectly ran UPDATE on the transactions table
     * which has no `balance` column — transfers silently failed.
     */
    public function updateBalance($receiver_name, $email, $amount)
    {
        if ($this->pdo instanceof PDO) {
            // Database storage — update the correct table
            $stmt = $this->pdo->prepare("UPDATE users SET balance = balance + :amount WHERE email = :email");
            $stmt->execute(['amount' => $amount, 'email' => $email]);

            if ($stmt->rowCount()) {
                return true;
            } else {
                // If the user does not exist, this shouldn't happen in normal flow
                // but we log it rather than silently creating phantom users
                error_log("BalanceManager: No user found with email $email to credit");
                return false;
            }
        } else {
            $users = $this->user->getAllUsers();
            if ($users === null) {
                error_log("Failed to retrieve users from file");
                return false;
            }

            $userExists = false;
            foreach ($users as &$user) {
                if ($user['email'] === $email) {
                    $user['balance'] += $amount;
                    $userExists = true;
                    break;
                }
            }

            if (!$userExists) {
                $users[] = [
                    'name' => $receiver_name,
                    'email' => $email,
                    'balance' => $amount
                ];
                error_log("Created new user for email: $email with amount: $amount");
            }

            if (file_put_contents($this->user->getFilePath(), json_encode($users, JSON_PRETTY_PRINT))) {
                return true;
            } else {
                error_log("Failed to update user balance in file");
                return false;
            }
        }
    }
}
