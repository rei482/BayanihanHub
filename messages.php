<?php
$title = "Messages";
require_once __DIR__ . "/config.php";
require_login();

$uid = (int)$_SESSION['user']['id'];
$to  = isset($_GET['to']) ? (int)$_GET['to'] : 0;
$cid = isset($_GET['campaign']) ? (int)$_GET['campaign'] : 0;

$supportAdmin = null;
if (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] !== 'admin') {
  $supportStmt = $pdo->prepare("SELECT id,full_name,first_name,face_image_path FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1");
  $supportStmt->execute();
  $supportAdmin = $supportStmt->fetch();
}

// Mark as read
if ($to > 0) {
  $pdo->prepare("UPDATE messages SET is_read=1 WHERE receiver_id=? AND sender_id=?")->execute([$uid,$to]);
}

// Conversation list
$convos = $pdo->prepare("
  SELECT CASE WHEN sender_id=? THEN receiver_id ELSE sender_id END AS other_id,
         MAX(created_at) AS last_time,
         SUM(CASE WHEN receiver_id=? AND is_read=0 THEN 1 ELSE 0 END) AS unread
  FROM messages WHERE sender_id=? OR receiver_id=?
  GROUP BY other_id ORDER BY last_time DESC
");
$convos->execute([$uid,$uid,$uid,$uid]);
$convos = $convos->fetchAll();

$otherUser = null; $thread = [];
if ($to > 0) {
  $stmt = $pdo->prepare("SELECT id,full_name,first_name,face_image_path FROM users WHERE id=?");
  $stmt->execute([$to]); $otherUser = $stmt->fetch();
  if ($otherUser) {
    $stmt = $pdo->prepare("
      SELECT m.*, su.full_name sname, su.first_name sfirst
      FROM messages m JOIN users su ON su.id=m.sender_id
      WHERE (m.sender_id=? AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=?)
      ORDER BY m.created_at ASC LIMIT 300
    ");
    $stmt->execute([$uid,$to,$to,$uid]); $thread = $stmt->fetchAll();
  }
}
require_once __DIR__ . "/partials/header.php";
?>
<div style="margin-bottom:20px">
  <h2 style="font-family:'Playfair Display',serif;font-size:24px">Messages</h2>
</div>
<div class="messages-layout">
  <!-- Conversation List -->
  <div class="convo-list">
    <?php if ($supportAdmin): ?>
      <div style="padding:16px;display:flex;gap:8px;">
        <a class="btn btn-ghost btn-sm" href="messages.php?to=<?= h($supportAdmin['id']) ?>">💬 Contact Support</a>
      </div>
    <?php endif; ?>
    <div class="convo-list-header">💬 Conversations</div>
    <?php if (!$convos): ?>
      <div style="padding:24px;color:var(--gray);font-size:14px;text-align:center">
        <div style="font-size:40px;margin-bottom:10px;opacity:.4">💬</div>
        No messages yet.<br>Message a campaign requester to start.
        <?php if ($supportAdmin): ?>
          <div style="margin-top:18px">
            <a class="btn btn-ghost btn-sm" href="messages.php?to=<?= h($supportAdmin['id']) ?>">Contact Support</a>
          </div>
        <?php endif; ?>
      </div>
    <?php else: foreach ($convos as $c):
        $stmt=$pdo->prepare("SELECT id,full_name,first_name,face_image_path FROM users WHERE id=?");
        $stmt->execute([(int)$c['other_id']]); $u=$stmt->fetch();
        if(!$u) continue;
        $active = ((int)$c['other_id']===$to)?'active':'';
    ?>
      <a class="convo-item <?= $active ?>" href="messages.php?to=<?= h($u['id']) ?>">
        <div class="convo-avatar"><?= strtoupper(substr($u['first_name'],0,1)) ?></div>
        <div class="convo-info">
          <div class="convo-name"><?= h($u['full_name']) ?></div>
          <div class="convo-preview"><?= h(date('M d, h:i A', strtotime($c['last_time']))) ?></div>
        </div>
        <?php if ((int)$c['unread'] > 0): ?>
          <span class="convo-unread"><?= (int)$c['unread'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; endif; ?>
  </div>

  <!-- Chat Area -->
  <div class="chat-area">
    <?php if (!$to || !$otherUser): ?>
      <div class="empty-chat">
        <div class="empty-chat-icon">💬</div>
        <strong>Select a conversation</strong>
        <p class="text-sm text-gray">Or go to a campaign and click "Message Requester"</p>
      </div>
    <?php else: ?>
      <div class="chat-header">
        <div class="convo-avatar"><?= strtoupper(substr($otherUser['first_name'],0,1)) ?></div>
        <div>
          <div class="font-bold"><?= h($otherUser['full_name']) ?></div>
          <div class="text-xs text-gray"><span class="online-dot"></span>Active</div>
        </div>
      </div>

      <div class="chat-messages" id="chatMessages">
        <?php if (!$thread): ?>
          <div style="text-align:center;color:var(--gray);font-size:14px;padding:20px">No messages yet. Say hi!</div>
        <?php else: foreach ($thread as $m):
          $mine = ((int)$m['sender_id']==$uid);
          $init = strtoupper(substr($m['sfirst'],0,1));
        ?>
          <div class="msg-group <?= $mine?'me':'' ?>">
            <div class="msg-av <?= $mine?'':'other' ?>"><?= h($init) ?></div>
            <div class="msg-bubble <?= $mine?'me':'other' ?>">
              <?php if (trim((string)$m['message']) !== ''): ?><?= nl2br(h($m['message'])) ?><?php endif; ?>
              <?php if (!empty($m['attachment_path'])): ?>
                <div class="msg-attachment">
                  <?php if (($m['attachment_type'] ?? '') === 'image'): ?>
                    <a href="<?= h($m['attachment_path']) ?>" target="_blank"><img src="<?= h($m['attachment_path']) ?>" alt="<?= h($m['attachment_name'] ?: 'Image attachment') ?>"></a>
                  <?php elseif (($m['attachment_type'] ?? '') === 'video'): ?>
                    <video controls preload="metadata"><source src="<?= h($m['attachment_path']) ?>"></video>
                  <?php elseif (($m['attachment_type'] ?? '') === 'pdf'): ?>
                    <a href="<?= h($m['attachment_path']) ?>" target="_blank">📄 <?= h($m['attachment_name'] ?: 'PDF attachment') ?></a>
                  <?php else: ?>
                    <a href="<?= h($m['attachment_path']) ?>" target="_blank">📎 <?= h($m['attachment_name'] ?: 'Attachment') ?></a>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <div class="msg-meta"><?= date('M d, h:i A',strtotime($m['created_at'])) ?></div>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>

      <form method="post" action="send_message.php" class="chat-input-row" id="msgForm" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="to" value="<?= h($to) ?>">
        <input type="hidden" name="campaign_id" value="<?= h($cid) ?>">
        <textarea class="chat-textarea" name="message" id="msgInput" placeholder="Type a message…" rows="1"
          onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();document.getElementById('msgForm').submit()}"
          oninput="this.style.height='auto';this.style.height=Math.min(this.scrollHeight,100)+'px'" ></textarea>
        <label class="chat-attach-btn" title="Attach image, video, or PDF">📎<input type="file" id="attachmentInput" name="attachment" accept="image/*,video/mp4,video/webm,video/quicktime,application/pdf,.pdf" hidden></label>
        <button class="chat-send-btn" type="submit" title="Send">➤</button>
      </form>
      <div id="attachmentPreview" class="chat-attachment-preview" style="display:none;margin-top:10px"></div>
      <button type="button" id="attachmentRemoveBtn" class="btn btn-danger btn-sm" style="display:none;margin-top:10px;">✕ Remove attachment</button>
    <?php endif; ?>
  </div>
</div>

<script>
// Scroll chat to bottom
const cm = document.getElementById('chatMessages');
if (cm) cm.scrollTop = cm.scrollHeight;

// AJAX form submission
document.getElementById('msgForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  const form = this;
  const formData = new FormData(form);
  const btn = form.querySelector('button[type="submit"]');
  const originalText = btn.textContent;
  btn.textContent = 'Sending...';
  btn.disabled = true;

  try {
    const response = await fetch('send_message.php', {
      method: 'POST',
      body: formData,
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    const result = await response.json();
    if (result.success) {
      // Append new message
      const chatMessages = document.getElementById('chatMessages');
      chatMessages.insertAdjacentHTML('beforeend', result.html);
      // Clear inputs
      const textarea = form.querySelector('textarea');
      if (textarea) {
        textarea.value = '';
        textarea.style.height = 'auto';
        textarea.focus();
      }
      clearAttachmentPreview();
      // Scroll to bottom
      if (cm) cm.scrollTop = cm.scrollHeight;
    } else {
      alert('Error: ' + result.error);
    }
  } catch (error) {
    alert('Failed to send message. Please try again.');
  } finally {
    btn.textContent = originalText;
    btn.disabled = false;
  }
});

// Attachment preview before send
const attachmentInput = document.getElementById('attachmentInput');
const attachmentPreview = document.getElementById('attachmentPreview');
const attachmentRemoveBtn = document.getElementById('attachmentRemoveBtn');

function clearAttachmentPreview() {
  if (attachmentInput) {
    attachmentInput.value = '';
  }
  if (attachmentPreview) {
    attachmentPreview.innerHTML = '';
    attachmentPreview.style.display = 'none';
  }
  if (attachmentRemoveBtn) {
    attachmentRemoveBtn.style.display = 'none';
  }
}

if (attachmentInput && attachmentPreview) {
  attachmentInput.addEventListener('change', function() {
    const file = this.files[0];
    if (!file) {
      clearAttachmentPreview();
      return;
    }

    const fileName = file.name;
    const fileType = file.type;
    let previewHtml = '<div class="msg-attachment">';

    if (fileType.startsWith('image/')) {
      const url = URL.createObjectURL(file);
      previewHtml += '<img src="' + url + '" alt="' + fileName.replace(/"/g, '&quot;') + '">';
    } else if (fileType.startsWith('video/')) {
      const url = URL.createObjectURL(file);
      previewHtml += '<video controls preload="metadata"><source src="' + url + '"></video>';
      previewHtml += '<div class="text-sm text-gray" style="margin-top:8px">Attached video: ' + fileName.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
    } else if (fileType === 'application/pdf') {
      const url = URL.createObjectURL(file);
      previewHtml += '<div class="text-sm text-gray">Attached PDF: ' + fileName.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
      previewHtml += '<div style="margin-top:8px"><a href="' + url + '" target="_blank" style="color:#1a6b3c;text-decoration:underline;">Open PDF</a></div>';
    } else {
      previewHtml += '<div class="text-sm text-gray">Attached file: ' + fileName.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
    }

    previewHtml += '</div>';
    attachmentPreview.innerHTML = previewHtml;
    attachmentPreview.style.display = 'block';
    if (attachmentRemoveBtn) {
      attachmentRemoveBtn.style.display = 'inline-flex';
    }
  });
}

if (attachmentRemoveBtn) {
  attachmentRemoveBtn.addEventListener('click', clearAttachmentPreview);
}
</script>
<?php require_once __DIR__ . "/partials/footer.php"; ?>
