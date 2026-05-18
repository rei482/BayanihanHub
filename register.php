<?php
/**
 * BayanihanHub — Combined Registration
 * Merges: polished HTML/CSS frontend (register.html) + full PHP backend (register_v3.php)
 *
 * FLOW:
 *   Donor:    Step1(validate+INSERT+OTP) → Step2(verify OTP) → Step3(ID upload) → Step4(face capture) → login
 *   Resident: Step1 → Step2 → Step3(ID upload) → Step4(face capture) → login
 *
 * Both roles go through the SAME 4-step verification flow.
 */
$title = "Register — BayanihanHub";
require_once __DIR__ . "/config.php";
$current_page = basename($_SERVER['PHP_SELF']);
if (is_logged_in()) { header("Location: dashboard.php"); exit; }

$step   = (int)($_POST['step'] ?? $_GET['step'] ?? 1);
$errors = [];

/* ── OTP flash helper ───────────────────────────────────── */
function show_otp_flash(string $email, string $otp, array $result): void {
  if ($result['sent'] ?? false) {
    flash_set("📧 Verification code sent to <strong>$email</strong>. Check your inbox (and spam folder).", "success", true);
  } elseif ($result['demo'] ?? false) {
    flash_set("📧 <strong>Demo mode</strong> — no email sent. Your OTP is: <strong style='font-size:1.25em;letter-spacing:4px;color:#1a6b3c'>$otp</strong>", "info", true);
  } else {
    $err = htmlspecialchars($result['error'] ?? 'unknown error');
    flash_set("⚠️ Email could not be sent ($err). Your OTP is: <strong>$otp</strong> — copy it now.", "warn", true);
  }
}

/* ================================================================
   STEP 1 — Validate → INSERT → OTP → Redirect
================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 1) {
  verify_csrf();

  $first  = trim($_POST['first_name']   ?? '');
  $middle = trim($_POST['middle_name']  ?? '');
  $last   = trim($_POST['last_name']    ?? '');
  $suffix = trim($_POST['suffix']       ?? '');
  $email  = strtolower(trim($_POST['email'] ?? ''));
  $phone  = trim($_POST['phone']        ?? '');
  $street = trim($_POST['street']       ?? '');
  $house  = trim($_POST['house_number'] ?? '');
  $block  = trim($_POST['block']        ?? '');
  $lot    = trim($_POST['lot']          ?? '');
  $unit   = trim($_POST['unit']         ?? '');
  $brgy   = trim($_POST['barangay']     ?? '');
  $role   = trim($_POST['account_type'] ?? '');
  $pass   = $_POST['password']  ?? '';
  $pass2  = $_POST['password2'] ?? '';

  // Build full address string
  $addrParts = array_filter([$house, $block ? "Blk $block" : '', $lot ? "Lot $lot" : '', $unit ? "Unit $unit" : '', $street]);
  $addr = implode(', ', $addrParts);

  // ── Validate ──────────────────────────────────────────────
  if (!$first || !$last)
    $errors[] = "First and last name are required.";
  if ($first && preg_match('/[0-9]/', $first . $middle . $last))
    $errors[] = "Names must not contain numbers.";
  if (!filter_var($email, FILTER_VALIDATE_EMAIL))
    $errors[] = "Invalid email address.";
  // Phone: stored as 9XXXXXXXXX (10 digits), displayed as +63 9XX...
  if (!$phone || !preg_match('/^9\d{9}$/', $phone))
    $errors[] = "Mobile number is required. Enter a valid number starting with 9 (e.g. 9123456789).";
  if (!in_array($role, ['resident','donor']))
    $errors[] = "Please select an account type.";
  if ($role === 'resident') {
    if ($brgy !== 'Sta. Lucia')
      $errors[] = "Resident accounts require Barangay Sta. Lucia address.";
    if (!$street)
      $errors[] = "Street is required for residents.";
    if (!$house)
      $errors[] = "House number is required for residents.";
  }
  if ($house !== '' && !preg_match('/^\d+$/', $house))
    $errors[] = "House number must contain digits only.";
  if (strlen($pass) < 8)
    $errors[] = "Password must be at least 8 characters.";
  if (!preg_match('/[A-Z]/', $pass))
    $errors[] = "Password needs at least one uppercase letter.";
  if (!preg_match('/[0-9]/', $pass))
    $errors[] = "Password needs at least one number.";
  if (!preg_match('/[^A-Za-z0-9]/', $pass))
    $errors[] = "Password needs at least one special character (e.g. ! @ #).";
  if ($pass !== $pass2)
    $errors[] = "Passwords do not match.";
  if (empty($_POST['terms']))
    $errors[] = "You must agree to the Terms of Service to continue.";

  // ── Check duplicate email ──────────────────────────────────
  if (!$errors) {
    $dup = $pdo->prepare("SELECT id, email_verified, role FROM users WHERE email = ?");
    $dup->execute([$email]);
    $existing = $dup->fetch();

    if ($existing) {
      if (!$existing['email_verified']) {
        $otp = generate_otp();
        $exp = date('Y-m-d H:i:s', time() + 300);
        $pdo->prepare("UPDATE users SET otp_code = ?, otp_expiry = ?, otp_attempts = 0 WHERE id = ?")
            ->execute([$otp, $exp, (int)$existing['id']]);
        $_SESSION['reg_uid']   = (int)$existing['id'];
        $_SESSION['reg_email'] = $email;
        $_SESSION['reg_role']  = $existing['role'];
        $result = send_otp_email($email, $otp);
        show_otp_flash($email, $otp, $result);
        header("Location: register.php?step=2"); exit;
      } else {
        $errors[] = "This email is already registered. <a href='login.php' style='color:inherit;font-weight:700;text-decoration:underline'>Log in instead?</a>";
      }
    }
  }

  // ── INSERT new user ────────────────────────────────────────
  if (!$errors) {
    $full    = trim($first . ' ' . ($middle ? $middle . ' ' : '') . $last . ($suffix ? ' ' . $suffix : ''));
    $hash    = password_hash($pass, PASSWORD_BCRYPT);
    $otp     = generate_otp();
    $exp     = date('Y-m-d H:i:s', time() + 300);
    $vStatus = 'pending';

    try {
      $pdo->prepare("
        INSERT INTO users
          (first_name, middle_name, suffix, last_name, full_name,
           email, phone, address, barangay,
           password_hash, role,
           email_verified, verification_status,
           otp_code, otp_expiry, otp_attempts)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 0)
      ")->execute([
        $first, $middle, $suffix, $last, $full,
        $email, $phone, $addr, $brgy,
        $hash, $role,
        $vStatus,
        $otp, $exp,
      ]);

      $newId = (int)$pdo->lastInsertId();
      $_SESSION['reg_uid']   = $newId;
      $_SESSION['reg_email'] = $email;
      $_SESSION['reg_role']  = $role;

      $result = send_otp_email($email, $otp);
      show_otp_flash($email, $otp, $result);
      header("Location: register.php?step=2"); exit;

    } catch (Exception $e) {
      error_log("BayanihanHub register INSERT error: " . $e->getMessage());
      if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), '1062')) {
        $errors[] = "This email is already registered. <a href='login.php' style='color:inherit;font-weight:700;text-decoration:underline'>Log in instead?</a>";
      } else {
        $errors[] = "Registration error: " . h($e->getMessage());
      }
    }
  }
}

/* ================================================================
   STEP 2 — OTP Verification
================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 2) {
  verify_csrf();
  $uid  = (int)($_SESSION['reg_uid']   ?? 0);
  $role = (string)($_SESSION['reg_role'] ?? 'donor');

  if (!$uid) {
    flash_set("Session expired. Please register again.", "error");
    header("Location: register.php?step=1"); exit;
  }

  $entered = preg_replace('/\D/', '', implode('', (array)($_POST['otp'] ?? [])));
  $row = $pdo->prepare("SELECT otp_code, otp_expiry, otp_attempts, email_verified FROM users WHERE id = ?");
  $row->execute([$uid]);
  $row = $row->fetch();

  if (!$row) {
    $errors[] = "Account not found. Please start registration again.";
  } elseif ((int)$row['otp_attempts'] >= 5) {
    $errors[] = "Too many incorrect attempts. Please request a new code below.";
  } elseif (!$row['otp_code']) {
    $errors[] = "No active OTP found. Please request a new code.";
  } elseif ($entered !== (string)$row['otp_code']) {
    $pdo->prepare("UPDATE users SET otp_attempts = otp_attempts + 1 WHERE id = ?")->execute([$uid]);
    $remaining = max(0, 4 - (int)$row['otp_attempts']);
    $errors[] = "Incorrect code. $remaining attempt" . ($remaining !== 1 ? 's' : '') . " remaining.";
  } elseif (strtotime($row['otp_expiry']) < time()) {
    $errors[] = "Code has expired. Click 'Resend OTP' below to get a new one.";
  }

  if (!$errors) {
    $pdo->prepare("UPDATE users SET email_verified = 1, otp_code = NULL, otp_expiry = NULL, otp_attempts = 0 WHERE id = ?")
        ->execute([$uid]);
    // Both donor and resident proceed to Step 3 (ID upload)
    header("Location: register.php?step=3"); exit;
  }
}

/* ================================================================
   STEP 3 — ID Upload (both roles)
================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 3) {
  verify_csrf();
  $uid = (int)($_SESSION['reg_uid'] ?? 0);
  if (!$uid) { flash_set("Session expired. Please register again.", "error"); header("Location: register.php?step=1"); exit; }

  $id_type = $_POST['id_type'] ?? '';
  if (!in_array($id_type, ['school_id','psa','national_id','drivers_license']))
    $errors[] = "Please select a valid ID type.";

  $id_path = null;
  if (!empty($_FILES['id_image']['name'])) {
    if ($_FILES['id_image']['error'] !== UPLOAD_ERR_OK) {
      $errors[] = "Upload failed (error code " . $_FILES['id_image']['error'] . ").";
    } else {
      $ext = strtolower(pathinfo($_FILES['id_image']['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg','jpeg','png','webp','pdf']))
        $errors[] = "ID must be a JPG, PNG, or PDF file.";
      elseif ($_FILES['id_image']['size'] > 5 * 1024 * 1024)
        $errors[] = "File too large (max 5MB).";
      else {
        $fname = "id_" . bin2hex(random_bytes(8)) . ".$ext";
        $dest  = __DIR__ . "/uploads/docs/$fname";
        if (!move_uploaded_file($_FILES['id_image']['tmp_name'], $dest))
          $errors[] = "Could not save file. Check that uploads/docs/ folder is writable.";
        else
          $id_path = "uploads/docs/$fname";
      }
    }
  } else {
    $errors[] = "Please upload your ID document.";
  }

  if (!$errors) {
    $pdo->prepare("UPDATE users SET id_type = ?, id_image_path = ? WHERE id = ?")
        ->execute([$id_type, $id_path, $uid]);
    header("Location: register.php?step=4"); exit;
  }
}

/* ================================================================
   STEP 4 — Face Capture (both roles)
================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 4) {
  verify_csrf();
  $uid = (int)($_SESSION['reg_uid'] ?? 0);
  if (!$uid) { flash_set("Session expired. Please register again.", "error"); header("Location: register.php?step=1"); exit; }

  $face_data = $_POST['face_data'] ?? '';
  $face_path = null;

  if ($face_data && preg_match('/^data:image\/(jpeg|png|webp);base64,/', $face_data)) {
    $img_data = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $face_data));
    if ($img_data && strlen($img_data) > 500) {
      $fname = "face_" . bin2hex(random_bytes(8)) . ".jpg";
      $dest  = __DIR__ . "/uploads/faces/$fname";
      if (file_put_contents($dest, $img_data) !== false)
        $face_path = "uploads/faces/$fname";
      else
        $errors[] = "Could not save photo. Check that uploads/faces/ folder is writable.";
    } else {
      $errors[] = "Face image data appears invalid. Please retake the photo.";
    }
  } else {
    $errors[] = "Please capture your face photo using the live camera.";
  }

  if (!$errors) {
    $regRole = $_SESSION['reg_role'] ?? 'resident';
    $status = $regRole === 'donor' ? 'approved' : 'pending';
    $pdo->prepare("UPDATE users SET face_image_path = ?, verification_status = ? WHERE id = ?")
        ->execute([$face_path, $status, $uid]);

    if ($regRole !== 'donor') {
      // Notify all admin accounts that a new user registration is pending review.
      $adminIds = $pdo->query("SELECT id FROM users WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN);
      foreach ($adminIds as $adminId) {
        notify_user(
          (int)$adminId,
          'admin',
          'New registration pending verification',
          'A new account has completed registration and is awaiting admin review.',
          'admin/users.php?filter=pending',
          'user_registration',
          $uid
        );
      }
    }

    $_SESSION['reg_complete'] = true;
    $_SESSION['reg_complete_role'] = $regRole;
    unset($_SESSION['reg_uid'], $_SESSION['reg_email'], $_SESSION['reg_role'], $_SESSION['otp_resent_at']);
    header("Location: register.php?step=5"); exit;
  }
}

/* ================================================================
   RESEND OTP
================================================================ */
if (isset($_GET['resend']) && $step === 2) {
  $uid   = (int)($_SESSION['reg_uid']   ?? 0);
  $email = (string)($_SESSION['reg_email'] ?? '');

  if (!$uid || !$email) {
    flash_set("Session expired. Please register again.", "error");
    header("Location: register.php?step=1"); exit;
  }

  if (time() - (int)($_SESSION['otp_resent_at'] ?? 0) < 30) {
    flash_set("⏳ Please wait 30 seconds before requesting another code.", "warn");
    header("Location: register.php?step=2"); exit;
  }

  $otp = generate_otp();
  $exp = date('Y-m-d H:i:s', time() + 300);
  $pdo->prepare("UPDATE users SET otp_code = ?, otp_expiry = ?, otp_attempts = 0 WHERE id = ?")
      ->execute([$otp, $exp, $uid]);
  $_SESSION['otp_resent_at'] = time();

  $result = send_otp_email($email, $otp);
  show_otp_flash($email, $otp, $result);
  header("Location: register.php?step=2"); exit;
}

/* ================================================================
   VIEW VARIABLES
================================================================ */
$regRole  = (string)($_SESSION['reg_role']  ?? '');
$regEmail = (string)($_SESSION['reg_email'] ?? '');
$regCompleteRole = (string)($_SESSION['reg_complete_role'] ?? '');
$stepLabels = [1 => 'Your Info', 2 => 'Verify Email', 3 => 'Upload ID', 4 => 'Face Photo'];
$showRegistrationComplete = false;
if ($step === 5) {
  if (empty($_SESSION['reg_complete'])) {
    header("Location: register.php?step=1"); exit;
  }
  $showRegistrationComplete = true;
  unset($_SESSION['reg_complete'], $_SESSION['reg_complete_role']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($title) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --navy-900: #0D1535; --navy-800: #111D46; --navy-700: #1C2B5E;
  --navy-600: #243270; --navy-500: #2E4090; --navy-400: #3D52B0;
  --navy-300: #6B80CC; --navy-200: #B0BCEB; --navy-100: #DDE2F5; --navy-50: #F0F2FA;
  --gold: #F5C518; --gold-light: #F9D669; --white: #FFFFFF;
  --text-main: #0D1535; --text-muted: #5A6585;
  --border: rgba(28,43,94,0.12);
  --err: #B91C1C; --err-bg: #FEE8E8; --err-border: #FCA5A5;
  --green: #16a34a;
}
body { font-family: 'DM Sans', sans-serif; min-height: 100vh; background: var(--navy-900); }

/* ── NAVBAR ── */
.site-nav {
  position: fixed; top: 0; left: 0; right: 0; z-index: 100;
  padding: 0 40px; height: 64px;
  display: flex; align-items: center; justify-content: space-between;
  background: #0d1b2a;
  border-bottom: 1px solid rgba(255,255,255,0.08);
}
.nav-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }
.nav-brand-icon {
  width: 42px; height: 42px; background: #eab308; border-radius: 50%;
  display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;
}
.nav-brand-text { font-family: 'DM Sans', sans-serif; font-weight: 700; font-size: 17px; color: #fff; line-height: 1.1; }
.nav-brand-text span { color: #eab308; }
.nav-brand-sub { font-size: 9px; letter-spacing: .14em; text-transform: uppercase; color: rgba(255,255,255,.4); margin-top: 2px; }

  /* ════════════════════ HEADER ════════════════════ */
  .header {
    position: sticky; top: 0; z-index: 100;
    background: linear-gradient(90deg, #060d1c 0%, #0a1529 60%, #0d1a35 100%);
    border-bottom: 1px solid rgba(240,180,41,0.12);
    box-shadow: 0 4px 32px rgba(0,0,0,0.55), 0 1px 0 rgba(240,180,41,0.08);
    padding: 0 52px;
    height: 72px;
    display: flex; align-items: center; justify-content: space-between;
  }
  /* Logo */
  .logo-wrap {
    display: flex; align-items: center; gap: 14px;
    text-decoration: none;
    flex-shrink: 0;
  }
  .logo-img {
    width: 50px; height: 50px;
    border-radius: 50%;
    object-fit: contain;
    border: none;
    background: transparent;
    flex-shrink: 0;
    transition: opacity 0.2s;
    filter: brightness(1.2) saturate(0.8) drop-shadow(0 0 2px rgba(0,0,0,0.1));
    mix-blend-mode: screen;
  }
  .logo-wrap:hover .logo-img { opacity: 0.95; }
  .logo-text { display: flex; flex-direction: column; line-height: 1.2; }
  .logo-name {
    font-family: 'Playfair Display', serif;
    font-size: 1.22rem; font-weight: 800;
    color: var(--white); letter-spacing: -0.01em;
  }
  .logo-name span { color: var(--gold); }
  .logo-sub {
    font-size: 0.65rem; color: rgba(200,211,238,0.65);
    letter-spacing: 0.08em; text-transform: uppercase; font-weight: 400;
    margin-top: 1px;
  }
  /* Nav */
  nav { display: flex; align-items: center; gap: 4px; }
  .nav-link {
    font-size: 0.87rem; font-weight: 500;
    color: rgba(255,255,255,0.65);
    text-decoration: none; padding: 8px 18px;
    border-radius: 50px;
    transition: color 0.2s, background 0.2s;
    letter-spacing: 0.01em;
  }
  .nav-link:hover { color: #fff; background: rgba(255,255,255,0.08); }
  .nav-link.active { color: var(--gold); background: rgba(240,180,41,0.1); }
  .btn-login {
    font-size: 0.87rem; font-weight: 700;
    color: var(--navy);
    background: var(--gold);
    padding: 9px 26px; border-radius: 50px;
    text-decoration: none; border: none; cursor: pointer;
    transition: background 0.2s, transform 0.15s, box-shadow 0.2s;
    letter-spacing: 0.01em;
    box-shadow: 0 2px 16px rgba(240,180,41,0.35);
    margin-left: 8px;
  }
  .btn-login:hover {
    background: var(--gold-light);
    transform: translateY(-1px);
    box-shadow: 0 6px 24px rgba(240,180,41,0.5);
  }

/* ── HERO SECTION ── */
.hero {
  position: relative;
  min-height: auto;
  display: flex;
  align-items: flex-start;
  overflow: hidden;
  padding-top: 72px;
  padding-bottom: 32px;
}
.hero-bg {
  position: absolute; inset: 0;
  background-image: url('https://images.unsplash.com/photo-1593113598332-cd288d649433?w=1600&auto=format&fit=crop&q=80');
  background-size: cover;
  background-position: center 40%;
  filter: brightness(0.35) saturate(0.7);
  z-index: 0;
  transform: scale(1.03);
}
.hero-overlay {
  position: absolute; inset: 0;
  background:
    linear-gradient(105deg, rgba(6,13,28,0.88) 0%, rgba(8,16,30,0.6) 45%, rgba(8,16,30,0.25) 100%),
    linear-gradient(0deg, rgba(6,13,28,0.6) 0%, transparent 50%);
  z-index: 1;
}
.hero-accent {
  position: absolute; left: 0; top: 10%; bottom: 10%;
  width: 3px;
  background: linear-gradient(to bottom, transparent, var(--gold), transparent);
  z-index: 2;
  opacity: 0.6;
}
.hero-inner {
  position: relative;
  z-index: 3;
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 32px;
  width: 100%;
  display: grid;
  grid-template-columns: minmax(280px, 1fr) minmax(500px, 600px);
  gap: 32px;
  align-items: flex-start;
}
.hero-text { max-width: 620px; }
.hero-eyebrow {
  display: inline-flex; align-items: center; gap: 9px;
  background: rgba(240,180,41,0.12);
  border: 1px solid rgba(240,180,41,0.35);
  color: var(--gold-light);
  font-size: 0.78rem; font-weight: 600;
  padding: 7px 18px; border-radius: 50px;
  margin-bottom: 28px; letter-spacing: 0.05em;
  backdrop-filter: blur(8px);
  text-transform: uppercase;
}
.hero-text h1,
.hero-text h1 .highlight { font-family: 'Playfair Display', serif; }
.hero-text h1 {
  font-size: clamp(2.7rem, 5.5vw, 4.2rem);
  font-weight: 900;
  color: var(--white);
  line-height: 1.08;
  margin-bottom: 24px;
  letter-spacing: -0.025em;
}
.hero-text h1 .highlight {
  color: var(--gold);
  font-style: italic;
}
.hero-sub {
  font-size: 1.06rem; font-weight: 300;
  color: rgba(255,255,255,0.75);
  max-width: 500px;
  line-height: 1.78;
  margin-bottom: 42px;
}
.trust-pills {
  display: flex; flex-wrap: wrap; gap: 10px;
  margin-bottom: 36px;
}
.trust-pill {
  display: inline-flex; align-items: center; gap: 6px;
  background: rgba(255,255,255,0.07);
  border: 1px solid rgba(255,255,255,0.12);
  color: rgba(255,255,255,0.7);
  font-size: 0.75rem; font-weight: 500;
  padding: 5px 14px; border-radius: 50px;
  letter-spacing: 0.02em;
  backdrop-filter: blur(4px);
}
.hero-btns {
  display: flex; gap: 14px; flex-wrap: wrap;
  margin-top: 8px;
}
.btn {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 14px 34px; border-radius: 50px;
  font-size: 0.95rem; font-weight: 700;
  text-decoration: none; cursor: pointer; border: none;
  transition: transform 0.18s, box-shadow 0.18s, background 0.18s;
  letter-spacing: 0.015em;
}
.btn:hover { transform: translateY(-2px); }
.btn-gold {
  background: var(--gold); color: var(--navy-900);
  box-shadow: 0 4px 24px rgba(240,180,41,0.45);
}
.btn-gold:hover {
  background: #f7d451;
  box-shadow: 0 10px 36px rgba(240,180,41,0.6);
}
.btn-outline {
  background: transparent; color: var(--white);
  border: 2px solid rgba(255,255,255,0.45);
}
.btn-outline:hover { background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.8); }
.register-panel { display: flex; justify-content: center; }
.reg-modal-wrap {
  position: relative;
  z-index: 10;
  min-height: auto;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 40px 0 40px;
}
@media(max-width:1024px) {
  .hero-inner { grid-template-columns: 1fr; }
  .hero { min-height: auto; padding-top: 90px; }
  .hero-accent { display: none; }
}
@media(max-width:540px) {
  .hero { padding-top: 90px; }
  .hero-inner { padding: 0 18px; }
  .hero-eyebrow { font-size: 0.72rem; padding: 6px 14px; }
  .btn { width: 100%; justify-content: center; }
  .hero-btns { flex-direction: column; }
}

/* ── BACKGROUND ── */
.reg-page-bg {
  position: fixed; inset: 0; z-index: 0; overflow: hidden;
  background: #0d1b2a;
}
.reg-page-bg::before {
  content: ''; position: absolute; inset: 0;
  background-image: url('https://images.unsplash.com/photo-1593113598332-cd288d649433?w=1600&q=80');
  background-size: cover;
  background-position: center;
  opacity: 0.28;
}
.reg-page-bg::after {
  content: ''; position: absolute; inset: 0;
  background: linear-gradient(
    to right,
    rgba(10,15,30,0.92) 0%,
    rgba(10,15,30,0.75) 45%,
    rgba(10,15,30,0.55) 100%
  );
}

/* ── FLOATING LEFT TEXT ── */
.reg-bg-text { position: fixed; z-index: 6; left: 5%; top: 50%; transform: translateY(-50%); max-width: 440px; pointer-events: none; display: none; }
@media(min-width:1100px){ .reg-bg-text { display: block; } }
.reg-bg-pill {
  display: inline-flex; align-items: center; gap: 8px;
  background: rgba(234,179,8,.15); border: 1px solid rgba(234,179,8,.35);
  color: #eab308; font-size: 11px; font-weight: 700; letter-spacing: .12em;
  text-transform: uppercase; padding: 7px 16px; border-radius: 50px;
  margin-bottom: 28px;
}
.reg-bg-text h1 {
  font-family: 'Playfair Display', serif; font-size: clamp(2.4rem,3.5vw,3.2rem);
  font-weight: 900; color: white; line-height: 1.1; margin-bottom: 20px;
  text-shadow: 0 2px 32px rgba(0,0,0,0.5);
}
.reg-bg-text h1 em { font-style: italic; color: #eab308; }
.reg-bg-text p { color: rgba(255,255,255,0.55); font-size: 0.95rem; line-height: 1.75; max-width: 360px; text-shadow: 0 1px 8px rgba(0,0,0,0.4); margin-bottom: 32px; }
.reg-bg-badges { display: flex; flex-wrap: wrap; gap: 10px; }
.reg-bg-badge {
  display: flex; align-items: center; gap: 6px;
  background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.12);
  border-radius: 50px; padding: 7px 14px; font-size: 12px; font-weight: 500;
  color: rgba(255,255,255,.7);
}
.reg-bg-logo { display: flex; align-items: center; gap: 12px; margin-bottom: 32px; }
.reg-bg-logo-icon { width: 52px; height: 52px; background: var(--gold); border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 26px; }
.reg-bg-logo-name { color: white; font-size: 1.2rem; font-weight: 800; }
.reg-bg-logo-sub { color: rgba(255,255,255,0.4); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.12em; font-weight: 700; }

/* ── MODAL WRAPPER ── */
.reg-modal-wrap { position: relative; z-index: 10; min-height: auto; display: flex; align-items: flex-start; justify-content: center; padding: 48px 16px 32px; }
.reg-modal {
  background: white; border-radius: 20px; width: 100%; max-width: 700px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.04), 0 8px 24px rgba(13,21,53,0.14),
              0 32px 80px rgba(13,21,53,0.38), 0 0 0 1px rgba(255,255,255,0.1);
  overflow: hidden;
  animation: modalIn 0.35s cubic-bezier(0.16,1,0.3,1) both;
}
@keyframes modalIn { from { opacity: 0; transform: translateY(20px) scale(0.98); } to { opacity: 1; transform: none; } }

/* ── MODAL HEADER ── */
.reg-modal-head { padding: 28px 32px 0; }
.reg-modal-title { font-family: 'Playfair Display', serif; font-size: 1.65rem; font-weight: 900; color: var(--navy-900); margin-bottom: 4px; }
.reg-modal-sub { color: var(--text-muted); font-size: 0.875rem; margin-bottom: 20px; }

/* ── STEP PROGRESS BAR ── */
.reg-steps-bar { display: flex; align-items: center; padding: 0 32px 20px; border-bottom: 1px solid var(--navy-100); }
.reg-step-node { display: flex; flex-direction: column; align-items: center; flex: 1; position: relative; }
.reg-step-node:not(:last-child)::after { content: ''; position: absolute; top: 14px; left: 50%; right: -50%; height: 2px; background: var(--navy-100); z-index: 0; }
.reg-step-node.done::after, .reg-step-node.active::after { background: var(--navy-500); }
.reg-step-circle { width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.75rem; font-weight: 800; background: var(--navy-100); color: var(--text-muted); border: 2px solid var(--navy-100); position: relative; z-index: 1; transition: all 0.2s; }
.reg-step-node.active .reg-step-circle { background: var(--navy-700); color: white; border-color: var(--navy-700); }
.reg-step-node.done  .reg-step-circle  { background: var(--navy-500); color: white; border-color: var(--navy-500); }
.reg-step-label { font-size: 0.65rem; font-weight: 600; margin-top: 5px; color: var(--text-muted); text-align: center; white-space: nowrap; }
.reg-step-node.active .reg-step-label { color: var(--navy-700); font-weight: 800; }
.reg-step-node.done  .reg-step-label  { color: var(--navy-500); }

/* ── MODAL BODY ── */
.reg-modal-body { padding: 24px 32px 32px; max-height: calc(100vh - 220px); overflow-y: auto; }
.reg-modal-body::-webkit-scrollbar { width: 4px; }
.reg-modal-body::-webkit-scrollbar-thumb { background: var(--navy-200); border-radius: 4px; }

/* ── FLASH MESSAGES ── */
.flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 0.85rem; display: flex; gap: 8px; align-items: flex-start; line-height: 1.6; }
.flash a { color: inherit; }
.flash.error   { background: var(--err-bg);  color: #7B1212; border: 1px solid var(--err-border); }
.flash.success { background: #E8F0FE;         color: #1C2B5E; border: 1px solid var(--navy-200); }
.flash.warn    { background: #FFFBEB;         color: #7C5B00; border: 1px solid #FDE68A; }
.flash.info    { background: var(--navy-50);  color: var(--navy-700); border: 1px solid var(--navy-200); }
.flash ul { margin: 4px 0 0; padding-left: 18px; }
.flash ul li { margin-bottom: 2px; }

/* ── FORM GROUPS ── */
.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 0.82rem; font-weight: 700; color: var(--navy-800); margin-bottom: 6px; }
.hint { color: var(--text-muted); font-weight: 400; font-size: 0.78rem; }
.req  { color: var(--navy-500); }
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
.divider { border: none; border-top: 1px solid var(--navy-100); margin: 18px 0; }
.section-label { font-size: 0.78rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--navy-400); margin-bottom: 12px; margin-top: 4px; }

/* ── INPUTS ── */
.input {
  width: 100%; padding: 10px 14px;
  border: 1.5px solid var(--navy-100); border-radius: 10px;
  font-size: 0.9rem; color: var(--navy-900); background: var(--navy-50);
  transition: border-color 0.15s, box-shadow 0.15s;
  font-family: inherit;
}
.input:focus { outline: none; border-color: var(--navy-500); box-shadow: 0 0 0 3px rgba(46,64,144,0.12); background: white; }
.input::placeholder { color: var(--navy-200); }
.input.invalid { border-color: var(--err) !important; box-shadow: 0 0 0 3px rgba(185,28,28,0.1) !important; background: #fff8f8 !important; }
select.input { cursor: pointer; }

.input-group { position: relative; }
.input-group .input { padding-left: 38px; }
.input-group .input-icon { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.95rem; pointer-events: none; }

/* ── PHONE ── */
.phone-wrap { position: relative; }
.phone-prefix { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.88rem; font-weight: 700; color: var(--navy-700); pointer-events: none; z-index: 1; }
.phone-wrap .input { padding-left: 46px; letter-spacing: 0.04em; }

/* ── PHONE VALIDATION ── */
.phone-hint { font-size: 0.75rem; color: var(--text-muted); margin-top: 4px; }
.phone-hint.valid   { color: var(--green); }
.phone-hint.invalid { color: var(--err); }

/* ── ROLE CARDS ── */
.role-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 18px; }
.role-card { border: 2px solid var(--navy-100); border-radius: 12px; padding: 14px; cursor: pointer; transition: all 0.18s; background: var(--navy-50); display: flex; align-items: center; gap: 10px; user-select: none; }
.role-card:hover { border-color: var(--navy-300); background: white; }
.role-card.selected { border-color: var(--navy-700); background: white; box-shadow: 0 0 0 3px rgba(28,43,94,0.1); }
.role-card-icon { font-size: 1.5rem; flex-shrink: 0; }
.role-card-text strong { display: block; font-size: 0.85rem; color: var(--navy-900); }
.role-card-text span { font-size: 0.75rem; color: var(--text-muted); }
.role-card-check { margin-left: auto; width: 20px; height: 20px; background: var(--navy-700); color: white; border-radius: 50%; font-size: 0.7rem; font-weight: 800; display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.15s; flex-shrink: 0; }
.role-card.selected .role-card-check { opacity: 1; }
.role-required-notice { font-size: 0.78rem; color: var(--err); text-align: center; margin-top: -8px; margin-bottom: 12px; display: none; }

/* ── PASSWORD ── */
.pw-wrap { position: relative; }
.pw-wrap .input { padding-right: 44px; }
.pw-toggle { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); width: 32px; height: 32px; background: none; border: none; cursor: pointer; color: var(--navy-400); padding: 0; display: flex; align-items: center; justify-content: center; }
.pw-toggle::before { content: ''; display: block; width: 18px; height: 18px; background-repeat: no-repeat; background-position: center; background-size: contain; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z'/%3E%3Ccircle cx='12' cy='12' r='3'/%3E%3C/svg%3E"); }
.pw-toggle.visible::before { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z'/%3E%3Ccircle cx='12' cy='12' r='3'/%3E%3Cpath d='M2 2l20 20'/%3E%3C/svg%3E"); }
input[type="password"] { -webkit-appearance: none !important; appearance: none !important; }
input[type="password"]::-ms-clear,
input[type="password"]::-ms-reveal,
input[type="password"]::-webkit-clear-button,
input[type="password"]::-webkit-textfield-decoration-button,
input[type="password"]::-webkit-password-reveal-button,
input[type="password"]::-webkit-textfield-decoration-container { display: none !important; width: 0 !important; height: 0 !important; }
.pw-strength-bar { height: 4px; background: var(--navy-100); border-radius: 2px; margin-top: 6px; overflow: hidden; }
.pw-strength-fill { height: 100%; width: 0; border-radius: 2px; transition: all 0.3s; }
.pw-reqs { display: flex; gap: 8px; margin-top: 6px; flex-wrap: wrap; }
.pw-req { font-size: 0.7rem; padding: 2px 8px; border-radius: 100px; background: var(--navy-100); color: var(--text-muted); font-weight: 600; transition: all 0.2s; }
.pw-req.met { background: var(--navy-700); color: white; }
.pw-suggestion { font-size: 0.78rem; color: #7C5B00; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 8px; padding: 7px 10px; margin-top: 8px; display: none; }

/* ── TERMS ── */
.terms-box { border: 1.5px solid var(--navy-100); border-radius: 12px; padding: 14px; background: var(--navy-50); margin-bottom: 16px; }
.terms-box.invalid { border-color: var(--err); background: #fff8f8; }
.terms-check-row { display: flex; align-items: flex-start; gap: 10px; cursor: pointer; }
.terms-check-row input[type=checkbox] { width: 18px; height: 18px; margin-top: 2px; accent-color: var(--navy-700); cursor: pointer; flex-shrink: 0; }
.terms-check-row p { font-size: 0.82rem; color: var(--navy-800); line-height: 1.6; }
.terms-check-row p strong { color: var(--navy-700); }
.terms-err { font-size: 0.78rem; color: var(--err); margin-top: 8px; display: none; }
.terms-err.show { display: flex; align-items: center; gap: 4px; }

/* ── FIELD ERRORS ── */
.field-error { color: var(--err); font-size: 0.78rem; display: none; align-items: center; gap: 4px; margin-top: 4px; }
.field-error.show { display: flex; }

/* ── BUTTONS ── */
.btn-primary { background: var(--navy-700); color: white; border: none; padding: 12px 24px; border-radius: 10px; font-weight: 700; font-size: 0.95rem; font-family: inherit; cursor: pointer; transition: background 0.15s; width: 100%; display: block; text-align: center; }
.btn-primary:hover:not(:disabled) { background: var(--navy-600); }
.btn-primary:disabled { opacity: 0.45; cursor: not-allowed; }
.btn-ghost { background: transparent; border: 1.5px solid var(--navy-200); color: var(--navy-700); padding: 10px 18px; border-radius: 10px; font-weight: 600; font-size: 0.875rem; font-family: inherit; cursor: pointer; transition: all 0.15s; }
.btn-ghost:hover { border-color: var(--navy-500); background: var(--navy-50); }
.btn-row { display: flex; gap: 10px; flex-wrap: wrap; }

/* ── CAPTURE BUTTON PULSE ── */
#captureBtn:not([disabled]) {
  animation: capturePulse 1.4s ease-in-out infinite;
}
@keyframes capturePulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(28,43,94,0.35); }
  50%       { box-shadow: 0 0 0 8px rgba(28,43,94,0); }
}

/* ── OTP DIGITS ── */
.otp-group { display: flex; gap: 10px; justify-content: center; margin: 16px 0; }
.otp-digit { width: 48px; height: 56px; text-align: center; font-size: 1.4rem; font-weight: 800; color: #2563eb; border: 2px solid rgba(37,99,235,0.25); border-radius: 10px; background: rgba(37,99,235,0.08); transition: all 0.15s; font-family: inherit; }
.otp-digit:focus { border-color: #1d4ed8; outline: none; background: white; box-shadow: 0 0 0 3px rgba(37,99,235,0.18); }

/* ── ID OPTIONS ── */
.id-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.id-option { border: 2px solid var(--navy-100); border-radius: 12px; padding: 12px; cursor: pointer; transition: all 0.15s; background: var(--navy-50); display: flex; align-items: center; gap: 10px; }
.id-option:hover { border-color: var(--navy-300); }
.id-option.selected { border-color: var(--navy-700); background: white; }
.id-option input[type=radio] { display: none; }
.id-option-icon { font-size: 1.3rem; }
.id-option-text strong { display: block; font-size: 0.82rem; color: var(--navy-900); }
.id-option-text span { font-size: 0.72rem; color: var(--text-muted); }
.id-option-check { margin-left: auto; width: 18px; height: 18px; background: var(--navy-700); color: white; border-radius: 50%; font-size: 0.65rem; font-weight: 800; display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.15s; }
.id-option.selected .id-option-check { opacity: 1; }

/* ── UPLOAD ZONE ── */
.upload-zone { border: 2px dashed var(--navy-200); border-radius: 12px; padding: 28px; text-align: center; cursor: pointer; background: var(--navy-50); transition: all 0.15s; position: relative; }
.upload-zone:hover, .upload-zone.dragover { border-color: var(--navy-500); background: white; }
.upload-zone input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.upload-zone-icon { font-size: 2rem; display: block; margin-bottom: 8px; }
.upload-zone-text { font-weight: 700; color: var(--navy-700); font-size: 0.9rem; }
.upload-zone-sub { font-size: 0.75rem; color: var(--text-muted); margin-top: 4px; }

/* ── CAMERA ── */
.camera-wrap { border-radius: 12px; overflow: hidden; background: var(--navy-900); aspect-ratio: 4/3; position: relative; display: flex; align-items: center; justify-content: center; }
.camera-placeholder { display: flex; flex-direction: column; align-items: center; gap: 8px; color: rgba(255,255,255,0.4); font-size: 0.85rem; }
.face-oval { width: 160px; height: 200px; border: 3px solid rgba(255,255,255,0.6); border-radius: 50%; box-shadow: 0 0 0 9999px rgba(0,0,0,0.4); }
.face-oval.aligned { border-color: #4ade80; box-shadow: 0 0 0 9999px rgba(0,0,0,0.35), 0 0 20px rgba(74,222,128,0.4); }

/* ── LIVENESS CHALLENGE ── */
.liveness-step-pill {
  flex: 1; text-align: center; padding: 7px 6px; border-radius: 100px;
  font-size: 0.7rem; font-weight: 700; border: 1.5px solid var(--navy-100);
  color: var(--text-muted); background: var(--navy-50); transition: all 0.25s;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.liveness-step-pill.active { border-color: var(--navy-700); background: var(--navy-700); color: white; }
.liveness-step-pill.done   { border-color: #16a34a; background: #f0fdf4; color: #16a34a; }
.liveness-instruction-card {
  display: flex; align-items: center; gap: 12px;
  background: var(--navy-50); border: 1.5px solid var(--navy-100);
  border-radius: 12px; padding: 11px 14px; transition: border-color 0.2s;
}
.liveness-instruction-card.ok     { border-color: #16a34a; background: #f0fdf4; }
.liveness-instruction-card.warn   { border-color: #f59e0b; background: #fffbeb; }
.liveness-instruction-card.error  { border-color: var(--err); background: #fff8f8; }

/* Error notification cards */
.liveness-err-card {
  display: flex; align-items: center; gap: 8px;
  background: #fff8f8; border: 1px solid var(--err-border);
  color: #7B1212; border-radius: 10px; padding: 9px 12px;
  font-size: 0.8rem; margin-bottom: 10px;
}
.liveness-err-card.warn { background: #fffbeb; border-color: #fde68a; color: #7c5b00; }

/* MediaPipe loading spinner */
.mp-spinner {
  width: 32px; height: 32px; border-radius: 50%;
  border: 3px solid rgba(255,255,255,0.25);
  border-top-color: white;
  animation: mpSpin 0.75s linear infinite;
}
@keyframes mpSpin { to { transform: rotate(360deg); } }

/* ── LIVENESS CHECKLIST ── */
.liveness-checklist { display: flex; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; }
.liveness-check-item {
  display: flex; align-items: center; gap: 5px;
  font-size: 0.72rem; font-weight: 700;
  padding: 4px 10px; border-radius: 100px;
  border: 1.5px solid var(--navy-100);
  color: var(--text-muted); background: var(--navy-50);
  transition: all 0.25s;
}
.liveness-check-item.done { border-color: #16a34a; background: #f0fdf4; color: #15803d; }
.liveness-check-item .check-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; opacity: 0.4; transition: opacity 0.2s; }
.liveness-check-item.done .check-dot { opacity: 1; }

/* ── MISC ── */
.hidden { display: none !important; }
.text-center { text-align: center; }
.text-sm { font-size: 0.85rem; }
.text-xs { font-size: 0.75rem; }
.text-gray { color: var(--text-muted); }
.text-navy { color: var(--navy-700); }
.font-bold { font-weight: 700; }
.mt-8 { margin-top: 8px; }
.mt-12 { margin-top: 12px; }

@media(max-width:540px){
  .grid-2, .grid-3, .role-cards, .id-grid { grid-template-columns: 1fr; }
  .reg-modal-body { padding: 20px; }
  .reg-modal-head { padding: 20px 20px 0; }
  .reg-steps-bar { padding: 0 20px 16px; }
  .otp-digit { width: 40px; height: 48px; font-size: 1.2rem; }
  .header { padding: 0 20px; }
  .nav-link:not(.btn-login) { display: none; }
  .liveness-checklist { gap: 5px; }
  .liveness-check-item { font-size: 0.68rem; padding: 3px 8px; }
}
</style>
</head>
<body>

<!-- ── NAVBAR ── -->
<header class="header">
  <a class="logo-wrap" href="index.php">
    <?php
    // Logo path – uses the shared header upload
    $logo_path = 'uploads/logo.png';
    ?>
    <img class="logo-img"
         src="<?php echo htmlspecialchars($logo_path); ?>"
         alt="Barangay Sta. Lucia – Responsableng Mamamayan"
         onload="this.nextElementSibling.style.display='none'"
         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
    <!-- Fallback shield icon if the logo image is unavailable -->
    <div style="display:none; width:50px; height:50px; border-radius:50%; background:transparent; align-items:center; justify-content:center; font-size:1.2rem; border:2px solid rgba(240,180,41,0.35); flex-shrink:0;">🏛️</div>
    <div class="logo-text">
      <span class="logo-name">Bayanihan<span>Hub</span></span>
      <span class="logo-sub">Barangay Sta. Lucia</span>
    </div>
  </a>
  <nav>
    <a class="nav-link <?php echo ($current_page == 'index.php' ? 'active' : ''); ?>" href="index.php">Home</a>
    <a class="nav-link <?php echo ($current_page == 'campaigns.php' ? 'active' : ''); ?>" href="campaigns.php">Campaigns</a>
    <?php if (is_logged_in()): ?>
      <a class="nav-link <?php echo ($current_page == 'dashboard.php' ? 'active' : ''); ?>" href="dashboard.php">Dashboard</a>
      <a class="btn-login js-logout-link" href="logout.php">Logout</a>
    <?php else: ?>
      <a class="btn-login" href="login.php">Log In</a>
    <?php endif; ?>
  </nav>
</header>

<section class="hero">
  <div class="hero-bg"></div>
  <div class="hero-overlay"></div>
  <div class="hero-accent"></div>
  <div class="hero-inner">
    <div class="hero-text">
      <div class="hero-eyebrow">Barangay Sta. Lucia · Verified Local Help</div>
      <h1>Verified help you can <span class="highlight">trust.</span></h1>
      <p class="hero-sub">BayanihanHub connects verified Sta. Lucia community members who need help with those who want to give — with full transparency, real identity checks, and zero middlemen.</p>
      <div class="trust-pills">
        <span class="trust-pill">🔒 ID-Verified Members</span>
        <span class="trust-pill">🛡️ Admin-Reviewed Campaigns</span>
        <span class="trust-pill">💯 Zero Hidden Fees</span>
      </div>
      <div class="hero-btns">
        <a class="btn btn-gold" href="campaigns.php">Browse Campaigns</a>
        <a class="btn btn-outline" href="login.php">Already have an account?</a>
      </div>
    </div>
    <div class="register-panel">
      <!-- ── MODAL ── -->
      <div class="reg-modal-wrap">
<div class="reg-modal">

  <!-- Modal Header -->
  <div class="reg-modal-head">
    <div class="reg-modal-title">
      <?php if ($step === 1): ?>Create Account
      <?php elseif ($step === 2): ?>Verify Your Email
      <?php elseif ($step === 3): ?>Upload ID Document
      <?php else: ?>Live Face Capture
      <?php endif; ?>
    </div>
    <div class="reg-modal-sub">
      <?php if ($step === 1): ?>Join the BayanihanHub community
      <?php elseif ($step === 2): ?>We sent a 6-digit code to <strong><?= h($regEmail ?: 'your email') ?></strong>
      <?php elseif ($step === 3): ?>Upload a valid government-issued ID document
      <?php else: ?>Follow each step carefully — keep your face inside the oval
      <?php endif; ?>
    </div>
  </div>

  <!-- Step Progress Bar -->
  <div class="reg-steps-bar">
    <?php foreach ($stepLabels as $sn => $label):
      $cls = ($sn < $step) ? 'done' : (($sn === $step) ? 'active' : '');
    ?>
    <div class="reg-step-node <?= $cls ?>">
      <div class="reg-step-circle"><?= ($sn < $step) ? '✓' : $sn ?></div>
      <div class="reg-step-label"><?= h($label) ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Modal Body -->
  <div class="reg-modal-body">

    <?php
    $flash = flash_get();
    if ($flash): ?>
      <div class="flash <?= h($flash['type']) ?>"><?= $flash['html'] ? $flash['msg'] : h($flash['msg']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="flash error">
        ❌
        <ul><?php foreach ($errors as $e): ?><li><?= $e ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>


    <?php /* ══════════════════════════════════════════════
       STEP 1 — Registration Form
    ══════════════════════════════════════════════ */ ?>
    <?php if ($step === 1): ?>

    <div class="role-cards">
      <div class="role-card" id="role-resident" onclick="selectRole('resident')">
        <span class="role-card-icon">🏠</span>
        <div class="role-card-text">
          <strong>Sta. Lucia Resident</strong>
          <span>Receive &amp; give donations</span>
        </div>
        <div class="role-card-check">✓</div>
      </div>
      <div class="role-card" id="role-donor" onclick="selectRole('donor')">
        <span class="role-card-icon">💙</span>
        <div class="role-card-text">
          <strong>External Donor</strong>
          <span>Donate to residents</span>
        </div>
        <div class="role-card-check">✓</div>
      </div>
    </div>
    <div class="role-required-notice" id="roleRequiredNotice">⚠ Please select a role to continue.</div>

    <form method="post" id="step1Form" novalidate>
      <input type="hidden" name="csrf"         value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="step"         value="1">
      <input type="hidden" name="account_type" id="accountTypeField"
             value="<?= h($_POST['account_type'] ?? '') ?>">

      <!-- Name -->
      <div class="section-label">Personal Information</div>
      <div class="grid-2">
        <div class="form-group" style="margin-bottom:0">
          <label>Last Name <span class="req">*</span></label>
          <input class="input" name="last_name" id="field_last_name"
            value="<?= h($_POST['last_name'] ?? '') ?>" placeholder="Cruz"
            oninput="capitalizeFirst(this); stripDigits(this)" autocomplete="family-name">
          <div class="field-error" id="err_last_name">⚠ Last name is required</div>
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label>First Name <span class="req">*</span></label>
          <input class="input" name="first_name" id="field_first_name"
            value="<?= h($_POST['first_name'] ?? '') ?>" placeholder="Maria"
            oninput="capitalizeFirst(this); stripDigits(this)" autocomplete="given-name">
          <div class="field-error" id="err_first_name">⚠ First name is required</div>
        </div>
      </div>

      <div class="form-group mt-12">
        <label>Middle Name <span class="hint">(optional)</span></label>
        <input class="input" name="middle_name"
          value="<?= h($_POST['middle_name'] ?? '') ?>" placeholder="Santos"
          oninput="capitalizeFirst(this); stripDigits(this)" autocomplete="additional-name">
      </div>

      <div class="form-group">
        <label> Suffix <span class="hint">(optional, e.g. Jr., Sr., III)</span></label>
        <input class="input" name="suffix"
          value="<?= h($_POST['suffix'] ?? '') ?>" placeholder="Jr."
          oninput="capitalizeFirst(this); stripDigits(this)" autocomplete="honorific-suffix">
      </div>

      <!-- Email -->
      <div class="form-group">
        <label>Email Address <span class="req">*</span></label>
        <div class="input-group">
          <span class="input-icon">📧</span>
          <input class="input" type="email" name="email" id="field_email"
            value="<?= h($_POST['email'] ?? '') ?>" placeholder="you@email.com"
            autocomplete="email">
        </div>
        <div class="field-error" id="err_email">⚠ A valid email address is required</div>
      </div>

      <!-- Phone — stored as 9XXXXXXXXX, displayed with +63 prefix -->
      <div class="form-group">
        <label>Mobile Number <span class="req">*</span></label>
        <div class="phone-wrap">
          <span class="phone-prefix">+63</span>
          <input class="input" type="tel" name="phone" id="field_phone"
            value="<?= h($_POST['phone'] ?? '') ?>"
            placeholder="9XX XXX XXXX" maxlength="10"
            oninput="onPhoneInput(this)" inputmode="numeric" autocomplete="tel">
        </div>
        <div class="field-error" id="err_phone">⚠ Enter a valid 10-digit number starting with 9 (e.g. 9123456789)</div>
        <div class="phone-hint" id="phoneHint">Enter 10 digits after +63 — e.g. 9171234567</div>
      </div>

      <hr class="divider">

      <!-- Address Section -->
      <div id="addressSection">
        <div class="section-label">Address</div>

        <div class="form-group">
          <label>Barangay <span id="brgyReq"></span></label>
          <select class="input" name="barangay" id="brgySelect">
            <option value="">Select barangay…</option>
            <?php foreach ([
              'Bagong Silangan','Batasan Hills','Commonwealth','Culiat','Holy Spirit',
              'Matandang Balara','Payatas','Quezon City - Other','San Bartolome',
              'Sta. Lucia','Tandang Sora'
            ] as $b): ?>
              <option value="<?= h($b) ?>" <?= ($_POST['barangay'] ?? '') === $b ? 'selected' : '' ?>>
                <?= h($b) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="field-error" id="err_barangay">⚠ Please select a barangay</div>
        </div>

        <div id="residentNotice" class="flash warn" style="display:none">
          ⚠️ Resident accounts require <strong>Barangay Sta. Lucia</strong>.
        </div>

        <div class="form-group">
          <label>Street <span id="streetReq"></span></label>
          <select class="input" name="street" id="streetSelect">
            <option value="">Select street…</option>
            <?php foreach ([
              'Sta. Lucia Avenue',
              'J.P. Rizal Street',
              'A. Bonifacio Street',
              'A. Mabini Street',
              'Quirino Highway (boundary/access road)',
              'Visayas Avenue (near/border access area)'
            ] as $st): ?>
              <option <?= ($_POST['street'] ?? '') === $st ? 'selected' : '' ?>><?= h($st) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="field-error" id="err_street">⚠ Please select a street</div>
        </div>

        <div class="section-label" style="margin-top:14px">Specific Address Information</div>
        <div class="grid-2">
          <div class="form-group" style="margin-bottom:0">
            <label>House Number <span id="houseReq"></span></label>
            <input class="input" type="text" inputmode="numeric" pattern="\d*" name="house_number" id="field_house_number"
              value="<?= h($_POST['house_number'] ?? '') ?>" placeholder="e.g. 123"
              maxlength="8" oninput="this.value = this.value.replace(/\D/g, '');">
            <div class="field-error" id="err_house_number">⚠ House number is required for residents</div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label>Block <span class="hint">(optional)</span></label>
            <input class="input" name="block"
              value="<?= h($_POST['block'] ?? '') ?>" placeholder="e.g. 5">
          </div>
        </div>
        <div class="grid-2 mt-12">
          <div class="form-group" style="margin-bottom:0">
            <label>Lot <span class="hint">(optional)</span></label>
            <input class="input" name="lot"
              value="<?= h($_POST['lot'] ?? '') ?>" placeholder="e.g. 12">
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label>Unit <span class="hint">(if applicable)</span></label>
            <input class="input" name="unit"
              value="<?= h($_POST['unit'] ?? '') ?>" placeholder="e.g. 3A">
          </div>
        </div>
      </div><!-- /addressSection -->

      <hr class="divider">

      <!-- Password -->
      <div class="section-label">Security</div>
      <div class="form-group">
        <label>Password <span class="req">*</span></label>
        <div class="pw-wrap">
          <input class="input" type="password" id="passInput" name="password"
            placeholder="e.g. Maria@1234" oninput="checkPwStrength(this.value)"
            autocomplete="new-password">
          <button type="button" class="pw-toggle" onclick="togglePw('passInput',this)" tabindex="-1" aria-label="Show password"></button>
        </div>
        <div class="pw-strength-bar"><div class="pw-strength-fill" id="pwBar"></div></div>
        <div class="pw-reqs">
          <span class="pw-req" id="req-len">8+ chars</span>
          <span class="pw-req" id="req-upper">Uppercase</span>
          <span class="pw-req" id="req-num">Number</span>
          <span class="pw-req" id="req-sym">Symbol</span>
        </div>
        <div class="pw-suggestion" id="pwSuggestion">
          💡 <strong>Tip:</strong> Mix uppercase, numbers &amp; symbols — e.g. <em>Maria@2024!</em>
        </div>
        <div class="field-error" id="err_password">⚠ Password must meet all requirements above</div>
      </div>

      <div class="form-group">
        <label>Confirm Password <span class="req">*</span></label>
        <div class="pw-wrap">
          <input class="input" type="password" id="passInput2" name="password2"
            placeholder="Repeat your password" oninput="checkMatch()"
            autocomplete="new-password">
          <button type="button" class="pw-toggle" onclick="togglePw('passInput2',this)" tabindex="-1" aria-label="Show password"></button>
        </div>
        <div class="field-error" id="matchMsg">❌ Passwords do not match</div>
      </div>

      <hr class="divider">

      <!-- Terms & Privacy -->
      <div class="terms-box" id="termsBox">
        <label class="terms-check-row">
          <input type="checkbox" id="termsCheck" name="terms" value="1"
            onchange="onTermsChange()" <?= !empty($_POST['terms']) ? 'checked' : '' ?>>
          <p>
            I agree to the BayanihanHub <strong>Terms of Service &amp; Privacy Policy</strong> and understand
            that my registration will require:
            <strong>ID verification</strong> to confirm my identity,
            <strong>face recognition</strong> for secure biometric account access, and the
            <strong>collection of personal information</strong> (including name, address, phone,
            and biometric data) as necessary to support community services. I consent to
            this data being stored and processed by BayanihanHub.
          </p>
        </label>
        <div class="terms-err" id="termsErr">⚠ You must agree to the terms before continuing.</div>
      </div>

      <button class="btn-primary" type="button" id="step1Btn" onclick="submitStep1()">
        Continue to Email Verification →
      </button>
      <p class="text-center text-sm text-gray" style="margin-top:14px">
        Already have an account? <a href="login.php" class="text-navy font-bold">Log In</a>
      </p>
    </form>


    <?php /* ══════════════════════════════════════════════
       STEP 2 — OTP Verification
    ══════════════════════════════════════════════ */ ?>
    <?php elseif ($step === 2): ?>

    <div class="text-center" style="max-width:420px;margin:0 auto">
      <div style="width:80px;height:80px;background:var(--navy-50);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:36px;margin:0 auto 20px;border:2px solid var(--navy-100)">📧</div>
      <p class="text-gray text-sm" style="margin-bottom:4px">We sent a 6-digit code to</p>
      <p style="font-weight:700;color:var(--navy-800);font-size:0.95rem;margin-bottom:4px"><?= h($regEmail ?: 'your email') ?></p>
      <p class="text-xs text-gray" style="margin-bottom:24px">⏱ Code expires in 5 minutes · Check your spam folder too</p>

      <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="step" value="2">
        <label style="font-weight:700;margin-bottom:10px;display:block;font-size:0.85rem;color:var(--navy-800)">
          Enter Your 6-Digit Code
        </label>
        <div class="otp-group">
          <?php for ($i = 0; $i < 6; $i++): ?>
            <input type="text" name="otp[]" class="otp-digit" maxlength="1"
              inputmode="numeric" pattern="[0-9]" autocomplete="one-time-code"
              oninput="otpNext(this,<?= $i ?>)" onkeydown="otpBack(event,this)">
          <?php endfor; ?>
        </div>
        <button class="btn-primary" type="submit" style="margin-top:20px">✓ Verify Code</button>
      </form>

      <div style="margin-top:20px;display:flex;gap:16px;justify-content:center;align-items:center">
        <a href="register.php?step=2&resend=1" class="font-bold text-sm" id="resendBtn"
           style="color:var(--navy-500)">Resend OTP</a>
        <span class="text-gray" style="font-size:12px">·</span>
        <a href="register.php?step=1" class="text-gray text-sm">← Start over</a>
      </div>
    </div>


    <?php /* ══════════════════════════════════════════════
       STEP 3 — ID Upload (both roles)
    ══════════════════════════════════════════════ */ ?>
    <?php elseif ($step === 3): ?>

    <div class="flash info" style="margin-bottom:18px">
      🪪 Upload a clear, unobstructed photo or scan of your government-issued ID.
      This applies to both residents and external donors.
      Accepted: JPG, PNG, PDF · Max 5MB.
    </div>

    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="step" value="3">

      <div class="form-group">
        <label class="section-label" style="margin-bottom:10px">Select ID Type <span class="req">*</span></label>
        <div class="id-grid">
          <?php foreach ([
            'school_id'       => ['🎓','School ID',       'School/University issued'],
            'psa'             => ['📄','PSA Document',    'Birth cert or similar'],
            'national_id'     => ['🪪','National ID',     'PhilSys'],
            'drivers_license' => ['🚗',"Driver's License",'LTO-issued'],
          ] as $val => [$icon,$name,$sub]): ?>
            <label class="id-option <?= ($_POST['id_type'] ?? '') === $val ? 'selected' : '' ?>"
                   id="opt-<?= $val ?>">
              <input type="radio" name="id_type" value="<?= $val ?>"
                <?= ($_POST['id_type'] ?? '') === $val ? 'checked' : '' ?>
                onchange="selectIdOpt('<?= $val ?>')">
              <span class="id-option-icon"><?= $icon ?></span>
              <div class="id-option-text">
                <strong><?= h($name) ?></strong>
                <span><?= h($sub) ?></span>
              </div>
              <div class="id-option-check" id="chk-<?= $val ?>">
                <?= ($_POST['id_type'] ?? '') === $val ? '✓' : '' ?>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="field-error" id="err_id_type" style="margin-top:8px">⚠ Please select an ID type</div>
      </div>

      <div class="form-group">
        <label>Upload ID Image or PDF <span class="req">*</span></label>
        <div class="upload-zone" id="idUploadZone"
          ondragover="event.preventDefault();this.classList.add('dragover')"
          ondragleave="this.classList.remove('dragover')"
          ondrop="handleDrop(event)">
          <input type="file" id="idInput" name="id_image" accept="image/*,.pdf"
            onchange="previewFile(this)">
          <div id="idUploadContent">
            <span class="upload-zone-icon">📎</span>
            <div class="upload-zone-text">Click or drag your ID here</div>
            <div class="upload-zone-sub">JPG, PNG, or PDF · Max 5MB · Must be clear &amp; readable</div>
          </div>
          <div id="idPreview" class="hidden"></div>
        </div>
      </div>

      <button class="btn-primary" type="submit">Continue to Face Verification →</button>
    </form>


    <?php /* ══════════════════════════════════════════════
       STEP 4 — Live Face Capture (manual capture)
    ══════════════════════════════════════════════ */ ?>
    <?php elseif ($step === 4): ?>

    <div class="flash info" style="margin-bottom:14px">
      🔐 <strong>Live face verification required.</strong>
      Complete all four steps below, then click <strong>Capture Photo</strong> to finish.
      Ensure good lighting and keep your face centred inside the oval.
    </div>

    <form method="post" id="faceForm">
      <input type="hidden" name="csrf"        value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="step"        value="4">
      <input type="hidden" id="faceDataInput" name="face_data" value="">

      <!-- Step progress pills -->
      <div id="livenessSteps" style="display:none;margin-bottom:12px">
        <div style="display:flex;gap:6px;margin-bottom:10px">
          <div class="liveness-step-pill" id="lpill-0">😐 Hold Still</div>
          <div class="liveness-step-pill" id="lpill-1">👁 Blink</div>
          <div class="liveness-step-pill" id="lpill-2">👈 Look Left</div>
          <div class="liveness-step-pill" id="lpill-3">👉 Look Right</div>
        </div>

        <!-- Live condition checklist -->
        <div class="liveness-checklist" id="livenessChecklist">
          <div class="liveness-check-item" id="chk-blink"><span class="check-dot"></span> Blink</div>
          <div class="liveness-check-item" id="chk-left"><span class="check-dot"></span> Look Left</div>
          <div class="liveness-check-item" id="chk-right"><span class="check-dot"></span> Look Right</div>
          <div class="liveness-check-item" id="chk-face"><span class="check-dot"></span> Face Detected</div>
          <div class="liveness-check-item" id="chk-aligned"><span class="check-dot"></span> Face Aligned</div>
        </div>

        <!-- Instruction card (no countdown ring — manual capture flow) -->
        <div class="liveness-instruction-card" id="livenessInstruction">
          <span id="livenessIcon" style="font-size:1.5rem">😐</span>
          <div style="flex:1;min-width:0">
            <div id="livenessTitle"    style="font-weight:800;font-size:0.88rem;color:var(--navy-800);line-height:1.3">Loading face detector…</div>
            <div id="livenessSubtitle" style="font-size:0.73rem;color:var(--text-muted);margin-top:2px">Please wait</div>
          </div>
        </div>
      </div>

      <!-- Camera + detection canvas stacked -->
      <div class="camera-wrap" id="cameraWrap" style="margin-bottom:14px">
        <video id="camVideo" autoplay muted playsinline
          style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:none"></video>
        <canvas id="camOverlayCanvas"
          style="position:absolute;inset:0;width:100%;height:100%;display:none;pointer-events:none"></canvas>
        <canvas id="camCanvas" style="display:none;width:100%;height:100%;object-fit:cover"></canvas>

        <!-- Idle placeholder -->
        <div class="camera-placeholder" id="camPlaceholder">
          <span style="font-size:40px">📷</span>
          <p style="margin-top:8px;text-align:center;font-size:0.85rem">
            Click <strong>Start Verification</strong> to begin
          </p>
        </div>

        <!-- Face oval guide -->
        <div id="faceOvalWrap" style="display:none;position:absolute;inset:0;
          align-items:center;justify-content:center;pointer-events:none">
          <div class="face-oval" id="faceOval"></div>
        </div>

        <!-- Bottom badge overlay -->
        <div id="livenessBadge" style="display:none;position:absolute;bottom:10px;
          left:50%;transform:translateX(-50%);background:rgba(13,21,53,0.82);
          color:white;padding:5px 14px;border-radius:100px;font-size:0.75rem;
          font-weight:700;backdrop-filter:blur(4px);white-space:nowrap;z-index:2">
        </div>

        <!-- Loading spinner -->
        <div id="mpLoadingSpinner" style="display:none;position:absolute;inset:0;
          background:rgba(13,21,53,0.75);align-items:center;justify-content:center;
          flex-direction:column;gap:10px;color:white;font-size:0.82rem;font-weight:700">
          <div class="mp-spinner"></div>
          <span>Loading face detector…</span>
        </div>
      </div>

      <!-- Error cards -->
      <div id="errNoFace"    class="liveness-err-card" style="display:none">😶 <strong>No face detected.</strong> Move closer and ensure your face is well-lit.</div>
      <div id="errMultiFace" class="liveness-err-card" style="display:none">👥 <strong>Multiple faces detected.</strong> Only one person should be in frame.</div>
      <div id="errDark"      class="liveness-err-card" style="display:none">🔦 <strong>Too dark.</strong> Move to a brighter area or turn on a light.</div>
      <div id="errNotAligned" class="liveness-err-card warn" style="display:none">🎯 <strong>Face not centred.</strong> Align your face inside the oval, then click Capture.</div>
      <div id="errFaceLost"  class="liveness-err-card" style="display:none">⚠️ <strong>Face lost during movement.</strong> Keep your face visible throughout each step.</div>

      <div class="btn-row" style="margin-bottom:12px">
        <button type="button" class="btn-ghost"   id="startBtn"   onclick="startCam()">📷 Start Verification</button>
        <button type="button" class="btn-ghost"   id="retakeBtn"  onclick="retake()" style="display:none">↩ Retake</button>
        <button type="button" class="btn-primary" id="captureBtn" onclick="manualCapture()"
          style="display:none;flex:1" disabled>
          📸 Capture Photo
        </button>
      </div>

      <div id="capturedMsg" class="flash success" style="display:none">
        ✅ <strong>Photo captured!</strong> Click <em>Complete Registration</em> to finish.
      </div>

      <button class="btn-primary" type="submit" id="submitFaceBtn" disabled
        style="margin-top:4px"
        onclick="return validateFaceSubmit()">
        🎉 Complete Registration
      </button>
    </form>

    <?php elseif ($showRegistrationComplete): ?>

      <div class="text-center" style="padding: 24px 16px;">
        <div style="max-width: 520px; margin: 0 auto;">
          <div class="flash success" style="display:block; margin-bottom:20px;">
            🎉 <strong>Registration complete!</strong>
            <?php if ($regCompleteRole === 'donor'): ?>
              Your donor account is now active.
            <?php else: ?>
              Your account is now pending admin verification.
            <?php endif; ?>
          </div>
          <p style="color: var(--navy-800); font-size: 1rem; line-height: 1.7; margin-bottom: 18px;">
            <?php if ($regCompleteRole === 'donor'): ?>
              Thank you for registering. You may now log in and start donating.
            <?php else: ?>
              Thank you for registering. We have received your ID and face verification submission. Your account will be reviewed by our team, and you will be notified by email once approved.
            <?php endif; ?>
          </p>
          <a href="login.php" class="btn-primary" style="display:inline-flex; justify-content:center; min-width:220px;">Go to Login</a>
        </div>
      </div>

    <?php endif; ?>

  </div><!-- /reg-modal-body -->
</div><!-- /reg-modal -->
</div><!-- /reg-modal-wrap -->
</div><!-- /register-panel -->
  </div><!-- /hero-inner -->
</section>

<script>
/* ══════════════════════════════════════════════════════
   STEP 1 — ROLE, INPUT HELPERS, VALIDATION
══════════════════════════════════════════════════════ */
let selectedRole = '<?= h($_POST['account_type'] ?? '') ?>';

/* ── 1a. Role toggle ── */
function selectRole(role) {
  if (selectedRole === role) {
    selectedRole = '';
    document.getElementById('accountTypeField').value = '';
    document.getElementById('role-' + role)?.classList.remove('selected');
    resetAddressRequirements();
    document.getElementById('roleRequiredNotice').style.display = 'none';
    return;
  }
  selectedRole = role;
  document.getElementById('accountTypeField').value = role;
  ['resident','donor'].forEach(r =>
    document.getElementById('role-' + r)?.classList.toggle('selected', r === role)
  );
  document.getElementById('roleRequiredNotice').style.display = 'none';
  applyAddressRequirements(role);
  saveRegisterDraft();
}

function applyAddressRequirements(role) {
  const brgy      = document.getElementById('brgySelect');
  const notice    = document.getElementById('residentNotice');
  const streetSel = document.getElementById('streetSelect');
  const houseNum  = document.getElementById('field_house_number');

  if (role === 'resident') {
    if (brgy && !brgy.value) brgy.value = 'Sta. Lucia';
    setReqLabel('streetReq', true);
    setReqLabel('houseReq',  true);
    setReqLabel('brgyReq',   true);
    if (streetSel) streetSel.required = true;
    if (houseNum)  houseNum.required  = true;
    if (brgy)      brgy.required      = true;
    if (notice) notice.style.display = (brgy && brgy.value !== 'Sta. Lucia') ? '' : 'none';
  } else {
    setReqLabel('streetReq', false);
    setReqLabel('houseReq',  false);
    setReqLabel('brgyReq',   false);
    if (streetSel) streetSel.required = false;
    if (houseNum)  houseNum.required  = false;
    if (brgy)      brgy.required      = false;
    if (notice) notice.style.display = 'none';
  }
}

function resetAddressRequirements() { applyAddressRequirements(''); }

function setReqLabel(id, isReq) {
  const el = document.getElementById(id);
  if (!el) return;
  el.innerHTML = isReq
    ? '<span class="req">*</span>'
    : '<span class="hint">(optional)</span>';
}

document.addEventListener('DOMContentLoaded', () => {
  if (selectedRole) {
    document.getElementById('role-' + selectedRole)?.classList.add('selected');
    applyAddressRequirements(selectedRole);
  }
  document.getElementById('brgySelect')?.addEventListener('change', function () {
    const notice = document.getElementById('residentNotice');
    if (notice && selectedRole === 'resident')
      notice.style.display = this.value !== 'Sta. Lucia' ? '' : 'none';
    if (this.value) clearFieldError('brgySelect', 'err_barangay');
  });
  [
    ['field_last_name',    'err_last_name'],
    ['field_first_name',   'err_first_name'],
    ['field_email',        'err_email'],
    ['field_house_number', 'err_house_number'],
  ].forEach(([fId, eId]) => {
    document.getElementById(fId)?.addEventListener('input', () => {
      if (document.getElementById(fId)?.value.trim()) clearFieldError(fId, eId);
    });
  });
  document.getElementById('streetSelect')?.addEventListener('change', function () {
    if (this.value) clearFieldError('streetSelect', 'err_street');
    saveRegisterDraft();
  });
  restoreRegisterDraft();
  listenForDraftChanges();
  <?php if (!empty($showRegistrationComplete)): ?>
  clearRegisterDraft();
  <?php endif; ?>
});

function loadRegisterDraft() {
  try {
    return JSON.parse(localStorage.getItem('bayanihanRegisterDraft') || '{}');
  } catch {
    return {};
  }
}

function saveRegisterDraft() {
  const form = document.getElementById('step1Form');
  if (!form) return;
  const fields = ['account_type','last_name','first_name','middle_name','suffix','email','phone','barangay','street','house_number','block','lot','unit','terms'];
  const data = {};
  fields.forEach(name => {
    const element = form.elements[name];
    if (!element) return;
    if (element.type === 'checkbox') {
      data[name] = element.checked;
    } else {
      data[name] = element.value;
    }
  });
  localStorage.setItem('bayanihanRegisterDraft', JSON.stringify(data));
}

function restoreRegisterDraft() {
  const form = document.getElementById('step1Form');
  if (!form) return;
  const data = loadRegisterDraft();
  if (!Object.keys(data).length) return;
  Object.entries(data).forEach(([name, value]) => {
    const element = form.elements[name];
    if (!element) return;
    if (element.type === 'checkbox') {
      element.checked = value === true || value === 'true';
    } else {
      element.value = value;
    }
  });
  if (data.account_type) {
    selectRole(data.account_type);
  }
}

function listenForDraftChanges() {
  const form = document.getElementById('step1Form');
  if (!form) return;
  Array.from(form.querySelectorAll('input:not([type=password]),select,textarea')).forEach(el => {
    el.addEventListener('input', saveRegisterDraft);
    el.addEventListener('change', saveRegisterDraft);
  });
}

function clearRegisterDraft() {
  localStorage.removeItem('bayanihanRegisterDraft');
}

/* ── 1b. Input helpers ── */
// Capitalise first letter of each word (real-time)
function capitalizeFirst(el) {
  const pos = el.selectionStart;
  el.value = el.value.replace(/(^|\s)(\S)/g, (_, sp, ch) => sp + ch.toUpperCase());
  try { el.setSelectionRange(pos, pos); } catch(e) {}
}
function stripDigits(el) {
  const pos = el.selectionStart;
  el.value = el.value.replace(/[0-9]/g, '');
  try { el.setSelectionRange(pos, pos); } catch(e) {}
}

/* ── 1c. Phone validation — stored as 9XXXXXXXXX (10 digits) ── */
function onPhoneInput(el) {
  el.value = el.value.replace(/\D/g, '').slice(0, 10);
  const hint = document.getElementById('phoneHint');
  if (el.value.length === 0) {
    clearFieldError('field_phone', 'err_phone');
    if (hint) { hint.textContent = 'Enter 10 digits after +63 — e.g. 9171234567'; hint.className = 'phone-hint'; }
    return;
  }
  const valid = /^9\d{9}$/.test(el.value);
  setFieldError('field_phone', 'err_phone', !valid);
  if (hint) {
    if (valid) {
      hint.textContent = '✓ Valid Philippine mobile number';
      hint.className = 'phone-hint valid';
    } else if (el.value.length < 10) {
      hint.textContent = `${el.value.length}/10 digits — must start with 9`;
      hint.className = 'phone-hint';
    } else {
      hint.textContent = '⚠ Number must start with 9 (e.g. 9171234567)';
      hint.className = 'phone-hint invalid';
    }
  }
}
function isPhoneValid() {
  return /^9\d{9}$/.test(document.getElementById('field_phone')?.value || '');
}

/* ── 1d. Password strength ── */
function checkPwStrength(v) {
  const c = {
    'req-len':   v.length >= 8,
    'req-upper': /[A-Z]/.test(v),
    'req-num':   /[0-9]/.test(v),
    'req-sym':   /[^A-Za-z0-9]/.test(v),
  };
  const s = Object.values(c).filter(Boolean).length;
  Object.keys(c).forEach(id => document.getElementById(id)?.classList.toggle('met', c[id]));
  const bar = document.getElementById('pwBar');
  if (bar) {
    bar.style.width = (s * 25) + '%';
    bar.style.background = ['','#ef4444','#f59e0b','#3D52B0','#1C2B5E'][s];
  }
  const sug = document.getElementById('pwSuggestion');
  if (sug) sug.style.display = (v.length > 0 && s < 3) ? 'block' : 'none';
  checkMatch();
}
function isPwStrong() {
  const v = document.getElementById('passInput')?.value || '';
  return v.length >= 8 && /[A-Z]/.test(v) && /[0-9]/.test(v) && /[^A-Za-z0-9]/.test(v);
}
function checkMatch() {
  const p1 = document.getElementById('passInput')?.value;
  const p2 = document.getElementById('passInput2')?.value;
  const m  = document.getElementById('matchMsg');
  if (!m) return;
  const bad = p2 && p1 !== p2;
  m.classList.toggle('show', !!bad);
  document.getElementById('passInput2')?.classList.toggle('invalid', !!bad);
}
function togglePw(id, btn) {
  const el = document.getElementById(id);
  const show = el.type === 'password';
  el.type = show ? 'text' : 'password';
  btn.classList.toggle('visible', show);
  btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}

/* ── 1e. Terms ── */
function onTermsChange() {
  const checked = document.getElementById('termsCheck')?.checked;
  document.getElementById('termsBox')?.classList.toggle('invalid', !checked);
  const err = document.getElementById('termsErr');
  if (err) err.classList.toggle('show', !checked);
}

/* ── 1f. Field error helpers ── */
function setFieldError(fieldId, errId, hasError) {
  document.getElementById(fieldId)?.classList.toggle('invalid', hasError);
  document.getElementById(errId)?.classList.toggle('show', hasError);
}
function clearFieldError(fieldId, errId) { setFieldError(fieldId, errId, false); }

/* ── 1g. Step 1 submit & full validation ── */
function submitStep1() {
  let firstInvalid = null;
  let hasError = false;

  function mark(fieldId, errId, condition, customMsg) {
    setFieldError(fieldId, errId, condition);
    if (condition) {
      if (customMsg) {
        const el = document.getElementById(errId);
        if (el) el.textContent = customMsg;
      }
      if (!firstInvalid)
        firstInvalid = document.getElementById(fieldId) || document.getElementById(errId);
    }
    return condition;
  }

  // Role
  if (!selectedRole) {
    const rn = document.getElementById('roleRequiredNotice');
    rn.style.display = 'block';
    if (!firstInvalid) firstInvalid = rn;
    hasError = true;
  }

  // Names
  if (mark('field_last_name',  'err_last_name',  !document.getElementById('field_last_name')?.value.trim())) hasError = true;
  if (mark('field_first_name', 'err_first_name', !document.getElementById('field_first_name')?.value.trim())) hasError = true;

  // Email
  const email = document.getElementById('field_email')?.value.trim();
  if (mark('field_email', 'err_email', !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))) hasError = true;

  // Phone
  const phoneVal = document.getElementById('field_phone')?.value || '';
  if (phoneVal.length === 0) {
    mark('field_phone', 'err_phone', true, '⚠ Mobile number is required');
    hasError = true;
  } else if (!isPhoneValid()) {
    mark('field_phone', 'err_phone', true, '⚠ Enter a valid 10-digit number starting with 9');
    hasError = true;
  }

  // Address (resident only)
  if (selectedRole === 'resident') {
    if (mark('streetSelect',       'err_street',      !document.getElementById('streetSelect')?.value)) hasError = true;
    if (mark('field_house_number', 'err_house_number',!document.getElementById('field_house_number')?.value.trim())) hasError = true;
    if (mark('brgySelect',         'err_barangay',    !document.getElementById('brgySelect')?.value)) hasError = true;
  }

  // Password
  if (mark('passInput', 'err_password', !isPwStrong())) hasError = true;

  // Password match
  const p1 = document.getElementById('passInput')?.value;
  const p2 = document.getElementById('passInput2')?.value;
  if (!p2 || p1 !== p2) {
    document.getElementById('matchMsg')?.classList.add('show');
    document.getElementById('passInput2')?.classList.add('invalid');
    if (!firstInvalid) firstInvalid = document.getElementById('passInput2');
    hasError = true;
  }

  // Terms
  if (!document.getElementById('termsCheck')?.checked) {
    document.getElementById('termsBox')?.classList.add('invalid');
    document.getElementById('termsErr')?.classList.add('show');
    if (!firstInvalid) firstInvalid = document.getElementById('termsBox');
    hasError = true;
  }

  if (hasError) {
    firstInvalid?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (['INPUT','SELECT','TEXTAREA'].includes(firstInvalid?.tagName))
      firstInvalid.focus({ preventScroll: true });
    return;
  }

  document.getElementById('step1Form').submit();
}

/* ══════════════════════════════════════════════════════════════
   STEP 3 — ID TYPE SELECTION + FILE UPLOAD
══════════════════════════════════════════════════════════════ */
function selectIdOpt(val) {
  document.querySelectorAll('.id-option').forEach(el => el.classList.remove('selected'));
  document.querySelectorAll('.id-option-check').forEach(el => el.textContent = '');
  document.getElementById('opt-' + val)?.classList.add('selected');
  const c = document.getElementById('chk-' + val);
  if (c) c.textContent = '✓';
  document.getElementById('err_id_type')?.classList.remove('show');
}

function previewFile(input) {
  const file = input.files[0]; if (!file) return;
  const prev = document.getElementById('idPreview');
  const cont = document.getElementById('idUploadContent');
  if (file.type.startsWith('image/')) {
    const url = URL.createObjectURL(file);
    prev.innerHTML = `<img src="${url}" style="max-width:100%;max-height:130px;border-radius:8px;border:2px solid var(--navy-500)">
      <div style="font-size:0.75rem;font-weight:700;color:var(--navy-700);margin-top:6px">✓ ${file.name}</div>`;
  } else {
    prev.innerHTML = `<div style="font-size:28px">📄</div>
      <div style="font-size:0.85rem;font-weight:700;color:var(--navy-700)">${file.name}</div>`;
  }
  prev.classList.remove('hidden');
  if (cont) cont.style.display = 'none';
}

function handleDrop(e) {
  e.preventDefault();
  document.getElementById('idUploadZone').classList.remove('dragover');
  const file = e.dataTransfer.files[0]; if (!file) return;
  const inp = document.getElementById('idInput');
  const dt = new DataTransfer(); dt.items.add(file); inp.files = dt.files;
  previewFile(inp);
}

/* ══════════════════════════════════════════════════════════════
   STEP 4 — FACE LIVENESS DETECTION (Manual Capture)
   ──────────────────────────────────────────────────────────────
   FLOW: IDLE → STILL (stable frames) → BLINK → LOOK_LEFT → LOOK_RIGHT → DONE
   User MANUALLY clicks Capture Photo once all conditions are met.
   No timer or countdown. Capture only enabled when:
     • All 3 liveness steps completed
     • Exactly 1 face in frame
     • Face is centred (aligned)
══════════════════════════════════════════════════════════════ */

/* ── Constants ── */
const EAR_BLINK_THRESH   = 0.22;   // Eye Aspect Ratio below = eyes closed
const YAW_THRESH         = 15;     // degrees — head turn threshold
const STILL_FRAMES       = 20;     // consecutive stable frames to pass STILL
const BLINK_CONSEC_MIN   = 2;      // min frames eyes closed for valid blink
const BLINK_CONSEC_MAX   = 15;     // max frames eyes closed (longer = held shut)
const BRIGHTNESS_THRESH  = 40;     // avg luminance 0-255 below = too dark
const FACE_ALIGN_MARGIN  = 0.20;   // ±20% from centre = aligned

/* ── MediaPipe landmark indices ── */
const LEFT_EYE   = [362, 385, 387, 263, 373, 380];
const RIGHT_EYE  = [33,  160, 158, 133, 153, 144];
const NOSE_TIP   = 4;
const LEFT_FACE  = 234;
const RIGHT_FACE = 454;
const CHIN       = 152;
const FOREHEAD   = 10;

/* ── State machine ── */
const STATE = { IDLE: 0, LOADING: 1, STILL: 2, BLINK: 3, LOOK_LEFT: 4, LOOK_RIGHT: 5, DONE: 6, FAIL: 7 };

let lv = {
  state:         STATE.IDLE,
  camStream:     null,
  faceMesh:      null,
  rafId:         null,
  stillCount:    0,
  blinkConsec:   0,
  blinkDetected: false,
  leftDetected:  false,
  rightDetected: false,
  lastResults:   null,
  faceLostDuring: false,   // tracks face loss during movement steps
};

/* ── Shorthand ── */
const $el = id => document.getElementById(id);

/* ── Step configuration (no timer ring) ── */
const STEP_CONFIG = [
  { pill: 0, icon: '😐', title: 'Hold still',         subtitle: 'Keep your face centred in the oval', badge: '😐  Hold still…'  },
  { pill: 1, icon: '👁',  title: 'Blink both eyes',    subtitle: 'Close then open your eyes clearly',  badge: '👁  Blink now…'   },
  { pill: 2, icon: '👈', title: 'Look to your LEFT',  subtitle: 'Slowly turn your face to the left',  badge: '👈  Look left…'   },
  { pill: 3, icon: '👉', title: 'Look to your RIGHT', subtitle: 'Slowly turn your face to the right', badge: '👉  Look right…'  },
];

/* ── UI helpers ── */
function setInstruction(cfg, theme = '') {
  $el('livenessIcon').textContent     = cfg.icon;
  $el('livenessTitle').textContent    = cfg.title;
  $el('livenessSubtitle').textContent = cfg.subtitle;
  $el('livenessBadge').textContent    = cfg.badge;
  $el('livenessBadge').style.display  = 'block';
  const card = $el('livenessInstruction');
  card.className = 'liveness-instruction-card' + (theme ? ' ' + theme : '');
}

function setPills(activeIdx) {
  for (let i = 0; i < 4; i++) {
    const p = $el('lpill-' + i);
    if (!p) continue;
    p.className = 'liveness-step-pill' + (i < activeIdx ? ' done' : i === activeIdx ? ' active' : '');
  }
}

function hideAllErrors() {
  ['errNoFace','errMultiFace','errDark','errNotAligned','errFaceLost'].forEach(id => {
    const el = $el(id);
    if (el) el.style.display = 'none';
  });
}

function showError(id) {
  hideAllErrors();
  const el = $el(id);
  if (el) el.style.display = 'flex';
}

/* ── Update the live checklist badges ── */
function updateChecklist(faceDetected, faceAligned) {
  $el('chk-blink')?.classList.toggle('done', lv.blinkDetected);
  $el('chk-left')?.classList.toggle('done',  lv.leftDetected);
  $el('chk-right')?.classList.toggle('done', lv.rightDetected);
  $el('chk-face')?.classList.toggle('done',  faceDetected);
  $el('chk-aligned')?.classList.toggle('done', faceAligned);
}

/* ── Math helpers ── */
function lmXY(lm, idx) { return { x: lm[idx].x, y: lm[idx].y }; }
function dist2D(a, b) {
  const dx = a.x - b.x, dy = a.y - b.y;
  return Math.sqrt(dx * dx + dy * dy);
}
function eyeAspectRatio(lm, indices) {
  const [p1,p2,p3,p4,p5,p6] = indices.map(i => lmXY(lm, i));
  return (dist2D(p2,p6) + dist2D(p3,p5)) / (2 * dist2D(p1,p4));
}
function estimateYaw(lm) {
  const nose  = lmXY(lm, NOSE_TIP);
  const lface = lmXY(lm, LEFT_FACE);
  const rface = lmXY(lm, RIGHT_FACE);
  const faceW = rface.x - lface.x;
  if (faceW < 0.001) return 0;
  const centre = (lface.x + rface.x) / 2;
  return ((nose.x - centre) / (faceW / 2)) * 45;
}
function checkBrightness(video) {
  const tmp = document.createElement('canvas');
  tmp.width = 32; tmp.height = 32;
  tmp.getContext('2d').drawImage(video, 0, 0, 32, 32);
  const d = tmp.getContext('2d').getImageData(0,0,32,32).data;
  let sum = 0;
  for (let i = 0; i < d.length; i += 4)
    sum += 0.299*d[i] + 0.587*d[i+1] + 0.114*d[i+2];
  return sum / (32*32);
}

/* ── Face alignment check ── */
function isFaceAligned() {
  if (!lv.lastResults?.multiFaceLandmarks?.length) return false;
  const lm    = lv.lastResults.multiFaceLandmarks[0];
  const lface = lmXY(lm, LEFT_FACE);
  const rface = lmXY(lm, RIGHT_FACE);
  const chin  = lmXY(lm, CHIN);
  const fore  = lmXY(lm, FOREHEAD);
  const faceCX = (lface.x + rface.x) / 2;
  const faceCY = (chin.y  + fore.y)  / 2;
  return Math.abs(faceCX - 0.5) < FACE_ALIGN_MARGIN &&
         Math.abs(faceCY - 0.5) < 0.22;
}

/* ── Check all conditions → enable/disable Capture button ── */
function checkCaptureReady() {
  const allDone  = lv.blinkDetected && lv.leftDetected && lv.rightDetected;
  const faceOk   = lv.lastResults?.multiFaceLandmarks?.length === 1;
  const aligned  = isFaceAligned();
  const btn      = $el('captureBtn');
  const oval     = $el('faceOval');

  // Update oval colour
  if (oval) oval.classList.toggle('aligned', allDone && faceOk && aligned);

  if (!btn) return;

  if (allDone && faceOk && aligned) {
    btn.disabled = false;
    hideAllErrors();
    $el('livenessSubtitle').textContent = '✅ All checks passed — click Capture Photo!';
    $el('livenessInstruction').className = 'liveness-instruction-card ok';
  } else if (allDone && faceOk && !aligned) {
    btn.disabled = true;
    showError('errNotAligned');
    $el('livenessSubtitle').textContent = 'Re-centre your face inside the oval';
    $el('livenessInstruction').className = 'liveness-instruction-card warn';
  } else if (allDone && !faceOk) {
    btn.disabled = true;
    showError('errNoFace');
  }
}

/* ── Main per-frame callback from MediaPipe ── */
function onFaceResults(results) {
  const video   = $el('camVideo');
  const overlay = $el('camOverlayCanvas');
  const ctx     = overlay.getContext('2d');

  overlay.width  = video.videoWidth  || 640;
  overlay.height = video.videoHeight || 480;
  ctx.clearRect(0, 0, overlay.width, overlay.height);

  lv.lastResults = results;
  const faces = results.multiFaceLandmarks;

  // ── Guard: no face ──
  if (!faces || faces.length === 0) {
    if (lv.state === STATE.LOOK_LEFT || lv.state === STATE.LOOK_RIGHT) {
      // Face lost during a movement step — block progression
      lv.faceLostDuring = true;
      showError('errFaceLost');
    } else if (lv.state !== STATE.IDLE && lv.state !== STATE.LOADING && lv.state !== STATE.DONE && lv.state !== STATE.FAIL) {
      showError('errNoFace');
    }
    updateChecklist(false, false);
    return;
  }

  // ── Guard: multiple faces ──
  if (faces.length > 1) {
    showError('errMultiFace');
    updateChecklist(false, false);
    return;
  }

  // If face lost flag was set but face returned, clear it and let user retry
  if (lv.faceLostDuring) {
    lv.faceLostDuring = false;
    hideAllErrors();
  }

  hideAllErrors();
  const lm = faces[0];

  // Draw subtle face mesh
  drawMesh(ctx, lm, overlay.width, overlay.height);

  // ── Brightness guard ──
  if (lv.state !== STATE.IDLE && lv.state !== STATE.LOADING) {
    if (checkBrightness(video) < BRIGHTNESS_THRESH) {
      showError('errDark');
      updateChecklist(true, false);
      return;
    }
  }

  const leftEAR  = eyeAspectRatio(lm, LEFT_EYE);
  const rightEAR = eyeAspectRatio(lm, RIGHT_EYE);
  const avgEAR   = (leftEAR + rightEAR) / 2;
  const yaw      = estimateYaw(lm);
  const eyesClosed = avgEAR < EAR_BLINK_THRESH;
  const aligned  = isFaceAligned();

  updateChecklist(true, aligned && lv.state === STATE.DONE);

  // ── State machine ──
  switch (lv.state) {

    case STATE.STILL:
      if (Math.abs(yaw) < 8 && !eyesClosed) {
        lv.stillCount++;
        if (lv.stillCount >= STILL_FRAMES) transitionTo(STATE.BLINK);
      } else {
        lv.stillCount = 0;
      }
      break;

    case STATE.BLINK:
      if (eyesClosed) {
        lv.blinkConsec++;
      } else {
        if (lv.blinkConsec >= BLINK_CONSEC_MIN && lv.blinkConsec <= BLINK_CONSEC_MAX) {
          lv.blinkDetected = true;
          transitionTo(STATE.LOOK_LEFT);
        }
        lv.blinkConsec = 0;
      }
      break;

    case STATE.LOOK_LEFT:
      // Face must be visible (guarded above). Block if face lost.
      if (!lv.faceLostDuring && yaw > YAW_THRESH) {
        lv.leftDetected = true;
        transitionTo(STATE.LOOK_RIGHT);
      }
      break;

    case STATE.LOOK_RIGHT:
      if (!lv.faceLostDuring && yaw < -YAW_THRESH) {
        lv.rightDetected = true;
        transitionTo(STATE.DONE);
      }
      break;

    case STATE.DONE:
      // Continuously validate alignment for the capture button
      checkCaptureReady();
      break;
  }
}

/* ── Draw face mesh overlay ── */
function drawMesh(ctx, lm, w, h) {
  ctx.fillStyle = 'rgba(61,82,176,0.5)';
  for (let i = 0; i < lm.length; i += 3) {
    const p = lm[i];
    ctx.beginPath();
    ctx.arc(p.x * w, p.y * h, 1.2, 0, Math.PI * 2);
    ctx.fill();
  }
}

/* ── State transition (no timers) ── */
function transitionTo(newState) {
  lv.state = newState;
  hideAllErrors();

  switch (newState) {
    case STATE.STILL:
      lv.stillCount = 0;
      setPills(0);
      setInstruction(STEP_CONFIG[0]);
      break;

    case STATE.BLINK:
      lv.blinkConsec = 0;
      setPills(1);
      setInstruction(STEP_CONFIG[1], 'warn');
      break;

    case STATE.LOOK_LEFT:
      lv.faceLostDuring = false;
      setPills(2);
      setInstruction(STEP_CONFIG[2], 'warn');
      break;

    case STATE.LOOK_RIGHT:
      lv.faceLostDuring = false;
      setPills(3);
      setInstruction(STEP_CONFIG[3], 'warn');
      break;

    case STATE.DONE:
      // Mark all pills done
      for (let i = 0; i < 4; i++) {
        const p = $el('lpill-' + i);
        if (p) p.className = 'liveness-step-pill done';
      }
      $el('livenessIcon').textContent      = '✅';
      $el('livenessTitle').textContent     = 'Liveness verified!';
      $el('livenessSubtitle').textContent  = 'Align your face and click Capture Photo.';
      $el('livenessBadge').textContent     = '✅  Ready to capture!';
      $el('livenessInstruction').className = 'liveness-instruction-card ok';
      // Show capture button — enabled/disabled managed by checkCaptureReady()
      $el('captureBtn').style.display = 'inline-flex';
      // Update checklists
      $el('chk-blink')?.classList.add('done');
      $el('chk-left')?.classList.add('done');
      $el('chk-right')?.classList.add('done');
      break;

    case STATE.FAIL:
      if (lv.camStream) lv.camStream.getTracks().forEach(t => t.stop());
      cancelAnimationFrame(lv.rafId);
      $el('livenessBadge').style.display = 'none';
      $el('retakeBtn').style.display     = 'inline-flex';
      break;
  }
}

/* ── Manual capture — user-triggered ── */
function manualCapture() {
  // Final validation gate
  if (!lv.blinkDetected || !lv.leftDetected || !lv.rightDetected) {
    $el('livenessSubtitle').textContent = '⚠ Complete all liveness steps first.';
    return;
  }
  if (!lv.lastResults?.multiFaceLandmarks?.length) {
    showError('errNoFace');
    return;
  }
  if (lv.lastResults.multiFaceLandmarks.length > 1) {
    showError('errMultiFace');
    return;
  }
  if (!isFaceAligned()) {
    showError('errNotAligned');
    return;
  }

  // All clear — capture the frame
  cancelAnimationFrame(lv.rafId);
  const video = $el('camVideo');
  const cvs   = $el('camCanvas');
  cvs.width   = video.videoWidth  || 640;
  cvs.height  = video.videoHeight || 480;
  cvs.getContext('2d').drawImage(video, 0, 0);

  if (lv.camStream) { lv.camStream.getTracks().forEach(t => t.stop()); lv.camStream = null; }

  video.style.display                  = 'none';
  $el('camOverlayCanvas').style.display = 'none';
  cvs.style.display                    = 'block';
  $el('faceOvalWrap').style.display    = 'none';
  $el('livenessBadge').style.display   = 'none';
  $el('captureBtn').style.display      = 'none';
  $el('retakeBtn').style.display       = 'inline-flex';
  $el('capturedMsg').style.display     = 'flex';
  hideAllErrors();
  $el('submitFaceBtn').disabled        = false;

  $el('faceDataInput').value = cvs.toDataURL('image/jpeg', 0.88);

  $el('livenessIcon').textContent      = '✅';
  $el('livenessTitle').textContent     = 'Photo captured!';
  $el('livenessSubtitle').textContent  = 'Click Complete Registration to finish.';
  $el('livenessInstruction').className = 'liveness-instruction-card ok';
  $el('chk-face')?.classList.add('done');
  $el('chk-aligned')?.classList.add('done');
  lv.state = STATE.DONE;
}

/* ── Prevent submit if face not captured ── */
function validateFaceSubmit() {
  const data = $el('faceDataInput')?.value;
  if (!data) {
    alert('Please complete the face capture before submitting.');
    return false;
  }
  return true;
}

/* ── Start camera + MediaPipe ── */
async function startCam() {
  $el('startBtn').style.display        = 'none';
  $el('camPlaceholder').style.display  = 'none';
  $el('mpLoadingSpinner').style.display = 'flex';

  try {
    lv.camStream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }
    });
  } catch (e) {
    $el('mpLoadingSpinner').style.display = 'none';
    $el('startBtn').style.display = 'inline-flex';
    $el('camPlaceholder').style.display = 'flex';
    const el = $el('errNoFace');
    if (el) {
      el.innerHTML = '📵 <strong>Camera access denied.</strong> Allow camera permissions in your browser and try again.';
      el.style.display = 'flex';
    }
    return;
  }

  const video = $el('camVideo');
  video.srcObject = lv.camStream;
  await new Promise(resolve => video.addEventListener('loadeddata', resolve, { once: true }));

  video.style.display                 = 'block';
  $el('camOverlayCanvas').style.display = 'block';
  $el('faceOvalWrap').style.display   = 'flex';
  $el('livenessSteps').style.display  = 'block';

  const oc = $el('camOverlayCanvas');
  oc.width  = video.videoWidth  || 640;
  oc.height = video.videoHeight || 480;

  // Initialise MediaPipe FaceMesh
  lv.faceMesh = new FaceMesh({
    locateFile: file => `https://cdn.jsdelivr.net/npm/@mediapipe/face_mesh/${file}`
  });
  lv.faceMesh.setOptions({
    maxNumFaces: 1,
    refineLandmarks: true,
    minDetectionConfidence: 0.6,
    minTrackingConfidence:  0.5,
  });
  lv.faceMesh.onResults(onFaceResults);

  $el('mpLoadingSpinner').style.display = 'none';

  lv.state = STATE.STILL;
  transitionTo(STATE.STILL);
  runDetectionLoop();
}

/* ── rAF detection loop ── */
function runDetectionLoop() {
  const video = $el('camVideo');
  async function loop() {
    if (lv.state === STATE.FAIL || lv.state === STATE.IDLE) return;
    // Keep running in DONE state so checkCaptureReady() keeps monitoring alignment
    if (video.readyState >= 2) await lv.faceMesh.send({ image: video });
    lv.rafId = requestAnimationFrame(loop);
  }
  lv.rafId = requestAnimationFrame(loop);
}

/* ── Retake — full reset ── */
function retake() {
  cancelAnimationFrame(lv.rafId);
  if (lv.camStream) { lv.camStream.getTracks().forEach(t => t.stop()); }

  lv = {
    state: STATE.IDLE, camStream: null, faceMesh: null, rafId: null,
    stillCount: 0, blinkConsec: 0,
    blinkDetected: false, leftDetected: false, rightDetected: false,
    lastResults: null, faceLostDuring: false,
  };

  // Reset DOM
  $el('camVideo').srcObject              = null;
  $el('camVideo').style.display          = 'none';
  $el('camCanvas').style.display         = 'none';
  $el('camOverlayCanvas').style.display  = 'none';
  $el('camOverlayCanvas').getContext('2d').clearRect(0, 0, 640, 480);
  $el('faceOvalWrap').style.display      = 'none';
  $el('livenessBadge').style.display     = 'none';
  $el('livenessSteps').style.display     = 'none';
  $el('capturedMsg').style.display       = 'none';
  $el('submitFaceBtn').disabled          = true;
  $el('retakeBtn').style.display         = 'none';
  $el('captureBtn').style.display        = 'none';
  $el('captureBtn').disabled             = true;
  $el('startBtn').style.display          = 'inline-flex';
  $el('camPlaceholder').style.display    = 'flex';
  $el('faceDataInput').value             = '';
  $el('mpLoadingSpinner').style.display  = 'none';
  hideAllErrors();

  // Reset oval
  $el('faceOval')?.classList.remove('aligned');

  // Reset pills
  for (let i = 0; i < 4; i++) {
    const p = $el('lpill-' + i);
    if (p) p.className = 'liveness-step-pill';
  }

  // Reset checklist
  ['chk-blink','chk-left','chk-right','chk-face','chk-aligned'].forEach(id =>
    $el(id)?.classList.remove('done')
  );
}

/* ══════════════════════════════════════════════════════════════
   OTP INPUT — navigation & paste
══════════════════════════════════════════════════════════════ */
function otpNext(el, idx) {
  el.value = el.value.replace(/\D/,'');
  if (el.value && idx < 5)
    document.querySelectorAll('.otp-digit')[idx + 1]?.focus();
}
function otpBack(e, el) {
  if (e.key === 'Backspace' && !el.value) {
    const p = el.previousElementSibling;
    if (p?.classList.contains('otp-digit')) p.focus();
  }
}
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.otp-digit').forEach(el => {
    el.addEventListener('paste', e => {
      e.preventDefault();
      const digits = e.clipboardData.getData('text').replace(/\D/g,'').split('').slice(0,6);
      document.querySelectorAll('.otp-digit').forEach((d, j) => { if (digits[j]) d.value = digits[j]; });
      document.querySelectorAll('.otp-digit')[Math.min(digits.length, 5)]?.focus();
    });
  });
});

/* ══════════════════════════════════════════════════════════════
   OTP RESEND COOLDOWN
══════════════════════════════════════════════════════════════ */
(function() {
  const btn = document.getElementById('resendBtn'); if (!btn) return;
  let cd = 30;
  btn.textContent = `Resend OTP (${cd}s)`;
  btn.style.pointerEvents = 'none'; btn.style.opacity = '.5';
  const t = setInterval(() => {
    cd--;
    if (cd <= 0) {
      clearInterval(t);
      btn.textContent = 'Resend OTP';
      btn.style.pointerEvents = ''; btn.style.opacity = '';
    } else {
      btn.textContent = `Resend OTP (${cd}s)`;
    }
  }, 1000);
})();

/* ══════════════════════════════════════════════════════════════
   MEDIAPIPE CDN — loaded only on Step 4
══════════════════════════════════════════════════════════════ */
(function () {
  if (!document.getElementById('faceForm')) return;
  const CDN = 'https://cdn.jsdelivr.net/npm/@mediapipe/';
  [
    CDN + 'camera_utils/camera_utils.js',
    CDN + 'drawing_utils/drawing_utils.js',
    CDN + 'face_mesh/face_mesh.js',
  ].forEach(src => {
    const s = document.createElement('script');
    s.src = src; s.async = false;
    s.onerror = () => console.warn('Failed to load MediaPipe:', src);
    document.head.appendChild(s);
  });
})();
</script>
</body>
</html>