<?php
/**
 * BayanihanHub v3 — Donation processor
 * Only Maya sandbox payment. Instant payment removed.
 */
require_once __DIR__ . "/config.php";
require_login();
verify_csrf();

$cid    = (int)($_POST['campaign_id'] ?? 0);
$amount = (float)($_POST['amount']    ?? 0);
$msg    = trim($_POST['message']      ?? '');
$uid    = (int)$_SESSION['user']['id'];
$is_anon = isset($_POST['is_anonymous']) ? 1 : 0;

if ($cid <= 0 || $amount < 10) {
  flash_set("Invalid donation amount (minimum ₱10).", "error");
  header("Location: campaigns.php"); exit;
}

// Fetch campaign — must be Approved and still open for donations
$stmt = $pdo->prepare("
  SELECT c.*, u.full_name AS owner_name
  FROM campaigns c
  JOIN users u ON u.id = c.user_id
  WHERE c.id = ? AND c.status = 'Approved'
");
$stmt->execute([$cid]);
$c = $stmt->fetch();

if (!$c) {
  flash_set("Campaign not found, not yet approved, or already completed.", "error");
  header("Location: campaigns.php"); exit;
}

$goalAmount   = (float)$c['goal_amount'];
$raisedAmount = (float)$c['raised_amount'];
$remaining    = max(0, $goalAmount - $raisedAmount);

if ($remaining <= 0) {
  $pdo->prepare("UPDATE campaigns SET status='Completed' WHERE id=? AND status='Approved'")->execute([$cid]);
  flash_set("This campaign has already reached its goal and is now completed.", "success");
  header("Location: campaigns.php"); exit;
}

if ($amount > $remaining) {
  flash_set("Donation amount cannot exceed the remaining goal amount of ₱" . number_format($remaining, 0) . ".", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

// Prevent donating to your own campaign
if ((int)$c['user_id'] === $uid) {
  flash_set("You cannot donate to your own campaign.", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

// All donations go through Maya
require_once __DIR__ . "/maya_checkout.php";
exit;
