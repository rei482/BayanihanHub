<?php
$title = "Forgot Password";
require_once __DIR__ . "/config.php";
if (is_logged_in()) { header("Location: dashboard.php"); exit; }

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $email = trim($_POST['email'] ?? '');

  if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address.";
  } else {
    $stmt = $pdo->prepare("SELECT id, email, first_name FROM users WHERE email=? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Always show a neutral success message so attackers cannot check if an email exists.
    $success = "If that email is registered, a password reset link has been sent.";

    if ($user) {
      // Generate a secure 64-character hex token (32 random bytes)
      $token = bin2hex(random_bytes(32));
      $tokenHash = hash('sha256', $token);
      
      // Set expiry to 30 minutes from now (using UTC for consistency)
      $expiry = date('Y-m-d H:i:s', time() + 1800);
      
      error_log("Password reset token generated for user: " . $user['email'] . " - Expiry: " . $expiry);

      $upd = $pdo->prepare("UPDATE users SET reset_token_hash=?, reset_token_expiry=? WHERE id=?");
      $upd->execute([$tokenHash, $expiry, (int)$user['id']]);

      $resetLink = app_base_url() . "/reset_password.php?token=" . urlencode($token);
      $sent = send_password_reset_email($user['email'], $resetLink);
      if (!$sent['sent']) {
        error_log("BayanihanHub password reset failed for {$user['email']}: " . ($sent['error'] ?? 'unknown'));
        // Keep neutral display, but let user try again.
        $errors[] = "We could not send the reset email right now. Please try again later.";
        $success = '';
      } else {
        error_log("Password reset email sent successfully to: " . $user['email']);
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password – BayanihanHub</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family:'Inter',sans-serif; background:#0d1b2a; min-height:100vh; color:#fff; display:flex; flex-direction:column; }    /* Page body */
    .page-body { flex:1; display:flex; align-items:center; justify-content:center; padding:48px 20px; }
    .card { width:100%; max-width:440px; background:#162032; border:1px solid rgba(255,255,255,.09); border-radius:18px; padding:44px 40px 36px; box-shadow:0 20px 60px rgba(0,0,0,.45); }
    .card-icon { text-align:center; font-size:44px; margin-bottom:14px; }
    .card-title { font-family:'Playfair Display',serif; font-size:26px; text-align:center; color:#fff; margin-bottom:6px; }
    .card-sub { text-align:center; font-size:13px; color:rgba(255,255,255,.45); margin-bottom:30px; }
    .flash { padding:11px 14px; border-radius:10px; font-size:13px; margin-bottom:18px; line-height:1.5; }
    .flash.error { background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.28); color:#fca5a5; }
    .flash.success { background:rgba(34,197,94,.12); border:1px solid rgba(34,197,94,.28); color:#86efac; }
    .form-group { margin-bottom:18px; }
    .form-group label { display:block; font-size:11px; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:rgba(255,255,255,.5); margin-bottom:8px; }
    .input { width:100%; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.11); border-radius:10px; color:#fff; font-size:14px; padding:13px 16px; outline:none; }
    .input:focus { border-color:#eab308; box-shadow:0 0 0 3px rgba(234,179,8,.14); }
    .btn-submit { width:100%; padding:14px; margin-top:10px; background:#eab308; color:#0d1b2a; font-size:15px; font-weight:700; border:none; border-radius:50px; cursor:pointer; }
    .btn-submit:hover { background:#fbbf24; }
    .divider { height:1px; background:rgba(255,255,255,.07); margin:24px 0 20px; }
    .card-footer { text-align:center; font-size:13px; color:rgba(255,255,255,.42); }
    .card-footer a { color:#eab308; font-weight:700; text-decoration:none; }
    @media(max-width:500px){.nav{padding:0 16px}.card{padding:36px 24px 28px}.nav-links a{padding:8px 10px}}
  </style>
</head>
<?php require_once __DIR__ . "/partials/header.php"; ?>

<div class="page-body">
  <div class="card">
    <div class="card-icon">🔐</div>
    <h2 class="card-title">Forgot Password</h2>
    <p class="card-sub">Enter your email and we’ll send a secure reset link.</p>
    <?php if ($errors): ?><div class="flash error">❌ <?= h($errors[0]) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="flash success">✅ <?= h($success) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <div class="form-group">
        <label>Email Address</label>
        <input class="input" type="email" name="email" value="<?= h($_POST['email'] ?? '') ?>" placeholder="you@email.com" required autofocus>
      </div>
      <button class="btn-submit" type="submit">Send Reset Link</button>
    </form>
    <div class="divider"></div>
    <div class="card-footer"><a href="login.php">Back to Log In</a></div>
  </div>
</div>
</main>
</body>
</html>

