<?php
$title = "Campaigns";
require_once __DIR__ . "/config.php";

$view     = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$category = trim($_GET['category'] ?? '');
$q        = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'active');

$catEmoji = ['Education Support'=>'🎓','Fire Relief'=>'🔥','Homeless Support'=>'🏠','Emergency Medical'=>'🏥','Housing Support'=>'🏘️','Livelihood'=>'💼'];
$catClass = ['Education Support'=>'cat-education','Fire Relief'=>'cat-fire','Homeless Support'=>'cat-homeless','Emergency Medical'=>'cat-medical','Housing Support'=>'cat-housing','Livelihood'=>'cat-livelihood'];
$cats     = ['','Education Support','Fire Relief','Homeless Support','Emergency Medical','Housing Support','Livelihood'];

if ($view > 0) {
  $stmt = $pdo->prepare("SELECT c.*, u.full_name, u.first_name, u.face_image_path, u.verification_status, u.role AS owner_role, u.id AS owner_id FROM campaigns c JOIN users u ON u.id=c.user_id WHERE c.id=? AND c.status IN ('Approved','Completed')");
  $stmt->execute([$view]);
  $c = $stmt->fetch();
  if (!$c) { flash_set("Campaign not found or not yet approved.","warn"); header("Location: campaigns.php"); exit; }

  $docs = $pdo->prepare("SELECT * FROM documents WHERE campaign_id=?");
  $docs->execute([$view]); $docs = $docs->fetchAll();

  $recentDonors = $pdo->prepare("SELECT d.amount,d.created_at,d.is_anonymous,u.full_name FROM donations d JOIN users u ON u.id=d.donor_id WHERE d.campaign_id=? ORDER BY d.created_at DESC LIMIT 5");
  $recentDonors->execute([$view]); $recentDonors = $recentDonors->fetchAll();

  $pct = ($c['goal_amount']>0) ? min(100,($c['raised_amount']/$c['goal_amount'])*100) : 0;
  $remainingAmount = max(0, (float)$c['goal_amount'] - (float)$c['raised_amount']);
  $isCompleted = ($c['status'] === 'Completed') || $remainingAmount <= 0;
  if ($isCompleted) {
    $pdo->prepare("UPDATE campaigns SET status='Completed' WHERE id=? AND status='Approved'")->execute([$view]);
  }
  $cat = $c['category']; $cls = $catClass[$cat]??'cat-housing'; $emoji = $catEmoji[$cat]??'📋';
  require_once __DIR__ . "/partials/header.php";
  ?>

  <div class="page-hero" style="position:relative;left:50%;width:100vw;max-width:100vw;transform:translateX(-50%);margin-top:-42px;padding-top:0;">
    <div class="container" style="padding:0 52px;">
      <a href="campaigns.php" class="btn btn-ghost btn-sm" style="margin-bottom:18px">← Back to Campaigns</a>
      <span class="cat-badge <?= h($cls) ?>"><?= h($cat) ?></span>
      <h1><?= h($c['title']) ?></h1>
      <p>Verified campaign by <?= h($c['full_name']) ?></p>
    </div>
  </div>

  <div class="grid grid-2">
    <div>
      <div class="card" style="margin-bottom:20px">
        <div class="campaign-card-placeholder" style="height:220px;font-size:72px"><?= $emoji ?></div>
        <div style="padding-top:22px">
          <div class="requester-row">
            <div class="requester-avatar"><?= strtoupper(substr($c['first_name'],0,1)) ?></div>
            <div>
              <div class="font-bold"><?= h($c['full_name']) ?></div>
              <?php if ($c['verification_status']==='approved'): ?><span class="pill verified">✔ Verified Resident</span><?php endif; ?>
            </div>
          </div>
          <p style="margin-top:16px;line-height:1.75"><?= nl2br(h($c['description'])) ?></p>
          <?php if ($docs): ?>
            <hr class="divider">
            <h3 style="font-size:18px;margin-bottom:12px">Supporting Documents</h3>
            <div class="row wrap">
              <?php foreach ($docs as $d): ?>
                <a href="<?= h($d['file_path']) ?>" target="_blank" class="btn btn-ghost btn-sm">📎 <?= h($d['doc_type']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($recentDonors): ?>
        <div class="card">
          <div class="card-header"><h3>Recent Donors</h3></div>
          <?php foreach ($recentDonors as $d):
              $rawName = $d['full_name'] ?? '';
              $cleanName = (!empty($d['is_anonymous']))
                ? 'Anonymous'
                : nl2br(h(str_replace(["\\n", '/n'], "\n", $rawName)));
              $dinit = (!empty($d['is_anonymous'])) ? '?' : strtoupper(substr($rawName, 0, 1));
          ?>
            <div class="row between" style="padding:12px 0;border-bottom:1px solid var(--border)">
              <div class="row"><div class="requester-avatar"><?= h($dinit) ?></div><span class="font-bold"><?= $cleanName ?></span></div>
              <span class="text-green font-bold">₱<?= number_format((float)$d['amount'],0) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div>
      <div class="card" style="margin-bottom:20px;text-align:center">
        <div class="kpi-num">₱<?= number_format((float)$c['raised_amount'],0) ?></div>
        <div class="kpi-label">raised of ₱<?= number_format((float)$c['goal_amount'],0) ?> goal</div>
        <div class="progress" style="margin-top:18px"><div class="progress-fill" style="width:<?= h($pct) ?>%"></div></div>
        <div class="text-sm text-gray" style="margin-top:8px"><?= round($pct) ?>% funded</div>
      </div>

      <div class="card" style="margin-bottom:20px">
        <div class="card-header"><h3>Make a Donation</h3></div>
        <?php $isOwner = is_logged_in() && (int)$_SESSION['user']['id'] === (int)$c['user_id']; ?>
        <?php if (!is_logged_in()): ?>
          <div style="text-align:center;padding:24px"><p>Please log in to donate.</p><a class="btn btn-gold" href="login.php" style="margin-top:14px">Log In to Donate</a></div>
        <?php elseif ($isOwner): ?>
          <div style="text-align:center;padding:24px"><p>This is your campaign. You cannot donate to your own campaign.</p></div>
        <?php elseif ($isCompleted): ?>
          <div style="text-align:center;padding:24px"><div style="font-size:42px;margin-bottom:10px">🎉</div><h3>Goal Reached</h3><p>This campaign has reached its goal and is now completed.</p></div>
        <?php else: ?>
          <form method="post" id="donateForm" action="donate.php" data-remaining="<?= h($remainingAmount) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="campaign_id" value="<?= h($c['id']) ?>">
            <input type="hidden" name="pay_method" value="maya">
            <div class="form-group"><label>Donation Amount (₱) <span class="req">*</span></label><input class="input" type="number" name="amount" id="donationAmount" min="10" max="<?= h($remainingAmount) ?>" step="1" placeholder="Remaining: ₱<?= h(number_format($remainingAmount,0)) ?>" required><div class="text-xs text-gray" style="margin-top:6px">Maximum donation for this campaign is ₱<?= h(number_format($remainingAmount,0)) ?>.</div></div>
            <div class="row wrap" style="margin-bottom:16px"><?php foreach ([100,250,500,1000,2500] as $amt): if ($amt <= $remainingAmount): ?><button type="button" class="btn btn-ghost btn-sm" onclick="setAmt(<?= $amt ?>)">₱<?= number_format($amt) ?></button><?php endif; endforeach; ?><button type="button" class="btn btn-ghost btn-sm" onclick="setAmt(<?= h($remainingAmount) ?>)">Donate Remaining ₱<?= number_format($remainingAmount,0) ?></button></div>
            <div class="form-group"><label>Leave a message <span class="hint">(optional)</span></label><textarea class="input" name="message" rows="2" placeholder="Write an encouraging message…"></textarea></div>

            <!-- ── Anonymous Donation Toggle ── -->
            <div class="anon-toggle-row">
              <div class="anon-toggle-label">
                <span class="anon-icon">🕵️</span>
                <div>
                  <div class="anon-title">Donate Anonymously</div>
                  <div class="anon-sub" id="anonSubText">Your name will be shown to the campaign owner.</div>
                </div>
              </div>
              <label class="ios-toggle">
                <input type="checkbox" name="is_anonymous" id="anonToggle" value="1">
                <span class="ios-toggle-track">
                  <span class="ios-toggle-thumb"></span>
                </span>
              </label>
            </div>
            <!-- ── End Anonymous Toggle ── -->

            <div class="flash warn">💳 You will be redirected to Maya's secure checkout to complete your payment.</div>
            <button class="btn btn-gold btn-block" type="submit" id="donateBtn">💳 Pay with Maya <span class="spinner"></span></button>
          </form>
        <?php endif; ?>
      </div>

      <?php if (is_logged_in() && $_SESSION['user']['id'] != $c['user_id']): ?>
        <div class="card" style="text-align:center">
          <p style="margin-bottom:14px">Have questions about this campaign?</p>
          <a class="btn btn-ghost btn-block" href="messages.php?to=<?= h($c['user_id']) ?>&campaign=<?= h($c['id']) ?>">💬 Message <?= h($c['first_name']) ?></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <script>
  function setAmt(n){
    var input = document.getElementById('donationAmount');
    if (!input) return;
    var max = parseFloat(input.max || '0');
    n = parseFloat(n || '0');
    input.value = max > 0 ? Math.min(n, max) : n;
  }
  document.getElementById('donateForm')?.addEventListener('submit',function(e){
    var input = document.getElementById('donationAmount');
    var max = parseFloat(input?.max || '0');
    var val = parseFloat(input?.value || '0');
    if (max > 0 && val > max) {
      e.preventDefault();
      alert('Donation amount cannot exceed the remaining goal amount of ₱' + max.toLocaleString() + '.');
      return;
    }
    document.getElementById('donateBtn').classList.add('loading');
  });

  // Anonymous toggle — update subtitle text on change
  (function(){
    var toggle = document.getElementById('anonToggle');
    var sub    = document.getElementById('anonSubText');
    if (!toggle || !sub) return;
    toggle.addEventListener('change', function() {
      sub.textContent = this.checked
        ? 'Your name will be hidden — you will appear as "Anonymous".'
        : 'Your name will be shown to the campaign owner.';
    });
  })();
  </script>
  <?php require_once __DIR__ . "/partials/footer.php"; exit;
}

$where  = "WHERE c.status='Approved'";
if ($statusFilter === 'completed') {
  $where = "WHERE c.status='Completed'";
} elseif ($statusFilter === 'all') {
  $where = "WHERE c.status IN ('Approved','Completed')";
}
$params = [];
if ($category && in_array($category, $cats)) { $where .= " AND c.category=?"; $params[] = $category; }
if ($q) { $where .= " AND (c.title LIKE ? OR c.description LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
$stmt = $pdo->prepare("SELECT c.*, u.full_name, u.first_name, u.verification_status FROM campaigns c JOIN users u ON u.id=c.user_id $where ORDER BY c.created_at DESC");
$stmt->execute($params);
$campaigns = $stmt->fetchAll();
require_once __DIR__ . "/partials/header.php";
?>

<div class="page-hero" style="position: relative; left: 50%; transform: translateX(-50%); width: 100vw; max-width: 100vw; box-sizing: border-box;">
  <div class="container" style="padding: 0 52px; text-align:left;">
    <h1><?= $statusFilter === 'completed' ? 'Completed Campaigns' : 'Active Campaigns' ?></h1>
    <p><?= $statusFilter === 'completed' ? 'Campaigns that already reached their goal.' : 'All campaigns are manually verified before appearing here.' ?></p>
  </div>
</div>

<div class="container">
<div class="row wrap" style="margin-bottom:18px">
  <a class="btn <?= $statusFilter==='active' ? 'btn-gold' : 'btn-ghost' ?>" href="campaigns.php?status=active">Active Campaigns</a>
  <a class="btn <?= $statusFilter==='completed' ? 'btn-gold' : 'btn-ghost' ?>" href="campaigns.php?status=completed">Completed Campaigns</a>
  <a class="btn <?= $statusFilter==='all' ? 'btn-gold' : 'btn-ghost' ?>" href="campaigns.php?status=all">All Campaigns</a>
</div>

<div class="card" style="margin-bottom:26px">
  <form method="get" class="row wrap" style="align-items:center">
    <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
    <input class="input" name="q" value="<?= h($q) ?>" placeholder="Search campaigns…" style="flex:1;min-width:240px">
    <select class="input" name="category" style="width:230px">
      <option value="">All Categories</option>
      <?php foreach (array_filter($cats) as $cat): ?>
        <option value="<?= h($cat) ?>" <?= $category===$cat?'selected':'' ?>><?= h($catEmoji[$cat]??'') ?> <?= h($cat) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-gold" type="submit">Filter</button>
    <?php if ($q||$category): ?><a class="btn btn-ghost" href="campaigns.php?status=<?= h($statusFilter) ?>">Clear</a><?php endif; ?>
    <?php if (is_logged_in() && current_role()==='resident' && ($_SESSION['user']['verification_status']??'')==='approved'): ?>
      <a class="btn btn-primary" href="create_campaign.php">+ New Campaign</a>
    <?php endif; ?>
  </form>
</div>

<?php if (!$campaigns): ?>
  <div class="card" style="text-align:center;padding:44px"><div style="font-size:48px;margin-bottom:12px">🔍</div><h3>No campaigns found</h3><p>Try a different search or category filter.</p></div>
<?php else: ?>
  <div class="grid grid-3">
    <?php foreach ($campaigns as $c):
      $pct   = ($c['goal_amount']>0) ? min(100,($c['raised_amount']/$c['goal_amount'])*100) : 0;
      $cat   = $c['category']; $cls = $catClass[$cat] ?? 'cat-housing'; $emoji = $catEmoji[$cat] ?? '📋';
    ?>
      <div class="campaign-card">
        <div class="campaign-card-placeholder"><?= $emoji ?></div>
        <div class="campaign-card-body">
          <div class="row between" style="gap:8px"><span class="cat-badge <?= h($cls) ?>"><?= h($cat) ?></span><?php if ($c['status']==='Completed'): ?><span class="pill ok">Goal Reached</span><?php endif; ?></div>
          <h3><?= h($c['title']) ?></h3>
          <p><?= h(strlen($c['description']) > 120 ? substr($c['description'],0,120).'…' : $c['description']) ?></p>
          <div class="requester-row"><div class="requester-avatar"><?= strtoupper(substr($c['first_name'],0,1)) ?></div><span class="text-sm text-gray"><?= h($c['full_name']) ?></span></div>
          <div class="progress-wrap"><div class="progress"><div class="progress-fill" style="width:<?= h($pct) ?>%"></div></div><div class="progress-labels"><span class="progress-raised">₱<?= number_format((float)$c['raised_amount'],0) ?> raised</span><span>Goal: ₱<?= number_format((float)$c['goal_amount'],0) ?></span></div></div>
          <div class="row" style="margin-top:16px"><a class="btn btn-gold btn-sm" href="campaigns.php?view=<?= h($c['id']) ?>"><?= $c['status']==='Completed' ? 'View Completed' : 'View Details' ?></a><?php if (is_logged_in() && $_SESSION['user']['id'] != $c['user_id']): ?><a class="btn btn-ghost btn-sm" href="messages.php?to=<?= h($c['user_id']) ?>&campaign=<?= h($c['id']) ?>">💬</a><?php endif; ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . "/partials/footer.php"; ?>
