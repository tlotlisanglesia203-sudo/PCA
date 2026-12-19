<?php
/**
 * reset_password
 * Step 2 of the "Reset Password" feature. Reached via the link emailed by
 * forgot_password (?token=...). Validates the token against the hash
 * stored on the user's row and its expiry, then lets the user set a new
 * password.
 * Requires the `users.reset_token` / `users.reset_token_expires` columns
 * added in db_migrations.sql.
 * Access: public (token-gated).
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
        'title' => 'Reset Password',
        'password' => 'New Password:',
        'confirm_password' => 'Confirm New Password:',
        'save_btn' => 'Save New Password',
        'invalid' => 'This reset link is invalid or has expired. Please request a new one.',
        'request_new' => 'Request a new reset link',
        'success' => 'Your password has been changed. You can now log in with your new password.',
        'go_to_login' => 'Go to Login',
        'err_pw_match' => 'Passwords do not match.',
        'err_pw_strength' => 'Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.',
    ],
    'st' => [
        'title' => 'Beha Nomoro e Ncha ea Lekunutu',
        'password' => 'Nomoro e Ncha ea Lekunutu:',
        'confirm_password' => 'Netefatsa Nomoro e Ncha:',
        'save_btn' => 'Boloka Nomoro e Ncha',
        'invalid' => 'Khokahanyo ena ha e sebetse kapa e felletsoe ke nako. Ka kopo kopa e nngwe.',
        'request_new' => 'Kopa khokahanyo e ncha',
        'success' => 'Nomoro ea hau ea lekunutu e fetotsoe. U ka kena joale ka nomoro e ncha.',
        'go_to_login' => 'Ea ho Kena',
        'err_pw_match' => 'Nomoro ea lekunutu ha li tšoane.',
        'err_pw_strength' => 'Nomoro ea lekunutu e tlameha ho ba bonyane litlhaku tse 8 le ho kenyelletsa litlhaku tse kholo, tse nyenyane, nomoro, le letšoao le khethehileng.',
    ],
];
function __($key) { global $tr, $lang; return $tr[$lang][$key] ?? $key; }

require_once __DIR__ . '/../private/db.php';

$errors = [];
$success = false;
$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) { $token = ''; }
$tokenHash = $token !== '' ? hash('sha256', $token) : '';

// Look up a user with this (unexpired) token hash.
$validUser = null;
if ($tokenHash !== '') {
    $stmt = $conn->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > NOW()");
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $validUser = $result->fetch_assoc();
    }
    $stmt->close();
}

if ($validUser && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm) $errors[] = __('err_pw_match');

    if (!pca_password_ok($password)) $errors[] = __('err_pw_strength');

    if (empty($errors)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expires = NULL, failed_login_attempts = 0, lockout_until = NULL WHERE id = ?");
        $update->bind_param("si", $hashed, $validUser['id']);
        $update->execute();
        $update->close();
        $success = true;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<title><?= __('title') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/pca-forms.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
<style>
  body { background: var(--light-bg); margin: 0; padding: 20px; }
  .logo-container { text-align: center; margin-bottom: 20px; }
  .logo-container img { height: 160px; max-width: 300px; width: auto; }
  .card { background: #fff; max-width: 500px; margin: 0 auto; padding: 40px; border-radius: var(--radius); box-shadow: var(--shadow); }
  h2 { color: var(--primary); text-align: center; margin-bottom: 20px; }
  label { display: block; margin-top: 15px; font-weight: bold; color: var(--primary); }
  .password-wrapper { position: relative; }
  .password-wrapper i { position: absolute; top: 50%; right: 14px; transform: translateY(-50%); cursor: pointer; color: #777; }
  .error { color: var(--danger); margin-top: 10px; }
  .invalid, .success { text-align: center; padding: 15px; border-radius: var(--radius-sm); }
  .invalid { background: #f8d7da; color: #721c24; }
  .success { background: #d4edda; color: #155724; }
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

  <?php if ($success): ?>
    <div class="success"><?= __('success') ?></div>
    <div class="back-link"><a href="login?lang=<?= $lang ?>"><?= __('go_to_login') ?></a></div>

  <?php elseif (!$validUser): ?>
    <div class="invalid"><?= __('invalid') ?></div>
    <div class="back-link"><a href="forgot_password?lang=<?= $lang ?>"><?= __('request_new') ?></a></div>

  <?php else: ?>
    <?php foreach ($errors as $err): ?>
      <div class="error">• <?= pca_h($err) ?></div>
    <?php endforeach; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= pca_h($token) ?>">

      <label><?= __('password') ?><span class="required-star">*</span></label>
      <div class="password-wrapper">
        <input type="password" name="password" id="password" required>
        <i class="fa fa-eye-slash" id="togglePassword"></i>
      </div>

      <label><?= __('confirm_password') ?><span class="required-star">*</span></label>
      <div class="password-wrapper">
        <input type="password" name="confirm_password" id="confirm_password" required>
        <i class="fa fa-eye-slash" id="toggleConfirm"></i>
      </div>

      <button type="submit" class="center-btn"><?= __('save_btn') ?></button>
    </form>
  <?php endif; ?>
</div>

<script>
function setupEyeToggle(eyeId, inputId) {
  const toggle = document.getElementById(eyeId), inp = document.getElementById(inputId);
  if (!toggle || !inp) return;
  toggle.addEventListener('click', () => {
    const hide = inp.type === 'password';
    inp.type = hide ? 'text' : 'password';
    toggle.classList.toggle('fa-eye-slash', !hide);
    toggle.classList.toggle('fa-eye', hide);
  });
}
setupEyeToggle('togglePassword', 'password');
setupEyeToggle('toggleConfirm', 'confirm_password');
</script>

</body>
</html>
