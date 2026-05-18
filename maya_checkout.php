<?php
/**
 * BayanihanHub v3 — Maya Sandbox Checkout
 *
 * Called directly from donate.php via require_once.
 * At this point require_login() and verify_csrf() have already
 * run in donate.php, and $cid / $amount are already set.
 *
 * FIX: Removed duplicate require_login() / verify_csrf() calls.
 * FIX: $APP_BASE_URL now auto-detected from server if not set,
 *      so it always matches the actual folder name (case-sensitive).
 */

// $cid and $amount are passed in from donate.php scope
// $pdo, $_SESSION, $APP_BASE_URL all available via config.php (already loaded)

// ── Auto-detect base URL from server if APP_BASE_URL seems wrong ──
// This prevents the "Not Found" error caused by wrong case in folder name
$detectedBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
  . '://' . $_SERVER['HTTP_HOST']
  . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

// Use detected URL (always correct) instead of the hardcoded one
$baseUrl = $detectedBase;

$uid        = (int)$_SESSION['user']['id'];
$requestRef = "BH-" . $cid . "-" . $uid . "-" . time();

// Verify campaign still exists and is approved
$stmt = $pdo->prepare("SELECT c.*, u.full_name AS owner_name FROM campaigns c JOIN users u ON u.id=c.user_id WHERE c.id=? AND c.status='Approved'");
$stmt->execute([$cid]);
$camp = $stmt->fetch();

if (!$camp) {
  flash_set("Campaign not found or not approved.", "error");
  header("Location: campaigns.php"); exit;
}

// Build Maya Checkout payload
$payload = [
  "totalAmount" => [
    "value"    => round($amount, 2),
    "currency" => "PHP"
  ],
  "buyer" => [
    "firstName" => $_SESSION['user']['first_name'] ?? $_SESSION['user']['full_name'] ?? 'Donor',
    "contact"   => [
      "email" => $_SESSION['user']['email']
    ]
  ],
  "items" => [[
    "name"        => "Donation: " . mb_substr($camp['title'], 0, 60),
    "quantity"    => 1,
    "totalAmount" => [
      "value"    => round($amount, 2),
      "currency" => "PHP"
    ]
  ]],
  "requestReferenceNumber" => $requestRef,
  "redirectUrl" => [
    "success" => $baseUrl . "/maya_return.php?result=success&cid=" . $cid . "&ref=" . urlencode($requestRef),
    "failure" => $baseUrl . "/maya_return.php?result=failure&cid=" . $cid . "&ref=" . urlencode($requestRef),
    "cancel"  => $baseUrl . "/maya_return.php?result=cancel&cid="  . $cid . "&ref=" . urlencode($requestRef),
  ],
  "metadata" => [
    "campaign_id" => $cid,
    "donor_id"    => $uid
  ]
];

// Save to session BEFORE hitting Maya API (so return page can verify)
$_SESSION['maya_pending'] = [
  "campaign_id"  => $cid,
  "amount"       => $amount,
  "request_ref"  => $requestRef,
  "donor_id"     => $uid,
  "is_anonymous" => $is_anon ?? 0,
  "message"      => $msg ?? '',
];

// Call Maya Sandbox API
$endpoint = "https://pg-sandbox.paymaya.com/checkout/v1/checkouts";

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_HTTPHEADER     => [
    "Content-Type: application/json",
    "Authorization: Basic " . base64_encode($MAYA_PUBLIC_KEY . ":")
  ],
  CURLOPT_POSTFIELDS     => json_encode($payload),
  CURLOPT_TIMEOUT        => 30,
]);

$res  = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($res === false || $err) {
  flash_set("Maya connection failed: $err. Try instant payment instead.", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

if ($http < 200 || $http >= 300) {
  $decoded = json_decode($res, true);
  $detail  = $decoded['message'] ?? $res;
  flash_set("Maya checkout error (HTTP $http): $detail", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

$data       = json_decode($res, true);
$redirect   = $data['redirectUrl']  ?? null;
$checkoutId = $data['checkoutId']   ?? null;

if (!$redirect || !$checkoutId) {
  flash_set("Maya returned an unexpected response. Please use instant payment.", "error");
  header("Location: campaigns.php?view=$cid"); exit;
}

// Store checkout ID in session
$_SESSION['maya_pending']['checkout_id'] = $checkoutId;

// Redirect user to Maya payment page
header("Location: " . $redirect);
exit;
