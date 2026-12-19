<?php
/**
 * list_extra_evidence.php?complaint_id=N  -> JSON list of extra evidence files for one case.
 * Staff-only; investigators only see their own cases.
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER, PCA_ROLE_REVIEWER, PCA_ROLE_INVESTIGATOR]);
$conn = pca_db();
header('Content-Type: application/json; charset=UTF-8');

$complaintId = (int) ($_GET['complaint_id'] ?? 0);
if ($complaintId <= 0) { echo '[]'; exit(); }
if (!pca_can_access_complaint($conn, $admin, $complaintId)) { http_response_code(403); echo '{"error":"Forbidden"}'; exit(); }

$stmt = $conn->prepare('SELECT id, file_name, uploaded_at FROM complaint_evidence WHERE complaint_id = ? ORDER BY uploaded_at DESC');
$stmt->bind_param('i', $complaintId);
$stmt->execute();
$files = [];
foreach ($stmt->get_result() as $row) {
    $files[] = ['id' => (int) $row['id'], 'file_name' => $row['file_name'] ?: ('evidence_' . $row['id']), 'uploaded_at' => $row['uploaded_at']];
}
$stmt->close();
echo json_encode($files);
