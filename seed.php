<?php

/**
 * BanguBank Database Seeder
 *
 * Populates the database with demo data for portfolio presentation.
 * Run: php seed.php
 */

require_once __DIR__ . '/vendor/autoload.php';

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

echo "Seeding BanguBank database...\n";

// ---- Customers ----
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

// ---- Seed users ----
$userIds = [];
$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM users");
$stmtCheck->execute();
$existingCount = $stmtCheck->fetchColumn();

if ($existingCount > 1) { // root admin + seeded users
    echo "Database already has data ($existingCount users). Skipping seed.\n";
    exit;
}

echo "Creating customers...\n";
$insertUser = $pdo->prepare(
    "INSERT INTO users (name, email, password, role, balance, account_number, status)
     VALUES (:name, :email, :password, 'customer', :balance, :account_number, 'active')"
);

foreach ($customers as $c) {
    $acctNum = 'BANK-' . strtoupper(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
    $insertUser->execute([
        ':name'           => $c['name'],
        ':email'          => $c['email'],
        ':password'       => password_hash($c['password'], PASSWORD_DEFAULT),
        ':balance'        => $c['balance'],
        ':account_number' => $acctNum,
    ]);
    $userIds[$c['email']] = $pdo->lastInsertId();
    echo "  - {$c['name']} ({$c['email']}) — Balance: \${$c['balance']}\n";
}

// ---- Seed transactions ----
echo "Creating transactions...\n";
$fakerDates = [];
$start = strtotime('-60 days');
for ($i = 0; $i < 60; $i++) {
    $fakerDates[] = date('Y-m-d H:i:s', $start + $i * 86400 + random_int(0, 86399));
}
rsort($fakerDates);

$transactions = [
    // Alice deposits
    ['user_id' => $userIds['alice@example.com'], 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 5000.00],
    ['user_id' => $userIds['alice@example.com'], 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 200.00],
    ['user_id' => $userIds['alice@example.com'], 'type' => 'transfer', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 100.00],
    ['user_id' => $userIds['alice@example.com'], 'type' => 'transfer', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 250.00],
    ['user_id' => $userIds['alice@example.com'], 'type' => 'withdraw', 'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 400.00],
    ['user_id' => $userIds['alice@example.com'], 'type' => 'deposit',  'sender_email' => 'alice@example.com',  'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 300.00],
    // Bob
    ['user_id' => $userIds['bob@example.com'],   'type' => 'deposit',  'sender_email' => 'bob@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 500.00],
    ['user_id' => $userIds['bob@example.com'],   'type' => 'transfer', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 50.00],
    ['user_id' => $userIds['bob@example.com'],   'type' => 'withdraw', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 20.00],
    ['user_id' => $userIds['bob@example.com'],   'type' => 'transfer', 'sender_email' => 'bob@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 30.00],
    // Carol
    ['user_id' => $userIds['carol@example.com'], 'type' => 'deposit',  'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 3000.00],
    ['user_id' => $userIds['carol@example.com'], 'type' => 'deposit',  'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 1000.00],
    ['user_id' => $userIds['carol@example.com'], 'type' => 'transfer', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 200.00],
    ['user_id' => $userIds['carol@example.com'], 'type' => 'transfer', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 500.00],
    ['user_id' => $userIds['carol@example.com'], 'type' => 'withdraw', 'sender_email' => 'carol@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 100.00],
    // Dave
    ['user_id' => $userIds['dave@example.com'],  'type' => 'deposit',  'sender_email' => 'dave@example.com',   'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 150.00],
    ['user_id' => $userIds['dave@example.com'],  'type' => 'withdraw', 'sender_email' => 'dave@example.com',   'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 30.00],
    ['user_id' => $userIds['dave@example.com'],  'type' => 'transfer', 'sender_email' => 'dave@example.com',   'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 25.00],
    // Eve
    ['user_id' => $userIds['eve@example.com'],   'type' => 'deposit',  'sender_email' => 'eve@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 2000.00],
    ['user_id' => $userIds['eve@example.com'],   'type' => 'deposit',  'sender_email' => 'eve@example.com',    'receiver_name' => 'Eve Davis',      'receiver_email' => 'eve@example.com',    'amount' => 1500.00],
    ['user_id' => $userIds['eve@example.com'],   'type' => 'transfer', 'sender_email' => 'eve@example.com',    'receiver_name' => 'Alice Johnson',  'receiver_email' => 'alice@example.com',  'amount' => 300.00],
    ['user_id' => $userIds['eve@example.com'],   'type' => 'transfer', 'sender_email' => 'eve@example.com',    'receiver_name' => 'Bob Smith',      'receiver_email' => 'bob@example.com',    'amount' => 100.00],
    // Frank
    ['user_id' => $userIds['frank@example.com'], 'type' => 'deposit',  'sender_email' => 'frank@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 800.00],
    ['user_id' => $userIds['frank@example.com'], 'type' => 'withdraw', 'sender_email' => 'frank@example.com',  'receiver_name' => 'Frank Miller',   'receiver_email' => 'frank@example.com',  'amount' => 50.00],
    // Grace
    ['user_id' => $userIds['grace@example.com'], 'type' => 'deposit',  'sender_email' => 'grace@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 5000.00],
    ['user_id' => $userIds['grace@example.com'], 'type' => 'deposit',  'sender_email' => 'grace@example.com',  'receiver_name' => 'Grace Wilson',   'receiver_email' => 'grace@example.com',  'amount' => 1000.00],
    ['user_id' => $userIds['grace@example.com'], 'type' => 'transfer', 'sender_email' => 'grace@example.com',  'receiver_name' => 'Dave Brown',     'receiver_email' => 'dave@example.com',   'amount' => 500.00],
    ['user_id' => $userIds['grace@example.com'], 'type' => 'transfer', 'sender_email' => 'grace@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 200.00],
    // Henry
    ['user_id' => $userIds['henry@example.com'], 'type' => 'deposit',  'sender_email' => 'henry@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 300.00],
    ['user_id' => $userIds['henry@example.com'], 'type' => 'transfer', 'sender_email' => 'henry@example.com',  'receiver_name' => 'Carol Williams', 'receiver_email' => 'carol@example.com',  'amount' => 50.00],
    ['user_id' => $userIds['henry@example.com'], 'type' => 'withdraw', 'sender_email' => 'henry@example.com',  'receiver_name' => 'Henry Taylor',   'receiver_email' => 'henry@example.com',  'amount' => 25.00],
];

$insertTx = $pdo->prepare(
    "INSERT INTO transactions (user_id, type, sender_email, receiver_name, receiver_email, amount, date)
     VALUES (:user_id, :type, :sender_email, :receiver_name, :receiver_email, :amount, :date)"
);

foreach ($transactions as $i => $tx) {
    $insertTx->execute([
        ':user_id'        => $tx['user_id'],
        ':type'           => $tx['type'],
        ':sender_email'   => $tx['sender_email'],
        ':receiver_name'  => $tx['receiver_name'],
        ':receiver_email' => $tx['receiver_email'],
        ':amount'         => $tx['amount'],
        ':date'           => $fakerDates[$i % count($fakerDates)],
    ]);
}

echo "  - " . count($transactions) . " transactions created\n";
echo "\n✅ Database seeded successfully!\n";
echo "Demo login credentials (all customers): password = Password1\n";
