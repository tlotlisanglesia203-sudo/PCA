<?php
/**
 * private/bootstrap.php
 * ------------------------------------------------------------------
 * Loaded at the top of every public page:
 *     require_once __DIR__ . '/../private/bootstrap.php';
 *
 * Provides: config, hardened sessions, HTTPS + security headers, CSRF,
 * role guards, login lockout + IP rate limiting, upload validation,
 * audit log, and small output helpers.
 *
 * This file sits OUTSIDE public_html so it can never be downloaded.
 */

if (defined('PCA_BOOTSTRAPPED')) { return; }
define('PCA_BOOTSTRAPPED', true);

/* ═════════════ Config ═════════════ */
$GLOBALS['PCA_CFG'] = is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [];

function pca_cfg(string $key, $default = null)
{
    $env = getenv('PCA_' . strtoupper($key));
    if ($env !== false && $env !== '') { return $env; }
    return $GLOBALS['PCA_CFG'][$key] ?? $default;
}

function pca_is_prod(): bool { return pca_cfg('env', 'production') !== 'development'; }

/* ═════════════ Errors: never show them to visitors ═════════════ */
ini_set('display_errors', pca_is_prod() ? '0' : '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_OFF);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Africa/Maseru');

/* ═════════════ Small helpers ═════════════ */
function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Null-safe htmlspecialchars (PHP 8.1+ deprecates null arguments). */
function pca_h($v, int $flags = ENT_QUOTES | ENT_SUBSTITUTE, ?string $enc = 'UTF-8', bool $double = true): string
{
    return htmlspecialchars((string) $v, $flags, $enc, $double);
}

function pca_redirect(string $path): void
{
    header('Location: ' . $path);
    exit();
}

function pca_die(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . $code . '</title><body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 20px;color:#222">'
       . '<h2>' . e($msg) . '</h2><p><a href="./">&larr; Back to home</a></p></body>';
    exit();
}

function pca_client_ip(): string
{
    $hdr = pca_cfg('client_ip_header');
    if ($hdr && !empty($_SERVER[$hdr])) {
        $ip = trim(explode(',', $_SERVER[$hdr])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) { return $ip; }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/* ═════════════ HTTPS, host, URLs ═════════════ */
function pca_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function pca_host_is_local(): bool
{
    $h = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    return in_array($h, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
}

/** Base URL for links sent by e-mail. Taken from config, NEVER from the Host header in production. */
function app_url(): string
{
    $cfg = rtrim((string) pca_cfg('app_url', ''), '/');
    if ($cfg !== '') { return $cfg; }
    if (pca_is_prod()) {
        error_log('PCA: app_url is not set in private/config.php - refusing to build links from the Host header.');
        pca_die(500, 'Site is not configured yet.');
    }
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) { $host = 'localhost'; }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return (pca_is_https() ? 'https://' : 'http://') . $host . $dir;
}

function pca_force_https(): void
{
    if (!pca_is_prod() || pca_host_is_local() || pca_is_https()) { return; }
    $base = pca_cfg('app_url', '');
    $host = $base !== '' ? parse_url($base, PHP_URL_HOST) : ($_SERVER['HTTP_HOST'] ?? '');
    if (!$host || !preg_match('/^[A-Za-z0-9.\-]+$/', $host)) { pca_die(400, 'Bad request.'); }
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit();
}

/* ═════════════ Security headers ═════════════ */
function pca_send_headers(): void
{
    if (headers_sent()) { return; }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com https://cdn.datatables.net; "
        . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://cdn.datatables.net https://fonts.googleapis.com; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
        . "img-src 'self' data: blob: https:; connect-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (pca_is_https() && pca_is_prod()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
pca_send_headers();

function pca_nocache(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/* ═════════════ Sessions ═════════════ */
function pca_session_start(string $name): void
{
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => pca_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Fully destroy the current session AND its cookie. */
function pca_session_destroy(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) { return; }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Call right after a successful login (prevents session fixation). */
function pca_session_login_rotate(): void
{
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ═════════════ Database handle ═════════════ */
function pca_db(): mysqli
{
    global $conn;
    if (!isset($conn) || !($conn instanceof mysqli)) {
        require __DIR__ . '/db.php';
    }
    return $conn;
}

/* ═════════════ CSRF ═════════════ */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Put inside <head> of pages that use fetch()/AJAX POSTs: adds the token to every non-GET fetch automatically. */
function csrf_head(): string
{
    $t = json_encode(csrf_token());
    return '<meta name="csrf-token" content="' . e(csrf_token()) . '"><script>(function(){var t=' . $t . ',f=window.fetch;'
        . 'window.fetch=function(u,o){o=o||{};var m=String(o.method||"GET").toUpperCase();'
        . 'if(m!=="GET"&&m!=="HEAD"){var h=new Headers(o.headers||{});h.set("X-CSRF-Token",t);o.headers=h;}'
        . 'return f.call(this,u,o);};})();</script>';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !is_string($sent) || !hash_equals($_SESSION['csrf_token'], $sent)) {
        pca_die(403, 'Security check failed. Please go back, refresh the page and try again.');
    }
}

/** Require POST + valid CSRF token. */
function require_post_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { pca_die(405, 'Method not allowed.'); }
    csrf_verify();
}

/* ═════════════ Roles & staff guard ═════════════ */
const PCA_ROLE_SUPER = 'super_admin';
const PCA_ROLE_REVIEWER = 'reviewer';
const PCA_ROLE_INVESTIGATOR = 'investigator';
const PCA_ROLE_VIEWER = 'viewer';
const PCA_ROLES = [PCA_ROLE_SUPER, PCA_ROLE_REVIEWER, PCA_ROLE_INVESTIGATOR, PCA_ROLE_VIEWER];

/** Canonical role from whatever spelling is in the DB. Unknown -> '' (no access). */
function pca_norm_role($r): string
{
    $k = strtolower(preg_replace('/[^a-z]/i', '', (string) $r));
    if (in_array($k, ['superadmin', 'superadministrator'], true)) { return PCA_ROLE_SUPER; }
    if (in_array($k, ['reviewer', 'casereviewer'], true))          { return PCA_ROLE_REVIEWER; }
    if ($k === 'investigator')                                      { return PCA_ROLE_INVESTIGATOR; }
    if (in_array($k, ['viewer', 'viewerauditor', 'auditor'], true)) { return PCA_ROLE_VIEWER; }
    return '';
}

function pca_role_home(string $role): string
{
    return [
        PCA_ROLE_SUPER => 'superadmin',
        PCA_ROLE_REVIEWER => 'reviewer_dashboard',
        PCA_ROLE_INVESTIGATOR => 'investigator',
        PCA_ROLE_VIEWER => 'viewer_dashboard',
    ][$role] ?? 'admin_login';
}

/**
 * Guard for every staff page/endpoint. Starts the staff session, enforces the
 * inactivity + absolute timeout, re-checks the account still exists in the DB,
 * forces the first-login password change, and checks the role.
 * Returns ['id','username','name','role'].
 */
function require_admin(array $roles = []): array
{
    pca_session_start('PCA_OFFICE');
    pca_force_https();
    pca_nocache();

    if (empty($_SESSION['admin_id'])) { pca_redirect('admin_login'); }

    $now = time();
    if (($now - ($_SESSION['last_activity'] ?? 0)) > 20 * 60 || ($now - ($_SESSION['login_time'] ?? 0)) > 10 * 3600) {
        pca_session_destroy();
        pca_redirect('admin_login?timeout=1');
    }
    $_SESSION['last_activity'] = $now;

    $db = pca_db();
    $stmt = $db->prepare('SELECT username, fullname, role, must_change_password, email_verified_at FROM admins WHERE id = ?');
    $stmt->bind_param('i', $_SESSION['admin_id']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $role = $row ? pca_norm_role($row['role']) : '';
    if (!$row || $role === '' || empty($row['email_verified_at'])) {
        pca_session_destroy();
        pca_redirect('admin_login');
    }
    $_SESSION['role'] = $role;
    $_SESSION['username'] = $row['username'];
    $_SESSION['fullname'] = $row['fullname'] !== null && $row['fullname'] !== '' ? $row['fullname'] : $row['username'];

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ((int) $row['must_change_password'] === 1 && $script !== 'admin_change_password.php') {
        pca_redirect('admin_change_password');
    }
    if ($roles && !in_array($role, $roles, true)) {
        pca_die(403, 'You do not have permission to view this page.');
    }
    return ['id' => (int) $_SESSION['admin_id'], 'username' => $row['username'], 'name' => $_SESSION['fullname'], 'role' => $role];
}

/** Public (complainant) guard. */
function require_user(): array
{
    pca_session_start('PCA_PUBLIC');
    pca_force_https();
    pca_nocache();
    if (empty($_SESSION['user']['id'])) { pca_redirect('login'); }
    return $_SESSION['user'];
}

/** May this staff member touch this complaint? Investigators only on cases assigned to them. */
function pca_can_access_complaint(mysqli $db, array $admin, int $complaintId): bool
{
    if (in_array($admin['role'], [PCA_ROLE_SUPER, PCA_ROLE_REVIEWER], true)) { return true; }
    if ($admin['role'] !== PCA_ROLE_INVESTIGATOR) { return false; }
    $stmt = $db->prepare('SELECT 1 FROM complaints WHERE id = ? AND `Assigned To` = ?');
    $stmt->bind_param('is', $complaintId, $admin['name']);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows === 1;
    $stmt->close();
    return $ok;
}

/* ═════════════ Login lockout + IP rate limiting ═════════════ */
const PCA_LOCK_TABLES = ['users' => true, 'admins' => true];

function pca_check_lockout(mysqli $conn, string $table, string $col, string $identifier): bool
{
    if (!isset(PCA_LOCK_TABLES[$table]) || !in_array($col, ['email', 'username'], true)) { return false; }
    $stmt = $conn->prepare("SELECT lockout_until FROM `$table` WHERE `$col` = ?");
    $stmt->bind_param('s', $identifier);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && !empty($row['lockout_until']) && strtotime($row['lockout_until']) > time();
}

function pca_register_failed_attempt(mysqli $conn, string $table, string $col, string $identifier): void
{
    if (!isset(PCA_LOCK_TABLES[$table]) || !in_array($col, ['email', 'username'], true)) { return; }
    $stmt = $conn->prepare("SELECT id, failed_login_attempts FROM `$table` WHERE `$col` = ?");
    $stmt->bind_param('s', $identifier);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) { return; }
    $attempts = (int) $row['failed_login_attempts'] + 1;
    if ($attempts >= 5) {
        $until = date('Y-m-d H:i:s', time() + 15 * 60);
        $u = $conn->prepare("UPDATE `$table` SET failed_login_attempts = ?, lockout_until = ? WHERE id = ?");
        $u->bind_param('isi', $attempts, $until, $row['id']);
    } else {
        $u = $conn->prepare("UPDATE `$table` SET failed_login_attempts = ? WHERE id = ?");
        $u->bind_param('ii', $attempts, $row['id']);
    }
    $u->execute();
    $u->close();
}

function pca_reset_attempts(mysqli $conn, string $table, int $id): void
{
    if (!isset(PCA_LOCK_TABLES[$table])) { return; }
    $stmt = $conn->prepare("UPDATE `$table` SET failed_login_attempts = 0, lockout_until = NULL WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

/** Same message for "no such user", "wrong password" and "locked" so accounts can't be enumerated. */
function pca_burn_password_check(string $password): void
{
    // Equalises timing when the account does not exist.
    password_verify($password, '$2y$10$jo2xInsW88XYl4wOiDcBuugUeqcTdtPYtTgPWkzQUaFu9gGN7fk22');
}

function pca_rl_ensure(mysqli $db): void
{
    static $done = false;
    if ($done) { return; }
    $db->query('CREATE TABLE IF NOT EXISTS rate_limits (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        bucket VARCHAR(60) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_rl (bucket, ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    if (random_int(1, 100) === 1) { $db->query('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 2 DAY)'); }
    $done = true;
}

/** True if this IP already used up $max hits in the last $windowSec seconds for $bucket. */
function pca_rate_limited(mysqli $db, string $bucket, int $max, int $windowSec): bool
{
    pca_rl_ensure($db);
    $ip = pca_client_ip();
    $stmt = $db->prepare('SELECT COUNT(*) c FROM rate_limits WHERE bucket = ? AND ip = ? AND created_at >= (NOW() - INTERVAL ? SECOND)');
    $stmt->bind_param('ssi', $bucket, $ip, $windowSec);
    $stmt->execute();
    $c = (int) $stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c >= $max;
}

function pca_rate_hit(mysqli $db, string $bucket): void
{
    pca_rl_ensure($db);
    $ip = pca_client_ip();
    $stmt = $db->prepare('INSERT INTO rate_limits (bucket, ip) VALUES (?, ?)');
    $stmt->bind_param('ss', $bucket, $ip);
    $stmt->execute();
    $stmt->close();
}

/* ═════════════ Validation helpers ═════════════ */
function pca_password_ok(string $p): bool
{
    return strlen($p) >= 8 && strlen($p) <= 200
        && preg_match('/[A-Z]/', $p) && preg_match('/[a-z]/', $p)
        && preg_match('/\d/', $p) && preg_match('/[^\w]/', $p);
}

function pca_valid_email(string $s): bool { return strlen($s) <= 150 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false; }

/** First 'len' characters, trimmed, control chars removed. */
function pca_clean(string $s, int $len = 255): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $len);
}

/** Stops spreadsheet formula injection in CSV/Excel exports. */
function pca_csv_safe($v): string
{
    $v = (string) $v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

/* ═════════════ Uploads ═════════════ */
const PCA_ALLOWED_MIME = [
    'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    'video/mp4', 'video/quicktime', 'video/webm',
    'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/ogg',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];

function pca_max_upload_bytes(): int { return max(1, (int) pca_cfg('max_upload_mb', 15)) * 1024 * 1024; }

/**
 * Validate one uploaded file. Returns ['data','mime','name'] or null (optional file missing),
 * or a string error message.
 */
function pca_read_upload(?array $f)
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) { return 'That file is too large.'; }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { return 'The file could not be uploaded. Please try again.'; }
    if ($f['size'] > pca_max_upload_bytes()) { return 'That file is too large (' . (int) pca_cfg('max_upload_mb', 15) . ' MB max).'; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, PCA_ALLOWED_MIME, true)) { return 'That file type is not supported (PDF, images, video, audio and Word documents only).'; }
    $data = file_get_contents($f['tmp_name']);
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename((string) $f['name']));
    return ['data' => $data, 'mime' => $mime, 'name' => mb_substr($name !== '' ? $name : 'evidence', 0, 120)];
}

/** Send stored binary safely: always a download, never rendered by the browser. */
function pca_send_file(string $data, string $mime, string $filename): void
{
    if (!in_array($mime, PCA_ALLOWED_MIME, true)) { $mime = 'application/octet-stream'; }
    $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($data));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    pca_nocache();
    echo $data;
    exit();
}

function pca_ext_for_mime(string $mime): string
{
    return ['application/pdf' => '.pdf', 'image/jpeg' => '.jpg', 'image/png' => '.png', 'image/gif' => '.gif', 'image/webp' => '.webp',
            'video/mp4' => '.mp4', 'video/quicktime' => '.mov', 'video/webm' => '.webm', 'audio/mpeg' => '.mp3',
            'application/msword' => '.doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => '.docx'][$mime] ?? '';
}

/* ═════════════ Audit log ═════════════ */
function pca_log_admin_action(mysqli $conn, ?int $adminId, string $action, string $details = ''): void
{
    $ip = pca_client_ip();
    $stmt = $conn->prepare('INSERT INTO audit_log (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
    if (!$stmt) { error_log('audit_log insert failed: ' . $conn->error); return; }
    $details = mb_substr($details, 0, 2000);
    $stmt->bind_param('isss', $adminId, $action, $details, $ip);
    $stmt->execute();
    $stmt->close();
}

/* ═════════════ Staff e-mail links ═════════════ */
function pca_link(string $page, array $q = []): string
{
    return app_url() . '/' . $page . ($q ? '?' . http_build_query($q) : '');
}
