<?php
/**
 * registration
 * Public self-registration page for complainants/members of the public.
 * Access: public.
 * NOTE: National ID/Passport is now OPTIONAL at registration (users can
 * still identify with either type via "id_type" if they choose to, but
 * neither is required to create an account). On success, this page sends
 * a verification email (via mail_config.php, link handled by
 * verify_email) and redirects to login - the account is NOT
 * auto-logged-in; login blocks sign-in until the email is verified.
 * Requires the `users.id_number` column to allow NULL and
 * `users.id_type` / `email_verified_at` / `verification_token` columns
 * added in db_migrations.sql. Uses assets/pca-forms.css (shared with
 * complaint_form, login, track) for consistent styling.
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
        'title' => 'User Registration',
        'register_btn' => 'Register',
        'success_title' => 'Registration Successful!',
        'redirect_msg' => 'Check your email for a verification link before logging in - taking you to the login page...',
        'full_name' => 'Full Name:',
        'id_type' => 'Identification Type:',
        'id_type_national' => 'National ID',
        'id_type_passport' => 'Passport',
        'id_number' => 'National ID',
        'id_number_passport' => 'Passport Number',
        'email' => 'Email Address:',
        'password' => 'Password:',
        'confirm_password' => 'Confirm Password:',
        'pw_strong' => 'Strong password',
        'pw_medium' => 'Medium strength',
        'pw_weak' => 'Weak password',
        'err_id_format' => 'Please enter a valid National ID or Passport number.',
        'err_pw_match' => 'Passwords do not match.',
        'err_user_exists' => 'A user with this ID number or email already exists.',
        'err_pw_strength' => 'Password must be at least 8 characters and include uppercase, lowercase, number, and special character.',
        'quick_links' => 'Quick Links',
        'follow_us' => 'Follow Us',
        'about_us' => 'About Us',
        'contact' => 'Contact',
        'privacy' => 'Privacy Policy',
        'faqs' => 'FAQs',
    ],
    'st' => [
        'title' => 'User Registration',
        'register_btn' => 'Ngolisa',
        'success_title' => 'Ngoliso e Atlehile!',
        'redirect_msg' => 'Hlahloba imeile ea hau bakeng sa khokahanyo ea netefatso pele u kena - re u isa leqepheng la ho kena...',
        'full_name' => 'Mabitso a Felletseng:',
        'id_type' => 'Mofuta oa Boitsebiso:',
        'id_type_national' => 'ID ea Naha',
        'id_type_passport' => 'Passport',
        'id_number' => 'ID ea Naha',
        'id_number_passport' => 'Nomoro ea Passport',
        'email' => 'Aterese ea Imeile:',
        'password' => 'Nomoro ea Lekunutu:',
        'confirm_password' => 'Netefatsa Nomoro ea Lekunutu:',
        'pw_strong' => 'Nomoro ea lekunutu e Matla',
        'pw_medium' => 'Nomoro ea lekunutu e ea amoheleha',
        'pw_weak' => 'Nomoro ea lekunutu e fokolang',
        'err_id_format' => 'Ka kopo kenya nomoro ea ID ea Naha kapa Passport e nepahetseng.',
        'err_pw_match' => 'Nomoro ea lekunutu ha li tšoane.',
        'err_user_exists' => 'Mosebelisi ka nomoro ena ea ID kapa imeile o se a ntse a le teng.',
        'err_pw_strength' => 'Nomoro ea lekunutu e tlameha ho ba bonyane litlhaku tse 8 le ho kenyelletsa litlhaku tse kholo, tse nyenyane, linomoro le letšoao le khethehileng.',
        'quick_links' => 'Likhokahanyo tse Potlakang',
        'follow_us' => 'Re Latelle',
        'about_us' => 'Ka Rona',
        'contact' => 'Re letsetse',
        'privacy' => 'Leano la Lekunutu',
        'faqs' => 'Lipotso Tse Botsoang Hangata',
    ],
];

function __($key) {
    global $tr, $lang;
    return $tr[$lang][$key] ?? $key;
}

/* --- Form Processing --- */
$errors = [];
$showSuccess = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_verify();
    require_once __DIR__ . '/../private/db.php';

    $full_name = pca_clean((string) ($_POST['full_name'] ?? ''), 150);
    $id_type   = ($_POST['id_type'] ?? 'national_id') === 'passport' ? 'passport' : 'national_id';
    $id_number = pca_clean((string) ($_POST['id_number'] ?? ''), 20);
    $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $plain_password   = (string) ($_POST['password'] ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');
    $role = "complainant";

    if (pca_rate_limited($conn, 'register', 5, 3600)) {
        $errors[] = $lang === 'en' ? 'Too many sign-ups from your network. Please try again later.' : 'Ho ngolisitsoe hangata haholo. Ka kopo leka hape hamorao.';
    }
    if ($full_name === '' || !pca_valid_email($email)) {
        $errors[] = $lang === 'en' ? 'Please enter your full name and a valid email address.' : 'Ka kopo kenya lebitso le imeile e nepahetseng.';
    }

    // ID/Passport is optional at registration. If given, validate its format.
    if ($id_number !== '') {
        if ($id_type === 'national_id') {
            if (!preg_match('/^\d{12}$/', $id_number)) $errors[] = __('err_id_format');
        } else {
            if (!preg_match('/^[A-Za-z0-9]{6,12}$/', $id_number)) $errors[] = __('err_id_format');
        }
    }
    if ($plain_password !== $confirm_password) $errors[] = __('err_pw_match');
    if (!pca_password_ok($plain_password)) $errors[] = __('err_pw_strength');

    if (empty($errors)) {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? OR (id_number = ? AND id_number <> '')");
        $check->bind_param("ss", $email, $id_number);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) $errors[] = __('err_user_exists');
        $check->close();
    }

    if (empty($errors)) {
        pca_rate_hit($conn, 'register');
        $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
        // NULL (not '') when no ID was given, so the UNIQUE index on id_number allows many blanks.
        $id_number_db = $id_number === '' ? null : $id_number;
        $verificationToken = bin2hex(random_bytes(32));
        $stmt = $conn->prepare("INSERT INTO users (full_name, id_number, id_type, email, password, role, verification_token) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $full_name, $id_number_db, $id_type, $email, $hashed_password, $role, $verificationToken);
        if ($stmt->execute()) {
            $showSuccess = true;

            require_once __DIR__ . '/../private/mail.php';
            $verifyLink = pca_link('verify_email', ['token' => $verificationToken]);
            $confirmSubject = "Welcome to the PCA System - Please Verify Your Email";
            $confirmHtml = "<p>Hello " . e($full_name) . ",</p>"
                . "<p>Your account with the Police Complaints Authority (PCA) has been created.</p>"
                . "<p>Please verify your email address to activate your account:</p>"
                . "<p><a href=\"" . e($verifyLink) . "\" style=\"background:#002366;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold;\">Verify My Email</a></p>"
                . "<p>Once verified, you can log in to file a complaint or check the status of complaints you've already filed.</p>"
                . "<p>If you didn't create this account, please ignore this email.</p>"
                . "<p>- PCA System</p>";
            $confirmPlain = "Hello $full_name,\n\nYour PCA account has been created. Please verify your email to activate it:\n$verifyLink\n\nIf you didn't create this account, please ignore this email.\n\n- PCA System";
            sendAppMail($email, $confirmSubject, $confirmHtml, $confirmPlain);
        } else {
            if ($stmt->errno === 1062) {          // duplicate key (race between check and insert)
                $errors[] = __('err_user_exists');
            } else {
                error_log('registration.php insert failed: ' . $stmt->error);
                $errors[] = $lang === 'en' ? "Something went wrong creating your account. Please try again." : "Ho bile le bothata. Ka kopo leka hape.";
            }
        }
        $stmt->close();
    }
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<title><?= __('title') ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="assets/pca-forms.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body { background: var(--light-bg); margin:0; padding:20px; overflow-x:hidden; }
.form-container { display:flex; flex-direction:column; align-items:center; margin-top:20px; }
.logo-container { text-align:center; margin-bottom:20px; }
.logo-container img { height:160px; max-width:300px; width:auto; }
form, .success-box { background:#fff; width:100%; max-width:600px; padding:36px; border-radius:var(--radius); box-shadow:var(--shadow); }
h2 { text-align:center; color: var(--primary); margin-top:0; }
label { font-weight:bold; display:block; margin-top:18px; color: var(--primary); }
.password-wrapper { position:relative; }
.password-wrapper i { position:absolute; top:50%; right:14px; transform:translateY(-50%); cursor:pointer; color:#777; }
#strength-message { margin-top:6px; font-weight:bold; font-size:0.85rem; }
.error { color: var(--danger); margin-top:10px; font-weight:600; }
.success-box { text-align:center; }
.success-box h3 { color: var(--success); font-size:24px; }
.checkmark { font-size:50px; color: var(--success); animation:pop .4s ease; }
@keyframes pop { 0%{ transform:scale(0);} 100%{ transform:scale(1);} }
footer { background: var(--primary); color:#fff; text-align:left; padding:40px 5vw; margin-top:40px; width:100vw; position:relative; left:0; box-sizing:border-box; }
.footer-container { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-start; gap:40px; max-width:1600px; margin:0 auto; }
.footer-section { flex:1 1 250px; }
.footer-section h4 { font-size:1rem; margin-bottom:10px; color: var(--accent); }
.footer-section ul { list-style:none; padding:0; }
.footer-section ul li { margin-bottom:8px; }
.footer-section ul li a, .footer-section a { color:#ccc; text-decoration:none; font-size:0.9rem; }
.footer-section ul li a:hover, .footer-section a:hover { text-decoration:underline; color:#fff; }
.footer-logo { height:50px; margin-bottom:10px; }
.footer-bottom { text-align:center; font-size:0.8rem; padding:15px; color:#ccc; border-top:1px solid #334; margin-top:20px; }
</style>
</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<div class="lang-switcher-fixed"><?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?></div>

<div class="form-container">
<div class="logo-container">
<a href="./"><img src="assets/PCA logo.webp" alt="PCA Logo"></a>
</div>

<?php if ($showSuccess): ?>
<div class="success-box">
<div class="checkmark">✅</div>
<h3><?= __('success_title') ?></h3>
<p><?= __('redirect_msg') ?></p>
</div>
<script>
setTimeout(()=>window.location.href="login",3000);
</script>
<?php else: ?>
<form method="POST" onsubmit="return validatePasswords()">
<?= csrf_field() ?>
<h2><?= __('title') ?></h2>
<?php foreach ($errors as $err): ?>
<div class="error">• <?= pca_h($err) ?></div>
<?php endforeach; ?>

<div class="callout">
  <strong><?= $lang === 'en' ? 'Please note:' : 'Hlokomela:' ?></strong>
  <?= $lang === 'en'
      ? ' make sure your full name and ID/Passport number are entered exactly as they appear on your identification document, to avoid delays verifying your account.'
      : ' netefatsa hore mabitso a hau a felletseng le nomoro ea ID/Passport li kentsoe kamoo li leng kateng tokomaneng ea hau ea boitsebiso, ho qoba liphuputso tse lieha.' ?>
</div>

<label><?= __('full_name') ?><span class="required-star">*</span></label>
<input type="text" name="full_name" required>

<label><?= __('id_type') ?> <span class="optional-tag">(<?= $lang === 'en' ? 'optional' : 'ha e hlokahale' ?>)</span></label>
<select name="id_type" id="id_type" onchange="toggleIdType()">
  <option value="national_id" selected><?= __('id_type_national') ?></option>
  <option value="passport"><?= __('id_type_passport') ?></option>
</select>

<label id="id_number_label"><?= __('id_number') ?> <span class="optional-tag">(<?= $lang === 'en' ? 'optional' : 'ha e hlokahale' ?>)</span>
  <span class="tip" data-tip="<?= $lang === 'en' ? 'Not required to create an account, but adding it now makes it faster to link complaints you file later to this account.' : 'Ha e hlokahale ho theha akhaonto, empa ho e kenya joale ho tla potlakisa ho hokahanya litletlebo tseo u tla li tlatsa hamorao le akhaonto ena.' ?>">?</span>
</label>
<input
    type="text"
    name="id_number"
    id="id_number"
    maxlength="12"
    pattern="\d{12}"
    oninput="this.value=this.value.replace(/[^0-9]/g,'');"
    title="National ID must be exactly 12 digits."
>

<label><?= __('email') ?><span class="required-star">*</span></label>
<input type="email" name="email" required>

<div class="form-row">
  <div>
    <label><?= __('password') ?><span class="required-star">*</span></label>
    <div class="password-wrapper">
    <input type="password" name="password" id="password" required placeholder="e.g. 123@456#Tl">
    <i class="fa fa-eye-slash" id="togglePassword"></i>
    </div>
    <div id="strength-message"></div>
  </div>
  <div>
    <label><?= __('confirm_password') ?><span class="required-star">*</span></label>
    <div class="password-wrapper">
    <input type="password" name="confirm_password" id="confirm_password" required>
    <i class="fa fa-eye-slash" id="toggleConfirm"></i>
    </div>
  </div>
</div>
<small style="color: #555; font-size: 13px; display:block; margin-top:8px;">
Password must be at least 8 characters and include uppercase, lowercase, and a special character.
</small>

<button type="submit" class="center-btn"><?= __('register_btn') ?></button>
</form>
<?php endif; ?>
</div>

<footer>
<div class="footer-container">
<div class="footer-section">
<img src="assets/PCA logo.webp" class="footer-logo" alt="Logo">
<p><strong>PCA System</strong></p>
<p><?= $lang==='en'
    ? 'Managing police complaints transparently and efficiently across Lesotho.'
    : 'Ho sebetsana le litletlebo tsa mapolesa ka ponaletso le bokhabane ho pholletsa le Lesotho.'; ?></p>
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
<a href="https://web.facebook.com/profile.php?id=61565181047044" target="_blank" rel="noopener noreferrer"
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
function setupEyeToggle(eyeId,inputId){
const toggle=document.getElementById(eyeId),inp=document.getElementById(inputId);
toggle.addEventListener('click',()=>{
const hide=inp.type==='password';
inp.type=hide?'text':'password';
toggle.classList.toggle('fa-eye-slash',!hide);
toggle.classList.toggle('fa-eye',hide);
});
}
setupEyeToggle('togglePassword','password');
setupEyeToggle('toggleConfirm','confirm_password');

const tIdNational = "<?= __('id_number') ?>", tIdPassport = "<?= __('id_number_passport') ?>";
function toggleIdType(){
  const type = document.getElementById('id_type').value;
  const label = document.getElementById('id_number_label');
  const input = document.getElementById('id_number');
  if (type === 'passport') {
    label.textContent = tIdPassport;
    input.setAttribute('maxlength', '12');
    input.setAttribute('pattern', '[A-Za-z0-9]{6,12}');
    input.setAttribute('title', 'Passport number: 6-12 letters/numbers.');
    input.oninput = null; // allow letters for passport numbers
  } else {
    label.textContent = tIdNational;
    input.setAttribute('maxlength', '12');
    input.setAttribute('pattern', '\\d{12}');
    input.setAttribute('title', 'National ID must be exactly 12 digits.');
    input.oninput = function(){ this.value = this.value.replace(/[^0-9]/g, ''); };
  }
  input.value = '';
}

const tStrong="<?= __('pw_strong') ?>",
      tMedium="<?= __('pw_medium') ?>",
      tWeak="<?= __('pw_weak') ?>";

document.getElementById('password').addEventListener('input', e=>{
const val=e.target.value,msg=document.getElementById('strength-message');
const strong=/(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^\w]).{8,}/.test(val);
const medium=/(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9]).{6,}/.test(val);
if(strong){msg.textContent=tStrong; msg.style.color='green';}
else if(medium){msg.textContent=tMedium; msg.style.color='orange';}
else{msg.textContent=tWeak; msg.style.color='red';}
});

function validatePasswords(){
if(document.getElementById('password').value!==document.getElementById('confirm_password').value){
alert("<?= __('err_pw_match') ?>");
return false;
}
return true;
}
</script>
</body>
</html>
