<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * BanguBank Demo Data Seeder
 *
 * Populates the database with realistic demo data for portfolio presentation.
 * Run:  vendor/bin/phinx seed:run -s DemoDataSeeder
 */
class DemoDataSeeder extends AbstractSeed
{
    public function run(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        // ------------------------------------------------------------------
        // Check if we already have customers (to avoid reseeding)
        // ------------------------------------------------------------------
        $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'");
        $existingCustomerCount = $stmt->fetchColumn();

        if ($existingCustomerCount > 0) {
            echo "Database already has $existingCustomerCount customer(s). Skipping seed to avoid duplicates.\n";
            echo "To re-seed, truncate users, accounts, transactions, loans, loan_payments first.\n";
            return;
        }

        // ------------------------------------------------------------------
        // Create customers
        // ------------------------------------------------------------------
        echo "Creating customers...\n";

        $customers = [
            ['name' => 'Alice Johnson',  'email' => 'alice@example.com',  'password' => 'Password1', 'balance' => 2500.00],
            ['name' => 'Bob Smith',      'email' => 'bob@example.com',    'password' => 'Password1', 'balance' => 180.50],
            ['name' => 'Carol Williams', 'email' => 'carol@example.com',  'password' => 'Password1', 'balance' => 4200.75],
            ['name' => 'Dave Brown',     'email' => 'dave@example.com',   'password' => 'Password1', 'balance' => 95.00],
            ['name' => 'Eve Davis',      'email' => 'eve@example.com',    'password' => 'Password1', 'balance' => 3100.00],
            ['name' => 'Frank Miller',   'email' => 'frank@example.com',  'password' => 'Password1', 'balance' => 750.25],
            ['name' => 'Grace Wilson',   'email' => 'grace@example.com',  'password' => 'Password1', 'balance' => 5100.00],
            ['name' => 'Henry Taylor',   'email' => 'henry@example.com',  'password' => 'Password1', 'balance' => 220.00],
        ];

        $createdUsers = [];

        foreach ($customers as $customer) {
            $name     = $customer['name'];
            $email    = $customer['email'];
            $password = password_hash($customer['password'], PASSWORD_DEFAULT);

            // Insert user — demo users are pre-verified when email_verified_at column exists
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role, status, email_verified_at)
                     VALUES (:name, :email, :password, 'customer', 'active', NOW())"
                );
                $stmt->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':password' => $password,
                ]);
            } catch (PDOException $e) {
                // email_verified_at column may not exist yet (before migration 7.3)
                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role, status)
                     VALUES (:name, :email, :password, 'customer', 'active')"
                );
                $stmt->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':password' => $password,
                ]);
            }
            $userId = (int) $pdo->lastInsertId();

            // Create checking account
            $accountNumber = 'BANK-' . strtoupper(bin2hex(random_bytes(3))) . '-'
                           . strtoupper(bin2hex(random_bytes(3))) . '-'
                           . strtoupper(bin2hex(random_bytes(3)));

            $stmt = $pdo->prepare(
                "INSERT INTO accounts (user_id, type, balance, account_number, interest_rate, overdraft_limit, minimum_balance, status)
                 VALUES (:uid, 'checking', 0.00, :an, 0.0000, 100.00, 0.00, 'active')"
            );
            $stmt->execute([':uid' => $userId, ':an' => $accountNumber]);
            $checkingAccountId = (int) $pdo->lastInsertId();

            // Create savings account with the desired balance
            $accountNumber2 = 'BANK-' . strtoupper(bin2hex(random_bytes(3))) . '-'
                            . strtoupper(bin2hex(random_bytes(3))) . '-'
                            . strtoupper(bin2hex(random_bytes(3)));

            $stmt = $pdo->prepare(
                "INSERT INTO accounts (user_id, type, balance, account_number, interest_rate, overdraft_limit, minimum_balance, status)
                 VALUES (:uid, 'savings', :bal, :an, 0.01, 0.00, 25.00, 'active')"
            );
            $stmt->execute([
                ':uid' => $userId,
                ':bal' => $customer['balance'],
                ':an'  => $accountNumber2,
            ]);

            $createdUsers[$email] = [
                'user_id'           => $userId,
                'name'              => $name,
                'checking_account'  => $checkingAccountId,
                'balance'           => $customer['balance'],
            ];
            echo "  - {$name} ({$email}) — ID: {$userId}\n";
        }

        // ------------------------------------------------------------------
        // Create transactions
        // ------------------------------------------------------------------
        echo "Creating transactions...\n";

        $transactions = [
            // Alice
            ['email' => 'alice@example.com', 'type' => 'deposit',  'sender' => 'alice@example.com',  'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 5000.00],
            ['email' => 'alice@example.com', 'type' => 'deposit',  'sender' => 'alice@example.com',  'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 200.00],
            ['email' => 'alice@example.com', 'type' => 'transfer', 'sender' => 'alice@example.com',  'recv_name' => 'Bob Smith',      'recv_email' => 'bob@example.com',    'amount' => 100.00],
            ['email' => 'alice@example.com', 'type' => 'transfer', 'sender' => 'alice@example.com',  'recv_name' => 'Carol Williams', 'recv_email' => 'carol@example.com',  'amount' => 250.00],
            ['email' => 'alice@example.com', 'type' => 'withdraw', 'sender' => 'alice@example.com',  'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 400.00],
            ['email' => 'alice@example.com', 'type' => 'deposit',  'sender' => 'alice@example.com',  'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 300.00],
            // Bob
            ['email' => 'bob@example.com',   'type' => 'deposit',  'sender' => 'bob@example.com',    'recv_name' => 'Bob Smith',      'recv_email' => 'bob@example.com',    'amount' => 500.00],
            ['email' => 'bob@example.com',   'type' => 'transfer', 'sender' => 'bob@example.com',    'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 50.00],
            ['email' => 'bob@example.com',   'type' => 'withdraw', 'sender' => 'bob@example.com',    'recv_name' => 'Bob Smith',      'recv_email' => 'bob@example.com',    'amount' => 20.00],
            ['email' => 'bob@example.com',   'type' => 'transfer', 'sender' => 'bob@example.com',    'recv_name' => 'Eve Davis',      'recv_email' => 'eve@example.com',    'amount' => 30.00],
            // Carol
            ['email' => 'carol@example.com', 'type' => 'deposit',  'sender' => 'carol@example.com',  'recv_name' => 'Carol Williams', 'recv_email' => 'carol@example.com',  'amount' => 3000.00],
            ['email' => 'carol@example.com', 'type' => 'deposit',  'sender' => 'carol@example.com',  'recv_name' => 'Carol Williams', 'recv_email' => 'carol@example.com',  'amount' => 1000.00],
            ['email' => 'carol@example.com', 'type' => 'transfer', 'sender' => 'carol@example.com',  'recv_name' => 'Frank Miller',   'recv_email' => 'frank@example.com',  'amount' => 200.00],
            ['email' => 'carol@example.com', 'type' => 'transfer', 'sender' => 'carol@example.com',  'recv_name' => 'Grace Wilson',   'recv_email' => 'grace@example.com',  'amount' => 500.00],
            ['email' => 'carol@example.com', 'type' => 'withdraw', 'sender' => 'carol@example.com',  'recv_name' => 'Carol Williams', 'recv_email' => 'carol@example.com',  'amount' => 100.00],
            // Dave
            ['email' => 'dave@example.com',  'type' => 'deposit',  'sender' => 'dave@example.com',   'recv_name' => 'Dave Brown',     'recv_email' => 'dave@example.com',   'amount' => 150.00],
            ['email' => 'dave@example.com',  'type' => 'withdraw', 'sender' => 'dave@example.com',   'recv_name' => 'Dave Brown',     'recv_email' => 'dave@example.com',   'amount' => 30.00],
            ['email' => 'dave@example.com',  'type' => 'transfer', 'sender' => 'dave@example.com',   'recv_name' => 'Henry Taylor',   'recv_email' => 'henry@example.com',  'amount' => 25.00],
            // Eve
            ['email' => 'eve@example.com',   'type' => 'deposit',  'sender' => 'eve@example.com',    'recv_name' => 'Eve Davis',      'recv_email' => 'eve@example.com',    'amount' => 2000.00],
            ['email' => 'eve@example.com',   'type' => 'deposit',  'sender' => 'eve@example.com',    'recv_name' => 'Eve Davis',      'recv_email' => 'eve@example.com',    'amount' => 1500.00],
            ['email' => 'eve@example.com',   'type' => 'transfer', 'sender' => 'eve@example.com',    'recv_name' => 'Alice Johnson',  'recv_email' => 'alice@example.com',  'amount' => 300.00],
            ['email' => 'eve@example.com',   'type' => 'transfer', 'sender' => 'eve@example.com',    'recv_name' => 'Bob Smith',      'recv_email' => 'bob@example.com',    'amount' => 100.00],
            // Frank
            ['email' => 'frank@example.com', 'type' => 'deposit',  'sender' => 'frank@example.com',  'recv_name' => 'Frank Miller',   'recv_email' => 'frank@example.com',  'amount' => 800.00],
            ['email' => 'frank@example.com', 'type' => 'withdraw', 'sender' => 'frank@example.com',  'recv_name' => 'Frank Miller',   'recv_email' => 'frank@example.com',  'amount' => 50.00],
            // Grace
            ['email' => 'grace@example.com', 'type' => 'deposit',  'sender' => 'grace@example.com',  'recv_name' => 'Grace Wilson',   'recv_email' => 'grace@example.com',  'amount' => 5000.00],
            ['email' => 'grace@example.com', 'type' => 'deposit',  'sender' => 'grace@example.com',  'recv_name' => 'Grace Wilson',   'recv_email' => 'grace@example.com',  'amount' => 1000.00],
            ['email' => 'grace@example.com', 'type' => 'transfer', 'sender' => 'grace@example.com',  'recv_name' => 'Dave Brown',     'recv_email' => 'dave@example.com',   'amount' => 500.00],
            ['email' => 'grace@example.com', 'type' => 'transfer', 'sender' => 'grace@example.com',  'recv_name' => 'Henry Taylor',   'recv_email' => 'henry@example.com',  'amount' => 200.00],
            // Henry
            ['email' => 'henry@example.com', 'type' => 'deposit',  'sender' => 'henry@example.com',  'recv_name' => 'Henry Taylor',   'recv_email' => 'henry@example.com',  'amount' => 300.00],
            ['email' => 'henry@example.com', 'type' => 'transfer', 'sender' => 'henry@example.com',  'recv_name' => 'Carol Williams', 'recv_email' => 'carol@example.com',  'amount' => 50.00],
            ['email' => 'henry@example.com', 'type' => 'withdraw', 'sender' => 'henry@example.com',  'recv_name' => 'Henry Taylor',   'recv_email' => 'henry@example.com',  'amount' => 25.00],
        ];

        // Fetch category IDs
        $categoryMap = [];
        try {
            $catStmt = $pdo->query("SELECT id, name FROM categories");
            while ($row = $catStmt->fetch()) {
                $categoryMap[strtolower($row['name'])] = (int) $row['id'];
            }
        } catch (PDOException $e) {
            // Categories table may not exist yet
        }
        $catSalary   = $categoryMap['salary']   ?? null;
        $catTransfer = $categoryMap['transfer']  ?? null;
        $catShopping = $categoryMap['shopping']  ?? null;
        $catOther    = $categoryMap['other']     ?? null;

        // Generate spread dates over the last 60 days
        $fakerDates = [];
        $start = strtotime('-60 days');
        for ($i = 0; $i < 60; $i++) {
            $fakerDates[] = date('Y-m-d H:i:s', $start + $i * 86400 + random_int(0, 86399));
        }
        rsort($fakerDates);

        $txStmt = $pdo->prepare(
            "INSERT INTO transactions (user_id, account_id, category_id, type, sender_email, receiver_name, receiver_email, amount, date)
             VALUES (:user_id, :account_id, :category_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)"
        );

        $transactionCount = 0;
        foreach ($transactions as $i => $tx) {
            $email = $tx['email'];
            if (!isset($createdUsers[$email])) {
                continue;
            }
            $userId    = $createdUsers[$email]['user_id'];
            $accountId = $createdUsers[$email]['checking_account'];

            $categoryId = $catOther;
            if ($tx['type'] === 'deposit')  $categoryId = $catSalary;
            if ($tx['type'] === 'transfer') $categoryId = $catTransfer;
            if ($tx['type'] === 'withdraw') $categoryId = $catShopping;

            $txStmt->execute([
                ':user_id'       => $userId,
                ':account_id'    => $accountId,
                ':category_id'   => $categoryId,
                ':type'          => $tx['type'],
                ':sender_email'  => $tx['sender'],
                ':receiver_name' => $tx['recv_name'],
                ':receiver_email'=> $tx['recv_email'],
                ':amount'        => $tx['amount'],
                ':date'          => $fakerDates[$i % count($fakerDates)],
            ]);
            $transactionCount++;
        }
        echo "  Created $transactionCount transactions\n";

        // ------------------------------------------------------------------
        // Create demo loans (if loans table exists)
        // ------------------------------------------------------------------
        echo "Creating demo loans...\n";

        $loansTableExists = false;
        try {
            $pdo->query("SELECT 1 FROM loans LIMIT 1");
            $loansTableExists = true;
        } catch (PDOException $e) {
            // Table doesn't exist
        }

        if ($loansTableExists) {
            $userModel     = new \Bangubank\Models\User($pdo);
            $balanceManager = new \Bangubank\Models\BalanceManager($userModel, $pdo);
            $loanManager   = new \Bangubank\Models\LoanManager($pdo, $userModel, $balanceManager, null);

            // Alice: Active loan — $5,000 at 8.5% for 24 months
            if (isset($createdUsers['alice@example.com'])) {
                $aliceId       = $createdUsers['alice@example.com']['user_id'];
                $aliceChecking = $createdUsers['alice@example.com']['checking_account'];
                $loanId = $loanManager->apply($aliceId, $aliceChecking, 5000.00, 8.5, 24, 'Home renovation');
                if ($loanId) {
                    $loanManager->approveLoan($loanId, 1);
                    $pdo->prepare("UPDATE loan_payments SET status = 'paid', paid_at = NOW() WHERE loan_id = :id AND payment_number <= 6")
                        ->execute(['id' => $loanId]);
                    $paymentInfo = $loanManager->getPaymentSchedule($loanId);
                    $principalPaid = 0;
                    foreach ($paymentInfo as $p) {
                        if ((int) $p['payment_number'] <= 6) {
                            $principalPaid += (float) $p['principal_amount'];
                        }
                    }
                    $pdo->prepare("UPDATE loans SET outstanding_balance = :bal WHERE id = :id")
                        ->execute(['bal' => 5000 - $principalPaid, 'id' => $loanId]);
                    echo "  - Alice: Active loan #$loanId (\$5,000 at 8.5%, 24 months, 6 paid)\n";
                }
            }

            // Bob: Pending loan application — $1,000 at 12% for 12 months
            if (isset($createdUsers['bob@example.com'])) {
                $bobId       = $createdUsers['bob@example.com']['user_id'];
                $bobChecking = $createdUsers['bob@example.com']['checking_account'];
                $loanId = $loanManager->apply($bobId, $bobChecking, 1000.00, 12.0, 12, 'Emergency funds');
                if ($loanId) {
                    echo "  - Bob: Pending loan #$loanId (\$1,000 at 12%, 12 months)\n";
                }
            }

            // Carol: Paid-off loan — $10,000 at 5% for 36 months
            if (isset($createdUsers['carol@example.com'])) {
                $carolId       = $createdUsers['carol@example.com']['user_id'];
                $carolChecking = $createdUsers['carol@example.com']['checking_account'];
                $loanId = $loanManager->apply($carolId, $carolChecking, 10000.00, 5.0, 36, 'Education');
                if ($loanId) {
                    $loanManager->approveLoan($loanId, 1);
                    $pdo->prepare("UPDATE loan_payments SET status = 'paid', paid_at = NOW() WHERE loan_id = :id")
                        ->execute(['id' => $loanId]);
                    $pdo->prepare("UPDATE loans SET status = 'paid_off', outstanding_balance = 0 WHERE id = :id")
                        ->execute(['id' => $loanId]);
                    echo "  - Carol: Paid-off loan #$loanId (\$10,000 at 5%, 36 months)\n";
                }
            }
        } else {
            echo "  Skipped (loans table not found — run migrations first)\n";
        }

        echo "\n✅ Database seeded successfully!\n";
        echo "Demo login credentials (all customers): password = Password1\n";
    }
}
