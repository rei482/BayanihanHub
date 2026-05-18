<?php
$title = "Log In";
require_once __DIR__ . "/config.php";
if (is_logged_in()) { header("Location: dashboard.php"); exit; }

$flash = flash_get();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';
  if (!$email || !$pass) $errors[] = "Email and password are required.";
  if (!$errors) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email=?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($pass, $user['password_hash'])) {
      $errors[] = "Invalid email or password.";
    } elseif (!$user['email_verified']) {
      $errors[] = "Please verify your email before logging in.";
    } elseif (!empty($user['suspension_until']) && strtotime($user['suspension_until']) > time() && ($user['role'] ?? '') !== 'admin') {
      $reason = trim((string)($user['suspended_reason'] ?? ''));
      $errors[] = "Your account has been suspended by admin." . ($reason ? " Reason: " . h($reason) : "");
    } else {
      $_SESSION['user'] = $user;
      flash_set("Welcome back, " . $user['first_name'] . "! 👋", "success");
      header("Location: dashboard.php"); exit;
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Log In – BayanihanHub</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Inter', sans-serif;
      background: #0d1b2a;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      color: #fff;
    }    /* Page body */
    .page-body {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 48px 20px;
    }

    /* Card */
    .card {
      width: 100%;
      max-width: 440px;
      background: #162032;
      border: 1px solid rgba(255,255,255,.09);
      border-radius: 18px;
      padding: 44px 40px 36px;
      box-shadow: 0 20px 60px rgba(0,0,0,.45);
    }

    .card-icon {
      text-align: center;
      font-size: 44px;
      margin-bottom: 14px;
    }

    .card-title {
      font-family: 'Playfair Display', serif;
      font-size: 26px;
      font-weight: 700;
      text-align: center;
      color: #fff;
      margin-bottom: 6px;
    }

    .card-sub {
      text-align: center;
      font-size: 13px;
      color: rgba(255,255,255,.4);
      margin-bottom: 30px;
    }

    /* Flash */
    .flash {
      padding: 11px 14px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 18px;
      display: flex;
      align-items: flex-start;
      gap: 8px;
      line-height: 1.5;
    }
    .flash.error { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.28); color: #fca5a5; }
    .flash.success { background: rgba(34,197,94,.12); border: 1px solid rgba(34,197,94,.28); color: #bbf7d0; }
    .flash.warn  { background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.28); color: #fde68a; }
    .flash.info  { background: rgba(234,179,8,.07); border: 1px solid rgba(234,179,8,.2); color: rgba(255,255,255,.5); font-size: 12px; margin-top: 4px; }

    /* Form */
    .form-group { margin-bottom: 18px; }

    .form-group label {
      display: block;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .1em;
      text-transform: uppercase;
      color: rgba(255,255,255,.5);
      margin-bottom: 8px;
    }

    .input-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }

    .input-icon {
      position: absolute;
      left: 13px;
      font-size: 14px;
      opacity: .55;
      pointer-events: none;
    }

    .input {
      width: 100%;
      background: rgba(255,255,255,.06);
      border: 1px solid rgba(255,255,255,.11);
      border-radius: 10px;
      color: #fff;
      font-size: 14px;
      font-family: 'Inter', sans-serif;
      padding: 13px 16px 13px 40px;
      outline: none;
      transition: border-color .2s, box-shadow .2s;
    }
    .input::placeholder { color: rgba(255,255,255,.22); }
    .input:focus {
      border-color: #eab308;
      box-shadow: 0 0 0 3px rgba(234,179,8,.14);
    }

    .pw-wrap { position: relative; }
    .pw-wrap .input { padding-left: 16px; }

    .pw-toggle {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      background: none;
      border: none;
      cursor: pointer;
      font-size: 16px;
      opacity: .4;
      transition: opacity .2s;
      line-height: 1;
      padding: 4px;
      color: #fff;
    }
    .pw-toggle:hover { opacity: .85; }

    /* Submit */
    .btn-submit {
      width: 100%;
      padding: 14px;
      margin-top: 10px;
      background: #eab308;
      color: #0d1b2a;
      font-size: 15px;
      font-weight: 700;
      font-family: 'Inter', sans-serif;
      border: none;
      border-radius: 50px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: background .2s, transform .15s, box-shadow .2s;
      box-shadow: 0 4px 18px rgba(234,179,8,.28);
    }
    .btn-submit:hover { background: #fbbf24; transform: translateY(-1px); box-shadow: 0 6px 26px rgba(234,179,8,.4); }
    .btn-submit:active { transform: translateY(0); }
    .btn-submit.loading { opacity: .7; pointer-events: none; }

    .spinner {
      display: none;
      width: 15px; height: 15px;
      border: 2px solid rgba(13,27,42,.3);
      border-top-color: #0d1b2a;
      border-radius: 50%;
      animation: spin .6s linear infinite;
    }
    .loading .spinner { display: inline-block; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* Divider */
    .divider {
      height: 1px;
      background: rgba(255,255,255,.07);
      margin: 24px 0 20px;
    }

    /* Footer */
    .card-footer {
      text-align: center;
      font-size: 13px;
      color: rgba(255,255,255,.38);
    }
    .card-footer a { color: #eab308; font-weight: 700; text-decoration: none; }
    .card-footer a:hover { text-decoration: underline; }

    @media (max-width: 500px) {
      .card { padding: 36px 24px 28px; }
    }
  </style>
</head>
<body>
<?php require_once __DIR__ . "/partials/navbar.php"; ?>

<!-- Centered login card -->
<div class="page-body">
  <div class="card">
    <div class="card-icon">🤝</div>
    <h2 class="card-title">Welcome Back</h2>
    <p class="card-sub">Log in to your BayanihanHub account</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash['type']) ?>"><?= $flash['html'] ? $flash['msg'] : h($flash['msg']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="flash error">&#10060; <?= h($errors[0]) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

      <div class="form-group">
        <label>Email Address</label>
        <div class="input-wrap">
          <span class="input-icon">📧</span>
          <input class="input" type="email" name="email"
            value="<?= h($_POST['email'] ?? '') ?>"
            placeholder="you@email.com" required autofocus>
        </div>
      </div>

      <div class="form-group">
        <label>Password</label>
        <div class="pw-wrap">
          <input class="input" type="password" id="passInput" name="password"
            placeholder="Your password" required>
          <button type="button" class="pw-toggle" onclick="togglePw(this)" tabindex="-1" aria-label="Show password"></button>
        </div>
      </div>

      <div style="text-align:right;margin-top:-6px;margin-bottom:10px;">
        <a href="forgot_password.php" style="font-size:13px;color:#eab308;font-weight:700;text-decoration:none;">Forgot Password?</a>
      </div>

      <button class="btn-submit" type="submit" onclick="this.classList.add('loading')">
        Log In <span class="spinner"></span>
      </button>
    </form>

    <div class="divider"></div>

    <div class="card-footer">
      Don't have an account? <a href="register.php">Register here</a>
    </div>

  </div>
</div>

<script>
function togglePw(btn) {
  const el = document.getElementById('passInput');
  const show = el.type === 'password';
  el.type = show ? 'text' : 'password';
  btn.classList.toggle('visible', show);
  btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}
</script>

</body>
</html>

