<?php
/**
 * admin_change_password
 * Mandatory password-change screen shown right after login for any admin
 * account with must_change_password=1 - typically a newly created admin
 * using the temporary password they were given. They can't reach any
 * dashboard until they set their own password here.
 * Requires the `admins.must_change_password` column added in
 * db_migrations.sql.
 * Access: staff/admin (must already be logged in via admin_login).
 */

require_once __DIR__ . '/../private/bootstrap.php';
$admin = require_admin();   // any staff role; the first-login redirect is skipped for this page
$conn = pca_db();

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    if ($password !== $confirm) $errors[] = "Passwords do not match.";
    if (!pca_password_ok($password)) $errors[] = "Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character.";

    if (empty($errors)) {
        $cur = $conn->prepare("SELECT password FROM admins WHERE id = ?");
        $cur->bind_param("i", $admin['id']);
        $cur->execute();
        $old = $cur->get_result()->fetch_assoc()['password'] ?? '';
        $cur->close();
        if ($old !== '' && password_verify($password, $old)) {
            $errors[] = "Your new password must be different from the temporary one.";
        }
    }
    if (empty($errors)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE admins SET password = ?, must_change_password = 0 WHERE id = ?");
        $stmt->bind_param("si", $hashed, $admin['id']);
        $stmt->execute();
        $stmt->close();
        pca_log_admin_action($conn, $admin['id'], 'password_changed', 'Mandatory password change completed');
        session_regenerate_id(true);
        $success = true;
    }
}

// Where to send them once they're done, based on their role.
$dashboardByRole = [
    'super_admin' => 'superadmin',
    'reviewer' => 'reviewer_dashboard',
    'investigator' => 'investigator',
    'viewer' => 'viewer_dashboard',
];
$dashboard = pca_role_home($admin['role']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Change Your Password</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/pca-forms.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
<style>
  body { background: var(--light-bg); margin: 0; padding: 20px; }
  .logo-container { text-align: center; margin-bottom: 20px; }
  .logo-container img { height: 140px; max-width: 260px; width: auto; }
  .card { background: #fff; max-width: 480px; margin: 0 auto; padding: 40px; border-radius: var(--radius); box-shadow: var(--shadow); }
  h2 { color: var(--primary); text-align: center; margin-bottom: 10px; }
  p.intro { color: #555; text-align: center; margin-bottom: 25px; font-size: 0.92rem; }
  label { display: block; margin-top: 15px; font-weight: bold; color: var(--primary); }
  .password-wrapper { position: relative; }
  .password-wrapper i { position: absolute; top: 50%; right: 14px; transform: translateY(-50%); cursor: pointer; color: #777; }
  .error { color: var(--danger); margin-top: 10px; font-weight: 600; }
  .success { text-align: center; color: #155724; background: #d4edda; padding: 15px; border-radius: var(--radius-sm); }
</style>
</head>
<body>

<div class="logo-container">
  <img src="assets/PCA logo.webp" alt="PCA Logo">
</div>

<div class="card">
  <h2>Change Your Password</h2>

  <?php if ($success): ?>
    <div class="success">Your password has been updated. <a href="<?= pca_h($dashboard) ?>">Continue to your dashboard</a></div>
  <?php else: ?>
    <p class="intro">For your security, you need to set your own password before continuing - this account was created with a temporary one.</p>

    <?php foreach ($errors as $err): ?>
      <div class="error">• <?= pca_h($err) ?></div>
    <?php endforeach; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <label>New Password:<span class="required-star">*</span></label>
      <div class="password-wrapper">
        <input type="password" name="password" id="password" required>
        <i class="fa fa-eye-slash" id="togglePassword"></i>
      </div>

      <label>Confirm New Password:<span class="required-star">*</span></label>
      <div class="password-wrapper">
        <input type="password" name="confirm_password" id="confirm_password" required>
        <i class="fa fa-eye-slash" id="toggleConfirm"></i>
      </div>
      <small style="color:#555; font-size:13px; display:block; margin-top:8px;">
        At least 8 characters, with uppercase, lowercase, a number, and a special character.
      </small>

      <button type="submit" class="center-btn">Set New Password</button>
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
