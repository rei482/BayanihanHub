<?php
$title = "Retry Verification — BayanihanHub";
require_once __DIR__ . "/config.php";
require_login();

if (current_role() !== 'resident') {
  header("Location: dashboard.php");
  exit;
}

$user = $_SESSION['user'];
if (($user['verification_status'] ?? '') !== 'rejected') {
  flash_set('Your account is not currently rejected. Verification retry is only available for rejected residents.', 'info');
  header('Location: dashboard.php');
  exit;
}

$retryAvailableAt = !empty($user['verification_retry_available_at']) ? strtotime($user['verification_retry_available_at']) : 0;
$canRetry = $retryAvailableAt === 0 || $retryAvailableAt <= time();
$retryAvailableLabel = $retryAvailableAt > time() ? date('M d, Y H:i', $retryAvailableAt) : '';
$errors = [];
$idType = '';
$validIdTypes = ['student_id' => 'Student ID', 'birth_cert' => 'Birth Certificate', 'national_id' => 'National ID', 'drivers_license' => "Driver's License"];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  if (!$canRetry) {
    $errors[] = 'You may retry verification only after ' . $retryAvailableLabel . '.';
  }

  $idType = $_POST['id_type'] ?? '';
  if (!isset($validIdTypes[$idType])) {
    $errors[] = 'Please select a valid ID type.';
  }

  $idUpload = null;
  if (empty($_FILES['id_image']['name'])) {
    $errors[] = 'Please upload a new ID document.';
  } else {
    $idUpload = safe_upload($_FILES['id_image'], 'docs', ['image/jpeg','image/png','image/webp','application/pdf'], 5 * 1024 * 1024);
    if (!$idUpload['ok']) {
      $errors[] = $idUpload['error'];
      $idUpload = null;
    }
  }

  $faceData = $_POST['face_data'] ?? '';
  $facePath = null;
  if ($faceData && preg_match('/^data:image\/(jpeg|png|webp);base64,/', $faceData)) {
    $imgData = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $faceData));
    if ($imgData && strlen($imgData) > 500) {
      $fname = "face_" . bin2hex(random_bytes(8)) . ".jpg";
      $dest  = __DIR__ . "/uploads/faces/$fname";
      if (file_put_contents($dest, $imgData) !== false) {
        $facePath = "uploads/faces/$fname";
      } else {
        $errors[] = 'Could not save captured face photo. Check that uploads/faces/ folder is writable.';
      }
    } else {
      $errors[] = 'Captured face data appears invalid. Please try again.';
    }
  } else {
    $errors[] = 'Please capture your face using the live camera.';
  }

  if (!$errors) {
    $stmt = $pdo->prepare("UPDATE users SET id_type = ?, id_image_path = ?, face_image_path = ?, verification_status = 'pending', rejection_reason = NULL, rejected_at = NULL, verification_retry_available_at = NULL WHERE id = ?");
    $stmt->execute([$idType, $idUpload['path'], $facePath, $user['id']]);

    $adminIds = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($adminIds as $adminId) {
      notify_user(
        (int)$adminId,
        'admin',
        'Verification retry submitted',
        'A rejected resident has resubmitted documents and is awaiting review.',
        'admin/users.php?filter=pending',
        'verification_retry',
        $user['id']
      );
    }

    flash_set('✅ Your documents have been resubmitted. An admin will review your account again soon.', 'success');
    header('Location: dashboard.php');
    exit;
  }
}

require_once __DIR__ . "/partials/header.php";
?>
<div class="section-head">
  <div style="flex:1;min-width:0">
    <h2>Retry Verification</h2>
    <p>Upload new documents so your rejected account can be reviewed again.</p>
  </div>
  <a href="dashboard.php" class="btn btn-ghost btn-sm">← Back to Dashboard</a>
</div>

<div class="card" style="max-width:760px;margin:0 auto 24px">
  <?php if (!$canRetry): ?>
    <div class="flash warn" style="margin-bottom:18px">
      ⏳ You can retry verification after <?= h($retryAvailableLabel) ?>.
    </div>
  <?php endif; ?>

  <div class="grid grid-2" style="gap:20px">
    <div>
      <h3 style="margin-bottom:14px">Why this is needed</h3>
      <p class="text-sm text-gray" style="line-height:1.7;">
        Your account was rejected by admin. Resubmitting a clearer ID document and a fresh face photo gives your account a second review.
      </p>
      <div style="margin-top:20px">
        <div class="text-xs text-gray font-bold" style="margin-bottom:8px">Current rejection reason</div>
        <p style="padding:14px;background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.2);border-radius:14px;line-height:1.6;">
          <?= h($user['rejection_reason'] ?? 'No reason provided.') ?>
        </p>
      </div>
    </div>
    <div>
      <?php if (!empty($user['id_image_path'])): ?>
        <div style="margin-bottom:18px">
          <div class="text-xs text-gray font-bold" style="margin-bottom:8px">Your last submitted ID</div>
          <img src="<?= h($user['id_image_path']) ?>" style="width:100%;border-radius:14px;object-fit:contain;border:1px solid var(--border)">
        </div>
      <?php endif; ?>
      <?php if (!empty($user['face_image_path'])): ?>
        <div>
          <div class="text-xs text-gray font-bold" style="margin-bottom:8px">Your last face photo</div>
          <img src="<?= h($user['face_image_path']) ?>" style="width:100%;border-radius:14px;object-fit:contain;border:1px solid var(--border)">
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<style>
.camera-wrap { border-radius: 12px; overflow: hidden; background: var(--navy-900); aspect-ratio: 4/3; position: relative; display: flex; align-items: center; justify-content: center; }
.camera-placeholder { display: flex; flex-direction: column; align-items: center; gap: 8px; color: rgba(255,255,255,0.7); font-size: 0.95rem; }
.face-oval { width: 150px; height: 190px; border: 3px solid rgba(255,255,255,0.7); border-radius: 50%; box-shadow: 0 0 0 9999px rgba(0,0,0,0.3); }
.face-oval.aligned { border-color: #4ade80; box-shadow: 0 0 0 9999px rgba(0,0,0,0.35), 0 0 20px rgba(74,222,128,0.35); }
.liveness-step-pill { flex: 1; text-align: center; padding: 7px 6px; border-radius: 100px; font-size: 0.72rem; font-weight: 700; border: 1.5px solid rgba(148,163,184,0.6); color: #475569; background: rgba(241,245,249,0.9); white-space: nowrap; }
.liveness-step-pill.done { border-color: #16a34a; background: #ecfdf5; color: #166534; }
.liveness-instruction-card { display: flex; align-items: center; gap: 12px; background: #f8fafc; border: 1.5px solid rgba(148,163,184,0.6); border-radius: 12px; padding: 11px 14px; }
.liveness-instruction-card.ok { border-color: #16a34a; background: #ecfdf5; }
.liveness-instruction-card.warn { border-color: #f59e0b; background: #fffbeb; }
.liveness-err-card { display: flex; align-items: center; gap: 8px; background: #fff8f8; border: 1px solid #fca5a5; color: #7B1212; border-radius: 10px; padding: 9px 12px; font-size: 0.85rem; margin-bottom: 10px; }
.liveness-err-card.warn { background: #fffbeb; border-color: #fde68a; color: #7c5b00; }
.liveness-checklist { display: flex; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; }
.liveness-check-item { display: flex; align-items: center; gap: 5px; font-size: 0.72rem; font-weight: 700; padding: 4px 10px; border-radius: 100px; border: 1.5px solid rgba(148,163,184,0.6); color: #475569; background: rgba(241,245,249,0.9); }
.liveness-check-item.done { border-color: #16a34a; background: #ecfdf5; color: #166534; }
.liveness-check-item .check-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; opacity: 0.4; }
.mp-spinner { width: 32px; height: 32px; border-radius: 50%; border: 3px solid rgba(255,255,255,0.25); border-top-color: white; animation: spin 0.75s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<div class="card" style="max-width:760px;margin:0 auto">
  <form id="faceForm" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" id="faceDataInput" name="face_data" value="">

    <div class="form-group" style="margin-bottom:18px">
      <label class="form-label">Select ID Type</label>
      <select name="id_type" class="input" style="width:100%;">
        <option value="">Choose one</option>
        <?php foreach ($validIdTypes as $key => $label): ?>
          <option value="<?= h($key) ?>" <?= isset($idType) && $idType === $key ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group" style="margin-bottom:18px">
      <label class="form-label">Upload ID Document</label>
      <input class="input" type="file" name="id_image" accept="image/jpeg,image/png,image/webp,.pdf">
      <div class="text-xs text-gray" style="margin-top:8px">Allowed: JPG, PNG, WEBP, PDF. Max 5MB.</div>
    </div>

    <div class="form-group" style="margin-bottom:18px">
      <label class="form-label">Live Face Verification</label>
      <div class="camera-wrap" style="margin-bottom:14px">
        <video id="camVideo" autoplay muted playsinline style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:none"></video>
        <canvas id="camOverlayCanvas" style="position:absolute;inset:0;width:100%;height:100%;display:none;pointer-events:none"></canvas>
        <canvas id="camCanvas" style="display:none;width:100%;height:100%;object-fit:cover"></canvas>
        <div class="camera-placeholder" id="camPlaceholder">
          <span style="font-size:40px">📷</span>
          <p style="margin-top:8px;text-align:center;">Click <strong>Start Verification</strong> to begin.</p>
        </div>
        <div id="faceOvalWrap" style="display:none;position:absolute;inset:0;align-items:center;justify-content:center;pointer-events:none">
          <div class="face-oval" id="faceOval"></div>
        </div>
        <div id="livenessBadge" style="display:none;position:absolute;bottom:10px;left:50%;transform:translateX(-50%);background:rgba(13,21,53,0.82);color:white;padding:5px 14px;border-radius:100px;font-size:0.75rem;font-weight:700;backdrop-filter:blur(4px);white-space:nowrap;z-index:2">
        </div>
        <div id="mpLoadingSpinner" style="display:none;position:absolute;inset:0;background:rgba(13,21,53,0.75);align-items:center;justify-content:center;flex-direction:column;gap:10px;color:white;font-size:0.82rem;font-weight:700">
          <div class="mp-spinner"></div>
          <span>Loading face detector…</span>
        </div>
      </div>

      <div id="errNoFace" class="liveness-err-card" style="display:none">😶 <strong>No face detected.</strong> Move closer and ensure good lighting.</div>
      <div id="errMultiFace" class="liveness-err-card" style="display:none">👥 <strong>Multiple faces detected.</strong> Only one person should be in frame.</div>
      <div id="errDark" class="liveness-err-card" style="display:none">🔦 <strong>Too dark.</strong> Move to a brighter area or turn on a light.</div>
      <div id="errNotAligned" class="liveness-err-card warn" style="display:none">🎯 <strong>Face not centred.</strong> Align your face inside the oval, then click Capture.</div>
      <div id="errFaceLost" class="liveness-err-card" style="display:none">⚠️ <strong>Face lost during movement.</strong> Keep your face visible throughout the steps.</div>

      <div class="btn-row" style="margin-bottom:12px;display:flex;gap:10px;flex-wrap:wrap">
        <button type="button" class="btn btn-ghost" id="startBtn" onclick="startCam()">📷 Start Verification</button>
        <button type="button" class="btn btn-ghost" id="retakeBtn" onclick="retake()" style="display:none">↩ Retake</button>
        <button type="button" class="btn btn-primary" id="captureBtn" onclick="manualCapture()" style="display:none;flex:1" disabled>📸 Capture Photo</button>
      </div>

      <div id="livenessSteps" style="display:none;margin-bottom:12px">
        <div style="display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap">
          <div class="liveness-step-pill" id="lpill-0">😐 Hold Still</div>
          <div class="liveness-step-pill" id="lpill-1">👁 Blink</div>
          <div class="liveness-step-pill" id="lpill-2">👈 Look Left</div>
          <div class="liveness-step-pill" id="lpill-3">👉 Look Right</div>
        </div>
        <div class="liveness-checklist" id="livenessChecklist">
          <div class="liveness-check-item" id="chk-blink"><span class="check-dot"></span> Blink</div>
          <div class="liveness-check-item" id="chk-left"><span class="check-dot"></span> Look Left</div>
          <div class="liveness-check-item" id="chk-right"><span class="check-dot"></span> Look Right</div>
          <div class="liveness-check-item" id="chk-face"><span class="check-dot"></span> Face Detected</div>
          <div class="liveness-check-item" id="chk-aligned"><span class="check-dot"></span> Face Aligned</div>
        </div>
        <div class="liveness-instruction-card" id="livenessInstruction">
          <span id="livenessIcon" style="font-size:1.5rem">😐</span>
          <div style="flex:1;min-width:0">
            <div id="livenessTitle" style="font-weight:800;font-size:0.88rem;color:#0f172a;line-height:1.3">Ready to start</div>
            <div id="livenessSubtitle" style="font-size:0.75rem;color:#475569;margin-top:2px">Click Start Verification to begin.</div>
          </div>
        </div>
      </div>

      <div id="capturedMsg" class="flash success" style="display:none;margin-bottom:14px">
        ✅ <strong>Photo captured!</strong> Click Submit for Review to finish.
      </div>
    </div>

    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom:18px">
        <ul style="margin:0;padding-left:18px">
          <?php foreach ($errors as $error): ?>
            <li><?= h($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <button id="submitFaceBtn" class="btn btn-primary" type="submit" onclick="return validateFaceSubmit()" <?= $canRetry ? '' : 'disabled' ?>>Submit for Review</button>
  </form>
</div>

<script>
/* ══════════════════════════════════════════════════════
   STEP 4 — FACE LIVENESS DETECTION (Manual Capture)
   ──────────────────────────────────────────────────────
   Copied from register.php to keep behaviour identical across pages.
   FLOW: IDLE → STILL (stable frames) → BLINK → LOOK_LEFT → LOOK_RIGHT → DONE
   User MANUALLY clicks Capture Photo once all conditions are met.
*/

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
  faceLostDuring: false,
};

const $el = id => document.getElementById(id);

const STEP_CONFIG = [
  { pill: 0, icon: '😐', title: 'Hold still',         subtitle: 'Keep your face centred in the oval', badge: '😐  Hold still…'  },
  { pill: 1, icon: '👁',  title: 'Blink both eyes',    subtitle: 'Close then open your eyes clearly',  badge: '👁  Blink now…'   },
  { pill: 2, icon: '👈', title: 'Look to your LEFT',  subtitle: 'Slowly turn your face to the left',  badge: '👈  Look left…'   },
  { pill: 3, icon: '👉', title: 'Look to your RIGHT', subtitle: 'Slowly turn your face to the right', badge: '👉  Look right…'  },
];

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

function updateChecklist(faceDetected, faceAligned) {
  $el('chk-blink')?.classList.toggle('done', lv.blinkDetected);
  $el('chk-left')?.classList.toggle('done',  lv.leftDetected);
  $el('chk-right')?.classList.toggle('done', lv.rightDetected);
  $el('chk-face')?.classList.toggle('done',  faceDetected);
  $el('chk-aligned')?.classList.toggle('done', faceAligned);
}

function lmXY(lm, idx) { return { x: lm[idx].x, y: lm[idx].y }; }
function dist2D(a, b) { const dx = a.x - b.x, dy = a.y - b.y; return Math.sqrt(dx * dx + dy * dy); }
function eyeAspectRatio(lm, indices) { const [p1,p2,p3,p4,p5,p6] = indices.map(i => lmXY(lm, i)); return (dist2D(p2,p6) + dist2D(p3,p5)) / (2 * dist2D(p1,p4)); }
function estimateYaw(lm) { const nose  = lmXY(lm, NOSE_TIP); const lface = lmXY(lm, LEFT_FACE); const rface = lmXY(lm, RIGHT_FACE); const faceW = rface.x - lface.x; if (faceW < 0.001) return 0; const centre = (lface.x + rface.x) / 2; return ((nose.x - centre) / (faceW / 2)) * 45; }
function checkBrightness(video) { const tmp = document.createElement('canvas'); tmp.width = 32; tmp.height = 32; tmp.getContext('2d').drawImage(video, 0, 0, 32, 32); const d = tmp.getContext('2d').getImageData(0,0,32,32).data; let sum = 0; for (let i = 0; i < d.length; i += 4) sum += 0.299*d[i] + 0.587*d[i+1] + 0.114*d[i+2]; return sum / (32*32); }

function isFaceAligned() {
  if (!lv.lastResults?.multiFaceLandmarks?.length) return false;
  const lm    = lv.lastResults.multiFaceLandmarks[0];
  const lface = lmXY(lm, LEFT_FACE);
  const rface = lmXY(lm, RIGHT_FACE);
  const chin  = lmXY(lm, CHIN);
  const fore  = lmXY(lm, FOREHEAD);
  const faceCX = (lface.x + rface.x) / 2;
  const faceCY = (chin.y  + fore.y)  / 2;
  return Math.abs(faceCX - 0.5) < FACE_ALIGN_MARGIN && Math.abs(faceCY - 0.5) < 0.22;
}

function checkCaptureReady() {
  const allDone  = lv.blinkDetected && lv.leftDetected && lv.rightDetected;
  const faceOk   = lv.lastResults?.multiFaceLandmarks?.length === 1;
  const aligned  = isFaceAligned();
  const btn      = $el('captureBtn');
  const oval     = $el('faceOval');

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

function onFaceResults(results) {
  const video   = $el('camVideo');
  const overlay = $el('camOverlayCanvas');
  const ctx     = overlay.getContext('2d');

  overlay.width  = video.videoWidth  || 640;
  overlay.height = video.videoHeight || 480;
  ctx.clearRect(0, 0, overlay.width, overlay.height);

  lv.lastResults = results;
  const faces = results.multiFaceLandmarks;

  if (!faces || faces.length === 0) {
    if (lv.state === STATE.LOOK_LEFT || lv.state === STATE.LOOK_RIGHT) {
      lv.faceLostDuring = true;
      showError('errFaceLost');
    } else if (lv.state !== STATE.IDLE && lv.state !== STATE.LOADING && lv.state !== STATE.DONE && lv.state !== STATE.FAIL) {
      showError('errNoFace');
    }
    updateChecklist(false, false);
    return;
  }

  if (faces.length > 1) {
    showError('errMultiFace');
    updateChecklist(false, false);
    return;
  }

  if (lv.faceLostDuring) {
    lv.faceLostDuring = false;
    hideAllErrors();
  }

  hideAllErrors();
  const lm = faces[0];
  drawMesh(ctx, lm, overlay.width, overlay.height);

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
      checkCaptureReady();
      break;
  }
}

function drawMesh(ctx, lm, w, h) { ctx.fillStyle = 'rgba(61,82,176,0.5)'; for (let i = 0; i < lm.length; i += 3) { const p = lm[i]; ctx.beginPath(); ctx.arc(p.x * w, p.y * h, 1.2, 0, Math.PI * 2); ctx.fill(); } }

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
      for (let i = 0; i < 4; i++) {
        const p = $el('lpill-' + i);
        if (p) p.className = 'liveness-step-pill done';
      }
      $el('livenessIcon').textContent      = '✅';
      $el('livenessTitle').textContent     = 'Liveness verified!';
      $el('livenessSubtitle').textContent  = 'Align your face and click Capture Photo.';
      $el('livenessBadge').textContent     = '✅  Ready to capture!';
      $el('livenessInstruction').className = 'liveness-instruction-card ok';
      $el('captureBtn').style.display = 'inline-flex';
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

function manualCapture() {
  if (!lv.blinkDetected || !lv.leftDetected || !lv.rightDetected) {
    $el('livenessSubtitle').textContent = '⚠ Complete all liveness steps first.';
    return;
  }
  if (!lv.lastResults?.multiFaceLandmarks?.length) { showError('errNoFace'); return; }
  if (lv.lastResults.multiFaceLandmarks.length > 1) { showError('errMultiFace'); return; }
  if (!isFaceAligned()) { showError('errNotAligned'); return; }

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
  $el('livenessSubtitle').textContent  = 'Click Submit for Review to finish.';
  $el('livenessInstruction').className = 'liveness-instruction-card ok';
  $el('chk-face')?.classList.add('done');
  $el('chk-aligned')?.classList.add('done');
  lv.state = STATE.DONE;
}

function validateFaceSubmit() { const data = $el('faceDataInput')?.value; if (!data) { alert('Please complete the face capture before submitting.'); return false; } return true; }

async function startCam() {
  $el('startBtn').style.display        = 'none';
  $el('camPlaceholder').style.display  = 'none';
  $el('mpLoadingSpinner').style.display = 'flex';

  try {
    lv.camStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } } });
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

  lv.faceMesh = new FaceMesh({ locateFile: file => `https://cdn.jsdelivr.net/npm/@mediapipe/face_mesh/${file}` });
  lv.faceMesh.setOptions({ maxNumFaces: 1, refineLandmarks: true, minDetectionConfidence: 0.6, minTrackingConfidence:  0.5, });
  lv.faceMesh.onResults(onFaceResults);

  $el('mpLoadingSpinner').style.display = 'none';

  lv.state = STATE.STILL;
  transitionTo(STATE.STILL);
  runDetectionLoop();
}

function runDetectionLoop() { const video = $el('camVideo'); async function loop() { if (lv.state === STATE.FAIL || lv.state === STATE.IDLE) return; if (video.readyState >= 2) await lv.faceMesh.send({ image: video }); lv.rafId = requestAnimationFrame(loop); } lv.rafId = requestAnimationFrame(loop); }

function retake() {
  cancelAnimationFrame(lv.rafId);
  if (lv.camStream) { lv.camStream.getTracks().forEach(t => t.stop()); }

  lv = { state: STATE.IDLE, camStream: null, faceMesh: null, rafId: null, stillCount: 0, blinkConsec: 0, blinkDetected: false, leftDetected: false, rightDetected: false, lastResults: null, faceLostDuring: false };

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

  $el('faceOval')?.classList.remove('aligned');

  for (let i = 0; i < 4; i++) {
    const p = $el('lpill-' + i);
    if (p) p.className = 'liveness-step-pill';
  }

  ['chk-blink','chk-left','chk-right','chk-face','chk-aligned'].forEach(id => $el(id)?.classList.remove('done'));
}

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

<?php require_once __DIR__ . "/partials/footer.php"; ?>
