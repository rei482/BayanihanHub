<?php
require_once __DIR__ . "/config.php";
require_login();
verify_csrf();

$to  = (int)($_POST['to'] ?? 0);
$cid = (int)($_POST['campaign_id'] ?? 0) ?: null;
$msg = trim($_POST['message'] ?? '');
$uid = (int)$_SESSION['user']['id'];

if ($to <= 0) {
  $error = "Invalid message recipient.";
  if (is_ajax()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $error]);
    exit;
  }
  flash_set($error, "error");
  header("Location: messages.php"); exit;
}

$attachmentPath = null;
$attachmentName = null;
$attachmentType = null;

if (!empty($_FILES['attachment']['name'])) {
  $upload = safe_upload(
    $_FILES['attachment'],
    'messages',
    ['image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm','video/quicktime','application/pdf'],
    25 * 1024 * 1024
  );
  if (!$upload['ok']) {
    $error = $upload['error'];
    if (is_ajax()) {
      header('Content-Type: application/json');
      echo json_encode(['success' => false, 'error' => $error]);
      exit;
    }
    flash_set($error, "error");
    header("Location: messages.php?to=$to" . ($cid ? "&campaign=$cid" : "")); exit;
  }
  $attachmentPath = $upload['path'];
  $attachmentName = $upload['name'];
  if (str_starts_with($upload['mime'], 'image/')) {
    $attachmentType = 'image';
  } elseif (str_starts_with($upload['mime'], 'video/')) {
    $attachmentType = 'video';
  } elseif ($upload['mime'] === 'application/pdf') {
    $attachmentType = 'pdf';
  } else {
    $attachmentType = 'file';
  }
}

if ($msg === '' && !$attachmentPath) {
  $error = "Message or attachment is required.";
  if (is_ajax()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $error]);
    exit;
  }
  flash_set($error, "error");
  header("Location: messages.php?to=$to" . ($cid ? "&campaign=$cid" : ""));
  exit;
}

$pdo->prepare("INSERT INTO messages (sender_id,receiver_id,campaign_id,message,attachment_path,attachment_name,attachment_type) VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid, $to, $cid, $msg, $attachmentPath, $attachmentName, $attachmentType]);

$messageId = $pdo->lastInsertId();

notify_user($to, 'message', 'New message received', ($_SESSION['user']['full_name'] ?? 'Someone') . ' sent you a message.', 'messages.php?to=' . $uid);

if (is_ajax()) {
  // Generate HTML for the new message
  $mine = true; // Since sender is current user
  $init = strtoupper(substr($_SESSION['user']['first_name'] ?? '', 0, 1));
  $html = '<div class="msg-group me">';
  $html .= '<div class="msg-av me">' . h($init) . '</div>';
  $html .= '<div class="msg-bubble me">';
  if (!empty($msg)) {
    $html .= nl2br(h($msg));
  }
  if ($attachmentPath) {
    $html .= '<div class="msg-attachment">';
    if ($attachmentType === 'image') {
      $html .= '<img src="' . h($attachmentPath) . '" alt="' . h($attachmentName ?: 'Image attachment') . '">';
    } elseif ($attachmentType === 'video') {
      $html .= '<video controls preload="metadata"><source src="' . h($attachmentPath) . '"></video>';
    } elseif ($attachmentType === 'pdf') {
      $html .= '<a href="' . h($attachmentPath) . '" target="_blank">📄 ' . h($attachmentName ?: 'PDF attachment') . '</a>';
    } else {
      $html .= '<a href="' . h($attachmentPath) . '" target="_blank">📎 ' . h($attachmentName ?: 'Attachment') . '</a>';
    }
    $html .= '</div>';
  }
  $html .= '<div class="msg-meta">' . date('M d, h:i A') . '</div>';
  $html .= '</div></div>';
  header('Content-Type: application/json');
  echo json_encode(['success' => true, 'html' => $html]);
  exit;
}

header("Location: messages.php?to=$to" . ($cid ? "&campaign=$cid" : ""));
exit;
