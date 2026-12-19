<?php
/**
 * resend_verification
 * Lets a user who lost their verification email request a new one, for
 * either a public account (`users`) or, given the same page works either
 * way, could be extended for admins later if needed. Currently public-only,
 * reached from login's "email not verified" message.
 * Always shows the same confirmation regardless of whether the email
 * matches an account, to avoid leaking which emails are registered.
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
        'title' => 'Resend Verification Email',
        'intro' => "Enter the email address you registered with, and if it's unverified, we'll send a new verification link.",
        'email_label' => 'Email Address:',
        'send_btn' => 'Resend Verification Link',
        'confirmation' => "If that email is registered and not yet verified, we've sent a new verification link. Please check your inbox (and spam folder).",
        'back_to_login' => 'Back to Login',
    ],
    'st' => [
        'title' => 'Romella Khokahanyo ea Netefatso Hape',
        'intro' => 'Kenya aterese ea imeile eo u ngolisitseng ka eona; haeba ha e so netefatsoe, re tla u romella khokahanyo e ncha.',
        'email_label' => 'Aterese ea Imeile:',
        'send_btn' => 'Romella Khokahanyo Hape',
        'confirmation' => 'Haeba imeile eo e ngolisitsoe ’me ha e so netefatsoe, re e rometse khokahanyo e ncha. Ka kopo hlahloba imeile ea hau (le foldara ea spam).',
        'back_to_login' => 'Khutlela ho Kena',
    ],
];
function __($key) { global $tr, $lang; return $tr[$lang][$key] ?? $key; }

$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    require_once __DIR__ . '/../private/db.php';

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if ($email !== '' && pca_valid_email($email) && !pca_rate_limited($conn, 'resend_verif', 5, 3600)) {
        pca_rate_hit($conn, 'resend_verif');
        $stmt = $conn->prepare("SELECT id, full_name, verification_token FROM users WHERE email = ? AND email_verified_at IS NULL");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $token = $user['verification_token'] ?: bin2hex(random_bytes(32));
            if (!$user['verification_token']) {
                $update = $conn->prepare("UPDATE users SET verification_token = ? WHERE id = ?");
                $update->bind_param("si", $token, $user['id']);
                $update->execute();
                $update->close();
            }
            require_once __DIR__ . '/../private/mail.php';
            $verifyLink = pca_link('verify_email', ['token' => $token]);
            $subject = "PCA - Verify Your Email";
            $bodyHtml = "<p>Hello " . e($user['full_name']) . ",</p>"
                . "<p><a href=\"" . e($verifyLink) . "\" style=\"background:#002366;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold;\">Verify My Email</a></p>"
                . "<p>- PCA System</p>";
            $bodyPlain = "Hello " . $user['full_name'] . ",\n\nVerify your email: $verifyLink\n\n- PCA System";
            sendAppMail($email, $subject, $bodyHtml, $bodyPlain);
        }
        $stmt->close();
    }
    $conn->close();
    $submitted = true;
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
<div class="logo-container"><a href="./"><img src="assets/PCA logo.webp" alt="PCA Logo"></a></div>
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
  <div class="back-link"><a href="login?lang=<?= $lang ?>"><?= __('back_to_login') ?></a></div>
</div>
</body>
</html>
