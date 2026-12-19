<?php
/**
 * generate_report.php - CSV export of complaints (super admin only).
 * Before: no login, SQL built from POST values, full PII for anyone on the internet.
 * Now: super-admin + CSRF + POST only, parameterised query, spreadsheet-formula-safe cells, audit-logged.
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER]);
require_post_csrf();
$conn = pca_db();

$reportType    = (string) ($_POST['reportType'] ?? '');
$region        = (string) ($_POST['region'] ?? '');
$complaintType = (array) ($_POST['complaintType'] ?? []);
$reportMonth   = (string) ($_POST['reportMonth'] ?? '');

$validTypes = ['Death in police custody', 'Negligence of duty', 'Assault-GBH and Common', 'Theft',
               'Poor Service Delivery', 'Abuse of Power', 'Sexual offences', 'Other'];

$sql = "SELECT `id`,`GCR Number`,`Full Name`,`Gender`,`Contact Info`,`ID Number`,`Type of Complaint`,`DATE`,`Location`,
               `Current Location`,`Description`,`Officers Involved`,`Witness Name`,`Witness Contacts`,`Next of Kin Name`,
               `Next of Kin Address`,`Region`,`Status`,`Assigned To`,`submitted_date`,`expected_completion`
        FROM complaints WHERE 1=1";
$types = '';
$params = [];

switch ($reportType) {
    case 'total': break;
    case 'investigation':
        $sql .= " AND LOWER(Status) LIKE '%investigation%'"; break;
    case 'completed':
        $sql .= " AND (LOWER(Status) LIKE '%complete%' OR LOWER(Status) LIKE '%resolved%')"; break;
    case 'region':
        if (in_array($region, ['N', 'S', 'C', 'X'], true)) { $sql .= " AND Region LIKE ?"; $types .= 's'; $params[] = $region . '%'; }
        break;
    case 'type':
        $sel = [];
        foreach ($complaintType as $t) {
            $t = trim((string) $t);
            if (in_array($t, $validTypes, true)) { $sel[] = $t; }
        }
        if ($sel) {
            $sql .= " AND TRIM(`Type of Complaint`) IN (" . implode(',', array_fill(0, count($sel), '?')) . ")";
            $types .= str_repeat('s', count($sel));
            array_push($params, ...$sel);
        }
        break;
    case 'month':
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $reportMonth)) {
            $start = $reportMonth . '-01';
            $end   = date('Y-m-t', strtotime($start)) . ' 23:59:59';
            $sql .= " AND submitted_date BETWEEN ? AND ?";
            $types .= 'ss'; array_push($params, $start, $end);
        }
        break;
    default:
        pca_die(400, 'Unknown report type.');
}
$sql .= " ORDER BY id DESC LIMIT 50000";

$stmt = $conn->prepare($sql);
if ($types !== '') { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$result = $stmt->get_result();

pca_log_admin_action($conn, $admin['id'], 'report_exported', "Exported '$reportType' report (" . $result->num_rows . " rows)");

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="complaints_report_' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");                       // BOM so Excel reads UTF-8
$first = true;
while ($row = $result->fetch_assoc()) {
    if ($first) { fputcsv($out, array_keys($row)); $first = false; }
    fputcsv($out, array_map('pca_csv_safe', $row));
}
if ($first) { fputcsv($out, ['No matching complaints']); }
fclose($out);
