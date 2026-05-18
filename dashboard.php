<?php
$title = "Dashboard";
require_once __DIR__ . "/config.php";
require_login();

$uid  = (int)$_SESSION['user']['id'];
$user = $pdo->prepare("SELECT * FROM users WHERE id=?");
$user->execute([$uid]); $user = $user->fetch();
if (!$user) {
  header("Location: logout.php");
  exit;
}
$role = $user['role'];
$retryAvailableAt = !empty($user['verification_retry_available_at']) ? strtotime($user['verification_retry_available_at']) : 0;
$canRetryVerification = $role === 'resident' && $user['verification_status'] === 'rejected' && ($retryAvailableAt === 0 || $retryAvailableAt <= time());
$retryAvailableLabel = $retryAvailableAt > time() ? date('M d, Y H:i', $retryAvailableAt) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile_picture') {
  verify_csrf();
  if (!empty($_FILES['profile_picture']['name'])) {
    $upload = safe_upload($_FILES['profile_picture'], 'profiles', ['image/jpeg','image/png','image/webp'], 5 * 1024 * 1024);
    if ($upload['ok']) {
      $pdo->prepare("UPDATE users SET profile_image_path=? WHERE id=?")->execute([$upload['path'], $uid]);
      $_SESSION['user']['profile_image_path'] = $upload['path'];
      flash_set("Profile picture updated.", "success");
    } else {
      flash_set($upload['error'], "error");
    }
  }
  header("Location: dashboard.php"); exit;
}


// Stats relevant to the user
$donated = $pdo->prepare("SELECT COALESCE(SUM(amount),0) s FROM donations WHERE donor_id=?");
$donated->execute([$uid]); $dr = $donated->fetch(); $donated = (float)($dr ? $dr['s'] : 0);

$unread = $pdo->prepare("SELECT COUNT(*) c FROM messages WHERE receiver_id=? AND is_read=0");
$unread->execute([$uid]); $ur = $unread->fetch(); $unread = (int)($ur ? $ur['c'] : 0);


// Resident-specific
$my = []; $totalRaised = 0;
if ($role === 'resident' || $role === 'admin') {
  $myQ = $pdo->prepare("SELECT * FROM campaigns WHERE user_id=? ORDER BY created_at DESC");
  $myQ->execute([$uid]); $my = $myQ->fetchAll();
  $raisedQ = $pdo->prepare("SELECT COALESCE(SUM(raised_amount),0) s FROM campaigns WHERE user_id=?");
  $raisedQ->execute([$uid]); $rr = $raisedQ->fetch(); $totalRaised = (float)($rr ? $rr['s'] : 0);
}

require_once __DIR__ . "/partials/header.php";

// Determine verification display for residents
$vStatus = $user['verification_status'] ?? 'pending';
?>

<!-- Role-specific banner for pending residents -->
<?php if ($role === 'resident' && $vStatus === 'pending'): ?>
  <div class="flash warn" style="margin-bottom:16px">
    ⏳ <strong>Your account is pending verification.</strong> An admin will review your submitted ID and face photo.
    You can browse campaigns, edit your profile picture, and use your account while waiting. Campaign creation remains restricted until approval.
  </div>
<?php elseif ($role === 'resident' && $vStatus === 'rejected'): ?>
  <div class="flash error" style="margin-bottom:16px">
    ❌ <strong>Your verification was rejected.</strong> Reason: <?= h($user['rejection_reason'] ?? 'No reason provided.') ?>
    <?php if ($canRetryVerification): ?>
      <br><a class="btn btn-primary btn-sm" href="verification_retry.php" style="margin-top:10px;display:inline-flex">Retry verification</a>
    <?php elseif ($retryAvailableLabel): ?>
      <br><span style="display:block;margin-top:10px">You can retry after <?= h($retryAvailableLabel) ?>.</span>
    <?php else: ?>
      <br><span style="display:block;margin-top:10px">Please wait for admin instructions before resubmitting.</span>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="dash-welcome">
  <div>
    <h2>Hi, <?= h($user['first_name']) ?>! 👋</h2>
    <p>
      <?php if ($role==='admin') echo 'Welcome, Admin. Manage users and campaigns below.';
            elseif ($role==='resident') echo 'Welcome to your BayanihanHub dashboard.';
            else echo 'Thank you for supporting our community!'; ?>
    </p>
    <div class="row wrap" style="gap:8px;margin-top:12px;width:100%;flex-wrap:wrap;align-items:center;box-sizing:border-box">
      <?php if ($role==='resident' && $vStatus==='approved'): ?>
        <a class="btn btn-gold btn-sm" href="create_campaign.php">+ New Campaign</a>
      <?php endif; ?>
      <a class="btn btn-ghost btn-sm" style="color:white;border-color:rgba(255,255,255,.4)" href="campaigns.php">Browse Campaigns</a>
      <a class="btn btn-ghost btn-sm" style="color:white;border-color:rgba(255,255,255,.4)" href="messages.php">
        Messages <?php if($unread>0): ?><span style="background:#ef4444;padding:1px 6px;border-radius:99px;font-size:11px"><?= h($unread) ?></span><?php endif; ?>
      </a>
      <?php if ($role==='admin'): ?>
        <a class="btn btn-gold btn-sm" href="admin/pending.php">⚙️ Admin Panel</a>
        <a class="btn btn-gold btn-sm" href="admin/users.php">👥 Users</a>
      <?php endif; ?>
    </div>
  </div>
  <div style="flex-shrink:0;display:flex;align-items:center;justify-content:center">
    <?php if (!empty($user['profile_image_path'])): ?>
      <img src="<?= h($user['profile_image_path']) ?>" class="dash-avatar-img" alt="Profile">
    <?php else: ?>
      <div class="dash-avatar-init"><?= strtoupper(substr($user['first_name'],0,1)) ?></div>
    <?php endif; ?>
  </div>
</div>

<!-- KPIs -->
<div class="grid grid-4" style="margin-bottom:28px">
  <div class="kpi"><div class="kpi-label">Total Donated</div><div class="kpi-num">₱<?= number_format($donated,0) ?></div></div>
  <?php if ($role!=='donor'): ?>
    <div class="kpi"><div class="kpi-label">My Campaigns</div><div class="kpi-num"><?= count($my) ?></div></div>
    <div class="kpi"><div class="kpi-label">Total Raised</div><div class="kpi-num">₱<?= number_format($totalRaised,0) ?></div></div>
  <?php else: ?>
    <div class="kpi"><div class="kpi-label">Account Type</div><div class="kpi-num" style="font-size:18px">💚 Donor</div></div>
    <div class="kpi"><div class="kpi-label">Status</div><div class="kpi-num" style="font-size:16px">✔ Active</div></div>
  <?php endif; ?>
  <div class="kpi"><div class="kpi-label">Unread Messages</div><div class="kpi-num"><?= h($unread) ?></div></div>
</div>


<div class="grid grid-2">
  <!-- Profile Card -->
  <div class="card">
    <div class="card-header">
      <h3>My Profile</h3>
      <?php
        if ($role === 'admin') echo '<span class="pill ok">🔐 Admin</span>';
        elseif ($role === 'donor') echo '<span class="pill ok">💚 Donor</span>';
        elseif ($vStatus==='approved') echo '<span class="pill verified">✔ Verified Resident</span>';
        elseif ($vStatus==='rejected') echo '<span class="pill bad">✕ Rejected</span>';
        else echo '<span class="pill pending">⏳ Pending Verification</span>';
      ?>
    </div>
    <form method="post" enctype="multipart/form-data" style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="update_profile_picture">
      <input class="input" type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp" style="flex:1;min-width:180px">
      <button class="btn btn-ghost btn-sm" type="submit">Update Profile Picture</button>
    </form>
    <div style="display:flex;flex-direction:column;gap:10px">
      <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Full Name</span><span class="font-bold"><?= h($user['full_name']) ?></span></div>
      <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Email</span><span><?= h($user['email']) ?></span></div>
      <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Phone</span><span><?= h($user['phone']?:'—') ?></span></div>
      <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Role</span><span class="font-bold"><?= ucfirst($role) ?></span></div>
      <?php if ($role === 'resident'): ?>
        <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Address</span><span><?= h($user['address']?:'—') ?></span></div>
        <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Barangay</span><span><?= h($user['barangay']?:'—') ?></span></div>
        <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">ID Type</span>
          <span><?php
            $idLabels=['student_id'=>'Student ID','birth_cert'=>'Birth Certificate','national_id'=>'National ID','drivers_license'=>"Driver's License"];
            echo h($idLabels[$user['id_type']]??'Not provided');
          ?></span>
        </div>
        <div class="row"><span style="width:130px;color:var(--gray);font-size:13px;font-weight:600">Verification</span>
          <span class="<?= $vStatus==='approved'?'pill ok':($vStatus==='rejected'?'pill bad':'pill pending') ?>">
            <?= $vStatus==='approved'?'✔ Approved':($vStatus==='rejected'?'✕ Rejected':'⏳ Pending') ?>
          </span>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($role==='resident' && $user['id_image_path']): ?>
      <div style="margin-top:16px">
        <div class="text-xs text-gray font-bold" style="margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Submitted ID</div>
        <img src="<?= h($user['id_image_path']) ?>" style="max-width:100%;max-height:120px;border-radius:10px;border:1px solid var(--border)">
      </div>
    <?php endif; ?>
  </div>

  <!-- Campaigns / Donor view -->
  <div class="card">
    <?php if ($role === 'resident' || $role === 'admin'): ?>
      <div class="card-header">
        <h3>My Campaigns</h3>
        <?php if ($role==='resident' && $vStatus==='approved'): ?>
          <a class="btn btn-primary btn-sm" href="create_campaign.php">+ New</a>
        <?php endif; ?>
      </div>
      <?php if (!$my): ?>
        <div style="text-align:center;padding:30px;color:var(--gray)">
          <div style="font-size:48px;margin-bottom:12px">📋</div>
          <p>No campaigns yet.</p>
          <?php if ($vStatus==='approved'): ?>
            <a class="btn btn-primary btn-sm" href="create_campaign.php" style="margin-top:12px">Create your first campaign</a>
          <?php else: ?>
            <p class="text-xs text-gray" style="margin-top:8px">Available after verification.</p>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Campaign</th><th>Status</th><th>Progress</th></tr></thead>
            <tbody>
              <?php foreach ($my as $c):
                $pct = ($c['goal_amount']>0) ? min(100,($c['raised_amount']/$c['goal_amount'])*100) : 0;
                $pill = $c['status']==='Approved'?'ok':($c['status']==='Rejected'?'bad':'pending');
              ?>
                <tr>
                  <td>
                    <div class="font-bold" style="font-size:13px"><?= h($c['title']) ?></div>
                    <div class="text-xs text-gray"><?= h($c['category']) ?> · <?= date('M d, Y',strtotime($c['created_at'])) ?></div>
                  </td>
                  <td><span class="pill <?= h($pill) ?>"><?= h($c['status']) ?></span></td>
                  <td style="min-width:100px">
                    <div class="progress"><div class="progress-fill" style="width:<?= h($pct) ?>%"></div></div>
                    <div class="text-xs text-gray" style="margin-top:3px">₱<?= number_format((float)$c['raised_amount'],0) ?> / ₱<?= number_format((float)$c['goal_amount'],0) ?></div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    <?php else: // donor ?>
      <div class="card-header"><h3>How to Donate</h3></div>
      <div style="text-align:center;padding:20px;color:var(--gray)">
        <div style="font-size:48px;margin-bottom:12px">💚</div>
        <p class="text-sm">As an External Donor, you can browse campaigns and donate to verified Sta. Lucia residents.</p>
        <a class="btn btn-primary" href="campaigns.php" style="margin-top:16px">Browse Campaigns</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . "/partials/footer.php"; ?>
