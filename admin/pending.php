<?php
$title = "Admin — Campaigns";
require_once __DIR__ . "/../config.php";
require_admin();

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
  verify_csrf();
  $cid    = (int)($_POST['cid'] ?? 0);
  $action = $_POST['action'];
  $reason = trim((string)($_POST['rejection_note'] ?? ''));
  if (!in_array($action,['Approved','Rejected'], true) || $cid <= 0) {
    flash_set("Invalid action.", "error");
    header("Location: pending.php"); exit;
  }
  if ($action === 'Rejected' && $reason === '') {
    flash_set("A rejection reason is required to reject a campaign.", "error");
    header("Location: pending.php"); exit;
  }

  $campaign = $pdo->prepare("SELECT user_id,title FROM campaigns WHERE id=?");
  $campaign->execute([$cid]);
  $campaign = $campaign->fetch();
  if (!$campaign) {
    flash_set("Campaign not found.", "error");
    header("Location: pending.php"); exit;
  }

  $pdo->prepare("UPDATE campaigns SET status=? WHERE id=?")->execute([$action,$cid]);
  if ($action === 'Rejected') {
    notify_user((int)$campaign['user_id'], 'campaign', 'Campaign rejected', 'Your campaign "' . $campaign['title'] . '" was rejected. Reason: ' . $reason, '');
  }
  flash_set("Campaign " . $action . ".", $action==='Approved'?'success':'warn');
  header("Location: pending.php"); exit;
}

$pending  = $pdo->query("SELECT c.*,u.full_name,u.email,u.verification_status,u.face_image_path,u.profile_image_path FROM campaigns c JOIN users u ON u.id=c.user_id WHERE c.status='Pending' ORDER BY c.created_at ASC")->fetchAll();
$approved = (int)(($r=$pdo->query("SELECT COUNT(*) c FROM campaigns WHERE status='Approved'")->fetch()) ? $r['c'] : 0);
$pendingUsers = (int)(($r=$pdo->query("SELECT COUNT(*) c FROM users WHERE role='resident' AND verification_status='pending'")->fetch()) ? $r['c'] : 0);
$totalUsers   = (int)(($r=$pdo->query("SELECT COUNT(*) c FROM users")->fetch()) ? $r['c'] : 0);
$totalDonated = (float)(($r=$pdo->query("SELECT COALESCE(SUM(amount),0) s FROM donations")->fetch()) ? $r['s'] : 0);

require_once __DIR__ . "/../partials/header.php";
?>
<div class="section-head">
  <div style="flex:1;min-width:0">
    <h2>Admin Panel</h2>
    <p>Review campaigns and manage the platform.</p>
  </div>
  <a href="users.php" class="btn btn-primary btn-sm" style="flex-shrink:0;white-space:nowrap">👥 Manage Users <?php if($pendingUsers>0): ?><span style="background:#ef4444;padding:1px 6px;border-radius:99px;font-size:11px;margin-left:4px"><?= $pendingUsers ?></span><?php endif; ?></a>
</div>

<div class="grid grid-4" style="margin-bottom:28px">
  <div class="kpi"><div class="kpi-label">Pending Campaigns</div><div class="kpi-num text-gold"><?= count($pending) ?></div></div>
  <div class="kpi"><div class="kpi-label">Approved Campaigns</div><div class="kpi-num"><?= $approved ?></div></div>
  <div class="kpi"><div class="kpi-label">Total Users</div><div class="kpi-num"><?= $totalUsers ?></div></div>
  <div class="kpi"><div class="kpi-label">Total Donated</div><div class="kpi-num">₱<?= number_format($totalDonated,0) ?></div></div>
</div>

<div class="row" style="gap:10px;margin-bottom:20px">
  <a href="users.php?filter=pending" class="btn btn-ghost btn-sm">⏳ Pending Verifications (<?= $pendingUsers ?>)</a>
  <a href="users.php" class="btn btn-ghost btn-sm">👥 All Users</a>
</div>

<?php if (!$pending): ?>
  <div class="card" style="text-align:center;padding:60px;color:var(--gray)">
    <div style="font-size:56px;margin-bottom:16px">✅</div>
    <h3>All caught up!</h3>
    <p class="text-sm" style="margin-top:8px">No campaigns waiting for review.</p>
  </div>
<?php else: ?>
  <div style="display:flex;flex-direction:column;gap:20px">
    <?php foreach ($pending as $c):
      $docs = $pdo->prepare("SELECT * FROM documents WHERE campaign_id=?");
      $docs->execute([$c['id']]); $docs=$docs->fetchAll();
    ?>
      <div class="card">
        <div class="row between wrap" style="gap:12px;margin-bottom:16px">
          <div>
            <h3 style="font-size:17px;font-weight:800"><?= h($c['title']) ?></h3>
            <div class="text-sm text-gray"><?= h($c['category']) ?> · Submitted <?= date('M d, Y \a\t h:i A',strtotime($c['created_at'])) ?></div>
          </div>
          <span class="pill pending">⏳ Pending</span>
        </div>

        <div class="grid grid-2" style="margin-bottom:16px;gap:16px">
          <div>
            <div class="text-xs text-gray font-bold" style="text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">Requester</div>
            <div class="row" style="gap:10px">
              <?php if (!empty($c['profile_image_path']) || !empty($c['face_image_path'])): ?>
                <img src="../<?= h($c['profile_image_path'] ?: $c['face_image_path']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid var(--border)">
              <?php endif; ?>
              <div>
                <div class="font-bold"><?= h($c['full_name']) ?></div>
                <div class="text-sm text-gray"><?= h($c['email']) ?></div>
                <?php
                  $vs = $c['verification_status'];
                  $vpill = $vs==='approved'?'verified':($vs==='rejected'?'bad':'pending');
                  $vlabel = $vs==='approved'?'✔ ID Verified':($vs==='rejected'?'✕ Rejected':'⏳ Pending Verification');
                ?>
                <span class="pill <?= $vpill ?>" style="font-size:11px;margin-top:4px"><?= $vlabel ?></span>
              </div>
            </div>
          </div>
          <div>
            <div class="text-xs text-gray font-bold" style="text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">Goal Amount</div>
            <div style="font-family:'Playfair Display',serif;font-size:26px;color:var(--green);font-weight:800">₱<?= number_format((float)$c['goal_amount'],0) ?></div>
          </div>
        </div>

        <div style="background:var(--bg);border-radius:var(--radius);padding:14px;margin-bottom:14px;font-size:14px;line-height:1.7;max-height:140px;overflow-y:auto">
          <?= h($c['description']) ?>
        </div>

        <?php if ($docs): ?>
          <div style="margin-bottom:14px">
            <div class="text-xs text-gray font-bold" style="text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">Documents</div>
            <div class="row wrap" style="gap:8px">
              <?php foreach ($docs as $d): ?>
                <button type="button" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($d['file_path']) ?>" data-label="<?= h($d['original_name']) ?>">📎 <?= h($d['original_name']) ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="row" style="gap:10px">
          <form method="post" style="display:contents">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="cid" value="<?= h($c['id']) ?>">
            <input type="text" name="rejection_note" placeholder="Rejection reason (required if rejecting)" style="flex:1;min-width:220px;padding:10px 12px;border-radius:10px;border:1px solid var(--border);font-size:13px">
            <button class="btn btn-primary" name="action" value="Approved"
              onclick="return confirm('Approve this campaign?')">✔ Approve</button>
            <button class="btn btn-danger" name="action" value="Rejected"
              onclick="return confirm('Reject this campaign?')">✕ Reject</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Admin in-page verification file viewer -->
<div class="admin-file-modal" id="adminFileModal" aria-hidden="true">
  <div class="admin-file-modal__backdrop" data-close-modal="1"></div>
  <div class="admin-file-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="adminFileModalTitle">
    <button type="button" class="admin-file-modal__close" id="adminFileModalClose" aria-label="Close viewer">×</button>
    <div class="admin-file-modal__title" id="adminFileModalTitle">Verification File</div>
    <div class="admin-file-modal__body" id="adminFileModalBody"></div>
  </div>
</div>

<style>
.admin-file-modal{position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:24px}
.admin-file-modal.is-open{display:flex}
.admin-file-modal__backdrop{position:absolute;inset:0;background:rgba(2,6,23,.82);backdrop-filter:blur(3px)}
.admin-file-modal__dialog{position:relative;z-index:1;width:min(920px,96vw);max-height:92vh;background:var(--card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:18px;box-shadow:0 24px 80px rgba(0,0,0,.45);overflow:hidden}
.admin-file-modal__title{padding:14px 52px 14px 18px;font-weight:800;color:var(--text,#111827);border-bottom:1px solid var(--border,#e5e7eb)}
.admin-file-modal__close{position:absolute;top:9px;right:12px;width:34px;height:34px;border:0;border-radius:999px;background:rgba(239,68,68,.12);color:#ef4444;font-size:26px;line-height:1;cursor:pointer;font-weight:900}
.admin-file-modal__close:hover{background:#ef4444;color:#fff}
.admin-file-modal__body{padding:16px;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.06);max-height:calc(92vh - 62px);overflow:auto}
.admin-file-modal__body img{max-width:100%;max-height:78vh;border-radius:12px;object-fit:contain;box-shadow:0 10px 30px rgba(0,0,0,.25)}
.admin-file-modal__body iframe{width:100%;height:78vh;border:0;border-radius:12px;background:#fff}
</style>
<script>
(function(){
  const modal = document.getElementById('adminFileModal');
  const body = document.getElementById('adminFileModalBody');
  const title = document.getElementById('adminFileModalTitle');
  const closeBtn = document.getElementById('adminFileModalClose');
  if (!modal || !body || !title || !closeBtn) return;

  function openViewer(src, label) {
    title.textContent = label || 'Verification File';
    body.innerHTML = '';
    const cleanSrc = String(src || '');
    if (/\.pdf(\?|#|$)/i.test(cleanSrc)) {
      const frame = document.createElement('iframe');
      frame.src = cleanSrc;
      frame.title = label || 'Verification document';
      body.appendChild(frame);
    } else {
      const img = document.createElement('img');
      img.src = cleanSrc;
      img.alt = label || 'Verification image';
      body.appendChild(img);
    }
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
  }

  function closeViewer() {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    body.innerHTML = '';
    document.body.style.overflow = '';
  }

  document.querySelectorAll('.js-admin-file-viewer').forEach(btn => {
    btn.addEventListener('click', () => openViewer(btn.dataset.src, btn.dataset.label));
  });
  closeBtn.addEventListener('click', closeViewer);
  modal.addEventListener('click', e => { if (e.target.dataset.closeModal) closeViewer(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('is-open')) closeViewer(); });
})();
</script>

<?php require_once __DIR__ . "/../partials/footer.php"; ?>
