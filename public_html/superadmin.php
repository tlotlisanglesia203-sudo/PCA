<?php
/**
 * superadmin
 * Large, all-in-one super-admin control panel (dashboard, complaints,
 * users, admins, notifications, etc. via ?section=). This is the
 * biggest file in the project (~1,750 lines) - a strong candidate for
 * being split into smaller files per section in a future cleanup pass.
 * Access: super admin.
 */

$section = $_GET['section'] ?? 'dashboard';
?>

<?php
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER]);      // super admin only (role re-checked against the DB on every request)
require_once __DIR__ . '/../private/db.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);   // fail loudly (HTTP 500 + log) instead of silently

// ✅ Handle bell click to mark complaints as seen (stores exact timestamp)
if (isset($_GET['mark_seen']) && $_GET['mark_seen'] === '1') {
    $_SESSION['complaints_seen'] = true;
    $_SESSION['last_seen_time'] = date('Y-m-d H:i:s'); // Save exact timestamp
    header("Location: superadmin?section=complaints&filter=today");
    exit;
}


$adminName = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'Admin';

// ✅ Connect to database
require_once __DIR__ . '/../private/db.php';
// ✅ Reset seen flag if it's a new day
$today = date('Y-m-d');
if (isset($_SESSION['last_seen_time']) && date('Y-m-d', strtotime($_SESSION['last_seen_time'])) !== $today) {
    unset($_SESSION['complaints_seen']);
    unset($_SESSION['last_seen_time']);
}

// ✅ Count only complaints submitted after last seen time
if (!isset($_SESSION['complaints_seen']) || !isset($_SESSION['last_seen_time'])) {
    // No previous timestamp stored — show all today’s complaints
    $res = $conn->prepare("SELECT COUNT(*) as total FROM complaints WHERE DATE(submitted_date) = ?");
    $res->bind_param("s", $today);
} else {
    // Only count complaints submitted after last seen time
    $lastSeenTime = $_SESSION['last_seen_time'];
    $res = $conn->prepare("SELECT COUNT(*) as total FROM complaints WHERE submitted_date > ?");
    $res->bind_param("s", $lastSeenTime);
}

$res->execute();
$newToday = $res->get_result()->fetch_assoc()['total'] ?? 0;
$res->close();


// ✅ Total complaints
/* ───── Dashboard numbers ─────
 * Status values in the data are mixed-case ("Pending", "Under investigation", "Resolved"...),
 * so everything is compared on LOWER(TRIM(Status)). */
function pca_count(mysqli $db, string $where = '1=1', string $types = '', array $params = []): int
{
    $stmt = $db->prepare("SELECT COUNT(*) AS c FROM complaints WHERE $where");
    if ($types !== '') { $stmt->bind_param($types, ...$params); }
    $stmt->execute();
    $n = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
    return $n;
}
/** Only known status values are ever stored. */
function pca_status_clean(string $s): string
{
    $map = ['pending' => 'Pending', 'assigned' => 'Assigned', 'under investigation' => 'Under investigation',
            'resolved' => 'Resolved', 'complete' => 'Resolved', 'dismissed' => 'Dismissed'];
    return $map[strtolower(trim($s))] ?? 'Pending';
}
const PCA_ST_OPEN   = "LOWER(TRIM(Status)) IN ('under investigation','assigned')";
const PCA_ST_CLOSED = "LOWER(TRIM(Status)) IN ('resolved','complete','completed','closed')";
const PCA_ST_PEND   = "LOWER(TRIM(Status)) = 'pending'";

$totalComplaints    = pca_count($conn);
$openCases          = pca_count($conn, PCA_ST_OPEN);
$closedCases        = pca_count($conn, PCA_ST_CLOSED);
$pendingAssignments = pca_count($conn, PCA_ST_PEND);

// complaints per month of the current year (one query)
$monthlyCases = array_fill(0, 12, 0);
$yr = (int) date('Y');
$mres = $conn->prepare("SELECT MONTH(submitted_date) m, COUNT(*) c FROM complaints WHERE YEAR(submitted_date) = ? GROUP BY MONTH(submitted_date)");
$mres->bind_param("i", $yr);
$mres->execute();
foreach ($mres->get_result() as $mr) { $monthlyCases[(int) $mr['m'] - 1] = (int) $mr['c']; }
$mres->close();

$latestComplaints = [];
$res = $conn->query("SELECT `GCR Number` AS case_no, `Full Name` AS complainant, Status AS status, DATE(submitted_date) AS date FROM complaints ORDER BY submitted_date DESC LIMIT 5");
while ($row = $res->fetch_assoc()) { $latestComplaints[] = $row; }

$adminUsers = [];
$res = $conn->query("SELECT id, fullname, username, email, phone, role FROM admins ORDER BY fullname");
while ($row = $res->fetch_assoc()) { $adminUsers[] = $row; }

// month-over-month trend: this month vs last month, for a given status filter
$thisStart = date('Y-m-01');
$nextStart = date('Y-m-01', strtotime('first day of next month'));
$lastStart = date('Y-m-01', strtotime('first day of last month'));
function pca_trend(mysqli $db, string $statusWhere, string $thisStart, string $nextStart, string $lastStart): string
{
    $w = "($statusWhere) AND submitted_date >= ? AND submitted_date < ?";
    $now  = pca_count($db, $w, 'ss', [$thisStart, $nextStart]);
    $last = pca_count($db, $w, 'ss', [$lastStart, $thisStart]);
    if ($last <= 0) { return "N/A"; }
    $change = (($now - $last) / $last) * 100;
    return ($change >= 0 ? "+" : "") . round($change, 1) . "% from last month";
}
$trendComplaints = pca_trend($conn, '1=1', $thisStart, $nextStart, $lastStart);
$trendOpen       = pca_trend($conn, PCA_ST_OPEN, $thisStart, $nextStart, $lastStart);
$trendClosed     = pca_trend($conn, PCA_ST_CLOSED, $thisStart, $nextStart, $lastStart);
$trendPending    = pca_trend($conn, PCA_ST_PEND, $thisStart, $nextStart, $lastStart);

$message = "";
if (!empty($_SESSION['flash_msg'])) { $message = e($_SESSION['flash_msg']); unset($_SESSION['flash_msg']); }

/* Update Complaint */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_complaint'])) {
    csrf_verify();
    $gcr = (string) ($_POST['gcr'] ?? '');
    $status = pca_status_clean((string) ($_POST['status'] ?? ''));
    $assigned_to = pca_clean((string) ($_POST['assigned_to'] ?? ''), 150);
    $remarks = pca_clean((string) ($_POST['remarks'] ?? ''), 4000);

    // Not really used here but you had this:
    $stmt = $conn->prepare("SELECT id FROM admins WHERE fullname = ?");
    $stmt->bind_param("s", $assigned_to);
    $stmt->execute();
    $investigator_id = ($stmt->get_result()->fetch_assoc())['id'] ?? NULL;
    $stmt->close();

    $upd = $conn->prepare("UPDATE complaints SET Status = ?, `Assigned to` = ?, internal_remarks = ? WHERE `GCR Number` = ?");
    $upd->bind_param("ssss", $status, $assigned_to,  $remarks, $gcr);
    $upd->execute();
    $upd->close();
    pca_log_admin_action($conn, (int) $_SESSION['admin_id'], 'complaint_updated', "Updated $gcr (status: $status, assigned to: $assigned_to)");
    $message = "✅ Complaint updated.";
}

/* Delete Complaint */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_complaint'])) {
    csrf_verify();
    $gcr = $_POST['gcr'];
    $del = $conn->prepare("DELETE FROM complaints WHERE `GCR Number` = ?");
    $del->bind_param("s", $gcr);
    $del->execute();
    $del->close();
    pca_log_admin_action($conn, (int) $_SESSION['admin_id'], 'complaint_deleted', "Deleted complaint $gcr");
    $message = "Complaint " . e($gcr) . " removed.";
}

/* ───── FILTERS ───── */
$statusFilter    = $_GET['status'] ?? "";
$startDateFilter = $_GET['start_date'] ?? "";
$endDateFilter   = $_GET['end_date'] ?? "";
$searchKeyword   = trim($_GET['search'] ?? "");

/* Build WHERE clause */
$where  = "WHERE 1=1";
$params = [];
$types  = "";

if ($statusFilter !== "") {
    $where .= " AND Status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

if ($startDateFilter !== "") {
    $where .= " AND DATE(submitted_date) >= ?";
    $params[] = $startDateFilter;
    $types .= "s";
}

if ($endDateFilter !== "") {
    $where .= " AND DATE(submitted_date) <= ?";
    $params[] = $endDateFilter;
    $types .= "s";
}


if ($searchKeyword !== "") {
    $where .= " AND (`GCR Number` LIKE CONCAT('%',?,'%') OR `Type of Complaint` LIKE CONCAT('%',?,'%'))";
    $params[] = $searchKeyword;
    $params[] = $searchKeyword;
    $types .= "ss";
}

/* ───── FINAL QUERY ───── */
$sql = "SELECT `id`, `GCR Number`, `Type of Complaint`, Status, submitted_date 
        FROM complaints 
        $where 
        ORDER BY submitted_date DESC";

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$rowsPerPage = 10;
$page = max(1, intval($_GET['page'] ?? 1));
$countSql = "SELECT COUNT(*) AS total FROM complaints $where";
$countStm = $conn->prepare($countSql);
if ($types !== "") $countStm->bind_param($types, ...$params);
$countStm->execute();
$totalRows = ($countStm->get_result()->fetch_assoc())['total'] ?? 0;
$countStm->close();

$totalPages = max(1, ceil($totalRows / $rowsPerPage));
$offset = ($page - 1) * $rowsPerPage;

$listSql = "SELECT * FROM complaints $where ORDER BY submitted_date DESC LIMIT ? OFFSET ?";
$listStm = $conn->prepare($listSql);
$fullTypes = $types . "ii";
$fullParams = $params;
$fullParams[] = $rowsPerPage;
$fullParams[] = $offset;
$listStm->bind_param($fullTypes, ...$fullParams);
$listStm->execute();
$complaints = $listStm->get_result();

$invRes = $conn->query("SELECT fullname FROM admins WHERE role = 'Investigator' ORDER BY fullname");
$investigators = $invRes->fetch_all(MYSQLI_ASSOC);
// edit button
if (isset($_POST['save_edit'])) {
    csrf_verify();
    $gcr = (string) ($_POST['edit_id'] ?? '');
    $investigator = pca_clean((string) ($_POST['assigned_investigator'] ?? ''), 150);
    $status = pca_status_clean((string) ($_POST['status'] ?? ''));
    $updateLogBlack = pca_clean((string) ($_POST['update_log_black'] ?? ''), 4000);
    $updateLogRed   = pca_clean((string) ($_POST['update_log_red'] ?? ''), 4000);
    $completion = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['completion_date'] ?? '')) ? $_POST['completion_date'] : null;

    if ($investigator !== '') {   // may only assign to an existing investigator account
        $chk = $conn->prepare("SELECT 1 FROM admins WHERE fullname = ? AND LOWER(role) = 'investigator'");
        $chk->bind_param("s", $investigator);
        $chk->execute();
        if ($chk->get_result()->num_rows === 0) { $investigator = ''; $gcr = ''; $_SESSION['flash_msg'] = '❌ Unknown investigator - nothing was changed.'; }
        $chk->close();
    }
    if ($gcr) {
        // 1️⃣ Get current black log
        $currentLog = '';
        $stmt0 = $conn->prepare("SELECT update_log FROM complaints WHERE `GCR Number` = ?");
        $stmt0->bind_param("s", $gcr);
        $stmt0->execute();
        $stmt0->bind_result($currentLog);
        $stmt0->fetch();
        $stmt0->close();

        // 2️⃣ Append new black log with timestamp
        if (!empty($updateLogBlack)) {
            $timestamp = date("Y-m-d H:i:s");
            $updateLogBlack = $currentLog . "\n[$timestamp] $updateLogBlack";
        } else {
            $updateLogBlack = $currentLog; // preserve existing log if nothing new
        }

        // 3️⃣ Update complaints table
        $sql1 = "UPDATE complaints 
                 SET `Assigned To` = ?, 
                     Status = ?, 
                     update_log = ?, 
                     expected_completion = ? 
                 WHERE `GCR Number` = ?";
        $stmt1 = $conn->prepare($sql1);
        if (!$stmt1) {
            die("Prepare failed (complaints): " . $conn->error);
        }
        $stmt1->bind_param("sssss", $investigator, $status, $updateLogBlack, $completion, $gcr);
        $stmt1->execute();
        $stmt1->close();

// Get complaint ID using GCR Number
$complaint_id = null;
$stmtCid = $conn->prepare("SELECT id FROM complaints WHERE `GCR Number` = ?");
$stmtCid->bind_param("s", $gcr);
$stmtCid->execute();
$stmtCid->bind_result($complaint_id);
$stmtCid->fetch();
$stmtCid->close();

       // 4️⃣ Insert into complaint_logs (red log - investigator notes)

if (!empty($updateLogRed) && $complaint_id) {
    $sql2 = "INSERT INTO complaint_logs 
             (GCR_Number, complaint_id, log_text, update_log, created_by, visibility, Status, created_at) 
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

    $stmt2 = $conn->prepare($sql2);
    if (!$stmt2) {
        die("Prepare failed (complaint_logs): " . $conn->error);
    }

    $created_by = $_SESSION['fullname'] ?? 'Unknown';
    $visibility = 'investigator'; 
    $statusLog  = $status;
    $emptyUpdate = ''; // since only red log text goes here

    $stmt2->bind_param("sisssss", $gcr, $complaint_id, $updateLogRed, $emptyUpdate, $created_by, $visibility, $statusLog);
    $stmt2->execute();

    if ($stmt2->error) {
        die("Insert failed: " . $stmt2->error);
    }

    $stmt2->close();
}
 // ✅ Redirect to the same page preserving query parameters
    if ($gcr !== '') { pca_log_admin_action($conn, (int) $_SESSION['admin_id'], 'complaint_updated', "Updated $gcr (status: $status, assigned to: $investigator)"); }
    if (empty($_SESSION['flash_msg'])) { $_SESSION['flash_msg'] = '✅ Complaint updated successfully!'; }
    header('Location: superadmin?section=complaints');
    exit;
}
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['fullname'], $_POST['username'], $_POST['role'], $_POST['password'])) {
    csrf_verify();

    $fullname = pca_clean((string) $_POST['fullname'], 150);
    $username = trim((string) $_POST['username']);
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone    = pca_clean((string) ($_POST['phone'] ?? ''), 30);
    $role     = pca_norm_role($_POST['role']);
    $tempPassword = (string) $_POST['password'];

    if ($fullname === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $message = "❌ Enter a full name and a username of 3-50 letters, digits, dots, dashes or underscores.";
    } elseif ($role === '') {
        $message = "❌ Please choose a valid role.";
    } elseif ($email !== '' && !pca_valid_email($email)) {
        $message = "❌ That email address is not valid.";
    } elseif (!pca_password_ok($tempPassword)) {
        $message = "❌ The temporary password must be 8+ characters with upper and lower case letters, a number and a symbol.";
    } else {
        $check = $conn->prepare("SELECT id FROM admins WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        $check->store_result();
        $exists = $check->num_rows > 0;
        $check->close();

        if ($exists) {
            $message = "❌ Username <b>" . e($username) . "</b> already exists.";
        } else {
            $password = password_hash($tempPassword, PASSWORD_DEFAULT);
            $verificationToken = bin2hex(random_bytes(32));
            $stmt = $conn->prepare("INSERT INTO admins (fullname, username, email, phone, role, password, must_change_password, verification_token) VALUES (?, ?, ?, ?, ?, ?, 1, ?)");
            $stmt->bind_param("sssssss", $fullname, $username, $email, $phone, $role, $password, $verificationToken);
            if ($stmt->execute()) {
                $message = "✅ Admin <b>" . e($fullname) . "</b> was added successfully. A verification email has been sent to them.";
                pca_log_admin_action($conn, $admin['id'], 'admin_created', "Created admin '$username' (role: $role)");
                if ($email !== '') {
                    require_once __DIR__ . '/../private/mail.php';
                    $verifyLink = pca_link('verify_admin_email', ['token' => $verificationToken]);
                    $bodyHtml = "<p>Hello " . e($fullname) . ",</p>"
                        . "<p>A staff account has been created for you on the PCA system (role: " . e($role) . ").</p>"
                        . "<p><a href=\"" . e($verifyLink) . "\" style=\"background:#002366;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold;\">Verify My Email</a></p>"
                        . "<p>Once verified, log in with the temporary password you were given - you'll be asked to set your own password immediately.</p><p>- PCA System</p>";
                    $bodyPlain = "Hello $fullname,\n\nA staff account has been created for you on the PCA system (role: $role).\n\nVerify your email: $verifyLink\n\nOnce verified, log in with the temporary password you were given - you'll be asked to set your own password immediately.\n\n- PCA System";
                    sendAppMail($email, "PCA Staff Account Created - Verify Your Email", $bodyHtml, $bodyPlain);
                } else {
                    $message .= " <b>Note:</b> no email address was given, so no verification email could be sent - this admin can't log in until an email is added and verified.";
                }
            } else {
                error_log('superadmin add-admin insert failed: ' . $conn->error);
                $message = "❌ Something went wrong adding this admin. Please try again.";
            }
            $stmt->close();
        }
    }
}

// update log//
/* ───── FETCH LOGS FOR SUPER ADMIN ───── */
if (isset($_GET['fetch_super_logs'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    $gcr = (string) $_GET['fetch_super_logs'];

    $stmt = $conn->prepare("
        SELECT log_text, created_by, created_at
        FROM complaint_logs
        WHERE GCR_Number=?
        ORDER BY created_at ASC
    ");
    $stmt->bind_param("s", $gcr);
    $stmt->execute();
    $result = $stmt->get_result();

    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = "[".$row['created_at']."] ".$row['log_text']." (by ".$row['created_by'].")";
    }
    $stmt->close();

    echo implode("\n", $logs);
    exit;
}
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['save_admin'])) {
    csrf_verify();

    $id = intval($_POST['edit_id'] ?? 0);
    $fullname = pca_clean((string) ($_POST['edit_fullname'] ?? ''), 150);
    $username = trim((string) ($_POST['edit_username'] ?? ''));
    $email = strtolower(trim((string) ($_POST['edit_email'] ?? '')));
    $phone = pca_clean((string) ($_POST['edit_phone'] ?? ''), 30);
    $role = pca_norm_role($_POST['edit_role'] ?? '');

    if ($id <= 0 || $fullname === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) || $role === ''
        || ($email !== '' && !pca_valid_email($email))) {
        $_SESSION['error'] = "Please fill in all required fields correctly.";
    } elseif ($id === $admin['id'] && $role !== PCA_ROLE_SUPER) {
        $_SESSION['error'] = "You can't remove your own super-admin role.";
    } else {
        $dup = $conn->prepare("SELECT id FROM admins WHERE username = ? AND id <> ?");
        $dup->bind_param("si", $username, $id);
        $dup->execute();
        $dup->store_result();
        $taken = $dup->num_rows > 0;
        $dup->close();
        if ($taken) {
            $_SESSION['error'] = "That username is already taken.";
        } else {
            $stmt = $conn->prepare("UPDATE admins SET fullname=?, username=?, email=?, phone=?, role=? WHERE id=?");
            $stmt->bind_param("sssssi", $fullname, $username, $email, $phone, $role, $id);
            if ($stmt->execute()) {
                $_SESSION['success'] = "Admin details updated successfully!";
                pca_log_admin_action($conn, $admin['id'], 'admin_edited', "Edited admin #$id (role: $role)");
            } else {
                $_SESSION['error'] = "Failed to update admin. Please try again.";
            }
            $stmt->close();
        }
    }
    header("Location: superadmin?section=users");
    exit;
}

?>



<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <title>Super Admin Dashboard</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <style>
    <style>
  /* Active sidebar link style */
.sidebar-link.active {
  background-color: #2563eb;
}

/* Optional slow pulse animation (if you use it later) */
@keyframes ping-slow {
  0%, 100% {
    transform: scale(1);
    opacity: 1;
  }
  50% {
    transform: scale(1.1);
    opacity: 0.6;
  }
}

/* Ring animation for bell */
@keyframes ring {
  0% { transform: rotate(0); }
  1% { transform: rotate(30deg); }
  3% { transform: rotate(-28deg); }
  5% { transform: rotate(34deg); }
  7% { transform: rotate(-32deg); }
  9% { transform: rotate(30deg); }
  11% { transform: rotate(-28deg); }
  13% { transform: rotate(26deg); }
  15% { transform: rotate(-24deg); }
  17% { transform: rotate(22deg); }
  19% { transform: rotate(-20deg); }
  21% { transform: rotate(18deg); }
  23% { transform: rotate(-16deg); }
  25% { transform: rotate(14deg); }
  27% { transform: rotate(-12deg); }
  29% { transform: rotate(10deg); }
  31% { transform: rotate(-8deg); }
  33% { transform: rotate(6deg); }
  35% { transform: rotate(-4deg); }
  37% { transform: rotate(2deg); }
  39% { transform: rotate(-1deg); }
  41% { transform: rotate(1deg); }
  43% { transform: rotate(0); }
}
.animate-bell {
  animation: ring 1.5s infinite ease-in-out;
  transform-origin: top center;
}
#viewModal.hidden {
  display: none;
}



</style>

  </style>
</head>

<body class="bg-gray-100 min-h-screen text-gray-800 transition-colors duration-300" id="body">

  <!-- Sidebar -->
  <aside class="w-64 fixed top-0 left-0 h-full bg-blue-900 text-white px-6 py-8 hidden lg:block">
    <div class="text-2xl font-bold mb-6 flex items-center gap-3">
      <img src="assets/PCA logo.webp" alt="PCA Logo" class="w-8 h-8 rounded-full" />
      PCA Admin
    </div>
      <nav class="mt-10 space-y-2">
    <a href="superadmin?section=dashboard" class="block px-6 py-2 hover:bg-blue-800 <?= $section === 'dashboard' ? 'bg-blue-800' : '' ?>">Dashboard</a>
    <a href="superadmin?section=users" class="block px-6 py-2 hover:bg-blue-800 <?= $section === 'users' ? 'bg-blue-800' : '' ?>">Users & Roles</a>
    <a href="superadmin?section=complaints" class="block px-6 py-2 hover:bg-blue-800 <?= $section === 'complaints' ? 'bg-blue-800' : '' ?>">Complaints</a>
    <a href="superadmin?section=reports" class="block px-6 py-2 hover:bg-blue-800 <?= $section === 'reports' ? 'bg-blue-800' : '' ?>">Reports</a>
    <a href="audit_log_viewer" class="block px-6 py-2 hover:bg-blue-800">Audit Log</a>
  </nav>
    <div class="absolute bottom-4 left-0 w-full px-4 flex items-center justify-between">
      <!-- User Icon + Username -->
      <div class="flex items-center gap-2 text-white">
        <i class="fas fa-user-circle text-gray-300 text-3xl"></i>
        <span class="text-sm font-medium truncate"><?= pca_h($adminName) ?></span>
      </div>

      <!-- Logout Button -->
      <form action="admin_logout" method="POST">
        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-3 py-1 rounded text-sm transition">
          Logout
        </button>
      </form>
    </div>
  </aside>

  <main class="ml-0 lg:ml-64 p-6 transition-all duration-300">

    <!-- Dashboard Section (default visible) -->
   <?php if ($section === 'dashboard'): ?>
   <section id="dashboardSection" class="section block">
      <header class="mb-8 flex justify-between items-center">
        <h1 class="text-2xl font-semibold">Welcome, <?= pca_h($adminName) ?></h1>
        <div class="flex items-center space-x-4">
        <a href="superadmin?mark_seen=1" class="relative text-gray-700 hover:text-blue-600 transition">
  <i class="fas fa-bell text-2xl <?= $newToday > 0 ? 'animate-bell' : '' ?>"></i>
  <?php if ($newToday > 0): ?>
    <span class="absolute -top-1 -right-2 bg-red-600 text-white text-xs px-1.5 py-0.5 rounded-full">
      <?= $newToday ?>
    </span>
  <?php endif; ?>
</a>
        </div>
      </header>

      <!-- Stats cards -->
      <section class="grid grid-cols-2 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-10">
  <a href="superadmin?section=complaints&filter=all"
     class="cursor-pointer bg-blue-500 text-white rounded-lg shadow p-4 text-center hover:bg-blue-600 transition">
    <div class="flex justify-between items-center">
      <h2 class="text-sm font-medium">Total Complaints</h2>
      <i class="fas fa-file-alt"></i>
    </div>
    <div class="text-xl font-bold mt-2"><?= $totalComplaints ?></div>
    <p class="text-xs mt-1 opacity-80"><?= $trendComplaints ?></p>
  </a>

  <a href="superadmin?section=complaints&filter=open"
     class="cursor-pointer bg-red-500 text-white rounded-lg shadow p-4 text-center hover:bg-red-600 transition">
    <div class="flex justify-between items-center">
      <h2 class="text-sm font-medium">Under Investigation</h2>
      <i class="fas fa-folder-open"></i>
    </div>
    <div class="text-xl font-bold mt-2"><?= $openCases ?></div>
    <p class="text-xs mt-1 opacity-80"><?= $trendOpen ?></p>
  </a>

  <a href="superadmin?section=complaints&filter=closed"
     class="cursor-pointer bg-green-500 text-white rounded-lg shadow p-4 text-center hover:bg-green-600 transition">
    <div class="flex justify-between items-center">
      <h2 class="text-sm font-medium">Complete</h2>
      <i class="fas fa-folder-check"></i>
    </div>
    <div class="text-xl font-bold mt-2"><?= $closedCases ?></div>
    <p class="text-xs mt-1 opacity-80"><?= $trendClosed ?></p>
  </a>

  <a href="superadmin?section=complaints&filter=pending"
     class="cursor-pointer bg-yellow-500 text-white rounded-lg shadow p-4 text-center hover:bg-yellow-600 transition">
    <div class="flex justify-between items-center">
      <h2 class="text-sm font-medium">Pending Assignments</h2>
      <i class="fas fa-clock"></i>
    </div>
    <div class="text-xl font-bold mt-2"><?= $pendingAssignments ?></div>
    <p class="text-xs mt-1 opacity-80"><?= $trendPending ?></p>
  </a>
</section>

      <!-- Charts Section -->
      <section class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
        <!-- Pie chart -->
        <section class="bg-white rounded-xl shadow-md p-6">
          <h2 class="text-lg font-semibold mb-4">Case Status Overview</h2>
          <canvas id="caseChart" height="180"></canvas>
        </section>
        <!-- Bar chart -->
        <section class="bg-white rounded-xl shadow-md p-6">
          <h2 class="text-lg font-semibold mb-4">Monthly Cases</h2>
          <canvas id="monthlyChart" height="180"></canvas>
        </section>
      </section>
<?php endif; ?>
    <!-- Users & Roles Section (Updated) -->
	<?php if ($section === 'users'): ?>
  <?php if (!empty($message)): ?>
    <p class="<?= strpos($message, '❌') !== false ? 'text-red-600' : 'text-green-600' ?> font-semibold mb-4"><?= $message ?></p>
  <?php endif; ?>
<section id="usersSection" class="section hidden bg-white rounded-xl shadow-md p-6 mb-10">
  <h2 class="text-2xl font-bold mb-6">Manage Admin Users</h2>

  <div class="flex justify-between items-center mb-4">
  <button onclick="toggleModal('addAdminModal')" class="bg-blue-700 text-white px-4 py-2 rounded hover:bg-blue-800 transition">+ Add New Admin</button>

  <div class="flex items-center space-x-2 relative">

  </div>
</div>
  <div class="flex items-center space-x-2 mb-4">
    <label for="entriesSelect" class="text-sm">Show</label>
    <select id="entriesSelect" class="border border-gray-300 rounded px-2 py-1 text-sm">
      <option value="10">10</option>
      <option value="25">25</option>
      <option value="50">50</option>
    </select>
    <span class="text-sm">entries</span>
  </div>
<?php if (!empty($_SESSION['success'])): ?>
<div class="bg-green-200 text-green-800 p-2 mb-4 rounded">
    <?= e($_SESSION['success']); unset($_SESSION['success']); ?>
</div>
<?php endif; ?>

<?php if (!empty($_SESSION['error'])): ?>
<div class="bg-red-200 text-red-800 p-2 mb-4 rounded">
    <?= e($_SESSION['error']); unset($_SESSION['error']); ?>
</div>
<?php endif; ?>

  <table class="min-w-full border border-gray-300 text-sm">
    <thead class="bg-blue-900 text-white">
      <tr>
        <th class="py-2 px-3 border">ID</th>
        <th class="py-2 px-3 border">Username</th>
        <th class="py-2 px-3 border">Full Name</th>
        <th class="py-2 px-3 border">Email</th>
        <th class="py-2 px-3 border">Phone</th>
        <th class="py-2 px-3 border">Role</th>
        <th class="py-2 px-3 border">Actions</th>
      </tr>
    </thead>
    <tbody>
	 <?php foreach ($adminUsers as $user): ?>
        <tr class="border-b border-gray-300 hover:bg-gray-50">
          <td class="py-2 px-3 border"><?= pca_h($user['id']) ?></td>
          <td class="py-2 px-3 border"><?= pca_h($user['username']) ?></td>
          <td class="py-2 px-3 border"><?= pca_h($user['fullname']) ?></td>
          <td class="py-2 px-3 border"><?= pca_h($user['email'] ?? '-') ?></td>
          <td class="py-2 px-3 border"><?= pca_h($user['phone'] ?? '-') ?></td>
          <td class="py-2 px-3 border"><?= pca_h($user['role']) ?></td>
          <td class="py-2 px-3 border space-x-1">
        <button 
    type="button"
    class="bg-yellow-400 hover:bg-yellow-500 text-white px-3 py-1 rounded"
    onclick='openEditModal(<?= json_encode($user, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
>
    Edit
</button>

          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<!-- ADD ADMIN MODAL -->
<div id="addAdminModal" class="fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center hidden z-50">
  <div class="bg-white p-6 rounded shadow-md w-full max-w-md">
    <h3 class="text-xl font-bold mb-4">Add New Admin</h3>
    <form method="POST" action="">
      <?= csrf_field() ?>
      
      <label for="fullname" class="block mb-1 font-semibold">Full Name</label>
      <input type="text" id="fullname" name="fullname" class="w-full border p-2 mb-3 rounded" required>

      <label for="username" class="block mb-1 font-semibold">Username</label>
      <input type="text" id="username" name="username" class="w-full border p-2 mb-3 rounded" required>

      <label for="email" class="block mb-1 font-semibold">Email</label>
      <input type="email" id="email" name="email" class="w-full border p-2 mb-3 rounded">

      <label for="phone" class="block mb-1 font-semibold">Phone</label>
      <input type="text" id="phone" name="phone" class="w-full border p-2 mb-3 rounded">

      <label for="role" class="block mb-1 font-semibold">Role</label>
      <select id="role" name="role" class="w-full border p-2 mb-3 rounded" required>
        <option value="">Select Role</option>
        <option value="super_admin">Super Admin</option>
        <option value="investigator">Investigator</option>
      </select>

      <label for="password" class="block mb-1 font-semibold">Password</label>
      <input type="password" id="password" name="password" class="w-full border p-2 mb-3 rounded" required>

      <div class="flex justify-end space-x-2">
        <button type="button" onclick="toggleModal('addAdminModal')" class="px-4 py-2 bg-gray-400 text-white rounded">Cancel</button>
        <button type="submit" class="px-4 py-2 bg-blue-700 text-white rounded">Add</button>
      </div>
    </form>
  </div>
</div>


<!-- EDIT ADMIN MODAL (JS-filled) -->
<div id="editAdminModal" class="fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center hidden z-50">
  <div class="bg-white p-6 rounded shadow-md w-full max-w-md">
    <h3 class="text-xl font-bold mb-4">Edit Admin</h3>
    <form method="POST" action="superadmin?section=users">
      <?= csrf_field() ?>
      <!-- Hidden ID -->
      <input type="hidden" name="edit_id" id="editAdminId">

      <!-- Full Name -->
      <label for="editFullname" class="block mb-1 font-medium">Full Name:</label>
      <input type="text" name="edit_fullname" id="editFullname" class="w-full border p-2 mb-3 rounded" required>

      <!-- Username -->
      <label for="editUsername" class="block mb-1 font-medium">Username:</label>
      <input type="text" name="edit_username" id="editUsername" class="w-full border p-2 mb-3 rounded" required>

      <!-- Email -->
      <label for="editEmail" class="block mb-1 font-medium">Email:</label>
      <input type="email" name="edit_email" id="editEmail" class="w-full border p-2 mb-3 rounded">

      <!-- Phone -->
      <label for="editPhone" class="block mb-1 font-medium">Phone:</label>
      <input type="text" name="edit_phone" id="editPhone" class="w-full border p-2 mb-3 rounded">

      <!-- Role -->
      <label for="editRole" class="block mb-1 font-medium">Role:</label>
      <select name="edit_role" id="editRole" class="w-full border p-2 mb-3 rounded" required>
        <option value="super_admin">Super Admin</option>
        <option value="investigator">Investigator</option>
      </select>

      <!-- Buttons -->
      <div class="flex justify-end space-x-2">
        <button type="button" onclick="toggleModal('editAdminModal')" class="px-4 py-2 bg-gray-400 text-white rounded">Cancel</button>
        <button type="submit" name="save_admin" class="px-4 py-2 bg-yellow-500 text-white rounded">Update</button>
      </div>

    </form>
  </div>
</div>
<script>
function openEditModal(user) {
    console.log(user); // debug: see what JS receives
    document.getElementById('editAdminId').value = user.id;
    document.getElementById('editFullname').value = user.fullname;
    document.getElementById('editUsername').value = user.username;
    document.getElementById('editEmail').value = user.email;
    document.getElementById('editPhone').value = user.phone;
    document.getElementById('editRole').value = user.role;
    toggleModal('editAdminModal');
}

</script>


 <?php endif; ?>
   
<!-- Complaints Section (Updated) -->
<?php if ($section === 'complaints'): ?>
<section id="complaintsSection">
  <div class="max-w-7xl mx-auto bg-white p-6 mt-6 rounded-xl shadow-md">
    <h2 class="text-2xl font-bold mb-4">Complaint Management</h2>

    <?php if ($message): ?>
      <p class="text-green-600 font-semibold mb-4"><?= $message ?></p>
    <?php endif; ?>

    <!-- Search & Filter -->
    <form method="GET" action="superadmin">
  <input type="hidden" name="section" value="complaints">

      <div class="flex justify-between items-center flex-wrap gap-4">
        <!-- Right Side: Search Input and Filter Button -->
        <div class="flex items-center gap-2">

          <!-- Search Input -->
          <div class="relative">
            <input type="text" name="search" placeholder="Search GCR / Type"
              value="<?= pca_h($searchKeyword ?? '') ?>"
              class="pl-10 pr-3 py-2 border border-gray-300 rounded-md focus:outline-blue-500 w-64" />
            <!-- Magnifying Glass Icon -->
            <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
                   viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
              </svg>
            </div>
          </div>

          <!-- Filter Toggle Button (Styled Blue) -->
<button type="button" onclick="toggleFilter()" title="Toggle filters"
  class="text-white bg-blue-600 hover:bg-blue-700 p-2 rounded">
  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
       viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round"
          d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L15 13.414V19a1 1 0 01-1.447.894l-4-2A1 1 0 019 17v-3.586L3.293 6.707A1 1 0 013 6V4z" />
  </svg>
</button>


      <!-- Filter Panel (Hidden by default) -->
      <div id="filterPanel" class="mt-4 p-4 border border-gray-300 rounded bg-gray-50 hidden">
        <div class="flex flex-wrap gap-4 items-center">

<!-- Status Filter -->
<div>
  <label for="status" class="block font-semibold mb-1">Status</label>
  <select name="status" id="status" class="border border-gray-300 rounded px-3 py-2 w-48">
    <option value="">-- All --</option>
    <?php 
      // Map internal values to display labels
      $statusOptions = [
        "Under Investigation" => "Under Investigation",
        "Pending" => "Pending",
        "Resolved" => "Complete" // display as Complete
      ];

      foreach ($statusOptions as $value => $display): 
    ?>
      <option value="<?= $value ?>" <?= $value == $statusFilter ? 'selected' : '' ?>>
        <?= $display ?>
      </option>
    <?php endforeach; ?>
  </select>
</div>


          <!-- Date Range Filter -->
          <div>
            <label for="start_date" class="block font-semibold mb-1">Start Date</label>
            <input type="date" name="start_date" id="start_date"
              value="<?= pca_h($startDateFilter ?? '') ?>"
              class="border border-gray-300 rounded px-3 py-2 w-40" />
          </div>

          <div>
            <label for="end_date" class="block font-semibold mb-1">End Date</label>
            <input type="date" name="end_date" id="end_date"
              value="<?= pca_h($endDateFilter ?? '') ?>"
              class="border border-gray-300 rounded px-3 py-2 w-40" />
          </div>

          <!-- Apply Filters Button -->
          <div class="flex items-end">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">
              Apply Filters
            </button>
          </div>
        </div>
      </div>
    </form>
  </div>
</section>
<!-- Complaints Table -->
<table class="min-w-full divide-y divide-gray-200">
  <thead class="bg-blue-900 text-white">
    <tr>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Complaint ID</th>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Type</th>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Status</th>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Assigned To</th>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Date</th>
      <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Actions</th>
    </tr>
  </thead>
  <tbody class="bg-white divide-y divide-gray-200">
    <?php while($row=$complaints->fetch_assoc()): ?>
    <tr>
      <td class="px-6 py-4"><?= pca_h($row['GCR Number']) ?></td>
      <td class="px-6 py-4"><?= pca_h($row['Type of Complaint']) ?></td>
      <td class="px-6 py-4">
       <span class="px-2 py-1 rounded-full text-white text-xs 
  <?= strtolower($row['Status']) === 'pending' ? 'bg-yellow-500 text-black' : 
     (strtolower($row['Status']) === 'resolved' ? 'bg-green-600' : 
     (strtolower($row['Status']) === 'dismissed' ? 'bg-red-600' : 'bg-blue-600')) ?>">
  <?= pca_h(strtolower($row['Status']) === 'resolved' ? 'Complete' : $row['Status']) ?>
</span>

      </td>
      <td class="px-6 py-4"><?= pca_h($row['Assigned To'] ?: "Unassigned") ?></td>
      <td class="px-6 py-4"><?= date('d/m/Y', strtotime($row['submitted_date'])) ?></td>
      <td class="px-6 py-4 whitespace-nowrap">
        <div class="flex items-center justify-end space-x-2">



<!-- View Button -->

<button 
  class="text-blue-600 hover:text-blue-800" 
  title="View"
  onclick="openViewModalFromData(this)"
  data-gcr="<?= pca_h($row['GCR Number']) ?>"
  data-full_name="<?= pca_h($row['Full Name']) ?>"
  data-gender="<?= pca_h($row['Gender']) ?>"
  data-contact_info="<?= pca_h($row['Contact Info']) ?>"
  data-id_number="<?= pca_h($row['ID Number']) ?>"
  data-complaint_type="<?= pca_h($row['Type of Complaint']) ?>"
  data-date="<?= pca_h($row['DATE']) ?>"
  data-location="<?= pca_h($row['Location']) ?>"
  data-current_location="<?= pca_h($row['Current Location']) ?>"
  data-description="<?= pca_h($row['Description']) ?>"
  data-officers_involved="<?= pca_h($row['Officers Involved']) ?>"
  data-witness_name="<?= pca_h($row['Witness Name']) ?>"
  data-witness_contacts="<?= pca_h($row['Witness Contacts']) ?>"
  data-next_of_kin_name="<?= pca_h($row['Next of Kin Name']) ?>"
  data-next_of_kin_address="<?= pca_h($row['Next of Kin Address']) ?>"
  data-region="<?= pca_h($row['Region']) ?>"
  data-status="<?= pca_h($row['Status']) ?>"
  data-evidence-id="<?= pca_h($row['id']) ?>" 
  data-id-photo-id="<?= pca_h($row['id']) ?>"
>
  <i class="fas fa-eye"></i>
</button>


 

         <!-- Edit Button -->
<button
  class="text-yellow-500 hover:text-yellow-700 open-edit"
  title="Edit"
  data-gcr="<?= pca_h($row['GCR Number'] ?? '', ENT_QUOTES) ?>"
  data-investigator="<?= pca_h($row['Assigned To'] ?? '', ENT_QUOTES) ?>"
  data-status="<?= pca_h($row['Status'] ?? '', ENT_QUOTES) ?>"
  data-logblack="<?= pca_h($row['update_log_black'] ?? '', ENT_QUOTES) ?>"
  data-logred="<?= pca_h($row['update_log_red'] ?? '', ENT_QUOTES) ?>"
  data-completion="<?= pca_h($row['expected_completion'] ?? '', ENT_QUOTES) ?>"
>
  <i class="fas fa-edit"></i>
</button>




        <!-- Super Admin Update Log Button -->
<button 
    class="text-blue-600 hover:text-blue-800 super-log-btn"
    data-id="<?= pca_h($row['id']) ?>"
    data-gcr="<?= pca_h($row['GCR Number']) ?>"
    data-investigator="<?= pca_h($row['Assigned to'] ?? $row['Assigned To'] ?? '') ?>"
    data-updatelog="<?= isset($row['update_log']) ? pca_h($row['update_log'], ENT_QUOTES) : '' ?>"
    title="Update Investigator Log">
    <i class="fas fa-clipboard-list"></i>
</button>

          </form>
        </div>
      </td>
    </tr>
    <?php endwhile; ?>
    <?php if($complaints->num_rows === 0): ?>
    <tr>
      <td colspan="6" class="text-center py-4 text-gray-500">No complaints found.</td>
    </tr>
    <?php endif; ?>
  </tbody>
</table>


    <!-- Pagination -->
    <div class="flex justify-center items-center mt-6 space-x-2">
      <?php if($page > 1): ?>
        <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page-1])) ?>" class="px-3 py-1 border border-blue-600 text-blue-600 rounded hover:bg-blue-100">&laquo; Prev</a>
      <?php endif; ?>
      <?php for($p=1;$p<=$totalPages;$p++): ?>
        <a href="?<?= e(http_build_query(array_merge($_GET,['page'=>$p]))) ?>" class="px-3 py-1 <?= $p==$page?'bg-blue-600 text-white':'border border-blue-600 text-blue-600' ?> rounded"><?= $p ?></a>
      <?php endfor; ?>
      <?php if($page < $totalPages): ?>
        <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page+1])) ?>" class="px-3 py-1 border border-blue-600 text-blue-600 rounded hover:bg-blue-100">Next &raquo;</a>
      <?php endif; ?>
    </div>
  </div>

 <!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center z-50 hidden">
  <div class="bg-white p-6 rounded-xl shadow-md w-full max-w-md">
    <h3 class="text-xl font-semibold mb-4">Update Complaint</h3>

    <form method="post"> <!-- Important: method="post" -->
      <?= csrf_field() ?>
      <input type="hidden" name="edit_id" id="editGcrNumber">

      <div class="mb-3">
        <label class="block">Assign Investigator</label>
        <select name="assigned_investigator" id="editInvestigator" class="w-full border rounded p-2">
          <option value="">Select Investigator</option>
          <?php
            $invResult = $conn->query("SELECT id, fullname FROM admins WHERE role='investigator'");
            while ($inv = $invResult->fetch_assoc()) {
                echo '<option value="' . e($inv['fullname']) . '">' . e($inv['fullname']) . '</option>';
            }
          ?>
        </select>
      </div>

      <div class="mb-3">
        <label class="block">Status</label>
        <select name="status" id="editStatus" class="w-full border rounded p-2">
          <option value="pending">Pending Assignment</option>
          <option value="under investigation">Under Investigation</option>
          <option value="resolved">Complete</option>
        </select>
      </div>

      <div class="mb-3">
        <label class="block">Update Log (visible to complainant)</label>
        <textarea name="update_log_black" id="editUpdateLogBlack" rows="3" class="w-full border rounded p-2"></textarea>
      </div>

      <div class="mb-3">
  <label class="block text-blue-600">Investigator Note (visible only to investigator)</label>
  <textarea name="update_log_red" id="editUpdateLogRed" rows="3" class="w-full border rounded p-2 text-blue-600"></textarea>
</div>


      <div class="mb-4">
        <label class="block">Expected Completion Date</label>
        <input type="date" name="completion_date" id="editCompletion" class="w-full border rounded p-2">
      </div>

      <div class="flex justify-end space-x-2">
        <button type="button" onclick="closeEditModal()" class="px-3 py-1 bg-gray-300 rounded">Cancel</button>
        <button type="submit" name="save_edit" class="px-3 py-1 bg-blue-600 text-white rounded">Save Changes</button>
      </div>
    </form>
  </div>
</div>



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

<!-- Super Admin Update Log Modal (Read-Only) -->
<!-- Super Admin Update Log Modal (Read-Only, fetched from complaint_logs) -->
<div id="superLogModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
  <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl w-full max-w-md relative">
    <h3 class="text-xl font-semibold mb-4">Investigator Update Log</h3>

    <div class="mb-4">
      <label class="block mb-1 font-semibold">Investigator</label>
      <input type="text" id="superLogInvestigator"
             class="w-full border rounded p-2 bg-white dark:bg-slate-800 dark:border-slate-600" disabled>
    </div>

    <div class="mb-4">
      <label class="block mb-1 font-semibold">GCR Number</label>
      <input type="text" id="superLogGCR"
             class="w-full border rounded p-2 bg-white dark:bg-slate-800 dark:border-slate-600" disabled>
    </div>

    <div class="mb-4">
      <label class="block mb-1 font-semibold">Previous Logs</label>
      <textarea id="superLogText" rows="8"
                class="w-full border rounded p-2 bg-white dark:bg-slate-800 dark:border-slate-600"
                readonly></textarea>
    </div>

    <div class="flex justify-end">
      <button type="button" onclick="closeSuperLogModal()"
              class="px-3 py-1 bg-gray-200 dark:bg-slate-700 rounded">Close</button>
    </div>
  </div>
</div>





</section>
<?php endif; ?>
<!-- Reports Section (Updated to Match Requirements) -->
<?php if ($section === 'reports'): ?>

<section id="reportsSection" class="section hidden bg-white rounded-xl shadow-md p-6 mb-10">
  <h2 class="text-2xl font-bold mb-6">Reports & Export</h2>

  <!-- Report Generator and List -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
    <!-- Form -->
    <div class="bg-gray-100 rounded-lg p-6 shadow">
      <h3 class="text-lg font-semibold mb-4">Generate Report</h3>
      <form method="POST" action="generate_report" target="_blank">
        <?= csrf_field() ?>
        
        <!-- Report Type -->
        <div class="mb-4">
          <label for="reportType" class="block text-sm font-medium mb-1">Report Type</label>
          <select name="reportType" id="reportType" class="w-full px-3 py-2 border rounded" required>
            <option value="total">Total Complaints</option>
            <option value="investigation">Under Investigation Complaints</option>
            <option value="completed">Completed Complaints </option>
            <option value="region">Filter by Region</option>
            <option value="type">Filter by Complaint Type</option>
            <option value="month">Filter by Month</option>
          </select>
        </div>

        <!-- Region Filter -->
        <div class="mb-4" id="regionFilter" style="display:none;">
          <label for="region" class="block text-sm font-medium mb-1">Select Region</label>
          <select name="region" id="region" class="w-full px-3 py-2 border rounded">
            <option value="">-- Choose Region --</option>
            <option value="N">North</option>
            <option value="S">South</option>
            <option value="C">Central</option>
          </select>
        </div>

       <!-- Type Filter -->
<div class="mb-4" id="typeFilter" style="display:none;">
  <label for="complaintType" class="block text-sm font-medium mb-1">Select Complaint Type</label>
  <select name="complaintType" id="complaintType" class="w-full px-3 py-2 border rounded">
    <option value="">-- Choose Type --</option>
    <option value="Death in police custody">Death in police custody</option>
    <option value="Negligence of duty">Negligence of duty</option>
    <option value="Assault-GBH and Common">Assault-GBH and Common</option>
    <option value="Theft">Theft</option>
    <option value="Poor Service Delivery">Poor Service Delivery</option>
    <option value="Abuse of Power">Abuse of Power</option>
    <option value="Sexual offences">Sexual offences</option>
    <option value="Other">Other</option>
  </select>
</div>


        <!-- Month Filter -->
        <div class="mb-4" id="monthFilter" style="display:none;">
          <label for="reportMonth" class="block text-sm font-medium mb-1">Select Month</label>
          <input type="month" name="reportMonth" id="reportMonth" class="w-full px-3 py-2 border rounded">
        </div>

        <!-- Export Format (Excel only) -->
        <div class="mb-4">
          <label class="block text-sm font-medium mb-2">Export Format</label>
          <label class="inline-flex items-center">
            <input type="radio" name="format" value="Excel" checked> CSV file (opens in Excel)
          </label>
        </div>

        <button id="exportExcel" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded shadow">
          Generate & Download Report
        </button>
      </form>
    </div>

    <!-- Available Reports -->
    <div class="bg-gray-100 rounded-lg p-6 shadow">
      <h3 class="text-lg font-semibold mb-4">Available Reports</h3>
      <ul class="space-y-3">
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Total Complaints
          <span class="block text-sm text-gray-500">Complete list of all submitted complaints</span>
        </li>
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Under Investigation Complaints
          <span class="block text-sm text-gray-500">Complaints still being investigated</span>
        </li>
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Completed Complaints
          <span class="block text-sm text-gray-500">Complaints marked as resolved</span>
        </li>
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Filter by Region
          <span class="block text-sm text-gray-500">Complaints submitted by selected region</span>
        </li>
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Filter by Complaint Type
          <span class="block text-sm text-gray-500">Complaints filtered by type</span>
        </li>
        <li class="border border-blue-300 rounded p-3 hover:bg-blue-50 cursor-pointer">
          Filter by Month
          <span class="block text-sm text-gray-500">Complaints submitted within selected month</span>
        </li>
      </ul>
    </div>
  </div>
</section>

<script>
  // Toggle filters dynamically based on report type
  document.getElementById('reportType').addEventListener('change', function () {
    document.getElementById('regionFilter').style.display = (this.value === 'region') ? 'block' : 'none';
    document.getElementById('typeFilter').style.display = (this.value === 'type') ? 'block' : 'none';
    document.getElementById('monthFilter').style.display = (this.value === 'month') ? 'block' : 'none';
  });
</script>

<?php endif; ?>

  </main>

 <script>
  // ------------------------------
  // Section Toggling
  // ------------------------------
  const sections = document.querySelectorAll('.section');
  const sidebarLinks = document.querySelectorAll('.sidebar-link');

  function showSection(sectionId, event = null) {
    if (event) event.preventDefault();

    // Hide all sections
    sections.forEach(sec => sec.classList.add('hidden'));

    // Show the selected section
    const target = document.getElementById(sectionId);
    if (target) target.classList.remove('hidden');

    // Highlight active sidebar link
    sidebarLinks.forEach(link => link.classList.remove('bg-blue-700', 'active'));
    const activeLink = [...sidebarLinks].find(link => link.dataset.section === sectionId);
    if (activeLink) activeLink.classList.add('bg-blue-700', 'active');
  }

  // Attach click handlers to sidebar links
  sidebarLinks.forEach(link => {
    link.addEventListener('click', (e) => {
      const sectionId = link.getAttribute('data-section');
      showSection(sectionId, e);
    });
  });

  // Show dashboard by default (or whichever is visible in markup)
  const defaultSection = document.querySelector('.section:not(.hidden)');
  if (!defaultSection && sections.length > 0) {
    sections.forEach(s => s.classList.add('hidden'));
    sections[0].classList.remove('hidden'); // fallback to first section
  }

  // ------------------------------
// Chart.js - Case Status Pie Chart
// ------------------------------
const ctxCase = document.getElementById('caseChart');

const stats = {
  open: <?= $openCases ?>,
  closed: <?= $closedCases ?>,
  pending: <?= $pendingAssignments ?>,
  total: <?= $openCases ?> + <?= $closedCases ?> + <?= $pendingAssignments ?>
};

const caseChart = (ctxCase && window.Chart) ? new Chart(ctxCase, {
  type: 'pie',
  data: {
    labels: ['Under Investigation', 'Pending', 'Complete'],
    datasets: [{
      data: [stats.open, stats.pending, stats.closed],
      backgroundColor: [
        'rgba(239, 68, 68, 0.7)',  // 🔴 Under Investigation
        'rgba(251, 191, 36, 0.7)', // 🟡 Pending
        'rgba(34, 197, 94, 0.7)'   // 🟢 Complete
      ],
      borderColor: [
        'rgba(239, 68, 68, 1)',
        'rgba(251, 191, 36, 1)',
        'rgba(34, 197, 94, 1)'
      ],
      borderWidth: 1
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
            return `${label}: ${value}`;
          }
        }
      }
    }
  },
  plugins: [{
    id: 'outlineTotalTooltip',
    afterEvent: function(chart, evt) {
      const {x, y} = evt.event;
      const meta = chart.getDatasetMeta(0);
      const centerX = meta.data[0].x;
      const centerY = meta.data[0].y;
      const radius = meta.data[0].outerRadius;

      const dx = x - centerX;
      const dy = y - centerY;
      const distance = Math.sqrt(dx*dx + dy*dy);

      const threshold = 5; // pixels around the circumference
      let tooltipEl = document.getElementById('caseTotalTooltip');
      if (!tooltipEl) {
        tooltipEl = document.createElement('div');
        tooltipEl.id = 'caseTotalTooltip';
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
}) : null;


// ------------------------------
// Chart.js - Monthly Cases Bar Chart
// ------------------------------
const ctxMonthly = document.getElementById('monthlyChart');
const monthlyChart = (ctxMonthly && window.Chart) ? new Chart(ctxMonthly, {
    type: 'bar',
    data: {
        labels: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
        datasets: [{
            label: 'Cases',
            data: <?= json_encode($monthlyCases) ?>,
            backgroundColor: 'rgba(59, 130, 246, 0.7)',
            borderColor: 'rgba(59, 130, 246, 1)',
            borderWidth: 1,
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: { beginAtZero: true, ticks: { stepSize: 5 } }
        },
        plugins: {
            legend: {
                display: true,
                position: 'bottom' // ✅ move legend to bottom
            }
        }
    }
}) : null;


const exportExcelBtn = document.getElementById('exportExcel');
if (exportExcelBtn) exportExcelBtn.addEventListener('click', () => {
  // Table headers
  const headers = ['Case No', 'Complainant', 'Status', 'Date'];

  // Table rows from PHP
  const rows = [
    headers,
    <?php foreach ($latestComplaints as $c): ?>
      <?= json_encode([(string)$c['case_no'], (string)$c['complainant'], (string)$c['status'], (string)$c['date']], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
    <?php endforeach; ?>
  ];

  // Convert rows into an HTML table
  let table = '<table border="1">';
  rows.forEach(row => {
    table += '<tr>';
    row.forEach(cell => {
      table += '<td>' + cell + '</td>';
    });
    table += '</tr>';
  });
  table += '</table>';

  // Convert table to Excel file
  const blob = new Blob([table], { type: 'application/vnd.ms-excel' });
  const url = URL.createObjectURL(blob);

  // Create download link
  const link = document.createElement('a');
  link.href = url;
  link.download = 'latest_complaints.xls';
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
});

  // ------------------------------
  // Filter Users by Role
  // ------------------------------
  document.getElementById("filterToggle").addEventListener("click", () => {
    document.getElementById("filterDropdown").classList.toggle("hidden");
  });

  function filterByRole(role) {
    const rows = document.querySelectorAll("#usersSection tbody tr");
    rows.forEach(row => {
      const roleCell = row.cells[5].textContent.trim().toLowerCase();
      row.classList.toggle('hidden', role !== "all" && roleCell !== role.toLowerCase());
    });
    document.getElementById("filterDropdown").classList.add("hidden");
  }

  // ------------------------------
  // Modal Toggles
  // ------------------------------
  function toggleModal(id) {
    document.getElementById(id).classList.toggle("hidden");
  }

</script>
<script>
function toggleFilter() {
  const panel = document.getElementById("filterPanel");
  panel.classList.toggle("hidden");
}
</script>

<script>
/* -------------------------------
   Edit Modal JavaScript
--------------------------------*/
function openEditModalElement(button) {
  const gcr = button.dataset.gcr || '';
  const investigator = button.dataset.investigator || '';
  const status = button.dataset.status || '';
  const blackLog = button.dataset.logblack || '';
  const redLog = button.dataset.logred || '';
  const completion = button.dataset.completion || '';

  document.getElementById('editGcrNumber').value = gcr;
  document.getElementById('editInvestigator').value = investigator;
  document.getElementById('editStatus').value = status;
  document.getElementById('editUpdateLogBlack').value = blackLog;
  document.getElementById('editUpdateLogRed').value = redLog;

  let dateValue = '';
  if (completion) {
    const m = completion.match(/(\d{4}-\d{2}-\d{2})/);
    dateValue = m ? m[1] : completion;
  }
  document.getElementById('editCompletion').value = dateValue;

  document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
  document.getElementById('editModal').classList.add('hidden');
}

document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.open-edit').forEach(btn => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      openEditModalElement(this);
    });
  });

  const editModal = document.getElementById('editModal');
  if (editModal) {
    editModal.addEventListener('click', function (e) {
      if (e.target === editModal) closeEditModal();
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !document.getElementById('editModal').classList.contains('hidden')) {
      closeEditModal();
    }
  });
});



</script>

<script>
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

// Open Super Admin Log Modal
document.querySelectorAll('.super-log-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('superLogId').value = btn.dataset.id;
    document.getElementById('superLogInvestigator').value = btn.dataset.investigator;
    document.getElementById('superLogGCR').value = btn.dataset.gcr;
    document.getElementById('superLogText').value = btn.dataset.updatelog;

    const modal = document.getElementById('superLogModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  });
});

// Close Modal
function closeSuperLogModal() {
  const modal = document.getElementById('superLogModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}

// Close on click outside
document.getElementById('superLogModal').addEventListener('click', (e) => {
  if(e.target.id === 'superLogModal') closeSuperLogModal();
});

// Close on Escape key
document.addEventListener('keydown', (e) => {
  if(e.key === 'Escape' && !document.getElementById('superLogModal').classList.contains('hidden')) {
    closeSuperLogModal();
  }
});


</script>

<script>
document.querySelectorAll('.super-log-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const gcr = btn.dataset.gcr || '';
    const investigator = btn.dataset.investigator || '';

    // Set static fields
    document.getElementById('superLogInvestigator').value = investigator;
    document.getElementById('superLogGCR').value = gcr;

    // Fetch logs via AJAX
    fetch(`superadmin?fetch_super_logs=${encodeURIComponent(gcr)}`)
      .then(res => res.text())
      .then(data => {
        document.getElementById('superLogText').value = data || 'No logs found for this case.';
      });

    // Show modal
    document.getElementById('superLogModal').classList.remove('hidden');
  });
});

function closeSuperLogModal() {
  document.getElementById('superLogModal').classList.add('hidden');
}

</script>



</body>
</html>