<?php
/**
 * audit_log_viewer
 * Lets a super admin review the audit_log table: who did what, when,
 * from which IP. Supports filtering by action type and a simple search
 * across the details text. Newest entries first, paginated.
 * Requires the `audit_log` table added in db_migrations.sql.
 * Access: super admin (session-checked).
 */

require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_SUPER]);
require_once __DIR__ . '/../private/db.php';

// ---- Filters ----
$actionFilter = $_GET['action_type'] ?? '';
$search       = trim($_GET['search'] ?? '');
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 40;
$offset       = ($page - 1) * $perPage;

$where  = "WHERE 1=1";
$params = [];
$types  = "";

if ($actionFilter !== '') {
    $where .= " AND al.action = ?";
    $params[] = $actionFilter;
    $types .= "s";
}
if ($search !== '') {
    $where .= " AND (al.details LIKE ? OR a.username LIKE ? OR a.fullname LIKE ?)";
    $like = "%$search%";
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= "sss";
}

// Total count for pagination
$countSql = "SELECT COUNT(*) AS c FROM audit_log al LEFT JOIN admins a ON a.id = al.admin_id $where";
$countStmt = $conn->prepare($countSql);
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = (int) $countStmt->get_result()->fetch_assoc()['c'];
$countStmt->close();
$totalPages = max(1, (int) ceil($total / $perPage));

// Page of results
$sql = "SELECT al.id, al.action, al.details, al.ip_address, al.created_at,
               a.username, a.fullname
        FROM audit_log al
        LEFT JOIN admins a ON a.id = al.admin_id
        $where
        ORDER BY al.created_at DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Distinct action types for the filter dropdown
$actionTypes = $conn->query("SELECT DISTINCT action FROM audit_log ORDER BY action")->fetch_all(MYSQLI_ASSOC);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Audit Log</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/pca-forms.css">
<style>
  body { background: var(--light-bg); margin: 0; padding: 20px; }
  h2 { color: var(--primary); }
  .filters { background: #fff; padding: 16px 20px; border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 20px; display: flex; gap: 12px; flex-wrap: wrap; align-items: end; }
  .filters label { display: block; font-size: 0.8rem; font-weight: bold; color: var(--primary); margin-bottom: 4px; }
  .filters select, .filters input { padding: 8px 10px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); }
  table { width: 100%; border-collapse: collapse; background: #fff; border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); }
  th, td { text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--border); font-size: 0.88rem; }
  th { background: var(--primary); color: #fff; }
  tr:last-child td { border-bottom: none; }
  .action-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; background: #eef4ff; color: var(--primary); }
  .pagination { display: flex; gap: 8px; margin-top: 18px; flex-wrap: wrap; }
  .pagination a { padding: 6px 12px; border: 1.5px solid var(--primary); border-radius: var(--radius-sm); color: var(--primary); text-decoration: none; font-weight: 600; font-size: 0.85rem; }
  .pagination a.current { background: var(--primary); color: #fff; }
  .back-link { margin-bottom: 16px; display: inline-block; color: var(--primary); font-weight: bold; text-decoration: none; }
  .empty { text-align: center; padding: 40px; color: #888; }
  @media (max-width: 768px) {
    table, thead, tbody, th, td, tr { display: block; }
    thead { display: none; }
    tr { margin-bottom: 14px; border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 10px 14px; }
    td { border: none; padding: 4px 0; }
    td::before { content: attr(data-label) ": "; font-weight: bold; color: var(--primary); }
  }
</style>
</head>
<body>

<a href="superadmin" class="back-link">&larr; Back to Dashboard</a>
<h2>Audit Log</h2>

<form method="GET" class="filters">
  <div>
    <label>Action Type</label>
    <select name="action_type">
      <option value="">All actions</option>
      <?php foreach ($actionTypes as $t): ?>
        <option value="<?= pca_h($t['action']) ?>" <?= $actionFilter === $t['action'] ? 'selected' : '' ?>>
          <?= pca_h($t['action']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label>Search</label>
    <input type="text" name="search" value="<?= pca_h($search) ?>" placeholder="Admin name, details...">
  </div>
  <div>
    <button type="submit" class="btn-primary" style="padding:9px 20px;">Filter</button>
  </div>
  <?php if ($actionFilter || $search): ?>
    <div><a href="audit_log_viewer" class="btn-secondary" style="text-decoration:none; display:inline-block; padding:8px 18px;">Clear</a></div>
  <?php endif; ?>
</form>

<?php if (empty($rows)): ?>
  <div class="empty">No matching audit log entries.</div>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>When</th>
        <th>Admin</th>
        <th>Action</th>
        <th>Details</th>
        <th>IP Address</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="When"><?= pca_h($r['created_at']) ?></td>
          <td data-label="Admin"><?= pca_h($r['fullname'] ?: $r['username'] ?: 'Unknown / deleted admin') ?></td>
          <td data-label="Action"><span class="action-badge"><?= pca_h($r['action']) ?></span></td>
          <td data-label="Details"><?= pca_h($r['details']) ?></td>
          <td data-label="IP Address"><?= pca_h($r['ip_address']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a href="?<?= e(http_build_query(array_merge($_GET, ['page' => $p]))) ?>" class="<?= $p === $page ? 'current' : '' ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

</body>
</html>
