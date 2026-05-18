<?php
$title = "Admin — Campaign Review";
require_once __DIR__ . "/../config.php";
require_admin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: pending.php"); exit; }

$stmt = $pdo->prepare("
  SELECT c.*, u.full_name, u.email, u.face_image_path, u.verification_status, u.role AS owner_role,
         u.id AS owner_id, u.id_type, u.id_image_path, u.barangay
  FROM campaigns c
  JOIN users u ON u.id=c.user_id
  WHERE c.id=?
");
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) { flash_set("Campaign not found.", "error"); header("Location: pending.php"); exit; }

$docsStmt = $pdo->prepare("SELECT * FROM documents WHERE campaign_id=?");
$docsStmt->execute([$id]);
$docs = $docsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $decision = $_POST['decision'] ?? '';
  $reason   = trim((string)($_POST['rejection_reason'] ?? ''));
  if (!in_array($decision, ['Approved','Rejected'], true)) {
    flash_set("Invalid decision.", "error");
    header("Location: review.php?id=".$id); exit;
  }
  if ($decision === 'Rejected' && $reason === '') {
    flash_set("Please provide a reason for rejecting this campaign.", "error");
    header("Location: review.php?id=".$id); exit;
  }
  $pdo->beginTransaction();
  try {
    $pdo->prepare("UPDATE campaigns SET status=? WHERE id=?")->execute([$decision, $id]);
    $pdo->prepare("UPDATE documents SET verification_status=? WHERE campaign_id=?")->execute([$decision, $id]);
    if ($decision === 'Rejected') {
      notify_user((int)$c['owner_id'], 'campaign', 'Campaign rejected', 'Your campaign "' . $c['title'] . '" was rejected. Reason: ' . $reason, '');
      log_moderation('campaign_rejected', (int)$c['owner_id'], 'Campaign: ' . $c['title'] . ' Reason: ' . $reason);
    } else {
      notify_user((int)$c['owner_id'], 'campaign', 'Campaign approved', 'Your campaign "' . $c['title'] . '" was approved and is now public.', 'campaigns.php?view=' . $id);
      log_moderation('campaign_approved', (int)$c['owner_id'], 'Campaign: ' . $c['title']);
    }
    $pdo->commit();
    flash_set("Campaign marked as $decision.", "success");
    header("Location: pending.php"); exit;
  } catch (Exception $e) {
    $pdo->rollBack();
    flash_set("Error: " . $e->getMessage(), "error");
    header("Location: review.php?id=".$id); exit;
  }
}

$idLabels = ['student_id'=>'Student ID','birth_cert'=>'Birth Certificate','national_id'=>'National ID','drivers_license'=>"Driver's License"];
$vStatus  = $c['verification_status'];

require_once __DIR__ . "/../partials/header.php";
?>
<div style="margin-bottom:16px">
  <a href="pending.php" class="btn btn-ghost btn-sm">← Back to Pending</a>
</div>

<div class="section-head">
  <div style="flex:1;min-width:0">
    <h2><?= h($c['title']) ?></h2>
    <div class="text-gray text-sm"><?= h($c['category']) ?> · Submitted <?= date('M d, Y \a\t h:i A', strtotime($c['created_at'])) ?></div>
  </div>
  <span class="pill pending" style="flex-shrink:0;white-space:nowrap">⏳ <?= h($c['status']) ?></span>
</div>

<div class="grid grid-2" style="gap:20px;margin-bottom:20px">
  <!-- Requester info -->
  <div class="card">
    <h3 style="margin-bottom:16px">Requester</h3>
    <div style="display:flex;gap:14px;align-items:flex-start;margin-bottom:16px">
      <?php if ($c['face_image_path']): ?>
        <button type="button" class="js-admin-file-viewer" data-src="../<?= h($c['face_image_path']) ?>" data-label="Face Verification - <?= h($c['full_name']) ?>" style="border:0;background:transparent;padding:0;cursor:pointer" title="View Face Verification">
          <img src="../<?= h($c['face_image_path']) ?>" style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--border)">
        </button>
      <?php else: ?>
        <div style="width:80px;height:80px;border-radius:50%;background:var(--green);color:white;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:800"><?= strtoupper(substr($c['full_name'],0,1)) ?></div>
      <?php endif; ?>
      <div>
        <div class="font-bold" style="font-size:17px"><?= h($c['full_name']) ?></div>
        <div class="text-sm text-gray"><?= h($c['email']) ?></div>
        <div class="text-sm text-gray" style="margin-top:2px">📍 <?= h($c['barangay']) ?></div>
        <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
          <span class="pill <?= $c['owner_role']==='resident'?'pending':'ok' ?>"><?= ucfirst($c['owner_role']) ?></span>
          <?php
            $vpill  = $vStatus==='approved'?'ok':($vStatus==='rejected'?'bad':'pending');
            $vlabel = $vStatus==='approved'?'✔ Verified':($vStatus==='rejected'?'✕ Rejected':'⏳ Pending Verification');
          ?>
          <span class="pill <?= $vpill ?>"><?= $vlabel ?></span>
        </div>
        <?php if ($c['face_image_path']): ?>
          <button type="button" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($c['face_image_path']) ?>" data-label="Face Verification - <?= h($c['full_name']) ?>" style="margin-top:10px">🧑 View Face Verification</button>
        <?php endif; ?>
      </div>
    </div>

    <!-- ID Document -->
    <?php if ($c['id_image_path']): ?>
      <div class="divider"></div>
      <div class="text-xs text-gray font-bold" style="text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">
        Submitted ID: <?= h($idLabels[$c['id_type']]??$c['id_type']) ?>
      </div>
      <button type="button" class="js-admin-file-viewer" data-src="../<?= h($c['id_image_path']) ?>" data-label="Government ID - <?= h($c['full_name']) ?>" style="border:0;background:transparent;padding:0;cursor:pointer;display:block;max-width:100%" title="View Government ID">
        <img src="../<?= h($c['id_image_path']) ?>" style="max-width:100%;max-height:180px;border-radius:10px;border:1px solid var(--border)">
      </button>
      <button type="button" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($c['id_image_path']) ?>" data-label="Government ID - <?= h($c['full_name']) ?>" style="margin-top:8px">📄 View ID</button>
    <?php else: ?>
      <p class="text-sm text-gray">No ID document uploaded.</p>
    <?php endif; ?>
  </div>

  <!-- Campaign details -->
  <div class="card">
    <h3 style="margin-bottom:12px">Campaign Details</h3>
    <div class="row" style="margin-bottom:8px">
      <span style="width:120px;color:var(--gray);font-size:13px;font-weight:600">Goal Amount</span>
      <span style="font-family:'Playfair Display',serif;font-size:22px;color:var(--green);font-weight:800">₱<?= number_format((float)$c['goal_amount'],0) ?></span>
    </div>
    <div class="row" style="margin-bottom:8px">
      <span style="width:120px;color:var(--gray);font-size:13px;font-weight:600">Category</span>
      <span><?= h($c['category']) ?></span>
    </div>
    <div class="divider"></div>
    <div class="text-xs text-gray font-bold" style="text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">Description</div>
    <div style="background:var(--bg);border-radius:var(--radius);padding:14px;font-size:14px;line-height:1.75;max-height:200px;overflow-y:auto;white-space:pre-wrap">
      <?= h($c['description']) ?>
    </div>
  </div>
</div>

<!-- Supporting documents -->
<div class="card" style="margin-bottom:20px">
  <h3 style="margin-bottom:14px">Supporting Documents</h3>
  <?php if (!$docs): ?>
    <p class="text-sm text-gray">No supporting documents uploaded.</p>
  <?php else: ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px">
      <?php foreach ($docs as $d): ?>
        <a href="javascript:void(0)" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($d['file_path']) ?>" data-label="<?= h($d['original_name']) ?>">
          📎 <?= h($d['original_name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- Decision form -->
<div class="card">
  <h3 style="margin-bottom:8px">Review Decision</h3>
  <p class="text-sm text-gray" style="margin-bottom:20px">
    Once approved, this campaign becomes public. Verify that the requester is a legitimate Sta. Lucia resident.
  </p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div style="margin-bottom:18px">
      <label for="rejection_reason" class="text-sm text-gray" style="display:block;margin-bottom:6px">Rejection reason</label>
      <textarea id="rejection_reason" name="rejection_reason" placeholder="Enter the reason for rejecting this campaign" style="width:100%;min-height:90px;padding:12px;border:1px solid var(--border);border-radius:12px;font-size:14px;line-height:1.6"></textarea>
    </div>
    <div class="row" style="gap:12px;flex-wrap:wrap">
      <button class="btn btn-primary btn-lg" name="decision" value="Approved" type="submit"
        onclick="return confirm('Approve this campaign and make it public?')">
        ✔ Approve Campaign
      </button>
      <button class="btn btn-danger btn-lg" name="decision" value="Rejected" type="submit"
        onclick="return confirm('Reject this campaign?')">
        ✕ Reject Campaign
      </button>
    </div>
  </form>
</div>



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
