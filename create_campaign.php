<?php
$title = "Create Campaign";
require_once __DIR__ . "/config.php";
require_login();

// Only approved residents (and admins) can create campaigns
$userRole   = current_role();
$userVerif  = $_SESSION['user']['verification_status'] ?? 'pending';

if ($userRole === 'donor') {
  flash_set("External donors cannot create campaigns. Only verified Sta. Lucia residents can request help.", "error");
  header("Location: campaigns.php"); exit;
}
if ($userRole === 'resident' && $userVerif !== 'approved') {
  flash_set("Your account must be verified by an admin before you can create campaigns. Status: " . ucfirst($userVerif), "warn");
  header("Location: dashboard.php"); exit;
}

$errors = [];
$cats   = ['Education Support','Fire Relief','Homeless Support','Emergency Medical','Housing Support','Livelihood'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $ctitle = trim($_POST['title'] ?? '');
  $cat    = $_POST['category'] ?? '';
  $desc   = trim($_POST['description'] ?? '');
  $goalRaw = trim($_POST['goal_amount'] ?? '');

  if (!$ctitle)                $errors[] = "Title is required.";
  if (!in_array($cat, $cats))  $errors[] = "Please select a valid category.";
  if (strlen($desc) < 50)      $errors[] = "Description must be at least 50 characters.";
  if ($goalRaw === '' || !preg_match('/^[0-9]+$/', $goalRaw)) {
    $errors[] = "Goal amount must be a whole number in pesos.";
  } else {
    $goal = (int)$goalRaw;
    if ($goal < 100)             $errors[] = "Goal amount must be at least ₱100.";
    if ($goal > 300000)          $errors[] = "Goal amount cannot exceed ₱300,000.";
  }

  // Document uploads — validated: PDF/JPG/PNG only, max 5MB each
  $docPaths = [];
  if (!empty($_FILES['docs']['name'][0])) {
    foreach ($_FILES['docs']['name'] as $i => $name) {
      if ($_FILES['docs']['error'][$i] !== UPLOAD_ERR_OK) continue;
      $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg','jpeg','png','pdf','webp'])) { $errors[] = "Invalid file type: $name"; continue; }
      if ($_FILES['docs']['size'][$i] > 5*1024*1024)          { $errors[] = "File too large: $name (max 5MB)"; continue; }
      $fname = "doc_" . bin2hex(random_bytes(8)) . ".$ext";
      $dest  = __DIR__ . "/uploads/docs/" . $fname;
      if (move_uploaded_file($_FILES['docs']['tmp_name'][$i], $dest))
        $docPaths[] = ['path' => "uploads/docs/$fname", 'name' => $name];
    }
  }

  if (!$errors) {
    $pdo->beginTransaction();
    try {
      $stmt = $pdo->prepare("INSERT INTO campaigns (user_id,title,category,description,goal_amount) VALUES (?,?,?,?,?)");
      $stmt->execute([(int)$_SESSION['user']['id'], $ctitle, $cat, $desc, $goal]);
      $cid = $pdo->lastInsertId();
      foreach ($docPaths as $d) {
        $pdo->prepare("INSERT INTO documents (campaign_id,file_path,original_name,doc_type) VALUES (?,?,?,?)")
            ->execute([$cid, $d['path'], $d['name'], 'Supporting Document']);
      }
      $pdo->commit();
      flash_set("✅ Campaign submitted for review! Admin will approve within 24 hours.", "success");
      header("Location: dashboard.php"); exit;
    } catch (Exception $e) {
      $pdo->rollBack();
      $errors[] = "Error: " . $e->getMessage();
    }
  }
}
require_once __DIR__ . "/partials/header.php";
?>
<div style="max-width:680px;margin:0 auto">
  <div style="margin-bottom:20px">
    <h2 style="font-family:'Playfair Display',serif;font-size:26px">Create a Campaign</h2>
    <p class="text-gray text-sm">Describe your situation honestly. Admin will review before it goes live.</p>
  </div>

  <?php if ($errors): ?>
    <div class="flash error">❌ <ul style="margin:0;padding-left:16px"><?php foreach($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card">
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

      <div class="form-group">
        <label>Campaign Title <span class="req">*</span></label>
        <input class="input" name="title" value="<?= h($_POST['title']??'') ?>"
          placeholder="e.g. Help our family after house fire" maxlength="180" required>
        <div class="text-xs text-gray" style="margin-top:4px">Be specific and descriptive.</div>
      </div>

      <div class="form-group">
        <label>Category <span class="req">*</span></label>
        <select class="input" name="category" required>
          <option value="">Select a category…</option>
          <?php
          $icons = ['Education Support'=>'🎓','Fire Relief'=>'🔥','Homeless Support'=>'🏠','Emergency Medical'=>'🏥','Housing Support'=>'🏘️','Livelihood'=>'💼'];
          foreach ($cats as $cat): ?>
            <option value="<?= h($cat) ?>" <?= ($_POST['category']??'')===$cat?'selected':'' ?>><?= h($icons[$cat]??'') ?> <?= h($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Description <span class="req">*</span> <span class="hint">min 50 characters</span></label>
        <textarea class="input" name="description" rows="6"
          placeholder="Explain your situation in detail — what happened, who is affected, what the funds will be used for."
          oninput="updateCount(this)"><?= h($_POST['description']??'') ?></textarea>
        <div class="text-xs text-gray" style="margin-top:4px"><span id="charCount">0</span> characters (minimum 50)</div>
      </div>

      <div class="form-group">
        <label>Goal Amount (₱) <span class="req">*</span></label>
        <div class="input-group">
          <span class="input-icon">₱</span>
          <input class="input" type="number" name="goal_amount" value="<?= h($_POST['goal_amount']??'') ?>"
            placeholder="e.g. 50000" min="100" max="300000" step="1" inputmode="numeric" pattern="[0-9]*" required>
        </div>
        <div class="text-xs text-gray" id="goalLimitMessage" style="display:none;margin-top:4px;color:#b91c1c;">⚠ Goal cannot exceed ₱300,000.</div>
      </div>

      <div class="form-group">
        <label>Supporting Documents <span class="hint">(photos, receipts, medical records — optional but recommended)</span></label>
        <div class="text-xs text-gray" style="margin-bottom:6px">✅ Accepted: JPG, PNG, PDF only · Max 5MB per file</div>
        <div class="upload-zone" id="docZone"
          ondragover="event.preventDefault();this.classList.add('dragover')"
          ondragleave="this.classList.remove('dragover')"
          ondrop="dropDocs(event)">
          <input type="file" name="docs[]" id="docInput" accept="image/jpeg,image/png,image/webp,.pdf" multiple
            onchange="showDocPreviews(this)">
          <div id="docContent">
            <span class="upload-zone-icon">📂</span>
            <div class="upload-zone-text">Click or drag documents here</div>
            <div class="upload-zone-sub">JPG, PNG, PDF · Max 5MB each · Multiple allowed</div>
          </div>
          <div id="docPreviews" style="display:none;flex-wrap:wrap;gap:8px;padding:10px"></div>
        </div>
      </div>

      <div class="flash warn" style="margin-bottom:20px">
        ⚠️ Campaigns are reviewed by admins before going live. Falsified campaigns will be rejected and may result in account suspension.
      </div>

      <div class="row" style="gap:12px">
        <button class="btn btn-primary btn-lg" type="submit" id="submitBtn">
          Submit Campaign <span class="spinner"></span>
        </button>
        <a class="btn btn-ghost btn-lg" href="dashboard.php">Cancel</a>
      </div>
    </form>
  </div>
</div>

<script>
// Form submission: only add loading state if form is valid
document.querySelector('form').addEventListener('submit', function(e) {
  const submitBtn = document.getElementById('submitBtn');
  if (this.checkValidity() === false) {
    e.preventDefault();
    submitBtn.classList.remove('loading');
    return;
  }
  submitBtn.classList.add('loading');
});
function updateCount(el) {
  document.getElementById('charCount').textContent = el.value.length;
}
document.querySelector('[name=description]') && updateCount(document.querySelector('[name=description]'));
const goalInput = document.querySelector('[name=goal_amount]');
const goalLimitMessage = document.getElementById('goalLimitMessage');

function validateGoalAmount() {
  if (!goalInput) return;
  const value = Number(goalInput.value || 0);
  if (value > 300000) {
    goalInput.setCustomValidity('Goal amount cannot exceed ₱300,000.');
    if (goalLimitMessage) goalLimitMessage.style.display = 'block';
  } else {
    goalInput.setCustomValidity('');
    if (goalLimitMessage) goalLimitMessage.style.display = 'none';
  }
}
if (goalInput) {
  goalInput.addEventListener('input', validateGoalAmount);
  validateGoalAmount();
}

// Clear loading state if errors are present on page load
window.addEventListener('load', function() {
  const hasErrors = document.querySelector('.flash.error');
  if (hasErrors) {
    const submitBtn = document.querySelector('button[type=submit]');
    if (submitBtn) submitBtn.classList.remove('loading');
  }
});

// Allow clicking on the upload zone to open file picker
document.getElementById('docZone')?.addEventListener('click', function(e) {
  if (e.target.tagName === 'BUTTON' || e.target.closest('button')) return;
  if (e.target.closest('[onclick*="showFileInfo"]')) return;
  document.getElementById('docInput').click();
});

function showDocPreviews(input) {
  const prev = document.getElementById('docPreviews');
  const cont = document.getElementById('docContent');
  prev.innerHTML = '';
  Array.from(input.files).forEach((file, idx) => {
    const div = document.createElement('div');
    div.style.cssText = 'background:var(--green-pale);border:1px solid var(--green);border-radius:8px;padding:8px 12px;font-size:12px;font-weight:600;color:var(--green);display:flex;align-items:center;gap:6px;max-width:100%';
    
    const fileIcon = file.type.startsWith('image/') ? '🖼️' : '📄';
    const nameSpan = document.createElement('span');
    nameSpan.textContent = fileIcon + ' ' + file.name;
    nameSpan.style.cssText = 'flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;cursor:pointer;text-decoration:underline';
    nameSpan.title = 'Click to view file info';
    nameSpan.onclick = (e) => {
      e.stopPropagation();
      showFileInfo(file);
    };
    
    const removeBtn = document.createElement('button');
    removeBtn.textContent = '✕';
    removeBtn.type = 'button';
    removeBtn.style.cssText = 'background:none;border:none;color:var(--green);cursor:pointer;font-size:16px;padding:0;font-weight:bold;flex-shrink:0';
    removeBtn.title = 'Remove file';
    removeBtn.onclick = (e) => {
      e.preventDefault();
      e.stopPropagation();
      removeDocFile(idx);
    };
    
    div.appendChild(nameSpan);
    div.appendChild(removeBtn);
    prev.appendChild(div);
  });
  if (input.files.length > 0) {
    prev.style.display = 'flex';
    cont.style.display = 'none';
  } else {
    prev.style.display = 'none';
    cont.style.display = 'block';
  }
}

function showFileInfo(file) {
  if (file.type.startsWith('image/')) {
    showImagePreview(file);
  } else if (file.type === 'application/pdf') {
    showPdfPreview(file);
  } else {
    alert(`📋 File Info\n\nName: ${file.name}\nSize: ${(file.size / 1024).toFixed(2)} KB\nType: ${file.type || 'Unknown'}`);
  }
}

function showImagePreview(file) {
  const reader = new FileReader();
  reader.onload = function(e) {
    const modal = document.createElement('div');
    modal.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.8);display:flex;align-items:center;justify-content:center;z-index:10000;padding:20px;';
    
    const container = document.createElement('div');
    container.style.cssText = 'background:white;border-radius:12px;padding:20px;max-width:90vw;max-height:90vh;overflow:auto;position:relative;';
    
    const closeBtn = document.createElement('button');
    closeBtn.textContent = '✕';
    closeBtn.type = 'button';
    closeBtn.style.cssText = 'position:absolute;top:10px;right:10px;background:none;border:none;font-size:24px;cursor:pointer;color:#666;padding:0;width:30px;height:30px;';
    closeBtn.onclick = () => modal.remove();
    
    const title = document.createElement('h3');
    title.textContent = file.name;
    title.style.cssText = 'margin-top:30px;margin-bottom:15px;color:#333;';
    
    const img = document.createElement('img');
    img.src = e.target.result;
    img.style.cssText = 'max-width:100%;max-height:70vh;border-radius:8px;';
    
    const info = document.createElement('p');
    info.textContent = `Size: ${(file.size / 1024).toFixed(2)} KB`;
    info.style.cssText = 'margin-top:15px;color:#666;font-size:12px;';
    
    container.appendChild(closeBtn);
    container.appendChild(title);
    container.appendChild(img);
    container.appendChild(info);
    modal.appendChild(container);
    modal.onclick = (e) => e.target === modal && modal.remove();
    document.body.appendChild(modal);
  };
  reader.readAsDataURL(file);
}

function showPdfPreview(file) {
  const reader = new FileReader();
  reader.onload = function(e) {
    const modal = document.createElement('div');
    modal.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.8);display:flex;align-items:center;justify-content:center;z-index:10000;padding:20px;';
    
    const container = document.createElement('div');
    container.style.cssText = 'background:white;border-radius:12px;padding:20px;max-width:90vw;max-height:90vh;overflow:auto;position:relative;';
    
    const closeBtn = document.createElement('button');
    closeBtn.textContent = '✕';
    closeBtn.type = 'button';
    closeBtn.style.cssText = 'position:absolute;top:10px;right:10px;background:none;border:none;font-size:24px;cursor:pointer;color:#666;padding:0;width:30px;height:30px;';
    closeBtn.onclick = () => modal.remove();
    
    const title = document.createElement('h3');
    title.textContent = file.name;
    title.style.cssText = 'margin-top:30px;margin-bottom:15px;color:#333;';
    
    const info = document.createElement('p');
    info.style.cssText = 'color:#666;font-size:12px;margin-bottom:15px;';
    info.innerHTML = `📄 PDF • Size: ${(file.size / 1024).toFixed(2)} KB<br><a href="${e.target.result}" target="_blank" style="color:#1a6b3c;text-decoration:underline;">Open in new tab</a> | <a href="${e.target.result}" download="${file.name}" style="color:#1a6b3c;text-decoration:underline;">Download</a>`;
    
    const iframe = document.createElement('iframe');
    iframe.src = e.target.result;
    iframe.style.cssText = 'width:100%;height:600px;border:1px solid #ddd;border-radius:8px;';
    
    container.appendChild(closeBtn);
    container.appendChild(title);
    container.appendChild(info);
    container.appendChild(iframe);
    modal.appendChild(container);
    modal.onclick = (e) => e.target === modal && modal.remove();
    document.body.appendChild(modal);
  };
  reader.readAsDataURL(file);
}

function removeDocFile(idx) {
  const inp = document.getElementById('docInput');
  const dt = new DataTransfer();
  Array.from(inp.files).forEach((file, i) => {
    if (i !== idx) dt.items.add(file);
  });
  inp.files = dt.files;
  showDocPreviews(inp);
}
function dropDocs(e) {
  e.preventDefault();
  document.getElementById('docZone').classList.remove('dragover');
  const dt = new DataTransfer();
  Array.from(e.dataTransfer.files).forEach(f => dt.items.add(f));
  const inp = document.getElementById('docInput');
  inp.files = dt.files;
  showDocPreviews(inp);
}
</script>
<?php require_once __DIR__ . "/partials/footer.php"; ?>
