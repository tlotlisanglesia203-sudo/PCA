<?php
/**
 * reviewer_dashboard.php - read-only overview for Case Reviewers (and super admins).
 * Real counts (the old version showed hard-coded numbers) and evidence links go through
 * the authenticated show_image endpoint instead of a non-existent uploads/ folder.
 */
require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin([PCA_ROLE_REVIEWER, PCA_ROLE_SUPER]);
require_once __DIR__ . '/../private/db.php';

$reviewerName = $admin['name'];
$initials = strtoupper(mb_substr($reviewerName, 0, 1));

$cnt = function (string $where) use ($conn): int {
    return (int) $conn->query("SELECT COUNT(*) c FROM complaints WHERE $where")->fetch_assoc()['c'];
};
$totalComplaints    = $cnt('1=1');
$openCases          = $cnt("LOWER(TRIM(Status)) IN ('under investigation','assigned')");
$closedCases        = $cnt("LOWER(TRIM(Status)) IN ('resolved','complete','completed','closed')");
$pendingAssignments = $cnt("LOWER(TRIM(Status)) = 'pending'");

$complaints = [];
$res = $conn->query("SELECT id, `GCR Number` AS case_no, `Full Name` AS complainant, Status, `Assigned To` AS assigned_to,
                            COALESCE(submitted_date, `DATE`) AS date, (Evidence IS NOT NULL) AS has_evidence, Reviewer_Note AS reviewer_notes
                     FROM complaints ORDER BY id DESC LIMIT 1000");
while ($row = $res->fetch_assoc()) { $complaints[] = $row; }
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reviewer Dashboard - PCA</title>
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
    body { display: flex; background: #f4f6f9; min-height: 100vh; }

    .sidebar {
      width: 250px; background: #001f3f; color: white; display: flex; flex-direction: column; justify-content: space-between;
      padding: 20px; position: fixed; top: 0; bottom: 0;
    }
    .logo { text-align: center; font-size: 1.4rem; font-weight: bold; margin-bottom: 20px; }
    .logo img { width: 80px; }
    .sidebar-footer {
      text-align: center; padding-top: 15px; border-top: 1px solid #003366;
    }
    .sidebar-footer .circle-initial {
      background: white; color: #001f3f; width: 50px; height: 50px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center; margin: 10px auto; font-size: 20px; font-weight: bold;
    }
    .sidebar-footer p { font-size: 0.85rem; margin: 0; color: #ccc; }
    .logout-btn { margin-top: 10px; display: inline-block; color: white; background: #c0392b; padding: 8px 12px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; }
    .main-content { margin-left: 250px; padding: 30px 40px; width: 100%; }

    .cards {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; margin-bottom: 30px;
    }
    .card {
      background: #0074D9; color: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }
    .card h2 { font-size: 2rem; }
    .card p { margin-top: 5px; font-weight: bold; }

    table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
    th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
    th { background-color: #001f3f; color: white; }
    tr:hover { background-color: #f1f1f1; }

    .btn {
      padding: 6px 10px; background: #0074D9; color: white; border: none; border-radius: 4px;
      cursor: pointer; font-size: 0.8rem;
    }
    .btn:hover { background: #005fa3; }
  </style>
</head>
<body>
  <div class="sidebar">
    <div>
      <div class="logo">
        <img src="assets/PCA%20logo.webp" alt="PCA Logo" style="max-width:120px" />
        <div>PCA Reviewer</div>
      </div>
    </div>
    <div class="sidebar-footer">
      <div class="circle-initial"><?php echo $initials; ?></div>
      <p><?php echo pca_h($reviewerName); ?></p>
      <a class="logout-btn" href="admin_logout">Logout</a>
    </div>
  </div>

  <div class="main-content">
    <h2>Welcome, <?php echo pca_h($reviewerName); ?></h2>

    <div class="cards">
      <div class="card"><h2><?php echo $totalComplaints; ?></h2><p>Total Complaints</p></div>
      <div class="card"><h2><?php echo $openCases; ?></h2><p>Open Cases</p></div>
      <div class="card"><h2><?php echo $closedCases; ?></h2><p>Closed Cases</p></div>
      <div class="card"><h2><?php echo $pendingAssignments; ?></h2><p>Pending Assignments</p></div>
    </div>

    <h3>Complaints Table</h3>
    <table id="complaintsTable">
      <thead>
        <tr>
          <th>Case No</th>
          <th>Complainant</th>
          <th>Status</th>
          <th>Assigned To</th>
          <th>Date</th>
          <th>Evidence</th>
          <th>Reviewer Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($complaints as $c): ?>
          <tr>
            <td><?php echo pca_h((string) $c['case_no']); ?></td>
            <td><?php echo pca_h((string) $c['complainant']); ?></td>
            <td><?php echo pca_h((string) $c['Status']); ?></td>
            <td><?php echo pca_h((string) $c['assigned_to']); ?></td>
            <td><?php echo pca_h((string) $c['date']); ?></td>
            <td>
              <?php if (!empty($c['has_evidence'])): ?>
                <a href="show_image?id=<?= (int) $c['id'] ?>&amp;type=evidence">Download</a>
              <?php else: ?>
                N/A
              <?php endif; ?>
            </td>
            <td><?php echo pca_h((string) $c['reviewer_notes']); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script>
    $(document).ready(function() {
      $('#complaintsTable').DataTable({
        "pageLength": 5
      });
    });
  </script>
</body>
</html>
