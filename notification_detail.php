<?php
$title = "Notification Details";
require_once __DIR__ . "/config.php";
require_login();

$uid = (int)$_SESSION['user']['id'];
$nid = (int)($_GET['id'] ?? 0);
if ($nid <= 0) {
  flash_set('Notification not found.', 'error');
  header('Location: notifications.php');
  exit;
}

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE id=? AND user_id=? LIMIT 1");
$stmt->execute([$nid, $uid]);
$notification = $stmt->fetch();
if (!$notification) {
  flash_set('Notification not found.', 'error');
  header('Location: notifications.php');
  exit;
}

if (!$notification['is_read']) {
  $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=?")->execute([$nid]);
}

$link = clean_notification_link($notification['link'] ?? '');
$isRejectedCampaign = false;
if ($notification['type'] === 'campaign') {
  $noteTitle = strtolower((string)($notification['title'] ?? ''));
  $noteBody = strtolower((string)($notification['body'] ?? ''));
  if (str_contains($noteTitle, 'rejected') || str_contains($noteBody, 'rejected')) {
    $isRejectedCampaign = true;
  }
}
if ($isRejectedCampaign) {
  $link = '';
}
$targetLabel = $link !== '' ? 'Open related page' : 'Back to notifications';
require_once __DIR__ . "/partials/header.php";
?>
<div class="section-head">
  <div>
    <h2>Notification details</h2>
    <p>Review the exact notification content and follow the related link if available.</p>
  </div>
</div>

<div class="card notification-detail-card" style="max-width:820px;margin:0 auto;">
  <div class="card-header"><h3><?= h($notification['title']) ?></h3></div>
  <div style="padding:22px 24px;line-height:1.7;">
    <?php if (!empty($notification['body'])): ?>
      <p><?= nl2br(h($notification['body'])) ?></p>
    <?php else: ?>
      <p class="text-gray">No additional details are available for this notification.</p>
    <?php endif; ?>
    <div class="row between" style="margin-top:22px;gap:12px;flex-wrap:wrap;align-items:center;">
      <span class="text-xs text-gray">Type: <?= h($notification['type'] ?: 'info') ?></span>
      <span class="text-xs text-gray">Received: <?= date('M d, Y h:i A', strtotime($notification['created_at'])) ?></span>
    </div>
  </div>
  <div style="padding:0 24px 22px;display:flex;gap:10px;flex-wrap:wrap;">
    <?php if ($link !== ''): ?>
      <a class="btn btn-primary btn-sm" href="<?= h($link) ?>"><?= h($targetLabel) ?></a>
    <?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="notifications.php">Back to notifications</a>
  </div>
</div>

<?php require_once __DIR__ . "/partials/footer.php"; ?>