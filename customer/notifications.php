<?php
/**
 * AJAX endpoint for the notification bell dropdown.
 * Returns JSON with notifications and unread count.
 * GET ?mark_read=1 marks all as read.
 */

require_once __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\Notification;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
if (!$user->isLoggedIn()) {
  header('Content-Type: application/json');
  echo json_encode(['notifs' => [], 'unread' => 0]);
  exit;
}

$userId = (int) $user->getLoggedInUserID();
$notif = new Notification($pdo);

// Mark all read if requested
if (isset($_GET['mark_read'])) {
  $notif->markAllRead($userId);
}

$notifs = $notif->getRecent($userId, 10);
$unread = $notif->getUnreadCount($userId);

header('Content-Type: application/json');
echo json_encode(['notifs' => $notifs, 'unread' => $unread]);
