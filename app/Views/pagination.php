<?php
/**
 * Pagination partial.
 * Expects: $pagination = ['total' => int, 'page' => int, 'perPage' => int, 'totalPages' => int]
 *          $baseUrl   = string (current page URL without page param)
 */
if (!function_exists('he')) {
    require_once __DIR__ . '/../helpers.php';
}

$total = (int)($pagination['total'] ?? 0);
$page  = (int)($pagination['page'] ?? 1);
$perPage = (int)($pagination['perPage'] ?? 25);
$totalPages = (int)ceil($total / $perPage);
$baseUrl = $baseUrl ?? $_SERVER['PHP_SELF'];

if ($totalPages <= 1) return;
?>
<nav class="flex items-center justify-between border-t border-gray-200 px-4 py-3 sm:px-6" aria-label="Pagination">
  <div class="hidden sm:block">
    <p class="text-sm text-gray-700">
      Showing page <span class="font-medium"><?php echo $page; ?></span>
      of <span class="font-medium"><?php echo $totalPages; ?></span>
      (<span class="font-medium"><?php echo $total; ?></span> total)
    </p>
  </div>
  <div class="flex flex-1 justify-between sm:justify-end gap-2">
    <?php if ($page > 1): ?>
      <a href="<?php echo $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($page - 1); ?>"
         class="relative inline-flex items-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
        Previous
      </a>
    <?php endif; ?>
    <?php if ($page < $totalPages): ?>
      <a href="<?php echo $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($page + 1); ?>"
         class="relative inline-flex items-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
        Next
      </a>
    <?php endif; ?>
  </div>
</nav>
