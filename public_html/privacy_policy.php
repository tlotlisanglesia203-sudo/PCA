<?php
/**
 * privacy_policy
 * Static privacy-policy content page (bilingual en/st).
 * Access: public.
 */

// Start session
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
// Language handling
if (isset($_GET['lang'])) {
  $_SESSION['lang'] = ($_GET['lang'] === 'st') ? 'st' : 'en';
}
$lang = $_SESSION['lang'] ?? 'en';

// Translation Dictionary
$tr = [
  'en' => [
    'privacy_title' => 'Privacy Policy',
    'intro' => 'This Privacy Policy explains how the Police Complaints Authority (PCA) collects, uses, and protects your personal information when you use our website.',
    'info_collect' => '1. Information We Collect',
    'info_list' => [
      'Your name, ID number, and email when you register or file a complaint.',
      'Information related to your complaints and uploaded evidence.',
      'Technical data such as your IP address and browser information.'
    ],
    'usage_title' => '2. How We Use Your Information',
    'usage_list' => [
      'Process and investigate complaints submitted to PCA.',
      'Verify your identity and communicate with you.',
      'Maintain security and monitor platform performance.'
    ],
    'protection' => '3. Data Protection',
    'protection_text' => 'We implement appropriate security measures to protect your data from unauthorized access, alteration, or destruction.',
    'sharing' => '4. Sharing Your Data',
    'sharing_text' => 'Your personal data will not be sold or shared with third parties, except:',
    'sharing_list' => [
      'With authorized PCA personnel and investigators involved in complaint handling.',
      'When legally required to do so under Lesotho law.'
    ],
    'rights' => '5. Your Rights',
    'rights_list' => [
      'Access your personal data stored in our system.',
      'Request corrections or deletion of your information.',
      'Withdraw consent at any time, subject to legal and operational obligations.'
    ],
    'cookies' => '6. Cookies',
    'cookies_text' => 'We use cookies to improve your browsing experience. You can manage cookie preferences through your browser settings.',
    'contact' => '7. Contact Us',
    'contact_text' => 'If you have questions or concerns about this Privacy Policy, contact us at',
    'update_note' => 'This policy is subject to updates. Please check this page periodically for changes.'
  ],
  'st' => [
    'privacy_title' => 'Leano la Lekunutu',
    'intro' => 'Leano lena la lekunutu le hlalosa kamoo Bolaoli ba Litletlebo tsa Sepolesa (PCA) bo bokellang, bo sebelisang le ho sireletsa tlhahisoleseding ea hau ha u sebelisa sebaka sena sa marang-rang.',
    'info_collect' => '1. Tlhahisoleseding eo re e Bokellang',
    'info_list' => [
      'Lebitso la hau, nomoro ea ID le lengolo-tsoibila ha u ngolisa kapa u kenya tletlebo.',
      'Tlhahisoleseding e amanang le litletlebo tsa hau le bopaki bo kentsoeng.',
      'Tlhahisoleseding ea tekheniki joalo ka aterese ea hau ea IP le tlhahisoleseding ea sebatli.'
    ],
    'usage_title' => '2. Kamoo re Sebelisang Tlhahisoleseding ea Hao',
    'usage_list' => [
      'Ho sebetsana le ho hlahloba litletlebo tse rometsoeng ho PCA.',
      'Ho netefatsa boitsebahatso ba hau le ho buisana le uena.',
      'Ho boloka tsireletso le ho lekola tsebetso ea sethala.'
    ],
    'protection' => '3. Tšireletso ea Data',
    'protection_text' => 'Re sebelisa mehato e loketseng ea tsireletso ho sireletsa data ea hau.',
    'sharing' => '4. Ho arolelana Tlhahisoleseding ea Hao',
    'sharing_text' => 'Tlhahisoleseding ea hau e ke ke ea rekisoa kapa ea arolelanoa le batho ba bang, haese:',
    'sharing_list' => [
      'Le basebetsi ba PCA ba lumelletsoeng le bafuputsi ba sebetsanang le litletlebo.',
      'Ha ho hlokoa ke molao oa Lesotho.'
    ],
    'rights' => '5. Litokelo tsa Hao',
    'rights_list' => [
      'Ho fumana tlhahisoleseding ea hau e bolokiloeng tsamaisong ea rona.',
      'Ho kopa ho lokisoa kapa ho hlakoloa ha tlhahisoleseding ea hau.',
      'Ho hula tumello nako efe kapa efe, ho latela melao le litlhoko tsa tsebetso.'
    ],
    'cookies' => '6. Li-Cookies',
    'cookies_text' => 'Re sebelisa li-cookie ho ntlafatsa phihlelo ea hau ea ho bala.',
    'contact' => '7. Iteanye le Rona',
    'contact_text' => 'Haeba u na le lipotso kapa matšoenyeho mabapi le leano lena la lekunutu, ikopanye le rona ho',
    'update_note' => 'Leano lena le ka ntlafatsoa. Ka kopo hlahloba leqephe lena khafetsa bakeng sa liphetoho.'
  ]
];

function __($key) {
  global $tr, $lang;
  return $tr[$lang][$key] ?? $key;
}
function __list($key) {
  global $tr, $lang;
  return $tr[$lang][$key] ?? [];
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="UTF-8">
  <title><?= __('privacy_title') ?> - PCA</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <style>
    :root {
      --primary: #002366;
      --accent: #FFD700;
      --light-bg: #F5F9FC;
      --text-color: #333333;
    }
    body { margin: 0; font-family: Arial, sans-serif; background-color: var(--light-bg); color: var(--text-color); line-height: 1.6; }
    main { max-width: 900px; margin: 20px auto 40px auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
    h2 { color: var(--primary); margin-bottom: 20px; }
    a { color: var(--accent); text-decoration: none; }
    a:hover { text-decoration: underline; }
    .logo-wrapper { text-align: center; margin-top: 40px; }
    .logo-wrapper img { height: 140px; border-radius: 15px; }
    .lang-switcher { text-align: right; margin: 10px 20px; }
    .lang-switcher a { margin-left: 10px; text-decoration: none; color: var(--primary); font-weight: bold; }

footer {
  background-color: var(--primary);
  color: white;
  margin-top: 60px;
}

.footer-top {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  padding: 40px 60px;
}

.footer-top div {
  flex: 1 1 250px;
  padding: 10px;
}

footer h4 {
  color: var(--accent);
  margin-bottom: 10px;
}

footer ul {
  list-style: none;
  padding: 0;
}

footer ul li {
  margin-bottom: 6px;
}

footer a {
  color: white;
  text-decoration: none;
}

footer a:hover {
  text-decoration: underline;
}

.footer-bottom {
  text-align: center;
  font-size: 0.8rem;
  color: #ccc;
  padding: 20px;
  border-top: 1px solid #334;
}

  </style>
</head>
<body>
<div class="logo-wrapper">
  <a href="./">
    <img src="assets/PCA logo.webp" alt="PCA Logo" title="Go to Home Page" style="cursor: pointer;">
  </a>
</div>
<div style="position:fixed; top:15px; right:25px; z-index:999; font-size:14px; background:#F5F9FC; padding:6px 10px; border-radius:4px; border:1px solid #ccc;">
<?php if ($lang === 'en'): ?>
<span style="color:#333; font-weight:normal">Sesotho?</span>
<a href="?lang=st" style="color:black; font-weight:bold; margin-left:8px; text-decoration:none;">ST</a>
<?php else: ?>
<span style="color:#333; font-weight:normal">English?</span>
<a href="?lang=en" style="color:black; font-weight:bold; margin-left:8px; text-decoration:none;">EN</a>
<?php endif; ?>
</div>
<main>
  <h2><?= __('privacy_title') ?></h2>
  <p><?= __('intro') ?></p>
  <h3><?= __('info_collect') ?></h3>
  <ul><?php foreach (__list('info_list') as $item) echo "<li>$item</li>"; ?></ul>
  <h3><?= __('usage_title') ?></h3>
  <ul><?php foreach (__list('usage_list') as $item) echo "<li>$item</li>"; ?></ul>
  <h3><?= __('protection') ?></h3>
  <p><?= __('protection_text') ?></p>
  <h3><?= __('sharing') ?></h3>
  <p><?= __('sharing_text') ?></p>
  <ul><?php foreach (__list('sharing_list') as $item) echo "<li>$item</li>"; ?></ul>
  <h3><?= __('rights') ?></h3>
  <ul><?php foreach (__list('rights_list') as $item) echo "<li>$item</li>"; ?></ul>
  <h3><?= __('cookies') ?></h3>
  <p><?= __('cookies_text') ?></p>
  <h3><?= __('contact') ?></h3>
  <p><?= __('contact_text') ?> <a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a>.</p>
  <p><?= __('update_note') ?></p>
</main>
<footer>
  <div class="footer-top">
    <div class="footer-left">
      <img src="assets/PCA logo.webp" alt="PCA Logo" style="height: 60px; margin-bottom: 10px;">
      <p><strong>PCA System</strong></p>
      <p>Managing police complaints transparently and efficiently across Lesotho.</p>
      <p><a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a></p>
    </div>

    <div class="footer-center">
      <h4>Quick Links</h4>
            <ul>
        <li><a href="./#about"><?= __('about_us') ?></a></li>
        <li><a href="./#contact"><?= __('contact_us') ?></a></li>
        <li><a href="./#privacy"><?= __('privacy') ?></a></li>
        <li><a href="./#faq"><?= __('faqs') ?></a></li>
      </ul>
    </div>

    <div class="footer-right">
      <h4>Follow Us</h4>
      <ul>
       <a href="https://web.facebook.com/profile.php?id=61565181047044" target="_blank" rel="noopener noreferrer" style="display:inline-flex; align-items:center; text-decoration:none; color:inherit;">
        <img src="assets/facebook.png" style="height:30px; margin-right:10px;">
        Facebook Page
      </a>
      </ul>
    </div>
  </div>

  <div class="footer-bottom">
    © <?= date("Y") ?> Police Complaints Authority Lesotho. All Rights Reserved.
  </div>
</footer>

</body>
</html>
