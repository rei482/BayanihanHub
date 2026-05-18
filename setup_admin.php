<?php
/**
 * BayanihanHub v3 — Admin Setup Script
 *
 * Run this ONCE after deploying to create/fix the admin account.
 * Then DELETE this file for security.
 *
 * Usage: http://yourdomain.com/bayanihanHub/setup_admin.php
 */
require_once __DIR__ . "/config.php";

// Security: only allow from localhost OR if no admin exists yet
$r = $pdo->query("SELECT COUNT(*) c FROM users WHERE role='admin'")->fetch();
$adminExists = $r ? (int)$r['c'] : 0;
$fromLocal   = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', 'localhost']);

if ($adminExists && !$fromLocal) {
  die("⛔ Admin already exists. Delete this file. Access denied remotely.");
}

$adminEmail = 'admin@gmail.com';
$adminPass  = 'Admin.123';
$adminHash  = password_hash($adminPass, PASSWORD_BCRYPT);

// Upsert admin
$existing = $pdo->prepare("SELECT id FROM users WHERE email=?");
$existing->execute([$adminEmail]);
$row = $existing->fetch();

if ($row) {
  // Update existing admin password and role
  $pdo->prepare("UPDATE users SET password_hash=?, role='admin', email_verified=1, verification_status='approved' WHERE email=?")
      ->execute([$adminHash, $adminEmail]);
  echo "<p>✅ Admin account updated with fresh password hash.</p>";
} else {
  // Insert new admin
  $pdo->prepare("INSERT INTO users (first_name,last_name,full_name,email,password_hash,role,email_verified,verification_status) VALUES ('System','Admin','System Admin',?,?,'admin',1,'approved')")
      ->execute([$adminEmail, $adminHash]);
  echo "<p>✅ Admin account created.</p>";
}

// Verify it works
$test = $pdo->prepare("SELECT * FROM users WHERE email=?");
$test->execute([$adminEmail]);
$admin = $test->fetch();

echo "<pre>";
echo "Email:  " . htmlspecialchars($admin['email']) . "\n";
echo "Role:   " . $admin['role'] . "\n";
echo "Verify: " . (password_verify($adminPass, $admin['password_hash']) ? '✅ Password hash is correct' : '❌ Hash mismatch!') . "\n";
echo "Status: " . $admin['verification_status'] . "\n";
echo "</pre>";
echo "<p><strong>Login with:</strong> admin@gmail.com / Admin.123</p>";
echo "<p style='color:red'><strong>⚠️ DELETE THIS FILE after use!</strong></p>";
echo "<p><a href='login.php'>→ Go to Login</a></p>";
?>
