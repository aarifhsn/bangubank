<?php
/**
 * BanguBank Database Seeder
 *
 * Populates the database with demo data for portfolio presentation.
 * Run: php seed.php
 *
 * This is a thin wrapper around the Phinx seeder (db/seeds/DemoDataSeeder.php).
 * For the full Phinx experience, run: vendor/bin/phinx seed:run -s DemoDataSeeder
 */

require_once __DIR__ . '/vendor/autoload.php';

use Bangubank\Models\User;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

echo "Seeding BanguBank database...\n";

// Check if we already have customers (to avoid reseeding)
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'");
$existingCustomerCount = $stmt->fetchColumn();

if ($existingCustomerCount > 0) {
    echo "Database already has $existingCustomerCount customer(s). Skipping seed to avoid duplicates.\n";
    echo "To re-seed, first truncate the users, accounts, and transactions tables.\n";
    exit;
}

$userModel = new User($pdo);

$customers = [
    ['name' => 'Alice Johnson',     'email' => 'alice@example.com',    'password' => 'Password1',  'balance' => 2500.00],
    ['name' => 'Bob Smith',         'email' => 'bob@example.com',      'password' => 'Password1',  'balance' => 180.50],
    ['name' => 'Carol Williams',    'email' => 'carol@example.com',    'password' => 'Password1',  'balance' => 4200.75],
    ['name' => 'Dave Brown',        'email' => 'dave@example.com',     'password' => 'Password1',  'balance' => 95.00],
    ['name' => 'Eve Davis',         'email' => 'eve@example.com',      'password' => 'Password1',  'balance' => 3100.00],
    ['name' => 'Frank Miller',      'email' => 'frank@example.com',    'password' => 'Password1',  'balance' => 750.25],
    ['name' => 'Grace Wilson',      'email' => 'grace@example.com',    'password' => 'Password1',  'balance' => 5100.00],
    ['name' => 'Henry Taylor',      'email' => 'henry@example.com',    'password' => 'Password1',  'balance' => 220.00],
];

echo "Creating customers...\n";
$createdUsers = [];

foreach ($customers as $index => $customer) {
    $name = $customer['name'];
    $email = $customer['email'];
    $password = $customer['password'];
    $balance = $customer['balance'];

    if ($userModel->emailExists($email)) {
        echo "  - $name ($email) already exists, skipping.\n";
        $user = $userModel->getUserByEmail($email);
        if ($user) {
            $createdUsers[$email] = ['user' => $user, 'balance' => $balance];
        }
        continue;
    }

    $result = $userModel->register($name, $email, $password);
    if (!$result) {
        echo "  - Failed to register $name ($email)\n";
        continue;
    }

    $user = $userModel->getUserByEmail($email);
    if (!$user) {
        echo "  - Could not fetch user $email after registration\n";
        continue;
    }
    $userId = $user['id'];
    $createdUsers[$email] = ['user' => $user, 'balance' => $balance];

    echo "  - {$name} ({$email}) - ID: {$userId}\n";
}

echo "Setting initial balances...\n";
foreach ($createdUsers as $email => $data) {
    $user = $data['user'];
    $desiredBalance = $data['balance'];
    $userId = $user['id'];

    $stmt = $pdo->prepare("SELECT id, balance FROM accounts WHERE user_id = :user_id AND type = 'savings'");
    $stmt->execute(['user_id' => $userId]);
    $savingsAccount = $stmt->fetch();

    if ($savingsAccount) {
        $updateStmt = $pdo->prepare("UPDATE accounts SET balance = :balance, minimum_balance = 25.00 WHERE id = :id");
        $updateResult = $updateStmt->execute(['balance' => $desiredBalance, 'id' => $savingsAccount['id']]);
        if ($updateResult) {
            echo "    Set savings account (ID: {$savingsAccount['id']}) balance to \${$desiredBalance}\n";
        } else {
            echo "    Failed to update savings account for {$email}\n";
        }
    } else {
        echo "    No savings account found for {$email}\n";
    }
}

echo "Creating transactions...\n";

$transactions = [
    ['user_email' => 'alice@example.com', 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 5000.00],
    ['user_email' => 'alice@example.com', 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 200.00],
    ['user_email' => 'alice@example.com', 'type' => 'transfer', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 100.00],
    ['user_email' => 'alice@example.com', 'type' => 'transfer', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 250.00],
    ['user_email' => 'alice@example.com', 'type' => 'withdraw', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 400.00],
    ['user_email' => 'alice@example.com', 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 300.00],
    ['user_email' => 'bob@example.com',   'type' => 'deposit',  'sender_email' => 'bob@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 500.00],
    ['user_email' => 'bob@example.com',   'type' => 'transfer', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 50.00],
    ['user_email' => 'bob@example.com',   'type' => 'withdraw', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 20.00],
    ['user_email' => 'bob@example.com',   'type' => 'transfer', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 30.00],
    ['user_email' => 'carol@example.com', 'type' => 'deposit',  'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 3000.00],
    ['user_email' => 'carol@example.com', 'type' => 'deposit',  'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 1000.00],
    ['user_email' => 'carol@example.com', 'type' => 'transfer', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 200.00],
    ['user_email' => 'carol@example.com', 'type' => 'transfer', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 500.00],
    ['user_email' => 'carol@example.com', 'type' => 'withdraw', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 100.00],
    ['user_email' => 'dave@example.com',  'type' => 'deposit',  'sender_email' => 'dave@example.com',   'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 150.00],
    ['user_email' => 'dave@example.com',  'type' => 'withdraw', 'sender_email' => 'dave@example.com',   'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 30.00],
    ['user_email' => 'dave@example.com',  'type' => 'transfer', 'sender_email' => 'dave@example.com',   'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 25.00],
    ['user_email' => 'eve@example.com',   'type' => 'deposit',  'sender_email' => 'eve@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 2000.00],
    ['user_email' => 'eve@example.com',   'type' => 'deposit',  'sender_email' => 'eve@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 1500.00],
    ['user_email' => 'eve@example.com',   'type' => 'transfer', 'sender_email' => 'eve@example.com',    'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 300.00],
    ['user_email' => 'eve@example.com',   'type' => 'transfer', 'sender_email' => 'eve@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 100.00],
    ['user_email' => 'frank@example.com', 'type' => 'deposit',  'sender_email' => 'frank@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 800.00],
    ['user_email' => 'frank@example.com', 'type' => 'withdraw', 'sender_email' => 'frank@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 50.00],
    ['user_email' => 'grace@example.com', 'type' => 'deposit',  'sender_email' => 'grace@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 5000.00],
    ['user_email' => 'grace@example.com', 'type' => 'deposit',  'sender_email' => 'grace@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 1000.00],
    ['user_email' => 'grace@example.com', 'type' => 'transfer', 'sender_email' => 'grace@example.com',  'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 500.00],
    ['user_email' => 'grace@example.com', 'type' => 'transfer', 'sender_email' => 'grace@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 200.00],
    ['user_email' => 'henry@example.com', 'type' => 'deposit',  'sender_email' => 'henry@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 300.00],
    ['user_email' => 'henry@example.com', 'type' => 'transfer', 'sender_email' => 'henry@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 50.00],
    ['user_email' => 'henry@example.com', 'type' => 'withdraw', 'sender_email' => 'henry@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 25.00],
];

$transactionStmt = $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, sender_email, receiver_name, receiver_email, amount, date)
                                  VALUES (:user_id, :account_id, :category_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)");

$catStmt = $pdo->query("SELECT id, name FROM categories");
$categoryMap = [];
while ($row = $catStmt->fetch()) {
    $categoryMap[strtolower($row['name'])] = (int)$row['id'];
}
$catSalary = $categoryMap['salary'] ?? null;
$catTransfer = $categoryMap['transfer'] ?? null;
$catOther = $categoryMap['other'] ?? null;
$catShopping = $categoryMap['shopping'] ?? null;

$fakerDates = [];
$start = strtotime('-60 days');
for ($i = 0; $i < 60; $i++) {
    $fakerDates[] = date('Y-m-d H:i:s', $start + $i * 86400 + random_int(0, 86399));
}
rsort($fakerDates);

$checkingAccountIds = [];
foreach ($createdUsers as $email => $data) {
    $userId = $data['user']['id'];
    $stmt = $pdo->prepare("SELECT id FROM accounts WHERE user_id = :uid AND type = 'checking' LIMIT 1");
    $stmt->execute(['uid' => $userId]);
    $row = $stmt->fetch();
    $checkingAccountIds[$email] = $row ? (int)$row['id'] : null;
}

$transactionCount = 0;
foreach ($transactions as $i => $tx) {
    $userEmail = $tx['user_email'];
    if (!isset($createdUsers[$userEmail])) {
        echo "Skipping transaction for unknown user: $userEmail\n";
        continue;
    }
    $userId = $createdUsers[$userEmail]['user']['id'];
    $accountId = $checkingAccountIds[$userEmail] ?? null;

    $categoryId = $catOther;
    if ($tx['type'] === 'deposit')  $categoryId = $catSalary;
    if ($tx['type'] === 'transfer') $categoryId = $catTransfer;
    if ($tx['type'] === 'withdraw') $categoryId = $catShopping;

    $transactionStmt->execute([
        'user_id' => $userId,
        'account_id' => $accountId,
        'category_id' => $categoryId,
        'type' => $tx['type'],
        'sender_email' => $tx['sender_email'],
        'receiver_name' => $tx['receiver_name'],
        'receiver_email' => $tx['receiver_email'],
        'amount' => $tx['amount'],
        'date' => $fakerDates[$i % count($fakerDates)],
    ]);
    $transactionCount++;
}

echo "Created $transactionCount transactions\n";

echo "Creating demo loans...\n";

$loansTableExists = false;
try {
    $pdo->query("SELECT 1 FROM loans LIMIT 1");
    $loansTableExists = true;
} catch (PDOException $e) {
    $loansTableExists = false;
}

if ($loansTableExists && isset($createdUsers['alice@example.com'])) {
    $loanManager = new \Bangubank\Models\LoanManager($pdo, $userModel, new \Bangubank\Models\BalanceManager($userModel, $pdo), null);

    $aliceId = $createdUsers['alice@example.com']['user']['id'];
    $aliceChecking = $checkingAccountIds['alice@example.com'] ?? null;
    if ($aliceChecking) {
        $loanId = $loanManager->apply($aliceId, $aliceChecking, 5000.00, 8.5, 24, 'Home renovation');
        if ($loanId) {
            $loanManager->approveLoan($loanId, 1);
            $paidStmt = $pdo->prepare("UPDATE loan_payments SET status = 'paid', paid_at = NOW() WHERE loan_id = :id AND payment_number <= 6");
            $paidStmt->execute(['id' => $loanId]);
            $paymentInfo = $loanManager->getPaymentSchedule($loanId);
            $principalPaid = 0;
            foreach ($paymentInfo as $p) {
                if ((int)$p['payment_number'] <= 6) {
                    $principalPaid += (float)$p['principal_amount'];
                }
            }
            $pdo->prepare("UPDATE loans SET outstanding_balance = :bal WHERE id = :id")
                ->execute(['bal' => 5000 - $principalPaid, 'id' => $loanId]);
            echo "  - Alice: Active loan #$loanId (\$5,000 at 8.5%, 24 months, 6 payments made)\n";
        }
    }

    $bobId = $createdUsers['bob@example.com']['user']['id'];
    $bobChecking = $checkingAccountIds['bob@example.com'] ?? null;
    if ($bobChecking) {
        $loanId = $loanManager->apply($bobId, $bobChecking, 1000.00, 12.0, 12, 'Emergency funds');
        if ($loanId) {
            echo "  - Bob: Pending loan #$loanId (\$1,000 at 12%, 12 months)\n";
        }
    }

    $carolId = $createdUsers['carol@example.com']['user']['id'];
    $carolChecking = $checkingAccountIds['carol@example.com'] ?? null;
    if ($carolChecking) {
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
echo "\nTip: You can also seed via Phinx: vendor/bin/phinx seed:run -s DemoDataSeeder\n";
?>
