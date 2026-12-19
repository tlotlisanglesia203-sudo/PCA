<?php
/**
 * forgot_password
 * Step 1 of the "Reset Password" feature. A user who can't remember their
 * password enters their account email here. If an account with that email
 * exists, we generate a one-time reset token (valid 1 hour), store its hash
 * on the user's row, and email them a link to reset_password.
 *
 * We always show the same confirmation message whether or not the email
 * matches an account, so this page can't be used to check which emails are
 * registered.
 *
 * Sends real email via mail_config.php (PHPMailer over Gmail SMTP, vendored
 * in /vendor/phpmailer). Fill in your Gmail address + app password at the
 * top of mail_config.php - see the instructions there.
 *
 * Requires the `users.reset_token` / `users.reset_token_expires` columns
 * added in db_migrations.sql.
 * Access: public.
 */

require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_force_https();

if (isset($_GET['lang'])) {
    $_SESSION['lang'] = $_GET['lang'] === 'st' ? 'st' : 'en';
}
$lang = $_SESSION['lang'] ?? 'en';

$tr = [
    'en' => [
        'title' => 'Forgot Password',
        'intro' => "Enter the email address on your account and, if we find a match, we'll send you a link to reset your password.",
        'email_label' => 'Email Address:',
        'send_btn' => 'Send Reset Link',
        'confirmation' => "If an account exists for that email address, we've sent a password reset link to it. Please check your inbox (and spam folder).",
        'back_to_login' => 'Back to Login',
    ],
    'st' => [
        'title' => 'U Lebetse Nomoro ea Lekunutu',
        'intro' => 'Kenya aterese ea imeile ea akhaonto ea hau; haeba re e fumana, re tla u romella khokahanyo ea ho beha nomoro e ncha ea lekunutu.',
        'email_label' => 'Aterese ea Imeile:',
        'send_btn' => 'Romela Khokahanyo',
        'confirmation' => 'Haeba akhaonto e teng bakeng sa imeile eo, re e rometse khokahanyo ea ho beha nomoro e ncha ea lekunutu. Ka kopo hlahloba imeile ea hau (le foldara ea spam).',
        'back_to_login' => 'Khutlela ho Kena',
    ],
];
function __($key) { global $tr, $lang; return $tr[$lang][$key] ?? $key; }

$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    require_once __DIR__ . '/../private/db.php';

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if ($email !== '' && pca_valid_email($email) && !pca_rate_limited($conn, 'forgot_pw', 5, 3600)) {
        pca_rate_hit($conn, 'forgot_pw');
        $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expires = date('Y-m-d H:i:s', time() + 3600); // valid 1 hour

            $update = $conn->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?");
            $update->bind_param("ssi", $tokenHash, $expires, $user['id']);
            $update->execute();
            $update->close();

            // Link is built from the configured site address, NOT from the Host header
            // (prevents password-reset poisoning).
            $resetLink = pca_link('reset_password', ['token' => $rawToken]);

            require_once __DIR__ . '/../private/mail.php';
            $subject = "PCA Password Reset Request";
            $bodyHtml = "<p>Hello " . e($user['full_name']) . ",</p>"
                . "<p>We received a request to reset your PCA account password.</p>"
                . "<p><a href=\"" . e($resetLink) . "\" style=\"background:#002366;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold;\">Reset My Password</a></p>"
                . "<p>Or copy this link into your browser (valid for 1 hour):<br>" . e($resetLink) . "</p>"
                . "<p>If you didn't request this, you can safely ignore this email.</p>"
                . "<p>- PCA System</p>";
            $bodyPlain = "Hello " . $user['full_name'] . ",\n\nWe received a request to reset your PCA account password.\nClick the link below to choose a new password (valid for 1 hour):\n\n" . $resetLink . "\n\nIf you didn't request this, you can safely ignore this email.\n\n- PCA System";
            sendAppMail($email, $subject, $bodyHtml, $bodyPlain);
        }
        $stmt->close();
    }
    $conn->close();
    $submitted = true; // generic confirmation regardless of match / rate limit
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<title><?= __('title') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/pca-forms.css">
<style>
  body { background: var(--light-bg); margin: 0; padding: 20px; }
  .logo-container { text-align: center; margin-bottom: 20px; }
  .logo-container img { height: 160px; max-width: 300px; width: auto; }
  .card { background: #fff; max-width: 500px; margin: 0 auto; padding: 40px; border-radius: var(--radius); box-shadow: var(--shadow); }
  h2 { color: var(--primary); text-align: center; margin-bottom: 15px; }
  p.intro { color: #555; text-align: center; margin-bottom: 25px; }
  label { display: block; margin-top: 15px; font-weight: bold; color: var(--primary); }
  .confirmation { text-align: center; color: #155724; background: #d4edda; padding: 15px; border-radius: var(--radius-sm); }
  .back-link { text-align: center; margin-top: 20px; }
  .back-link a { color: var(--primary); font-weight: bold; text-decoration: none; }
</style>
</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<div class="lang-switcher-fixed"><?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?></div>

<div class="logo-container">
  <a href="./"><img src="assets/PCA logo.webp" alt="PCA Logo"></a>
</div>

<div class="card">
  <h2><?= __('title') ?></h2>

  <?php if ($submitted): ?>
    <div class="confirmation"><?= __('confirmation') ?></div>
  <?php else: ?>
    <p class="intro"><?= __('intro') ?></p>
    <form method="POST">
      <?= csrf_field() ?>
      <label><?= __('email_label') ?><span class="required-star">*</span></label>
      <input type="email" name="email" required>
      <button type="submit" class="center-btn"><?= __('send_btn') ?></button>
    </form>
  <?php endif; ?>

  <div class="back-link">
    <a href="login?lang=<?= $lang ?>"><?= __('back_to_login') ?></a>
  </div>
</div>

</body>
</html>
