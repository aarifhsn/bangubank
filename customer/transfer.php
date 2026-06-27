<?php

require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
  } else {
    $receiver_name = $_POST['receiver_name'] ?? '';
    $recipient_email = $_POST['email'];
    $amount = $_POST['amount'];

    if (filter_var($recipient_email, FILTER_VALIDATE_EMAIL) && is_numeric($amount) && $amount > 0) {
      $amount = (float) $amount;
      if ($balanceManager->getBalance() < $amount) {
        $message = "Insufficient Balance";
      } elseif ($accountManagement->transfer($receiver_name, $recipient_email, $amount)) {
        $newBalance = $balanceManager->getBalance();
        flash_set('receipt', "Transfer of \$$amount to $recipient_email was successful. New balance: \$$newBalance.");
        header('Location: ./dashboard.php');
        exit;
      } else {
        $message = "Failed to transfer. Please try again.";
      }
    } else {
      $message = "Invalid email or amount";
    }
  }
}

$pageTitle = 'Transfer';
$activeNav = 'transfer';
$headerTitle = 'Transfer Balance';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-2">
  <dl class="mx-auto grid grid-cols-1 gap-px sm:grid-cols-2 lg:grid-cols-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 bg-white px-4 py-10 sm:px-6 xl:px-8">
      <dt class="text-sm font-medium leading-6 text-gray-500">Current Balance</dt>
      <dd class="w-full flex-none text-3xl font-medium leading-10 tracking-tight text-gray-900"><?php echo '$' . $balanceManager->getBalance(); ?></dd>
    </div>
  </dl>
  <hr />
  <div class="sm:rounded-lg">
    <div class="px-4 py-5 sm:p-6">
      <?php if ($message): ?><div class="mt-2 text-sm <?php echo strpos($message, 'Successful') !== false ? 'text-green-500' : 'text-red-500'; ?>"><?php he($message); ?></div><?php endif; ?>
      <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
        <?php csrf_field(); ?>
        <input type="text" name="receiver_name" id="receiver_name"
          class="block w-full ring-0 outline-none py-2 text-gray-800 border-b placeholder:text-gray-400 md:text-4xl"
          placeholder="Recipient's Name (optional)" />
        <div class="relative mt-4 md:mt-8">
          <input type="email" name="email" id="email"
            class="block w-full ring-0 outline-none py-2 text-gray-800 border-b placeholder:text-gray-400 md:text-4xl"
            placeholder="Recipient's Email Address" required />
        </div>
        <div class="relative mt-4 md:mt-8">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-0">
            <span class="text-gray-400 md:text-4xl">$</span>
          </div>
          <input type="number" step="0.01" min="0.01" name="amount" id="amount"
            class="block w-full ring-0 outline-none pl-4 py-2 md:pl-8 text-gray-800 border-b border-b-emerald-500 placeholder:text-gray-400 md:text-4xl"
            placeholder="0.00" required />
        </div>
        <div class="mt-5">
          <button type="submit"
            class="w-full px-6 py-3.5 text-base font-medium text-white bg-emerald-600 hover:bg-emerald-800 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg md:text-xl text-center">
            Proceed
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
