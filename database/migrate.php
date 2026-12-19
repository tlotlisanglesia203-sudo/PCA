<?php
/**
 * database/migrate.php  -  run from the command line:   php database/migrate.php
 * Upgrades an EXISTING database to what the hardened code expects. Idempotent; only adds.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../private/db.php';
$db = pca_db();
$name = (string) pca_cfg('db_name', 'policedb');

function col_exists(mysqli $db, string $schema, string $t, string $c): bool {
    $s = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->bind_param('sss', $schema, $t, $c); $s->execute();
    return $s->get_result()->num_rows > 0;
}
function tbl_exists(mysqli $db, string $schema, string $t): bool {
    $s = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $s->bind_param('ss', $schema, $t); $s->execute();
    return $s->get_result()->num_rows > 0;
}
function run(mysqli $db, string $sql, string $label): void {
    if ($db->query($sql)) { echo "  ok   $label\n"; } else { echo "  FAIL $label: {$db->error}\n"; }
}

$adds = [
  ['complaints', 'user_id', 'ALTER TABLE complaints ADD COLUMN user_id INT NULL DEFAULT NULL'],
  ['complaints', 'Contact Type', "ALTER TABLE complaints ADD COLUMN `Contact Type` VARCHAR(20) NOT NULL DEFAULT 'phone'"],
  ['complaints', 'ID Type', "ALTER TABLE complaints ADD COLUMN `ID Type` VARCHAR(20) NOT NULL DEFAULT 'national_id'"],
  ['complaints', 'Assigned To', 'ALTER TABLE complaints ADD COLUMN `Assigned To` VARCHAR(150) NULL'],
  ['complaints', 'update_log', 'ALTER TABLE complaints ADD COLUMN update_log TEXT NULL'],
  ['complaints', 'Reviewer_Note', 'ALTER TABLE complaints ADD COLUMN Reviewer_Note TEXT NULL'],
  ['complaints', 'expected_completion', 'ALTER TABLE complaints ADD COLUMN expected_completion DATE NULL'],
  ['complaints', 'submitted_date', 'ALTER TABLE complaints ADD COLUMN submitted_date DATETIME NULL'],
  ['complaints', 'Oath Accepted', 'ALTER TABLE complaints ADD COLUMN `Oath Accepted` TINYINT(1) NOT NULL DEFAULT 0'],
  ['investigation_reports', 'created_by_admin_id', 'ALTER TABLE investigation_reports ADD COLUMN created_by_admin_id INT NULL'],
  ['users', 'status', "ALTER TABLE users ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'"],
  ['users', 'failed_login_attempts', 'ALTER TABLE users ADD COLUMN failed_login_attempts INT NOT NULL DEFAULT 0'],
  ['users', 'lockout_until', 'ALTER TABLE users ADD COLUMN lockout_until DATETIME NULL'],
  ['admins', 'failed_login_attempts', 'ALTER TABLE admins ADD COLUMN failed_login_attempts INT NOT NULL DEFAULT 0'],
  ['admins', 'lockout_until', 'ALTER TABLE admins ADD COLUMN lockout_until DATETIME NULL'],
];
echo "Columns:\n";
foreach ($adds as [$t, $c, $sql]) {
    if (!tbl_exists($db, $name, $t)) { echo "  skip $t (table missing - import schema.sql first)\n"; continue; }
    if (col_exists($db, $name, $t, $c)) { echo "  have $t.$c\n"; continue; }
    run($db, $sql, "add $t.$c");
}
if (tbl_exists($db, $name, 'rate_limits') === false) {
    run($db, 'CREATE TABLE rate_limits (id BIGINT AUTO_INCREMENT PRIMARY KEY, bucket VARCHAR(60) NOT NULL, ip VARCHAR(45) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_rl (bucket, ip, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', 'create rate_limits');
}
// Column name case matters for how PHP reads rows: the code reads `Next of Kin Name` (lower-case "of").
$cs = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='" . $db->real_escape_string($name) . "' AND TABLE_NAME='complaints' AND COLUMN_NAME = 'Next Of Kin Name' COLLATE utf8mb4_bin");
if ($cs && $cs->num_rows === 1) { run($db, "ALTER TABLE complaints CHANGE `Next Of Kin Name` `Next of Kin Name` VARCHAR(150) NULL", 'rename column to `Next of Kin Name`'); }
echo "Data tidy-up:\n";
run($db, "UPDATE complaints SET `Type of Complaint` = TRIM(`Type of Complaint`) WHERE `Type of Complaint` <> TRIM(`Type of Complaint`)", 'trim complaint types');
run($db, "UPDATE complaints SET `Type of Complaint`='Assault-GBH and Common' WHERE LOWER(`Type of Complaint`)='assault-gbh and common' AND `Type of Complaint` <> 'Assault-GBH and Common'", 'normalise assault type');
run($db, "UPDATE users SET id_number = NULL WHERE id_number = ''", "blank ID numbers -> NULL (unique index)");
run($db, "UPDATE admins SET role='super_admin' WHERE LOWER(REPLACE(REPLACE(role,'_',''),'-',''))='superadmin' AND role <> 'super_admin'", 'canonical super_admin role');
echo "\nDone. Existing accounts keep their passwords. Change any default/test passwords now.\n";
