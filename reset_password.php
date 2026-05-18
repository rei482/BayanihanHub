<?php
$title = "Reset Password";
require_once __DIR__ . "/config.php";
if (is_logged_in()) { header("Location: dashboard.php"); exit; }

$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$errors = [];
$success = '';
$user = null;

// Debug: Log token validation attempts
error_log("Reset attempt - Token received: " . substr($token, 0, 8) . "... (length: " . strlen($token) . ")");

if (!$token) {
  $errors[] = "No reset token provided.";
  error_log("Reset token validation failed: No token");
} elseif (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
  $errors[] = "Invalid reset token format.";
  error_log("Reset token validation failed: Invalid format. Token: " . $token);
} else {
  $tokenHash = hash('sha256', $token);
  error_log("Reset token hash generated. Looking up in database...");
  
  // Use UNIX_TIMESTAMP for more reliable time comparison
  $stmt = $pdo->prepare("SELECT id, email, reset_token_expiry FROM users WHERE reset_token_hash=? AND reset_token_expiry > UTC_TIMESTAMP() LIMIT 1");
  $stmt->execute([$tokenHash]);
  $user = $stmt->fetch();
  
  if (!$user) {
    // Check if token exists but expired
    $checkExpired = $pdo->prepare("SELECT id, email, reset_token_expiry FROM users WHERE reset_token_hash=? LIMIT 1");
    $checkExpired->execute([$tokenHash]);
    $expiredUser = $checkExpired->fetch();
    
    if ($expiredUser) {
      error_log("Reset token found but expired. Expiry was: " . $expiredUser['reset_token_expiry']);
      $errors[] = "This reset link has expired. Please request a new one.";
    } else {
      error_log("Reset token not found in database");
      $errors[] = "This reset link is invalid. Please request a new one.";
    }
  } else {
    error_log("Reset token validated successfully for user: " . $user['email']);
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
  verify_csrf();
  $password = $_POST['password'] ?? '';
  $confirm = $_POST['confirm_password'] ?? '';

  if (strlen($password) < 8) {
    $errors[] = "Password must be at least 8 characters.";
  } elseif ($password !== $confirm) {
    $errors[] = "Passwords do not match.";
  } else {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    // Immediately invalidate the token after use to prevent reuse
    $upd = $pdo->prepare("UPDATE users SET password_hash=?, reset_token_hash=NULL, reset_token_expiry=NULL WHERE id=?");
    $upd->execute([$hash, (int)$user['id']]);
    error_log("Password reset successful for user: " . $user['email']);
    flash_set("Password reset successful. You can now log in.", "success");
    header("Location: login.php"); exit;
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password – BayanihanHub</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0} body{font-family:'Inter',sans-serif;background:#0d1b2a;min-height:100vh;color:#fff;display:flex;flex-direction:column}    /* Page body */
    .page-body{flex:1;display:flex;align-items:center;justify-content:center;padding:48px 20px}.card{width:100%;max-width:440px;background:#162032;border:1px solid rgba(255,255,255,.09);border-radius:18px;padding:44px 40px 36px;box-shadow:0 20px 60px rgba(0,0,0,.45)}.card-icon{text-align:center;font-size:44px;margin-bottom:14px}.card-title{font-family:'Playfair Display',serif;font-size:26px;text-align:center;margin-bottom:6px}.card-sub{text-align:center;font-size:13px;color:rgba(255,255,255,.45);margin-bottom:30px}.flash{padding:11px 14px;border-radius:10px;font-size:13px;margin-bottom:18px;line-height:1.5}.flash.error{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.28);color:#fca5a5}.form-group{margin-bottom:18px}.form-group label{display:block;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:rgba(255,255,255,.5);margin-bottom:8px}.input{width:100%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.11);border-radius:10px;color:#fff;font-size:14px;padding:13px 16px;outline:none}.input:focus{border-color:#eab308;box-shadow:0 0 0 3px rgba(234,179,8,.14)}.btn-submit{width:100%;padding:14px;margin-top:10px;background:#eab308;color:#0d1b2a;font-size:15px;font-weight:700;border:none;border-radius:50px;cursor:pointer}.divider{height:1px;background:rgba(255,255,255,.07);margin:24px 0 20px}.card-footer{text-align:center;font-size:13px;color:rgba(255,255,255,.42)}.card-footer a{color:#eab308;font-weight:700;text-decoration:none}@media(max-width:500px){.nav{padding:0 16px}.card{padding:36px 24px 28px}.nav-links a{padding:8px 10px}}
  </style>
</head>
<?php require_once __DIR__ . "/partials/header.php"; ?>

<div class="page-body">
  <div class="card">
    <div class="card-icon">🔑</div>
    <h2 class="card-title">Reset Password</h2>
    <p class="card-sub">Create a new password for your account.</p>
    <?php if ($errors): ?><div class="flash error">❌ <?= h($errors[0]) ?></div><?php endif; ?>
    <?php if ($user): ?><form method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="token" value="<?= h($token) ?>">
      <div class="form-group">
        <label>New Password</label>
        <input class="input" type="password" name="password" required minlength="8" placeholder="At least 8 characters">
      </div>
      <div class="form-group">
        <label>Confirm Password</label>
        <input class="input" type="password" name="confirm_password" required minlength="8" placeholder="Repeat password">
      </div>
      <button class="btn-submit" type="submit">Update Password</button>
    </form><?php endif; ?>
    <div class="divider"></div>
    <div class="card-footer"><a href="login.php">Back to Log In</a></div>
  </div>
</div>
</main>
</body>
</html>

