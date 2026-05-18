<?php
$title = "Notifications";
require_once __DIR__ . "/config.php";
require_login();

$uid = (int)$_SESSION['user']['id'];

if (isset($_GET['open'])) {
  $nid = (int)$_GET['open'];
  $stmt = $pdo->prepare("SELECT id, type, title, COALESCE(body, '') AS body, link FROM notifications WHERE id=? AND user_id=? LIMIT 1");
  $stmt->execute([$nid, $uid]);
  $n = $stmt->fetch();
  if ($n) {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$nid, $uid]);
    $link = clean_notification_link($n['link'] ?? '');
    $isRejectedCampaign = false;
    if ($n['type'] === 'campaign') {
      $noteTitle = strtolower((string)($n['title'] ?? ''));
      $noteBody = strtolower((string)($n['body'] ?? ''));
      if (str_contains($noteTitle, 'rejected') || str_contains($noteBody, 'rejected')) {
        $isRejectedCampaign = true;
      }
    }
    if ($link !== '' && !$isRejectedCampaign) {
      header("Location: " . $link);
      exit;
    }
    // For rejected campaign notifications or notifications without a deep link,
    // show the notification details page instead.
    header("Location: notification_detail.php?id=" . $nid);
    exit;
  }
  header("Location: notifications.php");
  exit;
}

if (isset($_GET['read'])) {
  $nid = (int)$_GET['read'];
  $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$nid, $uid]);
  header("Location: notifications.php");
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $action = $_POST['action'] ?? '';
  if ($action === 'mark_all') {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$uid]);
    flash_set("Notifications marked as read.", "success");
  } elseif ($action === 'mark_one') {
    $nid = (int)($_POST['id'] ?? 0);
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$nid,$uid]);
  }
  header("Location: notifications.php"); exit;
}

$stmt = $pdo->prepare("SELECT id, user_id, type, title, COALESCE(body, '') AS body, COALESCE(link, '') AS link, is_read, created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100");
try {
  $stmt->execute([$uid]);
  $notifications = $stmt->fetchAll();
} catch (Exception $e) {
  $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100");
  $stmt->execute([$uid]);
  $notifications = $stmt->fetchAll();
}

require_once __DIR__ . "/partials/header.php";
?>
<div class="section-head">
  <div>
    <h2>Notifications</h2>
    <p>Updates about your campaigns, messages, and account status.</p>
  </div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <button class="btn btn-ghost btn-sm" name="action" value="mark_all">Mark all as read</button>
  </form>
</div>

<div class="card notification-page-card" style="padding:0;overflow:hidden">
<?php if (!$notifications): ?>
  <div style="text-align:center;padding:44px;color:var(--gray)"><div style="font-size:46px;margin-bottom:10px">🔔</div>No notifications yet.</div>
<?php else: ?>
  <?php foreach ($notifications as $n): ?>
    <?php
      $type = $n['type'] ?? 'info';
      $titleText = trim((string)($n['title'] ?? 'Notification')) ?: 'Notification';
      $bodyText = trim((string)($n['body'] ?? ''));
      $linkText = clean_notification_link($n['link'] ?? '');
      $icon = $type === 'donation' ? '💚' : ($type === 'warning' ? '⚠️' : ($type === 'verification' ? '🪪' : ($type === 'message' ? '💬' : '🔔')));
      $clickUrl = 'notifications.php?open=' . (int)$n['id'];
      $isRejectedCampaign = false;
      if ($type === 'campaign') {
        $noteTitle = strtolower($titleText);
        $noteBody = strtolower($bodyText);
        if (str_contains($noteTitle, 'rejected') || str_contains($noteBody, 'rejected')) {
          $isRejectedCampaign = true;
        }
      }
      $buttonLabel = ($linkText !== '' && !$isRejectedCampaign) ? 'Open' : 'View';
    ?>
    <a class="notification-row notification-clickable <?= (int)($n['is_read'] ?? 0) ? '' : 'unread' ?>" href="<?= h($clickUrl) ?>">
      <div class="notification-icon"><?= h($icon) ?></div>
      <div style="flex:1;min-width:0">
        <div class="font-bold"><?= h($titleText) ?></div>
        <?php if ($bodyText !== ''): ?><div class="text-sm text-gray"><?= h($bodyText) ?></div><?php endif; ?>
        <?php if (!empty($n['created_at'])): ?><div class="text-xs text-gray" style="margin-top:4px"><?= date('M d, Y h:i A', strtotime($n['created_at'])) ?></div><?php endif; ?>
      </div>
      <span class="btn btn-ghost btn-sm"><?= h($buttonLabel) ?></span>
    </a>
  <?php endforeach; ?>
<?php endif; ?>
</div>
<?php require_once __DIR__ . "/partials/footer.php"; ?>
