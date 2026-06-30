<?php
/**
 * Reusable flash message component.
 *
 * Usage in any page:
 *   require __DIR__ . '/../app/Views/flash_messages.php';
 *
 * Renders all pending flash messages (success, error, warning, info)
 * as Tailwind-styled alerts, then clears them from the session.
 */
if (!function_exists('flash_has')) {
    require_once __DIR__ . '/../helpers.php';
}
?>
<?php if (flash_has('success')): ?>
  <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg" role="alert"><?= he(flash_get('success')) ?></div>
<?php endif; ?>
<?php if (flash_has('error')): ?>
  <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert"><?= he(flash_get('error')) ?></div>
<?php endif; ?>
<?php if (flash_has('warning')): ?>
  <div class="p-4 mb-4 text-sm text-yellow-700 bg-yellow-100 rounded-lg" role="alert"><?= he(flash_get('warning')) ?></div>
<?php endif; ?>
<?php if (flash_has('info')): ?>
  <div class="p-4 mb-4 text-sm text-blue-700 bg-blue-100 rounded-lg" role="alert"><?= he(flash_get('info')) ?></div>
<?php endif; ?>
