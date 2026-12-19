<?php
/**
 * verify_email
 * Consumes the verification link emailed to a newly registered public
 * user (see registration) and marks the account as verified so it
 * can log in.
 * Requires the `users.verification_token` / `email_verified_at` columns
 * added in db_migrations.sql.
 * Access: public (token-gated).
 */

require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_force_https();
$lang = $_SESSION['lang'] ?? 'en';

require_once __DIR__ . '/../private/db.php';

$token = (string) ($_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) { $token = ''; }
$verified = false;

if ($token !== '') {
    $stmt = $conn->prepare("UPDATE users SET email_verified_at = NOW(), verification_token = NULL WHERE verification_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $verified = $stmt->affected_rows > 0;
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<title>Verify Email</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="assets/pca-forms.css">
<style>
  body { background: var(--light-bg); margin: 0; padding: 20px; }
  .logo-container { text-align: center; margin-bottom: 20px; }
  .logo-container img { height: 140px; max-width: 260px; width: auto; }
  .card { background: #fff; max-width: 480px; margin: 0 auto; padding: 40px; border-radius: var(--radius); box-shadow: var(--shadow); text-align: center; }
  h2 { color: var(--primary); }
  .success { color: #155724; background: #d4edda; padding: 15px; border-radius: var(--radius-sm); }
  .invalid { color: #721c24; background: #f8d7da; padding: 15px; border-radius: var(--radius-sm); }
  a.back { display:inline-block; margin-top:20px; color: var(--primary); font-weight:bold; text-decoration:none; }
</style>
</head>
<body>
<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>
<div class="lang-switcher-fixed"><?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?></div>
<div class="logo-container"><a href="./"><img src="assets/PCA logo.webp" alt="PCA Logo"></a></div>
<div class="card">
  <h2><?= $lang === 'en' ? 'Email Verification' : 'Netefatso ea Imeile' ?></h2>
  <?php if ($verified): ?>
    <div class="success"><?= $lang === 'en' ? 'Your email has been verified. You can now log in.' : 'Imeile ea hau e netefaditsoe. U ka kena joale.' ?></div>
  <?php else: ?>
    <div class="invalid"><?= $lang === 'en' ? 'This verification link is invalid or has already been used.' : 'Khokahanyo ena ea netefatso ha e sebetse kapa e se e sebelisitsoe.' ?></div>
  <?php endif; ?>
  <a class="back" href="login?lang=<?= $lang ?>"><?= $lang === 'en' ? 'Go to Login' : 'Ea ho Kena' ?></a>
</div>
</body>
</html>
