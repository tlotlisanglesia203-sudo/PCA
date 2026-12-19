<?php
/**
 * investigator
 * Main dashboard for the "investigator" role: assigned cases, a
 * notification bell for newly-assigned complaints, etc.
 * SECURITY FIX: this had no login check at all - anyone who found the
 * URL could reach the full investigator dashboard with no
 * authentication. Now requires an active PCA_OFFICE admin session.
 * Access: investigator (PCA_OFFICE session).
 */

require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_INVESTIGATOR]);
require_once __DIR__ . '/../private/db.php';

$investigatorName = $admin['name'];          // matches complaints.`Assigned To`
$investigatorId   = $admin['id'];

/** Is this GCR assigned to the logged-in investigator? (investigators may only touch their own cases) */
function inv_owns_gcr(mysqli $db, string $gcr, string $me): bool
{
    $s = $db->prepare("SELECT 1 FROM complaints WHERE `GCR Number` = ? AND `Assigned To` = ?");
    $s->bind_param("ss", $gcr, $me);
    $s->execute();
    $ok = $s->get_result()->num_rows === 1;
    $s->close();
    return $ok;
}
function inv_count(mysqli $db, string $me, string $statusVal = ''): int
{
    $sql = "SELECT COUNT(*) c FROM complaints WHERE `Assigned To` = ?" . ($statusVal !== '' ? " AND LOWER(TRIM(Status)) = ?" : "");
    $s = $db->prepare($sql);
    if ($statusVal !== '') { $s->bind_param("ss", $me, $statusVal); } else { $s->bind_param("s", $me); }
    $s->execute();
    $n = (int) $s->get_result()->fetch_assoc()['c'];
    $s->close();
    return $n;
}
function pca_inv_status($s): string
{
    $map = ['under investigation' => 'Under investigation', 'resolved' => 'Resolved', 'complete' => 'Resolved', 'pending' => 'Pending', 'dismissed' => 'Dismissed'];
    return $map[strtolower(trim((string) $s))] ?? 'Under investigation';
}

/* ───── Bell reset (AJAX) ───── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_bell') {
    csrf_verify();
    $_SESSION['last_seen_assigned'] = inv_count($conn, $investigatorName);
    exit;
}

/* ───── Inline status update (assigned cases only) ───── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_case'])) {
    csrf_verify();
    $id     = intval($_POST['id'] ?? 0);
    $status = pca_inv_status($_POST['Status'] ?? '');
    $stmt   = $conn->prepare("UPDATE complaints SET Status=? WHERE id=? AND `Assigned To` = ?");
    $stmt->bind_param("sis", $status, $id, $investigatorName);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    if ($changed > 0) {
        pca_log_admin_action($conn, $investigatorId, 'complaint_status_changed', "Set complaint #$id status to $status");
    }
    if (isset($_POST['ajax'])) { echo $changed > 0 ? "success" : "error"; exit; }
}

/* ───── Dashboard stats (scoped to this investigator) ───── */
$stats = [
  "total"    => inv_count($conn, $investigatorName),
  "open"     => inv_count($conn, $investigatorName, 'under investigation'),
  "closed"   => inv_count($conn, $investigatorName, 'resolved'),
  "assigned" => inv_count($conn, $investigatorName),
];
if (!isset($_SESSION['last_seen_assigned'])) { $_SESSION['last_seen_assigned'] = 0; }

$stats_query = $conn->prepare("
    SELECT MONTH(submitted_date) AS month,
           SUM(LOWER(TRIM(Status)) = 'under investigation') AS open,
           SUM(LOWER(TRIM(Status)) = 'resolved') AS closed,
           COUNT(*) AS total
    FROM complaints
    WHERE `Assigned To` = ? AND YEAR(submitted_date) = YEAR(CURDATE())
    GROUP BY MONTH(submitted_date)");
$stats_query->bind_param("s", $investigatorName);
$stats_query->execute();
$monthly_stats = [];
foreach ($stats_query->get_result() as $row) {
    $monthly_stats[(int) $row['month']] = ['open' => (int) $row['open'], 'closed' => (int) $row['closed'], 'total' => (int) $row['total']];
}
$stats_query->close();
for ($m = 1; $m <= 12; $m++) {
    if (!isset($monthly_stats[$m])) { $monthly_stats[$m] = ['open' => 0, 'closed' => 0, 'total' => 0]; }
}
ksort($monthly_stats);

$newAssignments = $stats['assigned'] - ($_SESSION['last_seen_assigned'] ?? 0);
$bellCount = max(0, $newAssignments);

/* ───── Update case (assigned cases only) ───── */
if (isset($_POST['updateCase'])) {
  csrf_verify();
  $gcr    = (string) ($_POST['updateGCR'] ?? '');
  $status = pca_inv_status($_POST['updateStatus'] ?? '');
  $u = $conn->prepare("UPDATE complaints SET Status=? WHERE `GCR Number`=? AND `Assigned To` = ?");
  $u->bind_param("sss", $status, $gcr, $investigatorName);
  $u->execute();
  $changed = $u->affected_rows;
  $u->close();
  if ($changed > 0) {
    pca_log_admin_action($conn, $investigatorId, 'complaint_status_changed', "Set $gcr status to $status");
    echo "<script>alert('Case updated successfully.'); location.href='investigator';</script>";
  } else {
    echo "<script>alert('Nothing was changed (case not assigned to you, or status unchanged).'); location.href='investigator';</script>";
  }
  exit;
}

/* ───── Add a diary note (assigned cases only) ───── */
if (isset($_POST['save_edit'])) {
    csrf_verify();
    $gcr_number = (string) ($_POST['gcr_number'] ?? '');
    $new_log    = pca_clean((string) ($_POST['new_log'] ?? ''), 4000);
    if ($gcr_number !== '' && $new_log !== '' && inv_owns_gcr($conn, $gcr_number, $investigatorName)) {
        $stmt = $conn->prepare("INSERT INTO complaint_logs (GCR_Number, log_text, created_by, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("sss", $gcr_number, $new_log, $investigatorName);
        $stmt->execute();
        $stmt->close();
        pca_log_admin_action($conn, $investigatorId, 'complaint_note_added', "Added a note to $gcr_number");
    }
    header("Location: investigator");
    exit();
}

/* ───── Fetch notes for one case (assigned cases only) ───── */
if (isset($_GET['fetch_logs'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    $gcr = (string) $_GET['fetch_logs'];
    if (!inv_owns_gcr($conn, $gcr, $investigatorName)) { http_response_code(403); exit; }
    $stmt = $conn->prepare("SELECT log_text, created_by, created_at FROM complaint_logs WHERE GCR_Number=? ORDER BY created_at ASC");
    $stmt->bind_param("s", $gcr);
    $stmt->execute();
    $logs = [];
    foreach ($stmt->get_result() as $row) {
        $logs[] = "[".$row['created_at']."] ".$row['log_text']." (by ".$row['created_by'].")";
    }
    $stmt->close();
    echo implode("\n", $logs);
    exit;
}

$statuses = ["Under Investigation", "Pending", "Resolved"];
$statusFilter = (string) ($_GET['status'] ?? '');

/* ───── Investigation reports: an investigator sees only their own ───── */
const INV_REPORT_FIELDS = ['gcr_number','complainant','report_date','introduction','complaint_details',
  'pca_investigation','evidence','police_response','pca_findings','pca_recommendations','conclusion',
  'investigator_name','principal_investigator','supervised_by','chief_investigator','director_investigation'];

function inv_report_row(mysqli $db, int $id, int $adminId, string $me): ?array
{
    $s = $db->prepare("SELECT * FROM investigation_reports WHERE id = ? AND (created_by_admin_id = ? OR investigator_name = ?)");
    $s->bind_param("iis", $id, $adminId, $me);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return $r ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_report') {
    csrf_verify();
    $id = !empty($_POST['report_id']) ? intval($_POST['report_id']) : 0;
    $vals = [];
    foreach (INV_REPORT_FIELDS as $f) { $vals[$f] = pca_clean((string) ($_POST[$f] ?? ''), $f === 'report_date' ? 30 : 20000); }
    $vals['investigator_name'] = $investigatorName;   // cannot be forged
    // A report about a case may only be written by the investigator it is assigned to.
    $ok = ($vals['gcr_number'] === '' || inv_owns_gcr($conn, $vals['gcr_number'], $investigatorName));
    if ($ok && $id > 0) {
        $ok = inv_report_row($conn, $id, $investigatorId, $investigatorName) !== null;
    }
    if ($ok) {
        $types = str_repeat("s", count(INV_REPORT_FIELDS));
        if ($id > 0) {
            $set = implode(", ", array_map(fn($f) => "`$f` = ?", INV_REPORT_FIELDS));
            $stmt = $conn->prepare("UPDATE investigation_reports SET $set WHERE id = ?");
            $params = array_merge(array_values($vals), [$id]);
            $stmt->bind_param($types . "i", ...$params);
        } else {
            $cols = implode(", ", array_map(fn($f) => "`$f`", INV_REPORT_FIELDS)) . ", created_by_admin_id";
            $ph = rtrim(str_repeat("?,", count(INV_REPORT_FIELDS) + 1), ",");
            $stmt = $conn->prepare("INSERT INTO investigation_reports ($cols) VALUES ($ph)");
            $params = array_merge(array_values($vals), [$investigatorId]);
            $stmt->bind_param($types . "i", ...$params);
        }
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) { pca_log_admin_action($conn, $investigatorId, 'report_saved', "Saved investigation report " . $vals['gcr_number']); }
    }
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    if ($is_ajax) {
        echo $ok ? "success" : "error";
        exit;
    }
    $_SESSION['flash_msg'] = $ok ? "Report saved successfully." : "Error saving report.";
    header("Location: investigator");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'load_reports') {
    $stmt = $conn->prepare("SELECT id, gcr_number, complainant, report_date FROM investigation_reports WHERE created_by_admin_id = ? OR investigator_name = ? ORDER BY created_at DESC");
    $stmt->bind_param("is", $investigatorId, $investigatorName);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            echo "<tr class='border-b'>
                    <td class='p-3'>" . e($row['gcr_number']) . "</td>
                    <td class='p-3'>" . e($row['complainant']) . "</td>
                    <td class='p-3'>" . e($row['report_date']) . "</td>
                    <td class='p-3 flex gap-2'>
                      <button class='px-3 py-1 bg-yellow-500 text-white rounded' onclick='editReport({$id})'>Edit</button>
                      <button class='px-3 py-1 bg-green-600 text-white rounded' onclick='printReport({$id})'>Print</button>
                    </td>
                  </tr>";
        }
    } else {
        echo "<tr><td colspan='4' class='p-3 text-center'>No reports yet.</td></tr>";
    }
    $stmt->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_report' && isset($_GET['id'])) {
    header('Content-Type: application/json');
    echo json_encode(inv_report_row($conn, intval($_GET['id']), $investigatorId, $investigatorName) ?: []);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['print_id'])) {
    $report = inv_report_row($conn, intval($_GET['print_id']), $investigatorId, $investigatorName);
}

/* ───── Assigned cases (list shown in the page) ───── */
$stmt = $conn->prepare("SELECT * FROM complaints WHERE `Assigned To` = ? ORDER BY submitted_date DESC");
$stmt->bind_param("s", $investigatorName);
$stmt->execute();
$cases = $stmt->get_result();
?>



<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <?= csrf_head() ?>
  <meta charset="UTF-8" />
  <title>PCA Admin – Investigator</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>

  <style>
    /* Sidebar look & feel like screenshot */
    .sidebar { background: #0f2d62; }            /* deep PCA blue */
    .sidebar a, .sidebar button { transition: all .15s ease; }
    .sidebar .nav-item { opacity:.9; }
    .sidebar .nav-item:hover { opacity:1; transform: translateX(2px); }
    .nav-active { background: rgba(255,255,255,.12); }

    /* Bell animation (shake + ring glow) */
    @keyframes bellRing {
      0% { transform: rotate(0deg); }
      15% { transform: rotate(15deg); }
      30% { transform: rotate(-10deg); }
      45% { transform: rotate(8deg); }
      60% { transform: rotate(-6deg); }
      75% { transform: rotate(4deg); }
      100% { transform: rotate(0deg); }
    }
    .bell-animated { animation: bellRing 1.2s ease-in-out infinite; transform-origin: top center; }

    /* Sweet card shadows & rounding to match */
    .soft-card { border-radius: 1rem; box-shadow: 0 10px 18px rgba(0,0,0,.06); }

    /* Dark mode helpers */
    .dark .soft-card { box-shadow: 0 10px 18px rgba(255,255,255,.05); }
    .badge { font-size: .7rem; }
  </style>
</head>

<body class="h-full bg-gray-100 dark:bg-slate-900 dark:text-slate-100">
<div class="flex h-screen overflow-hidden">

  <!-- SIDEBAR -->
  <aside class="sidebar text-white w-64 flex flex-col justify-between">
    <div class="px-6 pt-6">
      <!-- Brand -->
      <div class="flex items-center gap-3 mb-8">
         <img src="assets/PCA logo.webp" alt="PCA Logo" class="w-8 h-8 rounded-full" />
        <div>
          <div class="text-lg font-bold leading-5">PCA Admin</div>
          <div class="text-xs text-white/70">Investigator Panel</div>
        </div>
      </div>

      <!-- Nav -->
      <nav class="space-y-1">
        <button class="nav-item nav-active w-full text-left px-3 py-2 rounded-md flex items-center gap-3" onclick="switchTab('dashboard', this)">
          <i class="fa-solid fa-gauge"></i><span>Dashboard</span>
        </button>
        <button class="nav-item w-full text-left px-3 py-2 rounded-md flex items-center gap-3" onclick="switchTab('cases', this)">
          <i class="fa-solid fa-folder-open"></i><span>My Cases</span>
        </button>

       

      </nav>
    </div>

    <!-- Sidebar footer (user + logout) -->
    <div class="px-6 pb-6">
      <div class="flex items-center gap-3 bg-white/10 rounded-xl p-3 mb-3">
        <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center">
          <i class="fa-solid fa-user"></i>
        </div>
        <div class="text-sm leading-4">
          <div class="font-semibold truncate"><?= pca_h($investigatorName) ?></div>
          <div class="text-white/70">Investigator</div>
        </div>
      </div>
      <a href="admin_logout" class="w-full inline-flex items-center justify-center gap-2 bg-red-500 hover:bg-red-600 text-white py-2.5 rounded-xl">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
      </a>
    </div>
  </aside>

  <!-- MAIN -->
  <main class="flex-1 overflow-y-auto">

    <!-- CONTENT -->
    <div class="max-w-7xl mx-auto px-6 py-6 space-y-6">

      <!-- DASHBOARD -->
<div id="dashboard" class="tab-content space-y-6">
<!-- Top bar (only in dashboard, not sticky) -->
  <div class="bg-white dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
      <div class="text-xl md:text-2xl font-semibold">
        Welcome, <span class="text-blue-700 dark:text-blue-300"><?= pca_h($investigatorName) ?></span>
      </div>
      <div class="flex items-center gap-3">
        <!-- Bell -->
        <div class="relative">
          <button id="bellBtn" class="text-yellow-500 text-2xl <?= $bellCount > 0 ? 'bell-animated' : '' ?>" title="Assignments">
            <i class="fa-solid fa-bell"></i>
          </button>
          <span id="bellCount" class="absolute -top-2 -right-2 bg-red-600 text-white rounded-full px-1.5 py-0.5 badge <?= $bellCount ? '' : 'hidden' ?>">
            <?= (int)$bellCount ?>
          </span>
        </div>
      </div>
    </div>
  </div>
  <!-- Stat Cards Row -->
  <div class="flex flex-wrap gap-4">
    <div class="flex-1 min-w-[220px] soft-card bg-[#3B82F6] text-white p-5">
      <div class="flex items-center justify-between">
        <div>
          <div class="text-sm opacity-90">Total Complaints</div>
          <div class="text-3xl font-bold mt-1"><?= $stats['total'] ?></div>
          <div class="text-xs mt-1 opacity-80">+85.7% from last month</div>
        </div>
        <i class="fa-regular fa-clipboard text-4xl opacity-80"></i>
      </div>
    </div>

    <div class="flex-1 min-w-[220px] soft-card bg-[#EF4444] text-white p-5">
      <div class="flex items-center justify-between">
        <div>
          <div class="text-sm opacity-90">Under Investigation</div>
          <div class="text-3xl font-bold mt-1"><?= $stats['open'] ?></div>
          <div class="text-xs mt-1 opacity-80">N/A</div>
        </div>
        <i class="fa-solid fa-magnifying-glass text-4xl opacity-80"></i>
      </div>
    </div>

    <div class="flex-1 min-w-[220px] soft-card bg-[#10B981] text-white p-5">
      <div class="flex items-center justify-between">
        <div>
          <div class="text-sm opacity-90">Complete</div>
          <div class="text-3xl font-bold mt-1"><?= $stats['closed'] ?></div>
          <div class="text-xs mt-1 opacity-80">N/A</div>
        </div>
        <i class="fa-solid fa-check-circle text-4xl opacity-80"></i>
      </div>
    </div>
  </div>

  <!-- Charts Row -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="soft-card bg-white dark:bg-slate-800 p-5">
      <div class="font-semibold mb-3">Case Status Overview</div>
      <canvas id="pieChart" height="180"></canvas>
    </div>

    <div class="soft-card bg-white dark:bg-slate-800 p-5">
      <div class="font-semibold mb-3">Monthly Cases</div>
      <canvas id="barChart" height="180"></canvas>
    </div>
  </div>
</div>
<!-- CASES -->
<div id="cases" class="tab-content hidden space-y-4">
  <!-- Header + Filter Icon -->
  <div class="flex items-center justify-between mb-3">
    <h2 class="text-xl font-semibold">My Cases</h2>

    <!-- Filter Icon Button -->
    <button id="toggleFiltersBtn" onclick="toggleFilters()"
      class="flex items-center gap-2 bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700">
      <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
        stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round"
          d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V18l-4 2v-4.172a1 1 0 00-.293-.707L3.293 6.707A1 1 0 013 6V4z" />
      </svg>
      Filter
    </button>
  </div>

  <!-- Filter Controls -->
  <div id="filterControls" class="flex flex-wrap gap-3 mb-3 items-end hidden">
    <div>
      <label class="block text-sm">Type of Complaint</label>
      <select id="filterType" class="p-2 rounded border dark:bg-slate-800 dark:border-slate-700">
        <option value="">All Types</option>
 <option value="Death in police custody">Death in police custody</option>
    <option value="Negligence of duty">Negligence of duty</option>
    <option value="Assault-GBH and common">Assault-GBH and common</option>
    <option value="Theft">Theft</option>
    <option value="Poor Service Delivery">Poor Service Delivery</option>
    <option value="Abuse of Power">Abuse of Power</option>
    <option value="Sexual offences">Sexual offences</option>
    <option value="Other">Other</option>
        <!-- add all your complaint types -->
      </select>
    </div>

    <div>
                <div>
            <label for="status" class="block font-semibold mb-1">Status</label>
            <select name="status" id="status" class="border border-gray-300 rounded px-3 py-2 w-48">
              <option value="">-- All--</option>
              <?php foreach (["Under Investigation", "Complete"] as $st): ?>
                <option value="<?= $st ?>" <?= $st == $statusFilter ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
    </div>

    <div>
      <label class="block text-sm">From Date</label>
      <input type="date" id="filterFrom" class="p-2 rounded border dark:bg-slate-800 dark:border-slate-700">
    </div>

    <div>
      <label class="block text-sm">To Date</label>
      <input type="date" id="filterTo" class="p-2 rounded border dark:bg-slate-800 dark:border-slate-700">
    </div>

    <div>
      <button onclick="filterTable()" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700">Filter</button>
      <button onclick="resetFilters()" class="bg-gray-500 text-white px-3 py-1 rounded hover:bg-gray-600">Reset</button>
    </div>
  </div>

  <!-- Cases Table -->
  <div class="overflow-x-auto soft-card bg-white dark:bg-slate-800">
    <table class="w-full text-sm">
      <thead class="bg-blue-100 dark:bg-slate-700/50">
        <tr class="text-left">
          <th class="p-3">GCR</th>
          <th class="p-3">Type</th>
          <th class="p-3">Status</th>
          <th class="p-3">Region</th>
          <th class="p-3">Location</th>
          <th class="p-3">Submitted</th>
          <th class="p-3">Assigned</th>
          <th class="p-3">Actions</th>
        </tr>
      </thead>
      <tbody id="caseTable">
        <?php while ($row = $cases->fetch_assoc()) { ?>
        <tr class="border-t border-slate-200 dark:border-slate-700">
          <td class="p-3"><?= pca_h($row['GCR Number']) ?></td>
          <td class="p-3"><?= pca_h($row['Type of Complaint']) ?></td>
          <td class="p-3">
  <?php
    // Normalize the value (trim spaces and make lowercase)
    $status = strtolower(trim($row['Status'] ?? ''));

    // Convert internal status to display label
    if ($status === 'resolved') {
        $displayStatus = 'Complete';
    } elseif ($status === 'pending') {
        $displayStatus = 'Pending';
    } elseif ($status === 'under investigation') {
        $displayStatus = 'Under Investigation';
    } else {
        $displayStatus = ucfirst($status);
    }

    echo pca_h($displayStatus);
  ?>
</td>

          <td class="p-3"><?= pca_h($row['Region'] ?? '') ?></td>
          <td class="p-3"><?= pca_h($row['Location']) ?></td>
          <td class="p-3"><?= pca_h($row['submitted_date'] ?? $row['DATE'] ?? '') ?></td>
          <td class="p-3"><?= pca_h($row['Assigned to'] ?? $row['Assigned To'] ?? '') ?></td>
          <td class="p-3">
            <!-- View Button -->
            <button class="text-blue-600 hover:text-blue-800" title="View" onclick="openViewModalFromData(this)"
              data-gcr="<?= pca_h($row['GCR Number']) ?>" data-full_name="<?= pca_h($row['Full Name']) ?>"
              data-gender="<?= pca_h($row['Gender']) ?>" data-contact_info="<?= pca_h($row['Contact Info']) ?>"
              data-id_number="<?= pca_h($row['ID Number']) ?>" data-complaint_type="<?= pca_h($row['Type of Complaint']) ?>"
              data-date="<?= pca_h($row['DATE']) ?>" data-location="<?= pca_h($row['Location']) ?>"
              data-current_location="<?= pca_h($row['Current Location']) ?>" data-description="<?= pca_h($row['Description']) ?>"
              data-officers_involved="<?= pca_h($row['Officers Involved']) ?>" data-witness_name="<?= pca_h($row['Witness Name']) ?>"
              data-witness_contacts="<?= pca_h($row['Witness Contacts']) ?>" data-next_of_kin_name="<?= pca_h($row['Next of Kin Name']) ?>"
              data-next_of_kin_address="<?= pca_h($row['Next of Kin Address']) ?>" data-region="<?= pca_h($row['Region']) ?>"
              data-status="<?= pca_h($row['Status']) ?>" data-evidence-id="<?= pca_h($row['id']) ?>"
              data-id-photo-id="<?= pca_h($row['id']) ?>">
              <i class="fas fa-eye"></i>
            </button>

            <!-- Update Log (Edit) Icon Button -->
            <button class="text-yellow-500 hover:text-yellow-700 log-btn" data-gcr="<?= pca_h($row['GCR Number'], ENT_QUOTES) ?>" title="Update Log">
              <i class="fas fa-edit"></i>
            </button>
          </td>
        </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
</div> <!-- END CASES TAB -->

<script>
  // Toggle filter visibility
  function toggleFilters() {
    const controls = document.getElementById('filterControls');
    controls.classList.toggle('hidden');
  }
</script>

 <!-- View Modal -->
 <div id="viewModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center z-50">
  <div class="bg-white p-6 rounded shadow-md relative w-full max-w-2xl overflow-auto">
    <span class="absolute top-2 right-2 cursor-pointer text-xl font-bold" onclick="closeViewModal()">×</span>
    
    <h2 class="text-xl font-bold mb-4">Complaint Details</h2>

    <div class="grid grid-cols-2 gap-4 mb-4">
      <div><strong>GCR Number:</strong> <span id="viewGcr"></span></div>
      <div><strong>Full Name:</strong> <span id="viewFullName"></span></div>
      <div><strong>Gender:</strong> <span id="viewGender"></span></div>
      <div><strong>Contact:</strong> <span id="viewContactInfo"></span></div>
      <div><strong>ID Number:</strong> <span id="viewIdNumber"></span></div>
      <div><strong>Complaint Type:</strong> <span id="viewComplaintType"></span></div>
      <div><strong>Date:</strong> <span id="viewDate"></span></div>
      <div><strong>Location:</strong> <span id="viewLocation"></span></div>
      <div><strong>Current Location:</strong> <span id="viewCurrentLocation"></span></div>
      <div><strong>Officers Involved:</strong> <span id="viewOfficersInvolved"></span></div>
      <div><strong>Witness Name:</strong> <span id="viewWitnessName"></span></div>
      <div><strong>Witness Contacts:</strong> <span id="viewWitnessContacts"></span></div>
      <div><strong>Next of Kin Name:</strong> <span id="viewNextOfKinName"></span></div>
      <div><strong>Next of Kin Address:</strong> <span id="viewNextOfKinAddress"></span></div>
      <div><strong>Region:</strong> <span id="viewRegion"></span></div>
      <div><strong>Status:</strong> <span id="viewStatus"></span></div>
      <div id="viewDescription" class="col-span-2"><strong>Description:</strong> </div>
      <div id="viewEvidence" class="col-span-2"><strong>Evidence:</strong> </div>
      <div id="viewExtraEvidence" class="col-span-2"><strong>Additional Evidence:</strong> <span id="viewExtraEvidenceList">None</span></div>
      <div id="viewIdPhoto" class="col-span-2"><strong>ID Photo:</strong> </div>
    </div>
  </div>
</div>


<!-- Update Log Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center">
  <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl w-full max-w-md relative">
    <h3 class="text-xl font-semibold mb-4">Update Log</h3>
    <form method="post" id="investigatorUpdateForm">
      <?= csrf_field() ?>

      <!-- Hidden GCR Number -->
      <input type="hidden" name="gcr_number" id="editGcrNumber">

      <!-- Logs history -->
      <div class="mb-3">
        <label class="block mb-1">Previous Logs</label>
        <textarea id="logHistory" rows="6" readonly
          class="w-full border rounded p-2 bg-gray-100 dark:bg-slate-700 dark:border-slate-600"></textarea>
      </div>

      <!-- New log input -->
      <div class="mb-3">
        <label class="block mb-1">New Log Entry</label>
        <textarea name="new_log" id="newLogEntry" rows="3" required
          class="w-full border rounded p-2 bg-white dark:bg-slate-800 dark:border-slate-600"
          placeholder="Type your update..."></textarea>
      </div>

      <div class="flex justify-end gap-2">
        <button type="button" onclick="closeEditModal()" class="px-3 py-1 bg-gray-200 dark:bg-slate-700 rounded">Cancel</button>
        <button type="submit" name="save_edit" class="px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('click', function(e) {
    if (e.target.closest('.log-btn')) {
        const btn = e.target.closest('.log-btn');
        const gcr = btn.dataset.gcr || '';

        // Fill hidden GCR input
        document.getElementById('editGcrNumber').value = gcr;

        // Fetch logs for this case
        fetch('investigator?fetch_logs=' + encodeURIComponent(gcr))
          .then(res => res.text())
          .then(data => {
              document.getElementById('logHistory').value = data || "No logs yet.";
          })
          .catch(err => {
              document.getElementById('logHistory').value = "Error loading logs.";
              console.error(err);
          });

        // Show modal
        const modal = document.getElementById('editModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
});

</script>
<!--- Investigation Diary  modal --->
<div id="diaryModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center">
  <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl w-full max-w-md relative font-sans">
    <h3 class="text-xl font-semibold mb-4">Diary Entry</h3>
    <form id="diaryModalForm">
      <input type="hidden" id="diaryIndex">

      <div class="mb-3">
        <label class="block mb-1 font-mono">Date</label>
        <input type="date" id="diaryDate" class="w-full p-2 border rounded dark:bg-slate-800 dark:border-slate-600">
      </div>

      <div class="mb-3">
        <label class="block mb-1 font-serif">Report</label>
        <textarea id="diaryReport" rows="4" class="w-full p-2 border rounded dark:bg-slate-800 dark:border-slate-600"></textarea>
      </div>

      <div class="mb-3">
        <label class="block mb-1 font-mono">Reference</label>
        <input type="text" id="diaryRef" class="w-full p-2 border rounded dark:bg-slate-800 dark:border-slate-600">
      </div>

      <div class="flex justify-end gap-2">
        <button type="button" onclick="closeDiaryModal()" class="px-3 py-1 bg-gray-200 dark:bg-slate-700 rounded">Cancel</button>
        <button type="submit" class="px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded">Save</button>
      </div>
    </form>
  </div>
</div>




<script>
/* ===== Tab switching + active style ===== */
function switchTab(tabId, btn) {
    const sections = ['dashboard','cases','diary']; 
    sections.forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden'); 
    });
    
    const activeTab = document.getElementById(tabId);
    if (activeTab) activeTab.classList.remove('hidden');

    document.querySelectorAll('.sidebar .nav-item').forEach(x => x.classList.remove('nav-active'));
    if (btn) btn.classList.add('nav-active');
}
/* ===== Bell behavior ===== */

document.getElementById('bellBtn').addEventListener('click', () => {
  const badge = document.getElementById('bellCount');

  // Stop animation
  document.getElementById('bellBtn').classList.remove('bell-animated');

  // Switch to My Cases tab
  switchTab('cases', document.querySelector('.sidebar button[onclick*="cases"]'));

  // Reset bell visually
  badge.textContent = "0";
  badge.classList.add('hidden');

  // Send AJAX POST to same page to update session
  fetch('investigator', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=reset_bell'
  }).catch(console.error);
});


/* ===== Filter table ===== */
function filterTable() {
  const q = (document.getElementById('caseFilter').value || '').toLowerCase();
  document.querySelectorAll('#caseTable tr').forEach(row => {
    row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
  });
}

function openViewModalFromData(button) {
  document.getElementById("viewGcr").textContent = button.dataset.gcr || "N/A";
  document.getElementById("viewFullName").textContent = button.dataset.full_name || "N/A";
  document.getElementById("viewGender").textContent = button.dataset.gender || "N/A";
  document.getElementById("viewContactInfo").textContent = button.dataset.contact_info || "N/A";
  document.getElementById("viewIdNumber").textContent = button.dataset.id_number || "N/A";
  document.getElementById("viewComplaintType").textContent = button.dataset.complaint_type || "N/A";
  document.getElementById("viewDate").textContent = button.dataset.date || "N/A";
  document.getElementById("viewLocation").textContent = button.dataset.location || "N/A";
  document.getElementById("viewCurrentLocation").textContent = button.dataset.current_location || "N/A";
  document.getElementById("viewOfficersInvolved").textContent = button.dataset.officers_involved || "Unassigned";
  document.getElementById("viewWitnessName").textContent = button.dataset.witness_name || "N/A";
  document.getElementById("viewWitnessContacts").textContent = button.dataset.witness_contacts || "N/A";
  document.getElementById("viewNextOfKinName").textContent = button.dataset.next_of_kin_name || "N/A";
  document.getElementById("viewNextOfKinAddress").textContent = button.dataset.next_of_kin_address || "N/A";
  document.getElementById("viewRegion").textContent = button.dataset.region || "N/A";
  document.getElementById("viewStatus").textContent = button.dataset.status || "N/A";
  document.getElementById("viewDescription").textContent = button.dataset.description || "N/A";

 // Evidence download
const evidenceElement = document.getElementById("viewEvidence");
if(button.dataset.evidenceId){
  // Remove previous download link if exists
  let oldLink = evidenceElement.querySelector(".download-link");
  if(oldLink) oldLink.remove();

  // Create new download link
  const link = document.createElement("a");
  link.href = `show_image?id=${button.dataset.evidenceId}&type=evidence&download=1`;
  link.target = "_blank";
  link.className = "text-blue-600 underline download-link";
  link.textContent = "Download Evidence";

  evidenceElement.appendChild(document.createTextNode(" ")); // space before link
  evidenceElement.appendChild(link);
} 

// ID Photo download
const idPhotoElement = document.getElementById("viewIdPhoto");
if(button.dataset.idPhotoId){
  let oldLink = idPhotoElement.querySelector(".download-link");
  if(oldLink) oldLink.remove();

  const link = document.createElement("a");
  link.href = `show_image?id=${button.dataset.idPhotoId}&type=id_photo&download=1`;
  link.target = "_blank";
  link.className = "text-blue-600 underline download-link";
  link.textContent = "Download ID Photo";

  idPhotoElement.appendChild(document.createTextNode(" ")); // space before link
  idPhotoElement.appendChild(link);
} 

// Additional evidence uploaded later via track (Track Complaint page)
const extraList = document.getElementById("viewExtraEvidenceList");
extraList.textContent = "Loading...";
fetch(`list_extra_evidence?complaint_id=${button.dataset.evidenceId}`)
  .then(r => r.json())
  .then(files => {
    extraList.innerHTML = "";
    if (!files.length) {
      extraList.textContent = "None";
      return;
    }
    files.forEach(f => {
      const link = document.createElement("a");
      link.href = `download_extra_evidence?id=${f.id}`;
      link.target = "_blank";
      link.className = "text-blue-600 underline download-link";
      link.textContent = f.file_name + " (" + f.uploaded_at + ")";
      extraList.appendChild(link);
      extraList.appendChild(document.createElement("br"));
    });
  })
  .catch(() => { extraList.textContent = "Couldn't load."; });

  // Show modal
  document.getElementById("viewModal").classList.remove("hidden");
}

function closeViewModal() {
  document.getElementById("viewModal").classList.add("hidden");
}

document.getElementById("viewModal").addEventListener("click", function(e){
  if(e.target.id === "viewModal") closeViewModal();
});
/* ===== Edit modal wiring ===== */
function openEditModalElement(button) {
  const gcr         = button.dataset.gcr || '';
  const investigator= button.dataset.investigator || '';
  const status      = button.dataset.status || '';
  const updateLog   = button.dataset.updatelog || '';
  const completion  = button.dataset.completion || '';

  document.getElementById('editGcrNumber').value = gcr;
  document.getElementById('editInvestigator').value = investigator;
  document.getElementById('editStatus').value = status;
  document.getElementById('editUpdateLog').value = updateLog;

  let dateValue = '';
  if (completion) {
    const m = completion.match(/(\d{4}-\d{2}-\d{2})/);
    dateValue = m ? m[1] : completion;
  }
  document.getElementById('editCompletion').value = dateValue;

  const modal = document.getElementById('editModal');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
}
function closeEditModal() {
  const modal = document.getElementById('editModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.open-edit').forEach(btn => {
    btn.addEventListener('click', e => { e.preventDefault(); openEditModalElement(btn); });
  });
  document.getElementById('editModal').addEventListener('click', e => {
    if (e.target.id === 'editModal') closeEditModal();
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !document.getElementById('editModal').classList.contains('hidden')) closeEditModal();
  });
});

/* ===== Charts (match layout) ===== */
const pieCtx = document.getElementById('pieChart');
if (pieCtx) {
  const stats = {
    open: <?= $stats['open'] ?>,
    closed: <?= $stats['closed'] ?>,
    total: <?= $stats['total'] ?>
  };

  const myPie = new Chart(pieCtx, {
    type: 'pie',
    data: {
      labels: ['Under Investigation', 'Complete'],
      datasets: [{
        data: [stats.open, stats.closed],
        backgroundColor: ['#EF4444', '#10B981'],
        borderColor: '#fff',
        borderWidth: 2
      }]
    },
    options: {
      responsive: true,
      plugins: {
        legend: { position: 'bottom' },
        tooltip: {
          callbacks: {
            label: function(context) {
              const label = context.label;
              const value = context.parsed;
              const color = context.dataset.backgroundColor[context.dataIndex];
              return `${label}: ${value}`; // each slice shows its value
            }
          }
        }
      }
    },
    plugins: [{
      id: 'circumferenceTotal',
      afterEvent: function(chart, evt) {
        const {x, y} = evt.event;
        const meta = chart.getDatasetMeta(0);
        const centerX = meta.data[0].x;
        const centerY = meta.data[0].y;
        const radius = meta.data[0].outerRadius;

        const dx = x - centerX;
        const dy = y - centerY;
        const distance = Math.sqrt(dx*dx + dy*dy);

        const threshold = 5; // sensitivity in px for the circumference
        let tooltipEl = document.getElementById('pieTotalTooltip');
        if (!tooltipEl) {
          tooltipEl = document.createElement('div');
          tooltipEl.id = 'pieTotalTooltip';
          tooltipEl.style.position = 'absolute';
          tooltipEl.style.background = 'rgba(59,130,246,0.9)'; // blue
          tooltipEl.style.color = '#fff';
          tooltipEl.style.padding = '4px 8px';
          tooltipEl.style.borderRadius = '4px';
          tooltipEl.style.pointerEvents = 'none';
          tooltipEl.style.fontWeight = 'bold';
          document.body.appendChild(tooltipEl);
        }

        if (distance >= radius - threshold && distance <= radius + threshold) {
          tooltipEl.style.display = 'block';
          tooltipEl.style.left = `${evt.event.x + 10}px`;
          tooltipEl.style.top = `${evt.event.y + 10}px`;
          tooltipEl.innerText = `Total: ${stats.total}`;
        } else {
          tooltipEl.style.display = 'none';
        }
      }
    }]
  });
}

const barCtx = document.getElementById('barChart');
if (barCtx) {
  new Chart(barCtx, {
    type: 'bar',
    data: {
      labels: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
      datasets: [
        {
          label: 'Under Investigation',
          data: [
            <?php foreach($monthly_stats as $m) echo $m['open'] . ','; ?>
          ],
          backgroundColor: '#EF4444'
        },
        {
          label: 'Complete', // ✅ Label shown in legend and tooltip
          data: [
            <?php foreach($monthly_stats as $m) echo $m['closed'] . ','; ?>
          ],
          backgroundColor: '#10B981'
        },
        {
          label: 'Other',
          data: [
            <?php foreach($monthly_stats as $m) echo max(0, $m['total'] - ($m['open'] + $m['closed'])) . ','; ?>
          ],
          backgroundColor: '#3B82F6'
        }
      ]
    },
    options: {
      responsive: true,
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            color: '#333', // optional (for better contrast)
            font: { size: 13 }
          }
        },
        tooltip: {
          callbacks: {
            // ✅ Make sure tooltip title & label both show “Complete”
            label: function(context) {
              if (context.dataset.label === 'Complete') {
                return `Complete: ${context.formattedValue}`;
              }
              return `${context.dataset.label}: ${context.formattedValue}`;
            }
          }
        }
      },
      scales: {
        y: { beginAtZero: true }
      }
    }
  });
}

</script>
<script>
// Add a new row to the diary table
function addDiaryRow(date='', report='', ref='') {
  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td class="p-2"><input type="date" class="w-full border rounded p-1" value="${date}"></td>
    <td class="p-2"><textarea class="w-full border rounded p-1">${report}</textarea></td>
    <td class="p-2"><input type="text" class="w-full border rounded p-1" value="${ref}"></td>
    <td class="p-2 text-center">
      <button type="button" class="bg-red-500 text-white px-2 py-1 rounded hover:bg-red-600" onclick="this.closest('tr').remove()">Delete</button>
    </td>
  `;
  diaryTable.appendChild(tr);
}

// Handle diary form submission
document.getElementById('diaryForm').addEventListener('submit', function(e){
  e.preventDefault();

  // Get the allocated GCR Number (already displayed above the table)
  const gcrNumber = document.getElementById('gcrNumberDisplay').innerText;

  // Collect all rows
  const rows = Array.from(diaryTable.querySelectorAll('tr'));
  const diaryData = rows.map(tr => ({
    gcr: gcrNumber,
    date: tr.cells[0].querySelector('input').value,
    report: tr.cells[1].querySelector('textarea').value,
    ref: tr.cells[2].querySelector('input').value
  }));

  // Send diary data to server
  fetch('investigator', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ diary: diaryData })
  }).then(res => res.text()).then(resp => {
    alert('Diary saved successfully!');
    console.log(resp);
  }).catch(console.error);
});
function filterTable() {
    const type = document.getElementById('filterType').value.trim().toLowerCase();
    const status = document.getElementById('status').value.trim().toLowerCase();
    const from = document.getElementById('filterFrom').value;
    const to = document.getElementById('filterTo').value;

    const table = document.getElementById('caseTable');
    const rows = table.getElementsByTagName('tr');

    const fromObj = from ? new Date(from) : null;
    const toObjInclusive = to ? new Date(new Date(to).getTime() + 24*60*60*1000) : null;

    for (let row of rows) {
        const cells = row.getElementsByTagName('td');
        if (!cells.length) continue;

        const rowType = cells[1].textContent.trim().toLowerCase();
        const rowStatus = cells[2].textContent.trim().toLowerCase();
        const rowDateObj = new Date(cells[5].textContent.trim());

        let show = true;

        if (type && rowType !== type) show = false;
        if (status && rowStatus !== status) show = false;
        if (fromObj && rowDateObj < fromObj) show = false;
        if (toObjInclusive && rowDateObj >= toObjInclusive) show = false;

        row.style.display = show ? '' : 'none';
    }
}


function resetFilters() {
    document.getElementById('filterType').value = '';
    document.getElementById('status').value = ''; // reset status
    document.getElementById('filterFrom').value = '';
    document.getElementById('filterTo').value = '';

    const rows = document.getElementById('caseTable').getElementsByTagName('tr');
    for (let row of rows) {
        row.style.display = '';
    }
}

/* ===== Reports: Load, Open Modal, Save, Edit, Print ===== */
function loadReports() {
  fetch('investigator?action=load_reports')
    .then(res => res.text())
    .then(html => { document.getElementById('reportsTable').innerHTML = html; })
    .catch(err => console.error(err));
}

function openReportModal() {
  document.getElementById('reportForm').reset();
  document.getElementById('report_id').value = '';
  document.getElementById('reportModal').classList.remove('hidden');
}

function closeReportModal() {
  document.getElementById('reportModal').classList.add('hidden');
}

function editReport(id) {
  fetch('investigator?action=get_report&id=' + id)
    .then(res => res.json())
    .then(data => {
      if (!data) return alert('Report not found');
      // Map all keys to form elements where possible
      for (const key in data) {
        const el = document.getElementById(key);
        if (el) el.value = data[key] ?? '';
      }
      // ensure hidden id
      document.getElementById('report_id').value = data.id || '';
      document.getElementById('reportModal').classList.remove('hidden');
    })
    .catch(err => console.error(err));
}

document.getElementById('reportForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const fd = new FormData(this);
  // add action for server to handle
  fd.append('action', 'save_report');

  fetch('investigator', { method: 'POST', body: fd })
    .then(r => r.text())
    .then(txt => {
      if (txt.trim() === 'success') {
        alert('Report saved successfully!');
        closeReportModal();
        loadReports();
      } else {
        alert('Error saving report: ' + txt);
      }
    })
    .catch(err => {
      console.error(err);
      alert('Error saving report.');
    });
});

function printReport(id) {
  // open printable view (handled by same file via print_id)
  window.open('investigator?print_id=' + id, '_blank');
}
</script>


</body>
</html>