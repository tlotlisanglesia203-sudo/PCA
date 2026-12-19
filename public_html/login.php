<?php
/**
 * login
 * Public login page for registered complainants (members of the public
 * who filed a complaint), NOT for staff/admin - see "admin_login" for that.
 * Includes a "Forgot your password?" link to forgot_password.
 * Uses assets/pca-forms.css (shared with complaint_form, registration,
 * track) for consistent styling.
 * Access: public.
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
        'login_title' => 'User Login',
        'email_label' => 'Email Address:',
        'password_label' => 'Password:',
        'login_button' => 'Login',
        'register_prompt' => "Don't have an account?",
        'register_link' => 'Register here',
        'incorrect_password' => 'Incorrect password.',
        'invalid_login' => 'Invalid email or password, or the account is temporarily locked. Please try again.',
        'email_not_verified' => 'Please verify your email before logging in. Check your inbox for the link we sent you.',
        'user_not_found' => 'User not found.',
        'forgot_password' => 'Forgot your password?',
        'resend_verification_link' => "Didn't get a verification email?",
        'quick_links' => 'Quick Links',
        'follow_us' => 'Follow Us',
        'about_us' => 'About Us',
        'contact' => 'Contact',
        'privacy' => 'Privacy Policy',
        'faqs' => 'FAQs',
        'footer_text' => 'Managing police complaints transparently and efficiently across Lesotho.',
    ],
    'st' => [
        'login_title' => 'User Login',
        'email_label' => 'Aterese ea Imeile:',
        'password_label' => 'Nomoro ea Lekunutu',
        'login_button' => 'Kena',
        'register_prompt' => 'Ha u so ngolise?',
        'register_link' => 'Ngolisa mona',
        'incorrect_password' => 'Nomoro ea Lekunutu ha ea nepahala.',
        'invalid_login' => 'Imeile kapa nomoro ea lekunutu ha e nepahale, kapa akhaonto e koetsoe ka nakoana. Ka kopo leka hape.',
        'email_not_verified' => 'Ka kopo netefatsa imeile ea hau pele u kena. Hlahloba imeile ea hau bakeng sa khokahanyo eo re u rometseng eona.',
        'user_not_found' => 'Mosebelisi ha a fumanoe.',
        'forgot_password' => 'U lebetse nomoro ea lekunutu?',
        'resend_verification_link' => 'Ha ua fumana imeile ea netefatso?',
        'quick_links' => 'Likhokahanyo tse Potlakileng',
        'follow_us' => 'Re Latelle',
        'about_us' => 'Ka Rona',
        'contact' => 'Re letsetse',
        'privacy' => 'Leano la Lekunutu',
        'faqs' => 'Lipotso Tse Botsoang Hangata',
        'footer_text' => 'Re sebetsana ka ponaletso le katleho litletlebo tsa sepolesa ho phatlalla le Lesotho.',
    ],
];

function __($key) {
    global $tr, $lang;
    return $tr[$lang][$key] ?? $key;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  csrf_verify();
  require_once __DIR__ . '/../private/db.php';

  $email = strtolower(trim((string) ($_POST['email'] ?? '')));
  $input_password = (string) ($_POST['password'] ?? '');
  $generic = __('invalid_login');

  if (pca_rate_limited($conn, 'user_login', 15, 900)) {
    $error = $generic;   // too many tries from this IP in 15 min
  } elseif ($email === '' || $input_password === '' || strlen($input_password) > 200) {
    $error = $generic;
  } elseif (pca_check_lockout($conn, 'users', 'email', $email)) {
    pca_burn_password_check($input_password);
    $error = $generic;   // same message as a wrong password: no account enumeration
  } else {
    $stmt = $conn->prepare("SELECT id, full_name, email, id_number, id_type, password, email_verified_at, status FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($input_password, $user['password'])) {
      if (empty($user['email_verified_at'])) {
        $error = __('email_not_verified');
      } elseif (($user['status'] ?? 'active') === 'inactive') {
        $error = $generic;
      } else {
        pca_reset_attempts($conn, 'users', (int) $user['id']);
        pca_session_login_rotate();
        // Keep only what the app needs - never the password hash.
        $_SESSION['user'] = [
            'id' => (int) $user['id'], 'full_name' => $user['full_name'], 'email' => $user['email'],
            'id_number' => $user['id_number'], 'id_type' => $user['id_type'],
        ];
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        header("Location: track");
        exit();
      }
    } else {
      if (!$user) { pca_burn_password_check($input_password); }
      pca_register_failed_attempt($conn, 'users', 'email', $email);
      pca_rate_hit($conn, 'user_login');
      $error = $generic;
    }
  }
  $conn->close();
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="UTF-8">
  <title><?= __('login_title') ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="assets/pca-forms.css">
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
  />
  <style>
    * {
      box-sizing: border-box;
    }

    body {
      background: var(--light-bg);
      margin: 0;
      padding: 20px;
      overflow-x: hidden;
    }

    .logo-container {
      text-align: center;
      margin-bottom: 20px;
    }

    .logo-container img {
      height: 160px;
      max-width: 300px;
      width: auto;
    }

    form {
      background: #fff;
      max-width: 500px;
      margin: 0 auto;
      padding: 50px 40px;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }

    h2 {
      color: var(--primary);
      text-align: center;
      margin-bottom: 25px;
    }

    label {
      display: block;
      margin-top: 25px;
      font-weight: bold;
      color: var(--primary);
    }

    .password-wrapper {
      position: relative;
    }

    .password-wrapper i {
      position: absolute;
      top: 50%;
      right: 14px;
      transform: translateY(-50%);
      cursor: pointer;
      color: #777;
    }

    .error {
      color: var(--danger);
      margin-top: 10px;
      text-align: center;
      font-weight: bold;
    }

    .back-link {
      text-align: center;
      margin-top: 25px;
      font-size: 15px;
    }

    .back-link a {
      color: var(--primary);
      text-decoration: none;
      font-weight: bold;
    }

    footer {
      background: var(--primary);
      color: white;
      text-align: left;
      padding: 40px 5vw;
      margin-top: 40px;
      width: 100vw;
      position: relative;
      left: 0;
      box-sizing: border-box;
      overflow: hidden;
    }

    .footer-container {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-start;
      gap: 40px;
      max-width: 1600px;
      margin: 0 auto;
    }

    .footer-section {
      flex: 1 1 250px;
    }

    .footer-section h4 {
      font-size: 1rem;
      margin-bottom: 10px;
      color: var(--accent);
    }

    .footer-section ul {
      list-style: none;
      padding: 0;
    }

    .footer-section ul li {
      margin-bottom: 8px;
    }

    .footer-section ul li a,
    .footer-section a {
      color: #ccc;
      text-decoration: none;
      font-size: 0.9rem;
    }

    .footer-section ul li a:hover,
    .footer-section a:hover {
      text-decoration: underline;
      color: #fff;
    }

    .footer-logo {
      height: 50px;
      margin-bottom: 10px;
    }

    .footer-bottom {
      text-align: center;
      font-size: 0.8rem;
      padding: 15px;
      color: #ccc;
      border-top: 1px solid #334;
      margin-top: 20px;
    }
    .lang-switch {
            position: fixed;
            top: 10px;
            right: 10px;
            font-size: 0.9rem;
        }
        .lang-switch a {
            color: var(--primary);
            margin-left: 8px;
            text-decoration: none;
            font-weight: bold;
        }
  </style>
</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<div class="logo-container">
  <a href="./">
    <img src="assets/PCA logo.webp" alt="PCA Logo">
  </a>
</div>
<div class="lang-switcher-fixed"><?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?></div>

<form method="POST">
  <?= csrf_field() ?>
  <h2><?= __('login_title') ?></h2>

  <?php if ($error): ?>
    <div class="error"><?= pca_h($error) ?></div>
  <?php endif; ?>

  <label><?= __('email_label') ?><span class="required-star">*</span></label>
  <input type="email" name="email" required>

  <label><?= __('password_label') ?><span class="required-star">*</span></label>
  <div class="password-wrapper">
    <input type="password" name="password" id="password" required>
    <i class="fa fa-eye-slash" id="togglePassword"></i>
  </div>

  <button type="submit" class="center-btn"><?= __('login_button') ?></button>

  <div class="back-link" style="margin-top:15px;">
    <a href="forgot_password?lang=<?= $lang ?>"><?= __('forgot_password') ?></a>
    &nbsp;|&nbsp;
    <a href="resend_verification?lang=<?= $lang ?>"><?= __('resend_verification_link') ?></a>
  </div>
</form>

<div class="back-link">
  <?= __('register_prompt') ?> <a href="registration"><span style="color: blue; font-weight: bold;"><?= __('register_link') ?></span></a>
</div>

<footer>
  <div class="footer-container">
    <div class="footer-section">
      <img src="assets/PCA logo.webp" alt="PCA Logo" class="footer-logo">
      <p><strong>PCA System</strong></p>
      <p><?= __('footer_text') ?></p>
      <a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a>
    </div>

    <div class="footer-section">
      <h4><?= __('quick_links') ?></h4>
      <ul>
        <li><a href="./#about"><?= __('about_us') ?></a></li>
        <li><a href="./#contact"><?= __('contact') ?></a></li>
        <li><a href="privacy_policy"><?= __('privacy') ?></a></li>
        <li><a href="./#faq"><?= __('faqs') ?></a></li>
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

<script>
  const toggle = document.getElementById("togglePassword");
  const passwordInput = document.getElementById("password");

  toggle.addEventListener("click", function () {
    const type = passwordInput.type === "password" ? "text" : "password";
    passwordInput.type = type;
    this.classList.toggle("fa-eye");
    this.classList.toggle("fa-eye-slash");
  });
</script>

</body>
</html>