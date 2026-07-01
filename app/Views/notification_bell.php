<?php
/**
 * Notification bell dropdown component.
 * Expects $pdo and $user (Bangubank\Models\User) set before include.
 *
 * Usage in header:
 *   <?php require __DIR__ . '/notification_bell.php'; ?>
 */
if (!isset($pdo) || !isset($user) || !$user->isLoggedIn()) return;
$notif = new \Bangubank\Models\Notification($pdo);
$userId = (int) $user->getLoggedInUserID();
$unreadCount = $notif->getUnreadCount($userId);
?>
<div class="relative" x-data="{ notifOpen: false, unread: <?= $unreadCount ?>, notifs: [] }"
     x-init="fetch('/customer/notifications.php').then(r=>r.json()).then(d=>{ notifs=d.notifs; unread=d.unread })">
  <button @click="notifOpen = !notifOpen; if(notifs.length) fetch('/customer/notifications.php?mark_read=1')"
          type="button"
          class="relative rounded-full p-1 <?= ($activeNav ?? '') === 'dashboard' ? 'text-emerald-100' : 'text-emerald-100' ?> hover:bg-emerald-500 hover:bg-opacity-75 focus:outline-none"
          aria-label="Notifications">
    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
    </svg>
    <span x-show="unread > 0"
          class="absolute -top-1 -right-1 inline-flex items-center justify-center w-5 h-5 text-xs font-bold text-white bg-red-500 rounded-full"
          x-text="unread"></span>
  </button>
  <div x-cloak x-show="notifOpen" @click.away="notifOpen = false"
       class="absolute right-0 z-20 mt-2 w-80 origin-top-right rounded-md bg-white shadow-lg ring-1 ring-black ring-opacity-5">
    <div class="py-1 px-3 border-b border-gray-100 flex justify-between items-center">
      <span class="text-sm font-semibold text-gray-700">Notifications</span>
      <a href="./dashboard.php" class="text-xs text-emerald-600 hover:text-emerald-500">View all</a>
    </div>
    <div class="max-h-64 overflow-y-auto">
      <template x-if="notifs.length === 0">
        <p class="text-sm text-gray-500 text-center py-6">No notifications yet</p>
      </template>
      <template x-for="n in notifs" :key="n.id">
        <a :href="n.link || '#'"
           class="block px-4 py-3 text-sm border-b border-gray-50 hover:bg-gray-50"
           :class="n.is_read == 0 ? 'bg-emerald-50' : ''">
          <p class="text-gray-800" x-text="n.message"></p>
          <p class="text-xs text-gray-400 mt-1" x-text="n.created_at"></p>
        </a>
      </template>
    </div>
  </div>
</div>
