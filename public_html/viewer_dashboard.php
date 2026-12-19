<?php
/**
 * viewer_dashboard.php - read-only summary for the "Viewer / Auditor" role.
 * Shows aggregate numbers and a case list WITHOUT personal data (no names, IDs, contacts, evidence).
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_VIEWER, PCA_ROLE_SUPER]);
require_once __DIR__ . '/../private/db.php';

$byStatus = [];
$r = $conn->query("SELECT Status, COUNT(*) c FROM complaints GROUP BY Status ORDER BY c DESC");
while ($row = $r->fetch_assoc()) { $byStatus[] = $row; }
$byType = [];
$r = $conn->query("SELECT TRIM(`Type of Complaint`) t, COUNT(*) c FROM complaints GROUP BY TRIM(`Type of Complaint`) ORDER BY c DESC");
while ($row = $r->fetch_assoc()) { $byType[] = $row; }
$rows = [];
$r = $conn->query("SELECT `GCR Number` g, TRIM(`Type of Complaint`) t, Status s, Region rg, DATE(submitted_date) d FROM complaints ORDER BY id DESC LIMIT 200");
while ($row = $r->fetch_assoc()) { $rows[] = $row; }
$total = array_sum(array_column($byStatus, 'c'));
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>PCA - Viewer</title>
<style>
body{font-family:system-ui,Segoe UI,sans-serif;margin:0;background:#f5f9fc;color:#222}
header{background:#002366;color:#fff;padding:14px 24px;display:flex;justify-content:space-between;align-items:center}
header a{color:#fff;background:#c0392b;padding:7px 14px;border-radius:6px;text-decoration:none;font-size:.9rem}
main{max-width:1000px;margin:24px auto;padding:0 16px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:24px}
.card{background:#fff;border-radius:10px;padding:16px;box-shadow:0 1px 4px #0002}.card b{font-size:1.8rem;display:block;color:#002366}
table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 4px #0002}
th,td{padding:9px 12px;text-align:left;border-bottom:1px solid #eee;font-size:.9rem}th{background:#002366;color:#fff}
.wrap{overflow-x:auto}
</style></head><body>
<header><strong>PCA - Viewer / Auditor</strong><span><?= e($admin['name']) ?> &nbsp; <a href="admin_logout">Logout</a></span></header>
<main>
  <h2>Overview <small style="font-weight:normal;color:#666">(read-only, no personal data)</small></h2>
  <div class="cards">
    <div class="card"><b><?= (int) $total ?></b>Total complaints</div>
    <?php foreach ($byStatus as $s): ?><div class="card"><b><?= (int) $s['c'] ?></b><?= e($s['Status']) ?></div><?php endforeach; ?>
  </div>
  <h3>By complaint type</h3>
  <div class="wrap"><table><tr><th>Type</th><th>Total</th></tr>
  <?php foreach ($byType as $t): ?><tr><td><?= e($t['t']) ?></td><td><?= (int) $t['c'] ?></td></tr><?php endforeach; ?></table></div>
  <h3>Latest 200 cases</h3>
  <div class="wrap"><table><tr><th>GCR</th><th>Type</th><th>Status</th><th>Region</th><th>Date</th></tr>
  <?php foreach ($rows as $x): ?><tr><td><?= e($x['g']) ?></td><td><?= e($x['t']) ?></td><td><?= e($x['s']) ?></td><td><?= e($x['rg']) ?></td><td><?= e($x['d']) ?></td></tr><?php endforeach; ?></table></div>
</main></body></html>
