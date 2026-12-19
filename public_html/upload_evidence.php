<?php
/**
 * upload_evidence.php
 * ------------------------------------------------------------------
 * Lets a logged-in complainant attach MORE evidence to one of THEIR OWN
 * complaints (form lives on track.php).
 *
 * Security: POST + CSRF only; the complaint must belong to this account
 * (matched by user_id only - ID numbers are unverified); file type is
 * checked by real content; size is capped; uploads are rate-limited.
 */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
$user = require_user();
require_once __DIR__ . '/../private/db.php';

$lang = ($_SESSION['lang'] ?? 'en') === 'st' ? 'st' : 'en';

function fail(string $msg): void
{
    global $lang;
    $_SESSION['evidence_upload_error'] = $msg;
    header("Location: track?lang=$lang");
    exit();
}

require_post_csrf();

$complaintId = (int) ($_POST['complaint_id'] ?? 0);
$userId = (int) $user['id'];
if ($complaintId <= 0) { fail('Missing complaint reference.'); }

if (pca_rate_limited($conn, 'evidence_upload', 30, 3600)) {
    fail('Too many uploads. Please try again later.');
}

$file = pca_read_upload($_FILES['evidence'] ?? null);
if ($file === null)       { fail('Please choose a file to upload.'); }
if (is_string($file))     { fail($file); }

// The complaint must belong to the logged-in account.
$own = $conn->prepare('SELECT id, `GCR Number` FROM complaints WHERE id = ? AND user_id = ?');
if (!$own) {
    error_log('upload_evidence: ' . $conn->error);
    fail("Evidence upload isn't set up yet on this server. Please contact the site administrator.");
}
$own->bind_param('ii', $complaintId, $userId);
$own->execute();
$row = $own->get_result()->fetch_assoc();
$own->close();
if (!$row) { fail('That complaint could not be matched to your account.'); }

// Cap the number of extra files per complaint so one account cannot fill the database.
$cnt = $conn->prepare('SELECT COUNT(*) c FROM complaint_evidence WHERE complaint_id = ?');
$cnt->bind_param('i', $complaintId);
$cnt->execute();
$have = (int) $cnt->get_result()->fetch_assoc()['c'];
$cnt->close();
if ($have >= 20) { fail('This complaint already has the maximum number of extra files (20).'); }

pca_rate_hit($conn, 'evidence_upload');
$ins = $conn->prepare('INSERT INTO complaint_evidence (complaint_id, file_data, file_name, mime_type) VALUES (?, ?, ?, ?)');
$null = null;
$ins->bind_param('ibss', $complaintId, $null, $file['name'], $file['mime']);
$ins->send_long_data(1, $file['data']);

if ($ins->execute()) {
    $_SESSION['evidence_upload_success'] = 'Evidence uploaded for complaint ' . $row['GCR Number'] . '.';
} else {
    error_log('upload_evidence insert: ' . $ins->error);
    $_SESSION['evidence_upload_error'] = 'Something went wrong uploading that file. Please try again.';
}
$ins->close();
header("Location: track?lang=$lang");
exit();
