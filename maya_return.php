<?php
/**
 * BayanihanHub v3 — Maya Return Handler
 *
 * Maya redirects here after payment with:
 *   ?result=success|failure|cancel&cid=X&ref=BH-X-X-XXXXX
 *
 * FIX: Redirect to dashboard (not campaign page) after success.
 * FIX: Loosened session check — compare only campaign_id and donor_id,
 *      not the full ref string (avoids urlencode/decode mismatch issues).
 * FIX: File is now in the correct project root folder.
 */
require_once __DIR__ . "/config.php";
require_login();

$result = $_GET['result'] ?? '';
$cid    = (int)($_GET['cid'] ?? 0);
$ref    = $_GET['ref']    ?? '';   // e.g. BH-1-3-1774020389

$pending = $_SESSION['maya_pending'] ?? null;
$uid     = (int)$_SESSION['user']['id'];

// ── Validate session ────────────────────────────────────────
// Check campaign_id and donor_id match. Don't require exact ref string
// match to avoid urlencode discrepancies.
if (!$pending
    || (int)$pending['campaign_id'] !== $cid
    || (int)($pending['donor_id'] ?? 0) !== $uid) {

  // Session missing or mismatch — still check if payment might be valid
  // by trusting the URL params (sandbox only — in production use webhook)
  if ($result === 'success' && $cid > 0) {
    // Fallback: try to record donation from URL params
    // Parse ref for amount — we can't retrieve it without the session
    // So just redirect to dashboard with a note
    unset($_SESSION['maya_pending']);
    flash_set("✅ Payment completed! If your donation wasn't recorded, please contact support with ref: " . h($ref), "warn");
    header("Location: dashboard.php"); exit;
  }

  unset($_SESSION['maya_pending']);
  flash_set("Payment session not found. If you completed payment, please contact support with ref: " . h($ref), "warn");
  header("Location: campaigns.php" . ($cid ? "?view=$cid" : "")); exit;
}

$amount  = (float)$pending['amount'];
$is_anon = (int)($pending['is_anonymous'] ?? 0);

// ── Handle result ───────────────────────────────────────────
if ($result === 'cancel') {
  unset($_SESSION['maya_pending']);
  flash_set("Payment was cancelled. Your donation was not processed.", "warn");
  header("Location: campaigns.php?view=$cid"); exit;
}

if ($result === 'failure') {
  unset($_SESSION['maya_pending']);
  flash_set("Payment failed. Please try again or use instant payment.", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

if ($result !== 'success') {
  unset($_SESSION['maya_pending']);
  flash_set("Unknown payment result: " . h($result), "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

// ── SUCCESS — record the donation ───────────────────────────
$pdo->beginTransaction();
try {
  // Check campaign still exists and lock the row while updating goal progress
  $camp = $pdo->prepare("SELECT id, title, user_id, goal_amount, raised_amount FROM campaigns WHERE id = ? AND status = 'Approved' FOR UPDATE");
  $camp->execute([$cid]);
  $campRow = $camp->fetch();

  if (!$campRow) {
    $pdo->rollBack();
    unset($_SESSION['maya_pending']);
    flash_set("Campaign no longer available or already completed.", "error");
    header("Location: dashboard.php"); exit;
  }

  $goalAmount   = (float)$campRow['goal_amount'];
  $raisedAmount = (float)$campRow['raised_amount'];
  $remaining    = max(0, $goalAmount - $raisedAmount);

  if ($remaining <= 0) {
    $pdo->prepare("UPDATE campaigns SET status='Completed' WHERE id=? AND status='Approved'")->execute([$cid]);
    $pdo->commit();
    unset($_SESSION['maya_pending']);
    flash_set("This campaign has already reached its goal and is now completed.", "success");
    header("Location: dashboard.php"); exit;
  }

  if ($amount > $remaining) {
    $pdo->rollBack();
    unset($_SESSION['maya_pending']);
    flash_set("Donation amount cannot exceed the remaining goal amount of ₱" . number_format($remaining, 0) . ".", "error");
    header("Location: campaigns.php?view=$cid"); exit;
  }

  // Insert donation
  $pdo->prepare("
    INSERT INTO donations (donor_id, campaign_id, amount, message, pay_method, is_anonymous)
    VALUES (?, ?, ?, ?, 'maya', ?)
  ")->execute([$uid, $cid, $amount, 'Maya Sandbox payment — ref: ' . $ref, $is_anon]);

  $newRaised = $raisedAmount + $amount;
  $newStatus = ($newRaised >= $goalAmount) ? 'Completed' : 'Approved';

  // Update raised amount and close campaign if the goal has been reached
  $completedAt = ($newStatus === 'Completed') ? date('Y-m-d H:i:s') : null;
  $pdo->prepare("UPDATE campaigns SET raised_amount = ?, status = ?, completed_at = COALESCE(completed_at, ?) WHERE id = ?")
      ->execute([$newRaised, $newStatus, $completedAt, $cid]);

  $ownerId = (int)$campRow['user_id'];
  notify_user($ownerId, 'donation', 'New donation received', 'Someone donated ₱' . number_format($amount, 0) . ' to "' . $campRow['title'] . '".', 'campaigns.php?view=' . $cid);
  if ($newStatus === 'Completed') {
    notify_user($ownerId, 'donation', 'Campaign goal reached', 'Your campaign "' . $campRow['title'] . '" is now completed.', 'campaigns.php?view=' . $cid);
  }

  $pdo->commit();
  unset($_SESSION['maya_pending']);

  $doneMsg = ($newStatus === 'Completed') ? ' The campaign goal has been reached and the campaign is now completed.' : '';
  flash_set('💚 Maya payment successful! Your donation of ₱' . number_format($amount, 0) . ' to "' . $campRow['title'] . '" has been recorded. Thank you!' . $doneMsg, 'success');
  header("Location: dashboard.php"); exit;

} catch (Exception $e) {
  $pdo->rollBack();
  unset($_SESSION['maya_pending']);
  error_log("BayanihanHub maya_return DB error: " . $e->getMessage());
  flash_set("Payment was received but could not be recorded: " . $e->getMessage() . ". Please contact support with ref: $ref", "error");
  header("Location: dashboard.php"); exit;
}
