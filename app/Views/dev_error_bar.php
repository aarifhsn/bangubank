<?php
/**
 * Dev-mode error bar.
 *
 * Displays a collapsible bar at the bottom of the page showing
 * PHP errors/warnings/exceptions that occurred during the current request.
 *
 * Usage (before </body>):
 *   require __DIR__ . '/../app/Views/dev_error_bar.php';
 *
 * Only renders in development/testing — silent in production.
 */
if (($_ENV['APP_ENV'] ?? 'development') === 'production') return;
$devErrors = $_SESSION['_dev_errors'] ?? [];
if (empty($devErrors)) return;
// Clear after reading so they don't persist across requests
$_SESSION['_dev_errors'] = [];
?>
<div id="dev-error-bar" style="position:fixed;bottom:0;left:0;right:0;z-index:9999;font-family:monospace;font-size:12px">
  <div id="dev-error-bar-toggle" onclick="
    var c = document.getElementById('dev-error-bar-content');
    c.style.display = c.style.display === 'none' ? 'block' : 'none';
  " style="background:#dc2626;color:white;padding:6px 16px;cursor:pointer;display:flex;justify-content:space-between;align-items:center">
    <span>⚠ Dev Errors (<?= count($devErrors) ?>)</span>
    <span style="font-size:11px;opacity:0.8">Click to toggle</span>
  </div>
  <div id="dev-error-bar-content" style="background:#1e1e1e;color:#f87171;padding:8px 16px;max-height:180px;overflow-y:auto;border-top:2px solid #ef4444;display:none">
    <?php foreach ($devErrors as $i => $e): ?>
      <div style="<?= $i > 0 ? 'border-top:1px solid #333;' : '' ?>padding:6px 0">
        <span style="color:#fbbf24;font-weight:bold">[<?= htmlspecialchars($e['type'] ?? 'UNKNOWN') ?>]</span>
        <span style="color:#e5e7eb"><?= htmlspecialchars($e['message'] ?? '') ?></span>
        <br><span style="color:#6b7280;font-size:11px">at <?= htmlspecialchars($e['file'] ?? '') ?>:<?= $e['line'] ?? '?' ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>
