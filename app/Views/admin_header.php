<?php
/**
 * Shared admin header template.
 *
 * Variables expected before include:
 *   $pageTitle  - <title> content
 *   $activeNav  - 'customers' | 'transactions' | 'add_customer' | 'customer_transactions'
 *   $user       - Bangubank\Models\User instance (for avatar/name/email)
 */

// If not already loaded via bootstrap, ensure the helper is available
if (!function_exists('he')) {
  require_once __DIR__ . '/../helpers.php';
}
?><!DOCTYPE html>
<html class="h-full bg-gray-100" lang="en" x-data="{ dark: localStorage.getItem('dark') === 'true' }" x-init="$watch('dark', v => { localStorage.setItem('dark', v); document.documentElement.classList.toggle('dark', v) }); document.documentElement.classList.toggle('dark', dark)">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      darkMode: 'class',
    }
  </script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
    rel="stylesheet" />
  <style>
    * {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
    }

    [x-cloak] {
      display: none !important;
    }
  </style>
  <title><?php he($pageTitle ?? 'Admin'); ?></title>
</head>

<body class="h-full">
  <div class="min-h-full">
    <div class="pb-32 bg-sky-600">
      <nav class="border-b border-opacity-25 border-sky-300 bg-sky-600"
        x-data="{ mobileMenuOpen: false, userMenuOpen: false }">
        <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
          <div class="flex justify-between h-16">
            <div class="flex items-center px-2 lg:px-0">
              <div class="hidden sm:block">
                <div class="flex space-x-4">
                  <?php if (user_can($pdo, 'view_customers')): ?>
                    <a href="./customers.php"
                      class="px-3 py-2 text-sm font-medium rounded-md <?php echo ($activeNav ?? '') === 'customers' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                      Customers
                    </a>
                  <?php endif; ?>
                  <?php if (user_can($pdo, 'view_transactions')): ?>
                    <a href="./transactions.php"
                      class="px-3 py-2 text-sm font-medium rounded-md <?php echo ($activeNav ?? '') === 'transactions' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                      Transactions
                    </a>
                  <?php endif; ?>
                  <?php if (user_can($pdo, 'view_loans')): ?>
                    <a href="./loans.php"
                      class="px-3 py-2 text-sm font-medium rounded-md <?php echo ($activeNav ?? '') === 'loans' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                      Loans
                    </a>
                  <?php endif; ?>
                  <?php if (user_can($pdo, 'view_audit_log')): ?>
                    <a href="./audit_log.php"
                      class="px-3 py-2 text-sm font-medium rounded-md <?php echo ($activeNav ?? '') === 'audit_log' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                      Audit Log
                    </a>
                  <?php endif; ?>
                  <?php if (user_can($pdo, 'view_analytics')): ?>
                    <a href="./analytics.php"
                      class="px-3 py-2 text-sm font-medium rounded-md <?php echo ($activeNav ?? '') === 'analytics' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                      Analytics
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <div class="hidden gap-2 sm:ml-6 sm:flex sm:items-center">
              <!-- Dark mode toggle -->
              <button @click="dark = !dark" type="button"
                class="rounded-full p-2 text-sky-100 hover:bg-sky-500 hover:bg-opacity-75 focus:outline-none"
                :title="dark ? 'Switch to light mode' : 'Switch to dark mode'">
                <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                </svg>
                <svg x-show="dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                </svg>
              </button>
              <div class="relative ml-3">
                <div>
                  <button @click="userMenuOpen = !userMenuOpen" type="button"
                    class="flex text-sm bg-white rounded-full focus:outline-none" id="user-menu-button"
                    :aria-expanded="userMenuOpen.toString()" aria-haspopup="true">
                    <span class="sr-only">Open user menu</span>
                    <span class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-sky-100">
                      <span
                        class="font-medium leading-none text-sky-700"><?php he(ucfirst($user->getFirstChar($user->getName()))); ?></span>
                    </span>
                  </button>
                </div>
                <div x-cloak x-show="userMenuOpen" @click.away="userMenuOpen = false"
                  class="absolute right-0 z-10 w-48 py-1 mt-2 origin-top-right bg-white rounded-md shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none"
                  role="menu" aria-orientation="vertical" aria-labelledby="user-menu-button" tabindex="-1">
                  <a href="../logout.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                    role="menuitem" tabindex="-1">Sign out</a>
                </div>
              </div>
            </div>
            <div class="flex items-center -mr-2 sm:hidden">
              <button @click="mobileMenuOpen = !mobileMenuOpen" type="button"
                class="inline-flex items-center justify-center p-2 rounded-md text-sky-100 hover:bg-sky-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-inset focus:ring-sky-500"
                aria-controls="mobile-menu" aria-expanded="false">
                <span class="sr-only">Open main menu</span>
                <svg x-show="!mobileMenuOpen" class="block w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none"
                  viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
                <svg x-show="mobileMenuOpen" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                  stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
          </div>
        </div>
        <!-- Mobile menu -->
        <div x-show="mobileMenuOpen" class="sm:hidden" id="mobile-menu">
          <div class="pt-2 pb-3 space-y-1">
            <?php if (user_can($pdo, 'view_customers')): ?>
              <a href="./customers.php"
                class="block px-3 py-2 text-base font-medium rounded-md <?php echo ($activeNav ?? '') === 'customers' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                Customers
              </a>
            <?php endif; ?>
            <?php if (user_can($pdo, 'view_transactions')): ?>
              <a href="./transactions.php"
                class="block px-3 py-2 text-base font-medium rounded-md <?php echo ($activeNav ?? '') === 'transactions' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                Transactions
              </a>
            <?php endif; ?>
            <?php if (user_can($pdo, 'view_loans')): ?>
              <a href="./loans.php"
                class="block px-3 py-2 text-base font-medium rounded-md <?php echo ($activeNav ?? '') === 'loans' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                Loans
              </a>
            <?php endif; ?>
            <?php if (user_can($pdo, 'view_audit_log')): ?>
              <a href="./audit_log.php"
                class="block px-3 py-2 text-base font-medium rounded-md <?php echo ($activeNav ?? '') === 'audit_log' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                Audit Log
              </a>
            <?php endif; ?>
            <?php if (user_can($pdo, 'view_analytics')): ?>
              <a href="./analytics.php"
                class="block px-3 py-2 text-base font-medium rounded-md <?php echo ($activeNav ?? '') === 'analytics' ? 'bg-sky-700 text-white' : 'text-white hover:bg-sky-500 hover:bg-opacity-75'; ?>">
                Analytics
              </a>
            <?php endif; ?>
          </div>
          <div class="pt-4 pb-3 border-t border-sky-700">
            <div class="flex items-center px-5">
              <div class="flex-shrink-0">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-sky-100">
                  <span
                    class="font-medium leading-none text-sky-700"><?php he(ucfirst($user->getFirstChar($user->getName()))); ?></span>
                </span>
              </div>
              <div class="ml-3">
                <div class="text-base font-medium text-white"><?php he($user->getName()); ?></div>
                <div class="text-sm font-medium text-sky-300"><?php he($user->getEmail()); ?></div>
              </div>
              <button type="button"
                class="flex-shrink-0 p-1 ml-auto rounded-full bg-sky-600 text-sky-200 hover:text-white focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-sky-600">
                <span class="sr-only">View notifications</span>
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                  aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                </svg>
              </button>
            </div>
            <div class="px-2 mt-3 space-y-1">
              <a href="../logout.php"
                class="block px-3 py-2 text-base font-medium text-white rounded-md hover:bg-sky-500 hover:bg-opacity-75">Sign
                out</a>
            </div>
          </div>
        </div>
      </nav>
      <header class="py-10">
        <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
          <h1 class="text-3xl font-bold tracking-tight text-white"><?php he($headerTitle ?? ''); ?></h1>
        </div>
        <?php if (isset($_GET['message'])): ?>
          <div class="fixed top-28 left-1/2 translate-x-[-50%] translate-y-[-50%]">
            <div class="text-center py-6 text-white font-bold"><?php he(urldecode($_GET['message'])); ?></div>
          </div>
        <?php endif; ?>
      </header>
    </div>
    <main class="-mt-32">
      <div class="px-4 pb-12 mx-auto max-w-7xl sm:px-6 lg:px-8">
        <?php require __DIR__ . '/flash_messages.php'; ?>