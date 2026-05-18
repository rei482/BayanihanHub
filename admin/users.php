<?php
$title = "Admin — Users";
require_once __DIR__ . "/../config.php";
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $uid = (int)($_POST['uid'] ?? 0);
  $action = $_POST['action'] ?? '';
  $adminId = (int)$_SESSION['user']['id'];

  if ($uid > 0) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$uid]);
    $target = $stmt->fetch();

    if ($target) {
      if ($action === 'approve_resident') {
        $pdo->prepare("UPDATE users SET verification_status='approved', rejection_reason=NULL, rejected_at=NULL, verification_retry_available_at=NULL WHERE id=? AND role='resident'")->execute([$uid]);
        $pdo->prepare("INSERT INTO verification_history (user_id,admin_id,status,notes) VALUES (?,?,?,?)")->execute([$uid,$adminId,'approved','Resident verification approved.']);
        notify_user($uid, 'verification', 'Verification approved', 'Your account verification has been approved.', '');
        log_moderation('approve_resident', $uid, 'Resident approved');
        flash_set("✅ Resident approved.", "success");
      } elseif ($action === 'reject_resident') {
        $note = trim($_POST['rejection_note'] ?? '');
        if ($note === '') {
          flash_set("Rejection note is required.", "error");
        } else {
          $pdo->prepare("UPDATE users SET verification_status='rejected', rejection_reason=?, rejected_at=NOW(), verification_retry_available_at=DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id=? AND role='resident'")->execute([$note,$uid]);
          $pdo->prepare("INSERT INTO verification_history (user_id,admin_id,status,notes) VALUES (?,?,?,?)")->execute([$uid,$adminId,'rejected',$note]);
          notify_user($uid, 'verification', 'Verification rejected', 'Reason: ' . $note . ' You may retry verification after 24 hours.', '');
          log_moderation('reject_resident', $uid, $note);
          flash_set("❌ Resident rejected with notes.", "warn");
        }
      } elseif ($action === 'warn_user' && $target['role'] !== 'admin') {
        $note = trim($_POST['warning_note'] ?? 'Warning issued by admin.');
        $pdo->prepare("UPDATE users SET warning_count=warning_count+1, last_warning=? WHERE id=?")->execute([$note,$uid]);
        notify_user($uid, 'warning', 'Admin warning', $note, '');
        log_moderation('warn_user', $uid, $note);
        flash_set("⚠️ Warning sent.", "warn");
      } elseif ($action === 'suspend_user' && $target['role'] !== 'admin') {
        $days = max(1, min(365, (int)($_POST['suspend_days'] ?? 1)));
        $reason = trim($_POST['suspend_reason'] ?? 'Suspended by admin.');
        $until = date('Y-m-d H:i:s', time() + ($days * 86400));
        $pdo->prepare("UPDATE users SET suspension_until=?, suspended_reason=? WHERE id=?")->execute([$until,$reason,$uid]);
        notify_user($uid, 'warning', 'Account suspended', 'Your account is suspended until ' . date('M d, Y h:i A', strtotime($until)) . '. Reason: ' . $reason, '');
        log_moderation('suspend_user', $uid, $reason);
        flash_set("🚫 User suspended.", "warn");
      } elseif ($action === 'clear_suspension' && $target['role'] !== 'admin') {
        $pdo->prepare("UPDATE users SET suspension_until=NULL, suspended_reason=NULL WHERE id=?")->execute([$uid]);
        notify_user($uid, 'info', 'Suspension lifted', 'Your account suspension has been lifted.', '');
        log_moderation('clear_suspension', $uid, 'Suspension lifted');
        flash_set("✅ Suspension cleared.", "success");
      } elseif ($action === 'save_note' && $target['role'] !== 'admin') {
        $note = trim($_POST['admin_notes'] ?? '');
        $pdo->prepare("UPDATE users SET admin_notes=? WHERE id=?")->execute([$note,$uid]);
        log_moderation('admin_note', $uid, $note);
        flash_set("📝 Admin note saved.", "success");
      } elseif ($action === 'delete') {
        if ($uid === $adminId) {
          flash_set("Cannot delete your own account.", "error");
        } elseif (($target['verification_status'] ?? '') !== 'rejected') {
          flash_set("Delete is allowed only for rejected accounts.", "error");
        } else {
          log_moderation('delete_rejected_user', $uid, 'Deleted rejected account');
          $pdo->prepare("DELETE FROM users WHERE id=? AND verification_status='rejected'")->execute([$uid]);
          flash_set("🗑️ Rejected user removed.", "warn");
        }
      }
    }
  }
  header("Location: users.php"); exit;
}

$filter = $_GET['filter'] ?? 'all';
$q = trim($_GET['q'] ?? '');
$whereClause = "1=1";
$params = [];
if ($filter === 'resident') $whereClause .= " AND role='resident'";elseif ($filter === 'donor') $whereClause .= " AND role='donor'";
elseif ($filter === 'pending') $whereClause .= " AND role='resident' AND verification_status='pending'";
elseif ($filter === 'approved') $whereClause .= " AND verification_status='approved'";
elseif ($filter === 'rejected') $whereClause .= " AND verification_status='rejected'";
if ($q) { $whereClause .= " AND (full_name LIKE ? OR email LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }

$stmt = $pdo->prepare("SELECT * FROM users WHERE $whereClause ORDER BY created_at DESC");
$stmt->execute($params);
$users = $stmt->fetchAll();
$stats = $pdo->query("SELECT COUNT(*) total, SUM(role='resident') residents, SUM(role='donor') donors, SUM(role='resident' AND verification_status='pending') pending_v FROM users")->fetch();

require_once __DIR__ . "/../partials/header.php";
?>
<div class="section-head">
  <div style="flex:1;min-width:0"><h2>User Management</h2><p>Approve residents, manage accounts, remove fakes, suspend, warn, and keep notes.</p></div>
  <a href="pending.php" class="btn btn-ghost btn-sm">← Campaigns</a>
</div>

<div class="grid grid-4" style="margin-bottom:24px">
  <div class="kpi"><div class="kpi-label">Total Users</div><div class="kpi-num"><?= h($stats['total']) ?></div></div>
  <div class="kpi"><div class="kpi-label">Residents</div><div class="kpi-num"><?= h($stats['residents']) ?></div></div>
  <div class="kpi"><div class="kpi-label">Donors</div><div class="kpi-num"><?= h($stats['donors']) ?></div></div>
  <div class="kpi"><div class="kpi-label">Pending Verification</div><div class="kpi-num text-gold"><?= h($stats['pending_v']) ?></div></div>
</div>

<div class="card" style="padding:16px;margin-bottom:20px">
  <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php foreach (['all'=>'All','resident'=>'Residents','donor'=>'Donors','pending'=>'Pending Verification','approved'=>'Approved','rejected'=>'Rejected'] as $k=>$v): ?>
        <a href="?filter=<?= $k ?><?= $q?'&q='.urlencode($q):'' ?>" class="btn btn-sm <?= $filter===$k?'btn-primary':'btn-ghost' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
    <input class="input" name="q" value="<?= h($q) ?>" placeholder="Search name or email…" style="flex:1;min-width:180px">
    <input type="hidden" name="filter" value="<?= h($filter) ?>">
    <button class="btn btn-ghost btn-sm" type="submit">Search</button>
  </form>
</div>

<?php if (!$users): ?>
  <div class="card" style="text-align:center;padding:40px;color:var(--gray)"><div style="font-size:40px;margin-bottom:12px">🔍</div><p>No users found.</p></div>
<?php else: ?>
<div class="card" style="padding:0;overflow:hidden">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>User</th><th>Role</th><th>Verification / Status</th><th>Joined</th><th>ID Doc</th><th>Face Verification</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:10px">
              <?php if (!empty($u['profile_image_path'])): ?>
                <img src="../<?= h($u['profile_image_path']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid var(--border)">
              <?php else: ?>
                <div style="width:36px;height:36px;border-radius:50%;background:var(--green);color:white;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px"><?= strtoupper(substr($u['first_name'],0,1)) ?></div>
              <?php endif; ?>
              <div><div class="font-bold text-sm"><?= h($u['full_name']) ?></div><div class="text-xs text-gray"><?= h($u['email']) ?></div></div>
            </div>
          </td>
          <td><?php $roleLabel=['resident'=>'🏠 Resident','donor'=>'💚 Donor','admin'=>'🔐 Admin'][$u['role']]??$u['role']; ?><span class="pill <?= $u['role']==='admin'?'ok':($u['role']==='resident'?'pending':'') ?>"><?= $roleLabel ?></span></td>
          <td>
            <?php
              if ($u['role'] === 'admin') echo '<span class="pill ok">Admin</span>';
              elseif ($u['role'] === 'donor') echo '<span class="pill ok">Auto-Approved</span>';
              elseif ($u['verification_status']==='approved') echo '<span class="pill ok">✔ Approved</span>';
              elseif ($u['verification_status']==='rejected') echo '<span class="pill bad">✕ Rejected</span>';
              else echo '<span class="pill pending">⏳ Pending</span>';
            ?>
            <?php if (!empty($u['rejection_reason'])): ?><div class="text-xs text-gray" style="margin-top:4px;max-width:190px">Reason: <?= h($u['rejection_reason']) ?></div><?php endif; ?>
            <?php if (!empty($u['suspension_until']) && strtotime($u['suspension_until']) > time()): ?><div class="pill bad" style="margin-top:4px">Suspended until <?= h(date('M d', strtotime($u['suspension_until']))) ?></div><?php endif; ?>
            <?php if ((int)($u['warning_count'] ?? 0) > 0): ?><div class="text-xs text-gray" style="margin-top:4px">Warnings: <?= (int)$u['warning_count'] ?></div><?php endif; ?>
          </td>
          <td class="text-xs text-gray"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
          <td><?php if ($u['id_image_path']): ?><button type="button" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($u['id_image_path']) ?>" data-label="Government ID - <?= h($u['full_name']) ?>">📄 View ID</button><?php else: ?><span class="text-xs text-gray">—</span><?php endif; ?></td>
          <td><?php if ($u['face_image_path']): ?><button type="button" class="btn btn-ghost btn-sm js-admin-file-viewer" data-src="../<?= h($u['face_image_path']) ?>" data-label="Face Verification - <?= h($u['full_name']) ?>">🧑 View Face</button><?php else: ?><span class="text-xs text-gray">—</span><?php endif; ?></td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start">
              <?php if ($u['role']==='resident' && $u['verification_status']==='pending'): ?>
                <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;max-width:360px">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="uid" value="<?= h($u['id']) ?>">
                  <input class="input" name="rejection_note" placeholder="Required rejection reason" style="min-width:180px;padding:7px 10px;font-size:12px">
                  <button class="btn btn-primary btn-sm" name="action" value="approve_resident" onclick="return confirm('Approve this resident?')">✔ Approve</button>
                  <button class="btn btn-danger btn-sm" name="action" value="reject_resident" onclick="return confirm('Reject this resident with the note provided?')">✕ Reject</button>
                </form>
              <?php elseif ($u['role']==='resident' && $u['verification_status']==='rejected'): ?>
                <form method="post" style="display:contents"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="uid" value="<?= h($u['id']) ?>"><button class="btn btn-primary btn-sm" name="action" value="approve_resident">✔ Approve</button></form>
              <?php endif; ?>
              <?php if ($u['role'] !== 'admin'): ?>
                <button type="button"
                  class="btn btn-ghost btn-sm js-admin-tools"
                  data-user-id="<?= h($u['id']) ?>"
                  data-user-name="<?= h($u['full_name']) ?>"
                  data-admin-notes="<?= h($u['admin_notes'] ?? '') ?>"
                  data-suspended="<?= (!empty($u['suspension_until']) && strtotime($u['suspension_until']) > time()) ? '1' : '0' ?>">
                  🛠️ Tools
                </button>
              <?php endif; ?>
              <?php if ($u['role'] !== 'admin' && $u['verification_status']==='rejected'): ?>
                <form method="post" style="display:contents"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="uid" value="<?= h($u['id']) ?>"><button class="btn btn-danger btn-sm" name="action" value="delete" onclick="return confirm('Delete this rejected user permanently?')">🗑️ Delete</button></form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>



<div class="admin-tools-modal" id="adminToolsModal" aria-hidden="true">
  <div class="admin-tools-modal__backdrop" data-tools-close="1"></div>
  <div class="admin-tools-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="adminToolsTitle">
    <button type="button" class="admin-tools-modal__close" id="adminToolsClose" aria-label="Close tools">×</button>
    <div class="admin-tools-modal__header">
      <div>
        <div class="admin-tools-eyebrow">Admin moderation tools</div>
        <h3 id="adminToolsTitle">Manage User</h3>
        <p id="adminToolsSubtitle">Send warnings, suspend accounts, or save private admin notes.</p>
      </div>
    </div>
    <div class="admin-tools-modal__body">
      <form method="post" class="admin-tool-form">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="uid" class="js-admin-tools-uid">
        <label>Warning note</label>
        <div class="admin-tool-inline">
          <input class="input" name="warning_note" placeholder="Example: Please follow community rules." required>
          <button class="btn btn-gold" name="action" value="warn_user">Warn</button>
        </div>
      </form>

      <form method="post" class="admin-tool-form">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="uid" class="js-admin-tools-uid">
        <label>Suspension</label>
        <div class="admin-tool-grid">
          <input class="input" type="number" min="1" max="365" name="suspend_days" value="1" placeholder="Days" required>
          <input class="input" name="suspend_reason" placeholder="Suspension reason" required>
        </div>
        <div class="admin-tool-inline admin-tool-actions">
          <button class="btn btn-danger" name="action" value="suspend_user">Suspend</button>
          <button class="btn btn-ghost js-lift-suspension" name="action" value="clear_suspension">Lift Suspension</button>
        </div>
      </form>

      <form method="post" class="admin-tool-form">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="uid" class="js-admin-tools-uid">
        <label>Private admin notes</label>
        <textarea class="input js-admin-notes" name="admin_notes" placeholder="Private notes visible only to admins"></textarea>
        <button class="btn btn-ghost" name="action" value="save_note">Save Note</button>
      </form>
    </div>
  </div>
</div>

<div class="admin-file-modal" id="adminFileModal" aria-hidden="true"><div class="admin-file-modal__backdrop" data-close-modal="1"></div><div class="admin-file-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="adminFileModalTitle"><button type="button" class="admin-file-modal__close" id="adminFileModalClose" aria-label="Close viewer">×</button><div class="admin-file-modal__title" id="adminFileModalTitle">Verification File</div><div class="admin-file-modal__body" id="adminFileModalBody"></div></div></div>
<style>.admin-file-modal{position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:24px}.admin-file-modal.is-open{display:flex}.admin-file-modal__backdrop{position:absolute;inset:0;background:rgba(2,6,23,.82);backdrop-filter:blur(3px)}.admin-file-modal__dialog{position:relative;z-index:1;width:min(920px,96vw);max-height:92vh;background:var(--card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:18px;box-shadow:0 24px 80px rgba(0,0,0,.45);overflow:hidden}.admin-file-modal__title{padding:14px 52px 14px 18px;font-weight:800;color:var(--text,#111827);border-bottom:1px solid var(--border,#e5e7eb)}.admin-file-modal__close{position:absolute;top:9px;right:12px;width:34px;height:34px;border:0;border-radius:999px;background:rgba(239,68,68,.12);color:#ef4444;font-size:26px;line-height:1;cursor:pointer;font-weight:900}.admin-file-modal__close:hover{background:#ef4444;color:#fff}.admin-file-modal__body{padding:16px;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.06);max-height:calc(92vh - 62px);overflow:auto}.admin-file-modal__body img{max-width:100%;max-height:78vh;border-radius:12px;object-fit:contain;box-shadow:0 10px 30px rgba(0,0,0,.25)}.admin-file-modal__body iframe{width:100%;height:78vh;border:0;border-radius:12px;background:#fff}</style>
<script>(function(){const modal=document.getElementById('adminFileModal'),body=document.getElementById('adminFileModalBody'),title=document.getElementById('adminFileModalTitle'),closeBtn=document.getElementById('adminFileModalClose');if(!modal||!body||!title||!closeBtn)return;function openViewer(src,label){title.textContent=label||'Verification File';body.innerHTML='';const cleanSrc=String(src||'');if(/\.pdf(\?|#|$)/i.test(cleanSrc)){const frame=document.createElement('iframe');frame.src=cleanSrc;frame.title=label||'Verification document';body.appendChild(frame)}else{const img=document.createElement('img');img.src=cleanSrc;img.alt=label||'Verification image';body.appendChild(img)}modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden'}function closeViewer(){modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');body.innerHTML='';document.body.style.overflow=''}document.querySelectorAll('.js-admin-file-viewer').forEach(btn=>btn.addEventListener('click',()=>openViewer(btn.dataset.src,btn.dataset.label)));closeBtn.addEventListener('click',closeViewer);modal.addEventListener('click',e=>{if(e.target.dataset.closeModal)closeViewer()});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&modal.classList.contains('is-open'))closeViewer()})})();</script>

<script>
(function(){
  const modal = document.getElementById('adminToolsModal');
  if(!modal) return;
  const title = document.getElementById('adminToolsTitle');
  const subtitle = document.getElementById('adminToolsSubtitle');
  const closeBtn = document.getElementById('adminToolsClose');
  const uidFields = modal.querySelectorAll('.js-admin-tools-uid');
  const notes = modal.querySelector('.js-admin-notes');
  const liftBtn = modal.querySelector('.js-lift-suspension');
  function openTools(btn){
    const id = btn.dataset.userId || '';
    const name = btn.dataset.userName || 'User';
    const adminNotes = btn.dataset.adminNotes || '';
    uidFields.forEach(field => field.value = id);
    if(notes) notes.value = adminNotes;
    if(title) title.textContent = 'Tools for ' + name;
    if(subtitle) subtitle.textContent = 'Manage warnings, suspension, and private notes for this account.';
    if(liftBtn) liftBtn.style.display = btn.dataset.suspended === '1' ? 'inline-flex' : 'none';
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden','false');
    document.body.style.overflow = 'hidden';
  }
  function closeTools(){
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden','true');
    document.body.style.overflow = '';
  }
  document.querySelectorAll('.js-admin-tools').forEach(btn => btn.addEventListener('click', () => openTools(btn)));
  closeBtn && closeBtn.addEventListener('click', closeTools);
  modal.addEventListener('click', e => { if(e.target.dataset.toolsClose) closeTools(); });
  document.addEventListener('keydown', e => { if(e.key === 'Escape' && modal.classList.contains('is-open')) closeTools(); });
})();
</script>

<?php require_once __DIR__ . "/../partials/footer.php"; ?>
