<?php
/**
 * PASSWORD RESET TEST UTILITY
 * 
 * USE: Visit http://localhost/bayanihanhub/test_reset_token.php
 * 
 * This script helps you verify:
 * 1. Token generation works
 * 2. Token hashing is consistent
 * 3. Database can store/retrieve tokens
 * 4. Expiry calculation works
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . "/config.php";

if (!is_admin()) {
  die("❌ This tool is for admins only. Log in as admin first.");
}

echo "<h1>🔧 Password Reset Test Utility</h1>";
echo "<p style='color:gray'>This page helps debug password reset issues.</p>";
echo "<hr>";

// ────────────────────────────────────────────────────────────────
// TEST 1: Token Generation
// ────────────────────────────────────────────────────────────────
echo "<h2>Test 1: Token Generation</h2>";
$testToken = bin2hex(random_bytes(32));
$testHash = hash('sha256', $testToken);
echo "<p><strong>Generated Token:</strong> <code>" . substr($testToken, 0, 16) . "..." . substr($testToken, -16) . "</code></p>";
echo "<p><strong>Token Length:</strong> " . strlen($testToken) . " chars (should be 64)</p>";
echo "<p><strong>Token Hash:</strong> <code>" . substr($testHash, 0, 16) . "..." . substr($testHash, -16) . "</code></p>";
echo "<p><strong>Hash Length:</strong> " . strlen($testHash) . " chars (should be 64)</p>";

// Verify regex validation
$regexMatch = preg_match('/^[a-f0-9]{64}$/i', $testToken);
echo "<p><strong>Regex Match:</strong> " . ($regexMatch ? "✅ PASS" : "❌ FAIL") . "</p>";
echo "<hr>";

// ────────────────────────────────────────────────────────────────
// TEST 2: Database Storage
// ────────────────────────────────────────────────────────────────
echo "<h2>Test 2: Database Storage</h2>";

if ($_POST['test_email'] ?? '') {
  $testEmail = filter_var($_POST['test_email'], FILTER_VALIDATE_EMAIL);
  if (!$testEmail) {
    echo "<p style='color:red'>❌ Invalid email format</p>";
  } else {
    // Check if user exists
    $check = $pdo->prepare("SELECT id FROM users WHERE email=?");
    $check->execute([$testEmail]);
    $user = $check->fetch();
    
    if (!$user) {
      echo "<p style='color:red'>❌ User not found: " . h($testEmail) . "</p>";
    } else {
      // Store test token
      $testToken2 = bin2hex(random_bytes(32));
      $testHash2 = hash('sha256', $testToken2);
      $testExpiry = date('Y-m-d H:i:s', time() + 1800);
      
      $update = $pdo->prepare("UPDATE users SET reset_token_hash=?, reset_token_expiry=? WHERE email=?");
      $update->execute([$testHash2, $testExpiry, $testEmail]);
      
      echo "<p style='color:green'>✅ Test token stored for: " . h($testEmail) . "</p>";
      echo "<p><strong>Test Token:</strong> <code>" . substr($testToken2, 0, 20) . "...</code></p>";
      echo "<p><strong>Token Hash:</strong> <code>" . $testHash2 . "</code></p>";
      echo "<p><strong>Expiry:</strong> " . $testExpiry . "</p>";
      
      // Retrieve it back
      $retrieve = $pdo->prepare("SELECT reset_token_hash, reset_token_expiry FROM users WHERE email=?");
      $retrieve->execute([$testEmail]);
      $stored = $retrieve->fetch();
      
      if ($stored['reset_token_hash'] === $testHash2) {
        echo "<p style='color:green'>✅ Token retrieved correctly from database</p>";
      } else {
        echo "<p style='color:red'>❌ Token mismatch! Database value: " . $stored['reset_token_hash'] . "</p>";
      }
      
      // Test expiry query
      $expCheck = $pdo->prepare("SELECT email FROM users WHERE email=? AND reset_token_hash=? AND reset_token_expiry > UTC_TIMESTAMP()");
      $expCheck->execute([$testEmail, $testHash2]);
      $validToken = $expCheck->fetch();
      
      if ($validToken) {
        echo "<p style='color:green'>✅ Expiry check PASSED (token is valid)</p>";
      } else {
        echo "<p style='color:red'>❌ Expiry check FAILED (token considered expired)</p>";
      }
      
      // Clear test data
      $clear = $pdo->prepare("UPDATE users SET reset_token_hash=NULL, reset_token_expiry=NULL WHERE email=?");
      $clear->execute([$testEmail]);
    }
  }
}

echo "<form method='post' style='margin:20px 0;'>";
echo "<label>Test Email: <input type='email' name='test_email' placeholder='test@email.com' required></label>";
echo " <button type='submit'>🔍 Test This Email</button>";
echo "</form>";
echo "<hr>";

// ────────────────────────────────────────────────────────────────
// TEST 3: Email Configuration
// ────────────────────────────────────────────────────────────────
echo "<h2>Test 3: Email Configuration</h2>";
echo "<table border='1' cellpadding='8' style='font-family:monospace;'>";
echo "<tr><th>Setting</th><th>Value</th><th>Status</th></tr>";

$checks = [
  'MAIL_ENABLED' => [MAIL_ENABLED ? '✅ Yes' : '❌ No', !MAIL_ENABLED ? '⚠️ Emails disabled' : '✅ OK'],
  'MAIL_HOST' => [MAIL_HOST ?? 'Not set', (MAIL_HOST ? '✅ OK' : '❌ Missing')],
  'MAIL_PORT' => [MAIL_PORT ?? 'Not set', (MAIL_PORT ? '✅ OK' : '❌ Missing')],
  'MAIL_USERNAME' => [substr(MAIL_USERNAME ?? '', 0, 10) . (strlen(MAIL_USERNAME ?? '') > 10 ? '...' : ''), (MAIL_USERNAME ? '✅ OK' : '❌ Missing')],
  'MAIL_ENCRYPTION' => [MAIL_ENCRYPTION ?? 'Not set', (MAIL_ENCRYPTION ? '✅ OK' : '❌ Missing')],
];

foreach ($checks as $key => [$value, $status]) {
  echo "<tr><td><strong>$key</strong></td><td>$value</td><td>$status</td></tr>";
}
echo "</table>";
echo "<hr>";

// ────────────────────────────────────────────────────────────────
// TEST 4: Database Columns
// ────────────────────────────────────────────────────────────────
echo "<h2>Test 4: Database Schema</h2>";

$columns = ['reset_token_hash', 'reset_token_expiry'];
foreach ($columns as $col) {
  try {
    $result = $pdo->query("SHOW COLUMNS FROM users LIKE '$col'")->fetch();
    if ($result) {
      echo "<p style='color:green'>✅ Column <code>$col</code> exists</p>";
      echo "<p style='font-size:0.9em;color:gray'>Type: " . $result['Type'] . "</p>";
    } else {
      echo "<p style='color:red'>❌ Column <code>$col</code> NOT FOUND</p>";
    }
  } catch (Exception $e) {
    echo "<p style='color:red'>❌ Error checking column: " . $e->getMessage() . "</p>";
  }
}
echo "<hr>";

// ────────────────────────────────────────────────────────────────
// TEST 5: Sample Reset URL
// ────────────────────────────────────────────────────────────────
echo "<h2>Test 5: Sample Reset URL</h2>";
$sampleToken = 'a1b2c3d4e5f6' . str_repeat('0', 52);
$sampleUrl = app_base_url() . '/reset_password.php?token=' . urlencode($sampleToken);
echo "<p><strong>App Base URL:</strong> <code>" . app_base_url() . "</code></p>";
echo "<p><strong>Sample Reset URL:</strong></p>";
echo "<p><code style='word-break:break-all;'>" . h($sampleUrl) . "</code></p>";
echo "<hr>";

echo "<p style='color:gray;margin-top:40px;'>";
echo "✨ All tests complete. If all show ✅, the password reset system should work.<br>";
echo "If you see ❌, address those issues and test again.";
echo "</p>";
?>
