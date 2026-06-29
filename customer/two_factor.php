<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\AuditLog;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$userId = $user->getLoggedInUserID();
$isEnabled = $user->isTwoFactorEnabled($userId);
$message = '';
$isError = false;
$backupCodes = null;
$qrCodeSvg = null;
$secret = null;

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
    $isError = true;
  } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'start_setup') {
      // Generate secret and QR code
      $secret = $user->generateTwoFactorSecret($userId);
      $google2fa = new \PragmaRX\Google2FA\Google2FA();
      $qrCodeUrl = $google2fa->getQRCodeUrl(
        'BanguBank',
        $user->getEmail(),
        $secret
      );
      // Generate SVG QR code
      $renderer = new \BaconQrCode\Renderer\ImageRenderer(
        new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200),
        new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
      );
      $writer = new \BaconQrCode\Writer($renderer);
      $qrCodeSvg = $writer->writeString($qrCodeUrl);

    } elseif ($action === 'confirm_setup') {
      $code = trim($_POST['totp_code'] ?? '');
      if (strlen($code) !== 6 || !ctype_digit($code)) {
        $message = 'Please enter a valid 6-digit code.';
        $isError = true;
      } else {
        $result = $user->confirmTwoFactor($userId, $code);
        if ($result) {
          $backupCodes = $result;
          $isEnabled = true;
          $audit = new AuditLog($pdo);
          $audit->log('2fa_enabled', 'Two-factor authentication enabled', $userId);
          $message = 'Two-factor authentication has been enabled successfully!';
        } else {
          $message = 'Invalid code. Please check your authenticator app and try again.';
          $isError = true;
          // Re-generate QR for retry
          $secret = $user->getTwoFactorSecret($userId);
          if ($secret) {
            $google2fa = new \PragmaRX\Google2FA\Google2FA();
            $qrCodeUrl = $google2fa->getQRCodeUrl('BanguBank', $user->getEmail(), $secret);
            $renderer = new \BaconQrCode\Renderer\ImageRenderer(
              new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200),
              new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            );
            $writer = new \BaconQrCode\Writer($renderer);
            $qrCodeSvg = $writer->writeString($qrCodeUrl);
          }
        }
      }

    } elseif ($action === 'disable') {
      $code = trim($_POST['totp_code'] ?? '');
      if (strlen($code) !== 6 || !ctype_digit($code)) {
        $message = 'Please enter a valid 6-digit code to disable 2FA.';
        $isError = true;
      } else {
        if ($user->disableTwoFactor($userId, $code)) {
          $isEnabled = false;
          $audit = new AuditLog($pdo);
          $audit->log('2fa_disabled', 'Two-factor authentication disabled', $userId);
          $message = 'Two-factor authentication has been disabled.';
        } else {
          $message = 'Invalid code. Two-factor authentication was NOT disabled.';
          $isError = true;
        }
      }

    } elseif ($action === 'regenerate_backup') {
      $code = trim($_POST['totp_code'] ?? '');
      if (strlen($code) !== 6 || !ctype_digit($code)) {
        $message = 'Please enter a valid 6-digit code to regenerate backup codes.';
        $isError = true;
      } else {
        $result = $user->confirmTwoFactor($userId, $code);
        if ($result) {
          $backupCodes = $result;
          $message = 'New backup codes generated. Previous codes are now invalid.';
        } else {
          $message = 'Invalid code. Could not regenerate backup codes.';
          $isError = true;
        }
      }
    }
  }
}

$remainingCodes = $user->getRemainingBackupCodes($userId);

$pageTitle = 'Two-Factor Authentication';
$activeNav = 'profile';
$headerTitle = 'Two-Factor Authentication';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-6 max-w-2xl mx-auto">
  <?php if ($message): ?>
    <div class="p-4 mb-6 text-sm rounded-lg <?php echo $isError ? 'text-red-700 bg-red-100' : 'text-emerald-700 bg-emerald-100'; ?>">
      <?php he($message); ?>
    </div>
  <?php endif; ?>

  <?php if ($backupCodes): ?>
    <!-- Show backup codes after enabling -->
    <div class="mb-6 p-6 bg-amber-50 border border-amber-200 rounded-xl">
      <h3 class="text-lg font-semibold text-amber-800 mb-2">🔑 Save Your Backup Codes</h3>
      <p class="text-sm text-amber-700 mb-4">
        Store these codes in a safe place. Each code can only be used once. If you lose your authenticator device, you can use these codes to log in.
      </p>
      <div class="grid grid-cols-2 gap-2 mb-4">
        <?php foreach ($backupCodes as $bc): ?>
          <code class="block px-3 py-2 bg-white border border-amber-300 rounded text-sm font-mono text-center text-gray-900"><?php echo htmlspecialchars($bc['code']); ?></code>
        <?php endforeach; ?>
      </div>
      <button onclick="navigator.clipboard.writeText('<?php echo implode('\\n', array_column($backupCodes, 'code')); ?>'); this.textContent='Copied!';"
        class="text-sm text-amber-700 hover:text-amber-900 font-medium underline">
        Copy all codes to clipboard
      </button>
    </div>
  <?php endif; ?>

  <?php if ($isEnabled): ?>
    <!-- 2FA is ON -->
    <div class="flex items-center gap-3 mb-6">
      <span class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-green-100">
        <span class="text-2xl">🛡️</span>
      </span>
      <div>
        <h3 class="text-lg font-semibold text-gray-900">Two-Factor Authentication is Active</h3>
        <p class="text-sm text-gray-500">Your account is protected with an authenticator app.</p>
      </div>
    </div>

    <div class="space-y-6">
      <!-- Backup codes info -->
      <div class="p-4 border border-gray-200 rounded-lg">
        <div class="flex items-center justify-between">
          <div>
            <h4 class="text-sm font-medium text-gray-900">Backup Codes</h4>
            <p class="text-sm text-gray-500"><?php echo $remainingCodes; ?> of 8 codes remaining</p>
          </div>
          <form method="POST" class="inline">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="regenerate_backup" />
            <div class="flex items-center gap-2">
              <input type="text" name="totp_code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required
                class="w-24 rounded-md border border-gray-300 px-2 py-1.5 text-sm text-center focus:ring-2 focus:ring-emerald-500" />
              <button type="submit" class="text-sm text-emerald-600 hover:text-emerald-500 font-medium">Regenerate</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Disable 2FA -->
      <div class="p-4 border border-red-200 rounded-lg bg-red-50">
        <h4 class="text-sm font-medium text-red-800 mb-2">Disable Two-Factor Authentication</h4>
        <p class="text-sm text-red-600 mb-3">You'll need to enter your authenticator code to confirm.</p>
        <form method="POST">
          <?php csrf_field(); ?>
          <input type="hidden" name="action" value="disable" />
          <div class="flex items-center gap-2">
            <input type="text" name="totp_code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required
              class="w-28 rounded-md border border-gray-300 px-2 py-1.5 text-sm text-center focus:ring-2 focus:ring-red-500" />
            <button type="submit"
              class="rounded-md bg-red-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-red-500 transition-colors">
              Disable 2FA
            </button>
          </div>
        </form>
      </div>
    </div>

  <?php elseif ($qrCodeSvg): ?>
    <!-- Setup in progress — show QR code -->
    <div class="text-center mb-6">
      <h3 class="text-lg font-semibold text-gray-900 mb-2">Scan QR Code with Your Authenticator</h3>
      <p class="text-sm text-gray-500 mb-4">Open Google Authenticator, Authy, or similar app and scan this code:</p>
      <div class="inline-block p-4 bg-white border-2 border-gray-200 rounded-xl">
        <?php echo $qrCodeSvg; ?>
      </div>
    </div>

    <div class="mb-6 p-4 bg-gray-50 rounded-lg">
      <p class="text-xs text-gray-500 mb-1">Can't scan? Enter this secret manually:</p>
      <code class="text-sm font-mono text-gray-800 select-all"><?php echo htmlspecialchars($secret); ?></code>
    </div>

    <form method="POST" class="space-y-4">
      <?php csrf_field(); ?>
      <input type="hidden" name="action" value="confirm_setup" />
      <div>
        <label for="totp_code" class="block text-sm font-medium text-gray-700 mb-1">Enter the 6-digit code from your app</label>
        <input type="text" name="totp_code" id="totp_code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
          autocomplete="one-time-code" required autofocus placeholder="000000"
          class="w-full rounded-md border border-gray-300 px-3 py-2 text-center text-lg tracking-[0.3em] focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" />
      </div>
      <button type="submit"
        class="w-full rounded-md bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
        Verify & Enable 2FA
      </button>
    </form>

  <?php else: ?>
    <!-- 2FA is OFF — show enable button -->
    <div class="text-center py-8">
      <span class="text-5xl">🔓</span>
      <h3 class="mt-4 text-lg font-semibold text-gray-900">Two-Factor Authentication is Disabled</h3>
      <p class="mt-2 text-sm text-gray-500 max-w-md mx-auto">
        Add an extra layer of security to your account. When enabled, you'll need your authenticator app to log in.
      </p>
      <form method="POST" class="mt-6">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="start_setup" />
        <button type="submit"
          class="inline-flex items-center gap-2 rounded-md bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
          🛡️ Enable Two-Factor Authentication
        </button>
      </form>
    </div>
  <?php endif; ?>

  <div class="mt-8 pt-4 border-t border-gray-200">
    <a href="./profile.php" class="text-sm text-gray-500 hover:text-gray-700">← Back to Profile</a>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
