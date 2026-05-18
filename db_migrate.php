<?php
/**
 * BayanihanHub v3 — Database Migration
 *
 * Run this if you upgraded from v2 and registration is failing.
 * It adds missing columns to your existing database without data loss.
 *
 * Usage: http://localhost/bayanihanHub/db_migrate.php
 * Delete after running.
 */
require_once __DIR__ . "/config.php";

// Only allow from localhost
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', 'localhost'])) {
  die("⛔ Only accessible from localhost. Delete this file when done.");
}

echo "<h2>BayanihanHub DB Migration</h2><pre>";

$migrations = [
  // [table, column, full definition]
  ['users', 'otp_attempts',        "TINYINT(1) NOT NULL DEFAULT 0"],
  ['users', 'verification_status', "ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'"],
  ['users', 'face_encoding',       "TEXT DEFAULT NULL"],
  ['users', 'otp_code',            "VARCHAR(10) DEFAULT NULL"],
  ['users', 'otp_expiry',          "DATETIME DEFAULT NULL"],
  ['users', 'face_image_path',     "VARCHAR(255) DEFAULT NULL"],
  ['users', 'id_image_path',       "VARCHAR(255) DEFAULT NULL"],
  ['users', 'id_type',             "ENUM('student_id','birth_cert','national_id','drivers_license') DEFAULT NULL"],
];

foreach ($migrations as [$table, $col, $def]) {
  $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$col'")->fetch();
  if ($exists) {
    echo "✅ $table.$col — already exists, skipped\n";
  } else {
    try {
      $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
      echo "✅ $table.$col — ADDED\n";
    } catch (Exception $e) {
      echo "❌ $table.$col — ERROR: " . $e->getMessage() . "\n";
    }
  }
}

// Also fix role column if it still has old ENUM values
echo "\nChecking role column...\n";
try {
  $col = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'role'")->fetch();
  if ($col && str_contains($col['Type'], "'user'")) {
    $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('resident','donor','admin') NOT NULL DEFAULT 'donor'");
    echo "✅ role column updated to resident/donor/admin enum\n";
    // Rename old 'user' role values to 'donor'
    $updated = $pdo->exec("UPDATE users SET role='donor' WHERE role NOT IN ('resident','donor','admin')");
    echo "✅ $updated rows with old role='user' updated to 'donor'\n";
  } else {
    echo "✅ role column already correct\n";
  }
} catch (Exception $e) {
  echo "❌ role update error: " . $e->getMessage() . "\n";
}

echo "\n<b>Done.</b> <a href='login.php'>Go to login</a>\n";
echo "</pre>";
echo "<p style='color:red'><b>⚠️ DELETE this file after running!</b></p>";
?>
