<?php
require_once __DIR__ . "/../config.php";
$currentPage = basename($_SERVER['PHP_SELF']);
$role = current_role();
$basepath = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false) ? '../' : '';
$unread = 0;
$notifUnread = 0;
if (is_logged_in()) {
  $uid = (int)$_SESSION['user']['id'];
  $uq = $pdo->prepare("SELECT COUNT(*) c FROM messages WHERE receiver_id=? AND is_read=0");
  $uq->execute([$uid]);
  $ur = $uq->fetch();
  $unread = (int)($ur ? $ur['c'] : 0);

  $hasReadColumn = notification_table_has_columns(['is_read']);
  $nq = $pdo->prepare($hasReadColumn
    ? "SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0"
    : "SELECT COUNT(*) c FROM notifications WHERE user_id=?");
  $nq->execute([$uid]);
  $nr = $nq->fetch();
  $notifUnread = (int)($nr ? $nr['c'] : 0);

  if ($role === 'admin') {
    $pq = $pdo->query("SELECT COUNT(*) c FROM users WHERE role='resident' AND verification_status='pending'");
    $pr = $pq->fetch();
    $pendingReview = (int)($pr ? $pr['c'] : 0);
  }
}
?>
<header class="header">
  <a href="<?= $basepath ?>index.php" class="logo-wrap">
    <img src="<?= $basepath ?>uploads/logo.png" alt="BayanihanHub logo" class="logo-img" onerror="this.style.display='none'">
    <div class="logo-text">
      <span class="logo-name">Bayanihan<span>Hub</span></span>
      <span class="logo-sub">Barangay Sta. Lucia</span>
    </div>
  </a>

  <nav class="nav" id="mainNav">
    <a href="<?= $basepath ?>index.php" class="nav-link <?= $currentPage==='index.php'?'active':'' ?>">Home</a>
    <a href="<?= $basepath ?>campaigns.php" class="nav-link <?= $currentPage==='campaigns.php'?'active':'' ?>">Campaigns</a>
    <?php if (is_logged_in()): ?>
      <a href="<?= $basepath ?>dashboard.php" class="nav-link <?= $currentPage==='dashboard.php'?'active':'' ?>">Dashboard</a>
      <a href="<?= $basepath ?>messages.php" class="nav-link <?= $currentPage==='messages.php'?'active':'' ?>">Messages<?php if ($unread > 0): ?> <span class="nav-badge"><?= h($unread) ?></span><?php endif; ?></a>
      <a href="<?= $basepath ?>notifications.php" class="nav-link <?= $currentPage==='notifications.php'?'active':'' ?>">🔔 Notifications<?php if (($notifUnread ?? 0) > 0): ?> <span class="nav-badge"><?= h($notifUnread) ?></span><?php endif; ?></a>
      <?php if ($role === 'admin'): ?>
        <a href="<?= $basepath ?>admin/pending.php" class="nav-link <?= in_array($currentPage,['pending.php','review.php','users.php'])?'active':'' ?>">⚙️ Admin<?php if (!empty($pendingReview)): ?> <span class="nav-badge"><?= h($pendingReview) ?></span><?php endif; ?></a>
      <?php endif; ?>
      <span class="nav-role-badge <?= h($role) ?>">
        <?= $role==='admin' ? '🔐 Admin' : ($role==='resident' ? '🏠 Resident' : '💚 Donor') ?>
      </span>
      <a class="btn-login js-logout-link" href="<?= $basepath ?>logout.php" onclick="if (window.BayanihanLogout && window.BayanihanLogout.open) return window.BayanihanLogout.open(this.href); return true;">Logout</a>
    <?php else: ?>
      <a class="btn-login" href="<?= $basepath ?>login.php">Log In</a>
    <?php endif; ?>
  </nav>
</header>
