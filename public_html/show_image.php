<?php
/**
 * show_image.php?id=<complaint id>&type=evidence|id_photo
 * ------------------------------------------------------------------
 * Staff-only download of the evidence / ID photo stored with a complaint.
 * Before: no login at all - anyone could walk through ?id=1,2,3...
 * Now: login required, role checked, investigators only for their own cases,
 * served as a forced download with a whitelisted content type, and logged.
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER, PCA_ROLE_REVIEWER, PCA_ROLE_INVESTIGATOR]);
$conn = pca_db();

$id = (int) ($_GET['id'] ?? 0);
$type = ($_GET['type'] ?? 'evidence') === 'id_photo' ? 'id_photo' : 'evidence';
if ($id <= 0) { pca_die(400, 'Bad request.'); }
if (!pca_can_access_complaint($conn, $admin, $id)) { pca_die(403, 'You do not have access to this case.'); }

$col = $type === 'id_photo' ? '`ID Photo`' : '`Evidence`';
$stmt = $conn->prepare("SELECT $col AS blob_data, `GCR Number` AS gcr FROM complaints WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row || $row['blob_data'] === null || $row['blob_data'] === '') { pca_die(404, 'No file found.'); }

$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($row['blob_data']) ?: 'application/octet-stream';
pca_log_admin_action($conn, $admin['id'], 'evidence_downloaded', "Downloaded $type for complaint #$id");
pca_send_file($row['blob_data'], $mime, ($type === 'id_photo' ? 'id_photo_' : 'evidence_') . preg_replace('/[^A-Za-z0-9-]/', '', (string) $row['gcr']) . pca_ext_for_mime($mime));
