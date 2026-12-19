<?php
/**
 * track
 * Lets a logged-in public user view the status of complaints they filed.
 * Each complaint card now also shows whether evidence is on file, and if
 * not, offers an upload form (handled by upload_evidence) so a user
 * who couldn't attach evidence on the original complaint_form
 * submission can still add it afterwards.
 * Uses assets/pca-forms.css (shared with complaint_form, registration,
 * login) for consistent styling.
 * Access: public, requires PCA_PUBLIC session.
 */

/* --- Public Session --- */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_force_https();

/* --- Language Handling --- */
if (isset($_GET['lang'])) {
    $_SESSION['lang'] = $_GET['lang'] === 'st' ? 'st' : 'en';
}
$lang = $_SESSION['lang'] ?? 'en';

/* --- Translation Dictionary --- */
$tr = [
    'en' => [
        'welcome' => 'Welcome',
        'logout' => 'Logout',
        'title' => 'Your Complaint Submissions',
        'no_complaints' => 'Once you file a complaint, you\'ll be able to track its progress and add evidence right here.',
        'gcr' => 'GCR Number',
        'date' => 'Date Filed',
        'type' => 'Type',
        'status' => 'Status',
        'quick_links' => 'Quick Links',
        'about_us' => 'About Us',
        'contact' => 'Contact',
        'privacy' => 'Privacy Policy',
        'faqs' => 'FAQs',
        'follow_us' => 'Follow Us',
        'footer_text' => 'Managing police complaints transparently and efficiently across Lesotho.',
        'evidence_missing' => "No evidence on file yet.",
        'evidence_on_file' => "Evidence submitted.",
        'upload_evidence_btn' => 'Upload Supporting Evidence',
        'upload_more_evidence_btn' => 'Add More Evidence',
        'choose_file' => 'Choose file',
        'file_a_complaint_btn' => 'File a New Complaint',
    ],
    'st' => [
        'welcome' => 'Rea u amohela',
        'logout' => 'Tsoa',
        'title' => 'Litletlebo tsa hao',
        'no_complaints' => 'Ha u qeta ho tlatsa tletlebo, u tla khona ho latela tsoelo-pele ea eona le ho kenya bopaki mona.',
        'gcr' => 'Nomoro ea GCR',
        'date' => 'Letsatsi la Ho Tlaleha',
        'type' => 'Mofuta',
        'status' => 'Boemo',
        'quick_links' => 'Likhokahanyo tse Potlakileng',
        'about_us' => 'Ka Rona',
        'contact' => 'Re letstse',
        'privacy' => 'Leano la Lekunutu',
        'faqs' => 'Lipotso tse Botsoang Hangata',
        'follow_us' => 'Re Latelle',
        'footer_text' => 'Re sebetsana ka ponaletso le katleho litletlebo tsa sepolesa ho phatlalla le Lesotho.',
        'evidence_missing' => 'Ha ho na bopaki bo hlahisitsoeng.',
        'evidence_on_file' => 'Bopaki bo hlahisitsoe.',
        'upload_evidence_btn' => 'Kenya Bopaki',
        'upload_more_evidence_btn' => 'Kenya Bopaki bo Ling',
        'choose_file' => 'Khetha faele',
        'file_a_complaint_btn' => 'Tlatsa Tletlebo e Ncha',
    ]
];

function __($key) {
    global $tr, $lang;
    return $tr[$lang][$key] ?? $key;
}

/* --- Access Control --- */
$user = require_user();
$role = $_SESSION['role'] ?? 'complainant';
$complaints = [];

/* --- Database Connection --- */
require_once __DIR__ . '/../private/db.php';
$id_number = $user['id_number'] ?? '';
$user_id = $user['id'] ?? 0;

/* --- Fetch Complaints ---
 * Matches by the account's user_id (set on any complaint filed while
 * logged in). NOT by ID Number: ID numbers are typed in by the user and never
 * verified, so matching on them would let anyone read another person's complaints.
 * The query is built from the columns that actually exist in the
 * `complaints` table, so a missing optional column (e.g. update_log,
 * expected_completion, user_id) no longer crashes the page. */
$have = [];
$colRes = $conn->query("SHOW COLUMNS FROM `complaints`");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) { $have[strtolower($c['Field'])] = true; }
}
$hasCol = function ($name) use ($have) { return isset($have[strtolower($name)]); };

$evTable = $conn->query("SHOW TABLES LIKE 'complaint_evidence'");
$hasEvTable = $evTable && $evTable->num_rows > 0;

$sel = ["c.id AS ComplaintId"];
foreach (['GCR Number', 'submitted_date', 'Type of Complaint', 'Status'] as $col) {
    $sel[] = $hasCol($col) ? "c.`$col`" : "NULL AS `$col`";
}
$sel[] = $hasCol('Resolution')          ? "c.`Resolution`"                  : "NULL AS `Resolution`";
$sel[] = $hasCol('Assigned to')         ? "c.`Assigned to` AS Investigator" : "NULL AS Investigator";
$sel[] = $hasCol('expected_completion') ? "c.expected_completion AS `expected_completion`" : "NULL AS `expected_completion`";
$sel[] = $hasCol('update_log')          ? "c.update_log AS `Progress Updates`" : "NULL AS `Progress Updates`";
$sel[] = $hasCol('Evidence')            ? "(c.Evidence IS NOT NULL) AS HasEvidence" : "0 AS HasEvidence";
$sel[] = $hasEvTable
    ? "(SELECT COUNT(*) FROM complaint_evidence ce WHERE ce.complaint_id = c.id) AS ExtraEvidenceCount"
    : "0 AS ExtraEvidenceCount";

$where = [];
$types = '';
$params = [];
if ($hasCol('user_id')) {
    $where[] = "c.user_id = ?";
    $types  .= 'i';
    $params[] = $user_id;
}
$order = $hasCol('submitted_date') ? "ORDER BY c.`submitted_date` DESC" : "ORDER BY c.id DESC";

if (!$where) {
    error_log("track: complaints table has no user_id column - import database/schema.sql");
    pca_die(500, 'This page is not available right now.');
}

$sql = "SELECT " . implode(", ", $sel) . " FROM complaints c WHERE " . implode(" AND ", $where) . " $order";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("track: query failed to prepare: " . $conn->error . " | SQL: " . $sql);
    die("Could not load your complaints right now. Please try again later.");
}
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    // Filter internal logs for complainants
    if ($role === 'complainant' && !empty($row['Progress Updates'])) {
        $lines = explode("\n", $row['Progress Updates']);
        $public_lines = [];
        foreach ($lines as $line) {
            $line = trim($line);
            // Skip internal updates
            if (!preg_match('/^(Investigator|Super Admin|Reviewer):/i', $line) && $line !== '') {
                $public_lines[] = $line;
            }
        }
        $row['Progress Updates'] = !empty($public_lines) ? implode("\n", $public_lines) : null;
    }
    $complaints[] = $row;
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title><?= __('title') ?></title>
<link rel="stylesheet" href="assets/pca-forms.css">
<style>
body { background: var(--light-bg); margin: 0; padding: 0; }
.user-bar { background-color: white; color: var(--primary); padding: 16px 25px; font-size: 1.1rem; box-shadow: var(--shadow); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; position: relative; }
.user-bar .user-bar-left { display:flex; align-items:center; gap:14px; }
.user-bar .user-bar-left img { height:42px; width:auto; border-radius:8px; }
.user-bar span { font-weight: bold; }
.user-bar a.logout-link { color: var(--primary); background:#fff; border:1.5px solid var(--primary); border-radius: 999px; padding:6px 16px; text-decoration:none; font-size: 0.9rem; font-weight:700; transition: background .15s ease, transform .15s ease; }
.user-bar a.logout-link:hover { background:#eef2f9; transform: translateY(-1px); }

.user-bar-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.user-bar-toggle {
  display: none;
  background: none;
  border: 1.5px solid var(--primary);
  border-radius: 8px;
  cursor: pointer;
  padding: 8px 10px;
}
.user-bar-toggle span {
  display: block;
  width: 22px;
  height: 2.5px;
  margin: 4px 0;
  background: var(--primary);
  border-radius: 2px;
  transition: transform 0.25s ease, opacity 0.25s ease;
}
.user-bar-toggle.open span:nth-child(1) { transform: translateY(6.5px) rotate(45deg); }
.user-bar-toggle.open span:nth-child(2) { opacity: 0; }
.user-bar-toggle.open span:nth-child(3) { transform: translateY(-6.5px) rotate(-45deg); }

@media (max-width: 640px) {
  .user-bar-toggle { display: block; }
  .user-bar-actions {
    display: none;
    width: 100%;
    flex-direction: column;
    align-items: stretch !important;
    gap: 10px;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid var(--border);
  }
  .user-bar-actions.open { display: flex; }

  .user-bar-actions .btn-primary {
    width: 100%;
    box-sizing: border-box;
    padding: 13px 18px !important;
    font-size: 1rem !important;
    text-align: center;
  }
  .user-bar-actions .lang-switcher {
    width: 100%;
    box-sizing: border-box;
    justify-content: center;
    background: #f5f7fb;
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 12px 18px;
  }
  .user-bar-actions .logout-link {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 18px;
    text-align: center;
  }
}
h2 { text-align: center; color: var(--primary); margin-top: 30px; }
.progress-box { background: #f4f7fb; padding: 16px; margin-top: 15px; border-radius: var(--radius-sm); }
.progress-box ul { padding-left: 20px; list-style: none; }
.progress-box li { background: #eef2f7; margin: 5px 0; padding: 8px 10px; border-radius: 6px; }
footer { background: var(--primary); color: white; text-align: left; padding: 40px 20px; margin-top: 40px; }
.footer-container { display: flex; flex-wrap: wrap; justify-content: space-around; align-items: flex-start; gap: 40px; max-width: 1200px; margin: 0 auto; }
.footer-section { flex: 1 1 250px; }
.footer-section h4 { font-size: 1rem; margin-bottom: 10px; color: var(--accent); }
.footer-section ul { list-style: none; padding: 0; }
.footer-section ul li { margin-bottom: 8px; }
.footer-section ul li a, .footer-section a { color: #ccc; text-decoration: none; font-size: 0.9rem; }
.footer-section ul li a:hover, .footer-section a:hover { text-decoration: underline; color: #fff; }
.footer-logo { height: 50px; margin-bottom: 10px; }
.footer-bottom { text-align: center; font-size: 0.8rem; padding: 15px; color: #ccc; border-top: 1px solid #334; margin-top: 20px; }

/* Complaint Cards */
.complaint-card { background-color: #fff; padding: 30px; border-radius: var(--radius); box-shadow: var(--shadow); margin: 0 auto 20px; max-width: 800px; position: relative; transition: box-shadow .2s ease; }
.complaint-card:hover { box-shadow: var(--shadow-lg); }
.complaint-header { display:flex; justify-content:space-between; align-items:center; }
.complaint-header h3 { margin:0; font-size:1.3rem; color: var(--primary); }
.status-badge { padding:6px 14px; color:#fff; font-weight:700; border-radius:999px; font-size:0.85rem; letter-spacing:.2px; }
.status-badge.status-pending { background:#e6a400; }
.status-badge.status-complete { background: var(--success); }
.status-badge.status-dismissed { background: var(--danger); }
.status-badge.status-other { background: var(--primary); }
.complaint-details { margin-top:20px; display:grid; grid-template-columns:1fr 1fr; gap:6px 24px; }
.complaint-details p { margin:6px 0; font-size:1rem; }
@media (max-width: 480px) { .complaint-details { grid-template-columns: 1fr; } }
.progress-footer { margin-top:20px; font-size:0.9rem; color:#555; }
.evidence-box { margin-top:15px; padding-top:15px; border-top:1px dashed var(--border); }
.evidence-box form button[type="submit"] { padding: 10px 20px; }

/* Empty state */
.empty-state-card {
  background:#fff;
  max-width: 480px;
  margin: 50px auto 60px;
  padding: 50px 40px;
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  text-align: center;
}
.empty-state-card .empty-icon {
  width: 72px;
  height: 72px;
  margin: 0 auto 20px;
  border-radius: 50%;
  background: #eef4ff;
  display: flex;
  align-items: center;
  justify-content: center;
}
.empty-state-card .empty-icon svg { width: 34px; height: 34px; }
.empty-state-card h3 { color: var(--primary); margin: 0 0 10px; font-size: 1.3rem; }
.empty-state-card p { color: #6b7280; margin: 0 0 24px; font-size: 0.95rem; }
</style>
</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<div class="user-bar">
  <div class="user-bar-left">
    <a href="./"><img src="assets/PCA logo.webp" alt="PCA Logo"></a>
    <span><?= __('welcome') ?>, <?= pca_h($user['full_name']) ?></span>
  </div>

  <button type="button" class="user-bar-toggle" id="userBarToggle" aria-label="Toggle menu" aria-expanded="false">
    <span></span><span></span><span></span>
  </button>

  <div class="user-bar-actions" id="userBarActions">
    <a href="complaint_form?lang=<?= $lang ?>" class="btn-primary" style="text-decoration:none; padding:8px 18px; font-size:0.9rem;"><?= __('file_a_complaint_btn') ?></a>
    <?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?>
    <a class="logout-link" href="logout?lang=<?= $lang ?>"><?= __('logout') ?></a>
  </div>
</div>

<script>
(function () {
  var toggle = document.getElementById('userBarToggle');
  var actions = document.getElementById('userBarActions');
  if (!toggle || !actions) return;
  toggle.addEventListener('click', function () {
    var isOpen = actions.classList.toggle('open');
    toggle.classList.toggle('open', isOpen);
    toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  });
})();
</script>

<h2><?= __('title') ?></h2>

<?php if (!empty($_SESSION['evidence_upload_success'])): ?>
  <p style="text-align:center; font-weight:bold; color:#155724; background:#d4edda; max-width:700px; margin:10px auto; padding:10px; border-radius:6px;">
    <?= pca_h($_SESSION['evidence_upload_success']) ?>
  </p>
  <?php unset($_SESSION['evidence_upload_success']); ?>
<?php endif; ?>
<?php if (!empty($_SESSION['evidence_upload_error'])): ?>
  <p style="text-align:center; font-weight:bold; color:#721c24; background:#f8d7da; max-width:700px; margin:10px auto; padding:10px; border-radius:6px;">
    <?= pca_h($_SESSION['evidence_upload_error']) ?>
  </p>
  <?php unset($_SESSION['evidence_upload_error']); ?>
<?php endif; ?>

<?php if (count($complaints) === 0): ?>
  <div class="empty-state-card">
    <div class="empty-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="#002366" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 2h6a1 1 0 0 1 1 1v1H8V3a1 1 0 0 1 1-1Z"></path>
        <path d="M8 4h8v2H8V4Z"></path>
        <rect x="5" y="6" width="14" height="15" rx="2"></rect>
        <path d="M9 12h6M9 16h6"></path>
      </svg>
    </div>
    <h3><?= $lang === 'en' ? "You haven't filed any complaints yet" : 'Ha ho na tletlebo eo u e tlatsitseng' ?></h3>
    <p><?= __('no_complaints') ?></p>
    <a href="complaint_form?lang=<?= $lang ?>" class="btn-primary" style="text-decoration:none; display:inline-block;"><?= __('file_a_complaint_btn') ?></a>
  </div>
<?php else: ?>
  <?php foreach ($complaints as $complaint): ?>
    <div class="complaint-card">
      <div class="complaint-header">
        <h3>Complaint #<?= pca_h($complaint['GCR Number']) ?></h3>
       <?php
// Normalize and rename status for the public
$status = strtolower(trim($complaint['Status']));
switch ($status) {
    case 'resolved':
        $label = 'Complete';
        $badgeClass = 'status-complete';
        break;
    case 'dismissed':
        $label = 'Dismissed';
        $badgeClass = 'status-dismissed';
        break;
    case 'pending':
        $label = 'Pending';
        $badgeClass = 'status-pending';
        break;
    default:
        $label = ucfirst($status);
        $badgeClass = 'status-other';
}
?>
<span class="status-badge <?= $badgeClass ?>"><?= pca_h($label) ?></span>

      </div>

      <div class="complaint-details">
        <p><strong>Type:</strong> <?= pca_h($complaint['Type of Complaint']) ?></p>
        <p><strong>Date Submitted:</strong> <?= pca_h($complaint['submitted_date']) ?></p>
        <p><strong>Investigator:</strong> <?= pca_h($complaint['Investigator']) ?></p>
        <p><strong>Expected Completion:</strong> <?= pca_h($complaint['expected_completion']) ?></p>
      </div>

      <div class="progress-box">
        <p><strong>Progress:</strong> <?= pca_h($complaint['Resolution']) ?></p>
        <?php if (!empty($complaint['Progress Updates'])): ?>
          <ul class="progress-updates">
            <?php
            $updates = explode("\n", $complaint['Progress Updates']);
            foreach ($updates as $update):
                $update = trim($update);
                if ($update !== ''): ?>
                  <li><?= pca_h($update) ?></li>
            <?php
                endif;
            endforeach;
            ?>
          </ul>
        <?php else: ?>
          <p style="color:#777; font-style:italic;">No updates available yet.</p>
        <?php endif; ?>
      </div>

      <div class="evidence-box">
        <?php
          $extraCount = (int) $complaint['ExtraEvidenceCount'];
          $totalEvidence = ($complaint['HasEvidence'] ? 1 : 0) + $extraCount;
        ?>
        <?php if ($totalEvidence > 0): ?>
          <p style="color:#155724; font-weight:bold;">
            ✅ <?= __('evidence_on_file') ?>
            <?php if ($totalEvidence > 1): ?>
              (<?= $totalEvidence ?> <?= $lang === 'en' ? 'files' : 'lifaele' ?>)
            <?php endif; ?>
          </p>
        <?php else: ?>
          <p style="color:#856404; font-weight:bold;">⚠️ <?= __('evidence_missing') ?></p>
        <?php endif; ?>
        <form method="POST" action="upload_evidence" enctype="multipart/form-data" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:8px;">
          <?= csrf_field() ?>
          <input type="hidden" name="complaint_id" value="<?= (int) $complaint['ComplaintId'] ?>">
          <input type="hidden" name="gcr" value="<?= pca_h($complaint['GCR Number']) ?>">
          <input type="file" name="evidence" required
                 accept=".pdf,application/pdf,image/*,video/*,audio/*,.doc,.docx,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,.txt,text/plain,.zip,application/zip">
          <button type="submit"><?= $totalEvidence > 0 ? __('upload_more_evidence_btn') : __('upload_evidence_btn') ?></button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- Footer -->
<footer>
  <div class="footer-container">
    <div class="footer-section">
      <img src="assets/PCA logo.webp" alt="PCA Logo" class="footer-logo" />
      <p><strong>PCA System</strong></p>
      <p><?= __('footer_text') ?></p>
      <a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a>
    </div>

    <div class="footer-section">
      <h4><?= __('quick_links') ?></h4>
      <ul>
        <li><a href="./?lang=<?= $lang ?>#about"><?= __('about_us') ?></a></li>
        <li><a href="./?lang=<?= $lang ?>#contact"><?= __('contact') ?></a></li>
        <li><a href="./?lang=<?= $lang ?>#privacy"><?= __('privacy') ?></a></li>
        <li><a href="./?lang=<?= $lang ?>#faq"><?= __('faqs') ?></a></li>
      </ul>
    </div>

    <div class="footer-section">
      <h4><?= __('follow_us') ?></h4>
      <a href="https://web.facebook.com/profile.php?id=61565181047044"
         target="_blank" rel="noopener noreferrer"
         style="display:inline-flex; align-items:center; text-decoration:none; color:inherit;">
        <img src="assets/facebook.png" style="height:30px; margin-right:10px;">
        Facebook Page
      </a>
    </div>
  </div>

  <div class="footer-bottom">
    © <?= date("Y") ?> Police Complaints Authority Lesotho. All Rights Reserved.
  </div>
</footer>

</body>
</html>
