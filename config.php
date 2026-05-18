<?php
// ================================================================
//  BayanihanHub v3 — Config
// ================================================================

// ── DATABASE ──────────────────────────────────────────────────
$DB_HOST = "localhost";
$DB_NAME = "bayanihanhub";
$DB_USER = "root";
$DB_PASS = "";          // ← change if your MySQL has a password

try {
  $pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER, $DB_PASS,
    [PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
     PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
  );
} catch (Exception $e) {
  http_response_code(500);
  die("Database connection failed. Check config.php.<br><small>" . htmlspecialchars($e->getMessage()) . "</small>");
}

if (session_status() === PHP_SESSION_NONE) {
  // XAMPP can sometimes fail to write sessions to C:\xampp\tmp because of permissions.
  // Use a local writable session folder as a safe fallback before starting the session.
  $sessionDir = __DIR__ . DIRECTORY_SEPARATOR . 'sessions';
  if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0755, true);
  }
  if (is_dir($sessionDir) && is_writable($sessionDir)) {
    ini_set('session.save_path', $sessionDir);
  }

  // Prevent raw PHP warnings from breaking the page if the system temp folder is locked.
  if (!@session_start()) {
    $fallbackDir = __DIR__ . DIRECTORY_SEPARATOR . 'sessions_fallback';
    if (!is_dir($fallbackDir)) {
      @mkdir($fallbackDir, 0755, true);
    }
    if (is_dir($fallbackDir) && is_writable($fallbackDir)) {
      ini_set('session.save_path', $fallbackDir);
      @session_start();
    }
  }
}

// ================================================================
//  AUTO-MIGRATION
//  Safely add columns that may be missing if the DB was created
//  with an older version of init_db.sql.
//  Safe to run on every request — ALTER TABLE only fires if needed.
// ================================================================
(function() use ($pdo) {
  $migrations = [
    // [table, column, definition]
    ['users',     'otp_attempts',        "TINYINT(1) NOT NULL DEFAULT 0 AFTER otp_expiry"],
    ['users',     'verification_status', "ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER role"],
    ['users',     'face_encoding',       "TEXT DEFAULT NULL AFTER face_image_path"],
    ['users',     'suffix',              "VARCHAR(20) NOT NULL DEFAULT '' AFTER middle_name"],
    ['users',     'otp_code',            "VARCHAR(10) DEFAULT NULL"],
    ['users',     'otp_expiry',          "DATETIME DEFAULT NULL"],
    ['users',     'reset_token_hash',   "VARCHAR(255) DEFAULT NULL"],
    ['users',     'reset_token_expiry', "DATETIME DEFAULT NULL"],
    ['donations', 'is_anonymous',        "TINYINT(1) NOT NULL DEFAULT 0 AFTER pay_method"],
  ];
  foreach ($migrations as [$table, $col, $def]) {
    try {
      // Check if column exists
      $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$col'")->fetch();
      if (!$exists) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
        error_log("BayanihanHub migration: added $table.$col");
      }
    } catch (Exception $e) {
      // Non-fatal — log and continue
      error_log("BayanihanHub migration warning ($table.$col): " . $e->getMessage());
    }
  }
})();

// Ensure campaign status supports Completed for goal-reached campaigns.
try {
  $col = $pdo->query("SHOW COLUMNS FROM `campaigns` LIKE 'status'")->fetch();
  if ($col && isset($col['Type']) && stripos($col['Type'], 'Completed') === false) {
    $pdo->exec("ALTER TABLE `campaigns` MODIFY COLUMN `status` ENUM('Pending','Approved','Rejected','Completed') NOT NULL DEFAULT 'Pending'");
    error_log("BayanihanHub migration: updated campaigns.status enum with Completed");
  }
} catch (Exception $e) {
  error_log("BayanihanHub migration warning (campaigns.status Completed): " . $e->getMessage());
}


// ── FEATURE MIGRATIONS: notifications, moderation, attachments ──
(function() use ($pdo) {
  $migrations = [
    ['users', 'rejection_reason', "TEXT DEFAULT NULL"],
    ['users', 'rejected_at', "DATETIME DEFAULT NULL"],
    ['users', 'verification_retry_available_at', "DATETIME DEFAULT NULL"],
    ['users', 'suspension_until', "DATETIME DEFAULT NULL"],
    ['users', 'suspended_reason', "TEXT DEFAULT NULL"],
    ['users', 'warning_count', "INT NOT NULL DEFAULT 0"],
    ['users', 'last_warning', "TEXT DEFAULT NULL"],
    ['users', 'admin_notes', "TEXT DEFAULT NULL"],
    ['users', 'profile_image_path', "VARCHAR(255) DEFAULT NULL"],
    ['campaigns', 'completed_at', "DATETIME DEFAULT NULL"],
    ['messages', 'attachment_path', "VARCHAR(255) DEFAULT NULL"],
    ['messages', 'attachment_name', "VARCHAR(255) DEFAULT NULL"],
    ['messages', 'attachment_type', "VARCHAR(40) DEFAULT NULL"],
    ['notifications', 'reference_type', "VARCHAR(80) DEFAULT NULL"],
    ['notifications', 'reference_id', "INT DEFAULT NULL"],
  ];
  foreach ($migrations as [$table, $col, $def]) {
    try {
      $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$col'")->fetch();
      if (!$exists) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
    } catch (Exception $e) { error_log("BayanihanHub feature migration warning ($table.$col): " . $e->getMessage()); }
  }

  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
      id INT NOT NULL AUTO_INCREMENT,
      user_id INT NOT NULL,
      type VARCHAR(60) NOT NULL DEFAULT 'info',
      title VARCHAR(160) NOT NULL,
      body TEXT DEFAULT NULL,
      link VARCHAR(255) DEFAULT NULL,
      reference_type VARCHAR(80) DEFAULT NULL,
      reference_id INT DEFAULT NULL,
      is_read TINYINT(1) NOT NULL DEFAULT 0,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      INDEX idx_notifications_user_read (user_id, is_read),
      CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  } catch (Exception $e) { error_log('BayanihanHub migration warning (notifications): ' . $e->getMessage()); }

  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS moderation_logs (
      id INT NOT NULL AUTO_INCREMENT,
      admin_id INT DEFAULT NULL,
      user_id INT DEFAULT NULL,
      action VARCHAR(80) NOT NULL,
      notes TEXT DEFAULT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      INDEX idx_moderation_user (user_id),
      CONSTRAINT fk_moderation_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
      CONSTRAINT fk_moderation_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  } catch (Exception $e) { error_log('BayanihanHub migration warning (moderation_logs): ' . $e->getMessage()); }

  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS verification_history (
      id INT NOT NULL AUTO_INCREMENT,
      user_id INT NOT NULL,
      admin_id INT DEFAULT NULL,
      status VARCHAR(30) NOT NULL,
      notes TEXT DEFAULT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      INDEX idx_verification_user (user_id),
      CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      CONSTRAINT fk_verification_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  } catch (Exception $e) { error_log('BayanihanHub migration warning (verification_history): ' . $e->getMessage()); }
})();

// ── AUTH HELPERS ──────────────────────────────────────────────
function is_logged_in(): bool   { return isset($_SESSION['user']); }
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function current_role(): string { return $_SESSION['user']['role'] ?? ''; }

function require_login(): void {
  if (!is_logged_in()) { header("Location: login.php"); exit; }
  global $pdo;
  $uid = (int)($_SESSION['user']['id'] ?? 0);
  if ($uid > 0) {
    try {
      $stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
      $stmt->execute([$uid]);
      $fresh = $stmt->fetch();
      if (!$fresh) { session_destroy(); header("Location: login.php"); exit; }
      $_SESSION['user'] = $fresh;
      if (!empty($fresh['suspension_until']) && strtotime($fresh['suspension_until']) > time() && ($fresh['role'] ?? '') !== 'admin') {
        $reason = trim((string)($fresh['suspended_reason'] ?? ''));
        session_destroy();
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        flash_set('Your account has been suspended by admin.' . ($reason ? ' Reason: ' . $reason : ''), 'error');
        header("Location: login.php"); exit;
      }
    } catch (Exception $e) { error_log('BayanihanHub require_login warning: ' . $e->getMessage()); }
  }
}
function require_admin(): void {
  require_login();
  if (current_role() !== 'admin') { http_response_code(403); echo "403 Forbidden"; exit; }
}
function is_admin(): bool { return current_role() === 'admin'; }

// ── UTILITIES ─────────────────────────────────────────────────
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function clean_notification_link(?string $link): string {
  $link = trim((string)$link);
  if ($link === '') return '';
  if (preg_match('/^(https?:)?\/\//i', $link)) return '';
  if (str_contains($link, "\0")) return '';
  return $link;
}

function is_ajax(): bool {
  return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function csrf_token(): string {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}
function verify_csrf(): void {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = $_POST['csrf'] ?? '';
    if (!$t || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
      http_response_code(400); die("Bad Request (CSRF)");
    }
  }
}

/**
 * flash_set — stores a flash message.
 * $html = true means the message may contain safe HTML (e.g. <strong>).
 */
function flash_set(string $msg, string $type = "info", bool $html = false): void {
  $_SESSION['flash'] = ['msg' => $msg, 'type' => $type, 'html' => $html];
}
function flash_get(): ?array {
  $f = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);
  return $f;
}

function ensure_upload_dirs(): void {
  foreach ([__DIR__ . "/uploads", __DIR__ . "/uploads/faces", __DIR__ . "/uploads/docs", __DIR__ . "/uploads/messages", __DIR__ . "/uploads/profiles"] as $d)
    if (!is_dir($d)) mkdir($d, 0755, true);
}
ensure_upload_dirs();

// ── OTP HELPERS ───────────────────────────────────────────────
function generate_otp(): string {
  return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

// ================================================================
//  EMAIL / OTP SENDING
// ================================================================
require_once __DIR__ . '/mail_config.php';

/**
 * Send OTP email via PHPMailer + SMTP.
 *
 * Returns:
 *   ['sent' => true]                         — email delivered
 *   ['sent' => false, 'error' => 'message']  — sending failed or not configured
 */
function send_otp_email(string $to, string $otp): array {
  if (!MAIL_ENABLED) {
    return ['sent' => false, 'error' => 'SMTP email is disabled. Configure mail_config.php first.'];
  }

  $base = __DIR__ . '/phpmailer/src/';
  foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
    if (!file_exists($base . $file)) {
      $msg = 'PHPMailer is incomplete. Missing: ' . $file;
      error_log('BayanihanHub: ' . $msg);
      return ['sent' => false, 'error' => $msg];
    }
  }

  require_once $base . 'Exception.php';
  require_once $base . 'PHPMailer.php';
  require_once $base . 'SMTP.php';

  $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

  try {
    // SMTP transport
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->Port       = MAIL_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->SMTPDebug  = 0;

    if (MAIL_ENCRYPTION === 'ssl') {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    } else {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }

    // Sender / recipient
    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    if (defined('MAIL_REPLY_TO') && MAIL_REPLY_TO !== '') {
      $mail->addReplyTo(MAIL_REPLY_TO, defined('MAIL_REPLY_TO_NAME') ? MAIL_REPLY_TO_NAME : '');
    }
    $mail->addAddress($to);

    // Message
    $mail->isHTML(true);
    $mail->Subject = 'Your BayanihanHub Verification Code';
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $mail->Body = '
      <div style="font-family:Arial,sans-serif;color:#222;line-height:1.6">
        <p>Hello,</p>
        <p>Your BayanihanHub email verification code is:</p>
        <div style="font-size:28px;font-weight:bold;letter-spacing:6px;margin:16px 0;color:#2563eb">' . $safeOtp . '</div>
        <p>This code expires in 5 minutes.</p>
        <p>Do not share this code with anyone.</p>
        <p>If you did not request this, you can safely ignore this email.</p>
        <p style="margin-top:24px">— BayanihanHub</p>
      </div>';
    $mail->AltBody =
      "Hello,\n\n" .
      "Your BayanihanHub email verification code is: $otp\n\n" .
      "This code expires in 5 minutes.\n" .
      "Do not share this code with anyone.\n\n" .
      "If you did not request this, you can safely ignore this email.\n\n" .
      "— BayanihanHub";

    $mail->send();
    return ['sent' => true];
  } catch (\PHPMailer\PHPMailer\Exception $e) {
    $err = $mail->ErrorInfo ?: $e->getMessage();
    error_log('BayanihanHub mail error: ' . $err);
    return ['sent' => false, 'error' => $err];
  }
}


/**
 * Send password reset email via PHPMailer + SMTP.
 * Uses the same SMTP configuration as OTP sending.
 */
function send_password_reset_email(string $to, string $resetLink): array {
  if (!MAIL_ENABLED) {
    return ['sent' => false, 'error' => 'SMTP email is disabled. Configure mail_config.php first.'];
  }

  $base = __DIR__ . '/phpmailer/src/';
  foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
    if (!file_exists($base . $file)) {
      $msg = 'PHPMailer is incomplete. Missing: ' . $file;
      error_log('BayanihanHub: ' . $msg);
      return ['sent' => false, 'error' => $msg];
    }
  }

  require_once $base . 'Exception.php';
  require_once $base . 'PHPMailer.php';
  require_once $base . 'SMTP.php';

  $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

  try {
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->Port       = MAIL_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->SMTPDebug  = 0;

    if (MAIL_ENCRYPTION === 'ssl') {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    } else {
      $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }

    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    if (defined('MAIL_REPLY_TO') && MAIL_REPLY_TO !== '') {
      $mail->addReplyTo(MAIL_REPLY_TO, defined('MAIL_REPLY_TO_NAME') ? MAIL_REPLY_TO_NAME : '');
    }
    $mail->addAddress($to);

    $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
    $mail->isHTML(true);
    $mail->Subject = 'Reset Your BayanihanHub Password';
    $mail->Body = '
      <div style="font-family:Arial,sans-serif;color:#222;line-height:1.6">
        <p>Hello,</p>
        <p>We received a request to reset your BayanihanHub password.</p>
        <p><a href="' . $safeLink . '" style="display:inline-block;background:#f0b429;color:#0d1b2a;padding:12px 20px;border-radius:999px;text-decoration:none;font-weight:bold">Reset Password</a></p>
        <p>This link expires in 30 minutes and can only be used once.</p>
        <p>If you did not request this, you can safely ignore this email.</p>
        <p style="margin-top:24px">— BayanihanHub</p>
      </div>';
    $mail->AltBody =
      "Hello,\n\n" .
      "We received a request to reset your BayanihanHub password.\n\n" .
      "Open this link to reset your password:\n$resetLink\n\n" .
      "This link expires in 30 minutes and can only be used once.\n\n" .
      "If you did not request this, you can safely ignore this email.\n\n" .
      "— BayanihanHub";

    $mail->send();
    return ['sent' => true];
  } catch (\PHPMailer\PHPMailer\Exception $e) {
    $err = $mail->ErrorInfo ?: $e->getMessage();
    error_log('BayanihanHub password reset mail error: ' . $err);
    return ['sent' => false, 'error' => $err];
  }
}

function app_base_url(): string {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
  return $scheme . '://' . $host . ($dir ? $dir : '');
}


// ── NOTIFICATION / MODERATION HELPERS ──────────────────────────
function notification_table_has_columns(array $columns): bool {
  static $cache = [];
  global $pdo;
  $cacheKey = implode('|', $columns);
  if (array_key_exists($cacheKey, $cache)) {
    return $cache[$cacheKey];
  }
  try {
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $stmt = $pdo->prepare("SHOW COLUMNS FROM notifications WHERE Field IN ($placeholders)");
    $stmt->execute($columns);
    $found = $stmt->fetchAll();
    $cache[$cacheKey] = count($found) === count($columns);
    return $cache[$cacheKey];
  } catch (Exception $e) {
    error_log('BayanihanHub notification schema check failed: ' . $e->getMessage());
    return false;
  }
}

function notify_user(int $userId, string $type, string $title, string $body = '', string $link = '', ?string $referenceType = null, ?int $referenceId = null): void {
  global $pdo;
  $type = trim($type) !== '' ? trim($type) : 'info';
  $title = trim($title) !== '' ? trim($title) : 'Notification';
  $body = trim((string)$body);
  $link = trim((string)$link);
  if (preg_match('/^(https?:)?\/\//i', $link) || str_contains($link, "\0")) {
    $link = '';
  }

  try {
    if (notification_table_has_columns(['reference_type', 'reference_id'])) {
      $stmt = $pdo->prepare("INSERT INTO notifications (user_id,type,title,body,link,reference_type,reference_id) VALUES (?,?,?,?,?,?,?)");
      $stmt->execute([$userId, $type, $title, $body, $link, $referenceType, $referenceId]);
    } else {
      $stmt = $pdo->prepare("INSERT INTO notifications (user_id,type,title,body,link) VALUES (?,?,?,?,?)");
      $stmt->execute([$userId, $type, $title, $body, $link]);
    }
  } catch (Exception $e) {
    error_log('BayanihanHub notification error: ' . $e->getMessage());
  }
}

function log_moderation(string $action, ?int $userId = null, string $notes = ''): void {
  global $pdo;
  $adminId = (int)($_SESSION['user']['id'] ?? 0) ?: null;
  try {
    $stmt = $pdo->prepare("INSERT INTO moderation_logs (admin_id,user_id,action,notes) VALUES (?,?,?,?)");
    $stmt->execute([$adminId, $userId, $action, $notes]);
  } catch (Exception $e) { error_log('BayanihanHub moderation log error: ' . $e->getMessage()); }
}

function safe_upload(array $file, string $folder, array $allowedMime, int $maxBytes = 10485760): array {
  if (empty($file['name'])) return ['ok' => false, 'error' => 'No file uploaded.'];
  if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'Upload failed.'];
  if (($file['size'] ?? 0) > $maxBytes) return ['ok' => false, 'error' => 'File is too large.'];
  $tmp = $file['tmp_name'] ?? '';
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mime = $finfo->file($tmp) ?: '';
  if (!in_array($mime, $allowedMime, true)) return ['ok' => false, 'error' => 'File type is not allowed.'];
  $extMap = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','video/mp4'=>'mp4','video/webm'=>'webm','video/quicktime'=>'mov','application/pdf'=>'pdf'];
  $ext = $extMap[$mime] ?? strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
  $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file['name']));
  $fname = $folder . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
  $dir = __DIR__ . '/uploads/' . $folder;
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $dest = $dir . '/' . $fname;
  if (!move_uploaded_file($tmp, $dest)) return ['ok' => false, 'error' => 'Could not save uploaded file.'];
  return ['ok' => true, 'path' => 'uploads/' . $folder . '/' . $fname, 'name' => $safeName, 'mime' => $mime];
}

// ── MAYA SETTINGS (sandbox) ───────────────────────────────────
$MAYA_PUBLIC_KEY = "pk-Z0OSzLvIcOI2UIvDhdTGVVfRSSeiGStnceqwUE7n0Ah";
$MAYA_SECRET_KEY = "sk-X8qolYjy62kIzEbr0QRK1h4b4KDVHaNcwMYk39jInSl";
$APP_BASE_URL    = "http://localhost/bayanihanHub";
