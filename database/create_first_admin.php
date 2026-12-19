<?php
/**
 * database/create_first_admin.php  -  run ONCE from the command line:   php database/create_first_admin.php
 * Creates the first super admin with a password YOU type (nothing is hard-coded).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../private/db.php';
$db = pca_db();

function ask(string $q, bool $hidden = false): string {
    echo $q;
    if ($hidden && DIRECTORY_SEPARATOR === '/') { system('stty -echo'); }
    $v = trim((string) fgets(STDIN));
    if ($hidden && DIRECTORY_SEPARATOR === '/') { system('stty echo'); echo "\n"; }
    return $v;
}
$fullname = ask('Full name: ');
$username = ask('Username (letters/digits . _ -): ');
$email    = strtolower(ask('Email: '));
$pw       = ask('Password (8+ chars, upper, lower, digit, symbol): ', true);
if ($fullname === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) || !pca_valid_email($email) || !pca_password_ok($pw)) {
    fwrite(STDERR, "Invalid input - nothing created.\n"); exit(1);
}
$hash = password_hash($pw, PASSWORD_DEFAULT);
$stmt = $db->prepare("INSERT INTO admins (fullname, username, email, role, password, must_change_password, email_verified_at) VALUES (?, ?, ?, 'super_admin', ?, 0, NOW())");
$stmt->bind_param('ssss', $fullname, $username, $email, $hash);
if ($stmt->execute()) { echo "Super admin '$username' created. Log in at /admin_login\n"; }
else { fwrite(STDERR, "Failed: {$stmt->error}\n"); exit(1); }
