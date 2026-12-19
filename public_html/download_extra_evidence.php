<?php
/**
 * download_extra_evidence.php?id=<complaint_evidence id>
 * Staff-only download of an extra file attached to a complaint (see show_image for the main files).
 * Login + role + (for investigators) case-ownership are enforced; served as a forced download.
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER, PCA_ROLE_REVIEWER, PCA_ROLE_INVESTIGATOR]);
$conn = pca_db();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { pca_die(400, 'Bad request.'); }

$stmt = $conn->prepare('SELECT complaint_id, file_data, file_name, mime_type FROM complaint_evidence WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row) { pca_die(404, 'File not found.'); }
if (!pca_can_access_complaint($conn, $admin, (int) $row['complaint_id'])) { pca_die(403, 'You do not have access to this case.'); }

$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($row['file_data']) ?: 'application/octet-stream';
$name = $row['file_name'] ?: ('evidence_' . $id . pca_ext_for_mime($mime));
pca_log_admin_action($conn, $admin['id'], 'evidence_downloaded', "Downloaded extra file #$id of complaint #" . (int) $row['complaint_id']);
pca_send_file($row['file_data'], $mime, $name);
