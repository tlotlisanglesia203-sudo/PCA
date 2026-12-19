<?php
/**
 * index.php
 * Public homepage / landing page for the PCA website.
 * - Sets up the public-facing session (PCA_PUBLIC) and language switch (en/st).
 * - Acts as a simple router: shows different inline "service" content
 *   based on the ?page= query parameter.
 * Access: public, no login required.
 */

/* ───────────────────────── 1. LANGUAGE HANDLER ───────────────────────── */
/* --- Public Session --- */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_force_https();
if (isset($_GET['lang'])) {
  $_SESSION['lang'] = ($_GET['lang'] === 'st') ? 'st' : 'en';
}
$lang = $_SESSION['lang'] ?? 'en';

/* simple page router for inline services pages */
$page = (string) ($_GET['page'] ?? '');
// Whitelist: anything else falls back to the home page (also stops ?page= being echoed back as XSS).
if (!in_array($page, ['investigation','remedial','awareness','hr','community','crime_abuse_power','crime_assault',
    'crime_death_custody','crime_negligence','crime_other','crime_police_action','crime_service_delivery','crime_sexual','crime_theft'], true)) {
  $page = '';
}

/* ───────────────────────── 2. TRANSLATION TABLE ──────────────────────── */
$aboutText = <<<TEXT
<div class="card p-3 mb-4">
  <h3> What is PCA?</h3>
  <p>
    PCA is an external, civilian police oversight body under the Ministry of Local Government, Chieftainship, Home Affairs and Police, established under the Police Service Act No. 7 of 1998, Section 22, to investigate police complaints against members of the LMPS.
  </p>

  <h4>Objective:</h4>
  <ul>
    <li>To strengthen knowledge of human rights</li>
    <li>To hold police accountable for their misconduct</li>
    <li>To protect human rights of people under the LMPS services</li>
  </ul>

  <h4>Vision:</h4>
  <p>
    To be an Independent External Civilian Police Oversight Body that carries out its mandate religiously, without fear or favour, whilst promoting Human Rights and the Rule of Law.
  </p>

  <h4>Mission:</h4>
  <p>
    Our mission is to impartially facilitate and promote Accountability, Professionalism, Respect for Human Rights and the Rule of Law within the Lesotho Mounted Police Service (LMPS).
  </p>

  <h4>Motto:</h4>
  <p>
    Foundation for Peace! Respect for Human Rights and the Rule of Law.
  </p>

  <h3>Functions of PCA</h3>
  <ul>
    <li>PCA investigates and reports complaints referred to it by either COMPOL or the Minister of Police. PCA’s reports include recommendations for appropriate remedial action.</li>
    <li>PCA conducts awareness campaigns to public authorities about the functions of PCA and other services.</li>
    <li>PCA sensitizes the public on Human Rights and the rule of law in their interactions with police – from arrest to being held in custody.</li>
  </ul>
</div>
TEXT;


$tr = [
  'en' => [
    /* header / hero */
    'org'        => 'Police Complaints Authority',
    'tagline'    => 'Independent oversight body to investigate police misconduct',

    /* nav */
    'home'       => 'Home',
    'about'      => 'About',
    'faqs'       => 'FAQs',
    'contact'    => 'Contact',
    'login'      => 'Login',
    'services'   => 'Services',
    'investigation' => 'Investigating Police Misconduct',
    'remedial'   => 'Recommending Remedial Actions',
    'awareness'  => 'Public Awareness Campaigns',
    'hr'         => 'Human Rights Sensitization',
    'community'  => 'Community Engagement',

    /* hero */
    'welcome_h'  => 'Welcome to PCA Complaint System',
    'welcome_p'  => 'Register below to file complaints against police misconduct in Lesotho.',
    'register'   => 'Register',

    /* about section */
    'about_h'    => 'About PCA',
    'about_p'    => $aboutText,

    /* faq section */
    'faq_h'      => 'Frequently Asked Questions',
    'q1'         => 'What kind of complaints can I file?',
    'a1'         => 'You can file complaints about death in police custody, death as a result of police action, theft, sexual offences (including rape), abuse of power, assault (GBH and common), poor service delivery, negligence of duty, and other misconducts.',
    'q2'         => 'Can I submit a complaint anonymously?',
    'a2'         => 'Yes. While anonymous complaints are accepted, providing contact info allows us to follow up more effectively.',
    'q3'         => 'How will I know if my complaint is being handled?',
    'a3'         => 'You will receive a GCR number and can track updates from your user dashboard after logging in.',
    'q4'         => 'Can I upload videos or photos as evidence?',
    'a4'         => 'Yes, the complaint form allows uploads of images and videos to support your case.',
    'q5'         => 'What happens after submitting a complaint?',
    'a5'         => 'The PCA verifies your submission, assigns a reviewer, and begins investigation while updating your case status.',

    /* contact */
    'contact_h'  => 'Contact Us',
    'addr'       => ' Maseru West, QoQolosing Street',
    'phone'      => ' 2231 2007',
    'call_btn'   => 'Call Us for Help',

    /* footer */
    'system'     => 'PCA System',
    'footer_txt' => 'Managing police complaints transparently and efficiently across Lesotho.',
    'quick'      => 'Quick Links',
    'follow'     => 'Follow Us',
    'admin_login'=> 'Admin Login',
    'privacy'    => 'Privacy Policy',

    /* lang prompts */
    'ask_st'     => 'Sesotho?',
    'ask_en'     => 'English?'
  ],
  'st' => [
    'org'        => 'Lekala le ikemetseng la litletlebo Khahlanong le Sepolesa (PCA)',
    'tagline'    => 'Setho se ikemetseng se hlahlobang boitšoaro bo bobe ba sepolesa',
    'home'       => 'Leqephe la Lehae',
    'about'      => ' Tseba Ka PCA',
    'faqs'       => 'Lipotso',
    'contact'    => 'Ikopanye le rona',
    'login'      => 'login',
    'services'   => 'Litšebeletso',
    'investigation' => 'Liphuputso tsa Boitšoaro bo Bobe ba Sepolesa',
    'remedial'   => 'Litlhahiso tsa Mehato e Lokisang',
    'awareness'  => 'Mananeo a Tsebiso ho Sechaba',
    'hr'         => 'Kutloisiso ea Litokelo tsa Botho',
    'community'  => 'Kopanelo le Sechaba',

    'welcome_h'  => 'Rea u amohela ho Sistimi ea Litletlebo ea PCA',
    'welcome_p'  => 'Ingolise ka tlase ho tlaleha boitšoaro bo bobe ba sepolesa naheng ea Lesotho.',
    'register'   => 'Ingolise',
         'about_h'    => 'Ka PCA',
    'about_p' => <<<TEXT
<div class="card p-3 mb-4">
  <h3>PCA ke Eng?</h3>
  <p>
    PCA ke setsi sa kantle sa taolo ea mapolesa se tlas’a Lekala la ’Muso oa Libaka, Marena, Litaba tsa Lapeng le Mapolesa, se thehiloeng tlas’a Molao oa Tšebeletso ea Mapolesa No. 7 oa 1998, Karolo ea 22, ho etsa lipatlisiso ka litletlebo khahlanong le litho tsa LMPS.
  </p>

  <h4>Sepheo:</h4>
  <ul>
    <li>Ho matlafatsa tsebo ka litokelo tsa botho</li>
    <li>Ho tšoara mapolesa ba ikarabelle bakeng sa boitšoaro bo fosahetseng</li>
    <li>Ho sireletsa litokelo tsa botho tsa batho ba tlas’a litšebeletso tsa LMPS</li>
  </ul>

  <h4>Pono:</h4>
  <p>
    Ho ba Setsi sa Kantle se Ikemetseng sa Taolo ea Mapolesa se phethang boikarabello ba sona ka botshepehi, ntle le tšabo kapa leeme, ha se ntse se khothalletsa Litokelo tsa Botho le Molao oa Molao.
  </p>

  <h4>Mosebetsi:</h4>
  <p>
    Mosebetsi oa rona ke ho tsamaisa le ho khothalletsa ka ho se nke lehlakore Boikarabello, Botsebi, Tlhompho ea Litokelo tsa Botho le Molao oa Molao ka hare ho Lesotho Mounted Police Service (LMPS).
  </p>

  <h4>Lepetjo:</h4>
  <p>
    Motheo oa Khotso! Tlhompho ea Litokelo tsa Botho le Molao oa Molao.
  </p>

  <h3>Mesebetsi ea PCA</h3>
  <ul>
    <li>PCA e etsa lipatlisiso ebile e tlaleha litletlebo tse isitsoeng ho eona ke COMPOL kapa Letona la Mapolesa. Litlaleho tsa PCA li kenyelletsa likeletso bakeng sa mehato e loketseng ea khalemelo.</li>
    <li>PCA e etsa matšolo a tlhokomeliso ho balaoli ba sechaba ka mesebetsi ea PCA le lits'ebeletso tse ling.</li>
    <li>PCA e hlalosetsa sechaba ka Litokelo tsa Botho le Molao oa Molao litšebelisanong tsa bona le mapolesa – ho tloha nakong ea ho tšoaroa ho fihlela ha ba le chankaneng.</li>
  </ul>
</div>
TEXT,


    'faq_h'      => 'Lipotso tse botsoang hangata',
    'q1'         => 'Ke mofuta ofe oa litletlebo tseo nka li hlahisang?',
    'a1'         => 'U ka fana ka litletlebo tsa ho nka masiba a mpshe,ho khakhatha, tlhekefetso ka motabo, Tshebeliso e mpe ea matla, kapa  litšebeletso tse mpe tsa mapolesa.',
    'q2'         => 'Na nka kenya tletlebo ka lebitso le sa tsejoeng?',
    'a2'         => 'E, litletlebo tse sa tsejoeng lia amoheleha, empa ho fana ka tlhaiso-leseling ea puisano ho re thusa ho latela nyeoe hantle.',
    'q3'         => 'Ke tla tseba joang hore tletlebo ea ka e se ntse e sebetsoa?',
    'a3'         => 'U tla fuoa nomoro ea GCR ’me u ka latela lintlafatso ho dashboard ea hau ha u se u kene ka hare.',
    'q4'         => 'Na nka kenya livideo kapa linepe e le bopaki?',
    'a4'         => 'E, foromo ea tletlebo e lumella ho kenya linepe le livideo ho tšehetsa nyeoe ea hau.',
    'q5'         => 'Ho etsahalang kamora ho kenya tletlebo?',
    'a5'         => 'PCA e netefatsa tletlebo ea hau, e abela mohlahlobi, ebe e qala lipatlisiso le ho ntlafatsa boemo ba nyeoe ea hau.',
    'contact_h'  => 'Ikopanye le Rona',
    'addr'       => '📍 Maseru West, Seterata sa QoQolosing,pela mohaho oa LEC',
    'phone'      => '📞 2231 2007',
    'call_btn'   => 'Re Letsetse Bakeng sa Thuso',
    'system'     => 'Sistimi ea PCA',
    'footer_txt' => 'Ho tsamaisa litletlebo khahlanong le sepolesa ka ponaletso le Katleho ho pharalla le Lesotho.',
    'quick'      => 'Likhokahanyo tse Potlakileng',
    'follow'     => 'Re Latelle',
    'admin_login'=> 'Kena e le Mookameli',
    'privacy'    => 'Leano la Lekunutu',
    'ask_st'     => 'Sesotho?',
    'ask_en'     => 'English?'
  ]
];
function __($k){global $tr,$lang;return $tr[$lang][$k]??$k;}
?>

<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>PCA Complaint System</title>
  <link rel="stylesheet" href="assets/pca-forms.css" />
  <style>:root {
  --primary: #002366;
  --accent: #FFD700;
  --light-bg: #F5F9FC;
  --text-color: #333333;
  --light-text: #FFFFFF;
}

body {
  margin: 0;
  font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
  background-color: var(--light-bg);
  color: var(--text-color);
  line-height: 1.6;
}

/* ─────── HEADER ─────── */
header {
  background: var(--primary);
  color: white;
  padding: 15px 30px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  border-bottom: 4px solid var(--accent);
}

header img {
  height: 60px;
  max-width: 100px;
  object-fit: contain;
}
header .header-logo { height: 80px; }
@media (max-width: 480px) {
  header .header-logo { height: 50px; }
}

header .header-lang {
  margin-left: auto;        /* far right, in line with the Login button below */
  padding-right: 10px;
}
header .header-lang .lang-switcher {
  display: inline-flex;
  align-items: center;
  gap: 0;                   /* no space between globe and ST/EN */
  color: #e5e9f2;
}
header .header-lang .lang-switcher span { margin: 0; padding: 0; }
header .header-lang .lang-switcher a {
  color: var(--accent);
  font-weight: bold;
  text-decoration: none;
  padding: 0 0 0 2px;
  margin: 0;
  min-width: 0;
}

header .info {
  max-width: 70%;
}

header h1 {
  margin: 0;
  font-size: 20px;
}
@media (max-width: 480px) {
  header h1 { font-size: 16px; }
  header p { font-size: 0.75rem; }
}

header p {
  margin: 5px 0 0;
  font-size: 0.9rem;
  opacity: 0.9;
}

/* ─────── NAVIGATION BAR ─────── */
html, body { overflow-x: hidden; max-width: 100%; }
* { box-sizing: border-box; }

nav {
  background: #00358a;
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 40px;
  box-shadow: 0 2px 5px rgba(0,0,0,0.1);
  position: relative;
}

.nav-links-wrap {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex: 1;
}

nav ul {
  list-style: none;
  padding: 0;
  display: flex;
  gap: 25px;
  margin: 0;
}

nav a {
  color: white;
  text-decoration: none;
  font-weight: bold;
  padding: 8px 20px;
  border: 2px solid transparent;
  border-radius: 4px;
  transition: color 0.3s, background-color 0.3s, border-color 0.3s;
  display: inline-block;
  min-width: 140px;
  text-align: center;
  position: relative;
}

nav a:after {
  content: '';
  position: absolute;
  width: 0;
  height: 2px;
  bottom: 0;
  left: 0;
  background-color: var(--accent);
  transition: width 0.3s;
}

nav a:hover:after {
  width: 100%;
}

/* ─────── HAMBURGER TOGGLE (mobile only) ─────── */
.nav-toggle {
  display: none;
  background: none;
  border: none;
  cursor: pointer;
  padding: 8px;
  z-index: 1001;
}
.nav-toggle span {
  display: block;
  width: 26px;
  height: 3px;
  margin: 5px 0;
  background: #fff;
  border-radius: 2px;
  transition: transform 0.25s ease, opacity 0.25s ease;
}
.nav-toggle.open span:nth-child(1) { transform: translateY(8px) rotate(45deg); }
.nav-toggle.open span:nth-child(2) { opacity: 0; }
.nav-toggle.open span:nth-child(3) { transform: translateY(-8px) rotate(-45deg); }

.nav-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.45);
  z-index: 999;
}
.nav-overlay.open { display: block; }

@media (max-width: 768px) {
  .nav-toggle { display: block; }

  nav .nav-links-wrap {
    position: fixed;
    top: 0;
    right: -100%;
    width: min(80vw, 320px);
    height: 100vh;
    background: #00358a;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    padding: 80px 20px 30px;
    gap: 0;
    transition: right 0.28s ease;
    z-index: 1000;
    overflow-y: auto;
    box-shadow: -4px 0 20px rgba(0,0,0,0.3);
  }
  nav .nav-links-wrap.open { right: 0; }

  nav ul {
    flex-direction: column;
    gap: 6px;
    width: 100%;
  }
  nav a {
    min-width: 0;
    width: 100%;
    text-align: left;
    padding: 14px 16px;
  }
  .dropdown-content {
    position: static !important;
    box-shadow: none !important;
    background: rgba(255,255,255,0.06) !important;
    margin: 4px 0 4px 12px;
    width: 100%;
  }
  .lang-login-wrap {
    flex-direction: column;
    align-items: stretch !important;
    gap: 10px;
    width: 100%;
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid rgba(255,255,255,0.2);
  }
  .login-btn { width: 100%; text-align: center; }
}

/* ─────── LOGIN BUTTON ─────── */
.lang-login-wrap {
  display: flex;
  align-items: center;
  gap: 15px;
}
.login-btn {
  height: 34px;
  background: var(--accent);
  color: var(--text-color);
  text-decoration: none;
  border-radius: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
  font-size: 14px;
  padding: 0 12px;
  border: 2px solid var(--accent);
  transition: background-color 0.3s, color 0.3s, border-color 0.3s;
}

.login-btn:hover {
  background: transparent;
  color: white;
  border-color: var(--accent);
  cursor: pointer;
}

/* ─────── HERO SECTION ─────── */
main {
  padding: 60px 40px;
  text-align: center;
  background: url('https://images.unsplash.com/photo-1581093196270-9a90ce5ef0b1?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80') no-repeat center center;
  background-size: cover;
  position: relative;
  color: white;
}

main:before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(0, 35, 102, 0.7);
}

main > * {
  position: relative;
}

/* ─────── BUTTONS ─────── */
.btn {
  background: var(--accent);
  color: var(--text-color);
  padding: 15px 30px;
  height: 50px;
  border-radius: 4px;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-top: 20px;
  font-weight: bold;
  border: 2px solid var(--accent);
  font-size: 16px;
  min-width: 200px;
}

.btn:hover {
  background: transparent;
  color: white;
}

/* ─────── SECTION STYLES ─────── */
section {
  max-width: 1200px;
  margin: 40px auto;
  padding: 40px;
  background: white;
  box-shadow: 0 3px 10px rgba(0,0,0,0.1);
  border-radius: 5px;
}

section h3 {
  color: var(--primary);
  font-size: 1.8rem;
  margin-bottom: 20px;
  padding-bottom: 10px;
  border-bottom: 2px solid var(--accent);
}

.highlight-box {
  background-color: var(--light-bg);
  padding: 30px;
  border-radius: 5px;
}

/* ─────── FAQ ─────── */
.faq-item {
  border-bottom: 1px solid #ddd;
  padding: 15px 0;
}

.faq-item h4 {
  margin: 0;
  cursor: pointer;
  position: relative;
  padding-left: 25px;
  font-size: 1.1rem;
  color: var(--primary);
}

.faq-item h4::before {
  content: '+';
  position: absolute;
  left: 0;
  top: 0;
  font-weight: bold;
}

.faq-item h4.open::before {
  content: '–';
}

.faq-item .answer {
  display: none;
  padding-top: 10px;
  color: #111111;    /* darker color */
  font-weight: bold; /* bold text */
}

.faq-item .answer.visible {
  display: block;
}

/* ─────── FOOTER ─────── */
footer {
  background: var(--primary);
  color: white;
  text-align: left;
  padding: 40px 20px;
  margin-top: 40px;
}

.footer-container {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-around;
  align-items: flex-start;
  gap: 40px;
  max-width: 1200px;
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



/* ─────── RESPONSIVE ─────── */
@media (max-width: 768px) {
  main {
    padding: 40px 20px;
  }
  header img { height: 50px; }
  .footer-container { flex-direction: column; gap: 20px; }
}

/* ─────── SERVICES DROPDOWN MENU ─────── */
nav ul li { position: relative; }
.dropdown .dropbtn { cursor: pointer; }
.dropdown-content {
  display: none; position: absolute; top: 100%; left: 0;
  background-color: #00358a; min-width: 260px;
  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
  border-radius: 4px; padding: 8px 0; z-index: 999;
}
.dropdown-content li { list-style: none; }
.dropdown-content li a {
  display: block; padding: 10px 15px; color: white; text-decoration: none;
  font-weight: 500; border-bottom: 1px solid rgba(255,255,255,.15);
  transition: background-color .3s, padding-left .3s;
}
.dropdown-content li a:hover { background-color: var(--accent); color: black; padding-left: 20px; }
.dropdown:hover .dropdown-content { display: block; }
.dropdown.open .dropdown-content { display: block; }
.dropdown:hover .dropbtn::after { transform: rotate(180deg); }
.dropdown.open .dropbtn::after { transform: rotate(180deg); }

/* ─────── SERVICE PAGE UTILITIES ─────── */
.breadcrumb { font-size: .9rem; color:#667; margin: 20px auto -10px; max-width:1200px; padding: 0 40px; }
.kpi-cards { display:grid; grid-template-columns: repeat(auto-fit,minmax(220px,1fr)); gap:16px; margin-top:10px;}
.kpi { background:var(--light-bg); padding:18px; border-radius:6px; border:1px solid #e6eef7;}
.kpi h4{margin:0 0 6px;color:var(--primary);}
.callout { background:#fffbe6; border-left:4px solid var(--accent); padding:14px 16px; border-radius:4px; margin:18px 0;}
.list-tight li{margin:6px 0;}
.badge{display:inline-block; background:#e7f0ff; border:1px solid #cfe0ff; padding:3px 8px; border-radius:999px; font-size:.8rem; color:#002a6c; margin-right:8px;}
.kpi-cards {
  display: flex;
  justify-content: space-between;
  margin-top: 20px;
}

.kpi {
  flex: 1;
  margin-right: 20px;
  padding: 15px;
  background-color: #f5f9fc;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.kpi h4 {
  font-size: 16px;
  color: #002366;
}

.kpi p {
  font-size: 24px;
  font-weight: bold;
  color: #FFD700;
}

.kpi .badge {
  margin-right: 5px;
  padding: 5px 10px;
  background-color: #FFD700;
  border-radius: 20px;
  color: #fff;
  font-size: 12px;
}

</style>

</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<header>
  <div style="display:flex;align-items:center;gap:20px">
    <a href="./?lang=<?= $lang ?>">
      <img src="assets/PCA logo.webp" alt="PCA Logo" class="header-logo"/>
    </a>
    <div class="info">
      <h1><?= __('org') ?></h1>
      <p><?= __('tagline') ?></p>
    </div>
  </div>
  <div class="header-lang">
    <?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?>
  </div>
</header>

<div class="nav-overlay" id="navOverlay"></div>

<nav>
  <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false">
    <span></span><span></span><span></span>
  </button>

  <div class="nav-links-wrap" id="navLinksWrap">
    <ul>
      <li><a href="./?lang=<?= $lang ?>"><?= __('home') ?></a></li>
      <li><a href="./?lang=<?= $lang ?>#about"><?= __('about') ?></a></li>
      <li><a href="./?lang=<?= $lang ?>#contact"><?= __('contact') ?></a></li>

      <!-- Services Tab -->
      <li class="dropdown">
        <a href="./?page=investigation&lang=<?= $lang ?>" class="dropbtn"><?= __('services') ?></a>
        <ul class="dropdown-content">
          <li><a href="./?page=investigation&lang=<?= $lang ?>"><?= __('investigation') ?></a></li>
          <li><a href="./?page=remedial&lang=<?= $lang ?>"><?= __('remedial') ?></a></li>
          <li><a href="./?page=awareness&lang=<?= $lang ?>"><?= __('awareness') ?></a></li>
          <li><a href="./?page=hr&lang=<?= $lang ?>"><?= __('hr') ?></a></li>
          <li><a href="./?page=community&lang=<?= $lang ?>"><?= __('community') ?></a></li>
        </ul>
      </li>

      <!-- Resources Tab -->
      <li class="dropdown">
        <a href="#" class="dropbtn"><?= __('resources') ?></a>
        <ul class="dropdown-content">
          <li><a href="./?page=crime_death_custody&lang=<?= $lang ?>">Death in Police Custody</a></li>
          <li><a href="./?page=crime_police_action&lang=<?= $lang ?>">Death from Police Action</a></li>
          <li><a href="./?page=crime_theft&lang=<?= $lang ?>">Theft</a></li>
          <li><a href="./?page=crime_sexual&lang=<?= $lang ?>">Sexual Offences (including rape)</a></li>
          <li><a href="./?page=crime_abuse_power&lang=<?= $lang ?>">Abuse of Power</a></li>
          <li><a href="./?page=crime_assault&lang=<?= $lang ?>">Assault (GBH & common)</a></li>
          <li><a href="./?page=crime_service_delivery&lang=<?= $lang ?>">Poor Service Delivery</a></li>
          <li><a href="./?page=crime_negligence&lang=<?= $lang ?>">Negligence of Duty</a></li>
          <li><a href="./?page=crime_other&lang=<?= $lang ?>">Other Misconducts</a></li>
        </ul>
      </li>
    </ul>

    <div class="lang-login-wrap">
      <a href="login?lang=<?= $lang ?>" class="login-btn"><?= __('login') ?></a>
    </div>
  </div>
</nav>

<script>
(function () {
  var toggle = document.getElementById('navToggle');
  var panel = document.getElementById('navLinksWrap');
  var overlay = document.getElementById('navOverlay');

  function closeNav() {
    toggle.classList.remove('open');
    toggle.setAttribute('aria-expanded', 'false');
    panel.classList.remove('open');
    overlay.classList.remove('open');
  }
  function openNav() {
    toggle.classList.add('open');
    toggle.setAttribute('aria-expanded', 'true');
    panel.classList.add('open');
    overlay.classList.add('open');
  }

  toggle.addEventListener('click', function () {
    if (panel.classList.contains('open')) closeNav(); else openNav();
  });
  overlay.addEventListener('click', closeNav);

  // Close the mobile menu after tapping a plain link (but not a dropdown toggle).
  panel.querySelectorAll('a:not(.dropbtn)').forEach(function (a) {
    a.addEventListener('click', closeNav);
  });

  // Dropdown submenus: click/tap to open (works on both touch and desktop;
  // the CSS :hover rule still gives desktop mouse users the old behavior too).
  document.querySelectorAll('.dropdown > .dropbtn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      var parentLi = btn.closest('.dropdown');
      var isOpen = parentLi.classList.contains('open');
      document.querySelectorAll('.dropdown.open').forEach(function (d) { d.classList.remove('open'); });
      if (!isOpen) {
        e.preventDefault();
        parentLi.classList.add('open');
      }
    });
  });
})();
</script>


<?php if ($page === ''): /* ───────────── HOME CONTENT ───────────── */ ?>
  <main>
    <h2><?= __('welcome_h') ?></h2>
    <p><?= __('welcome_p') ?></p>
    <a href="registration?lang=<?= $lang ?>" class="btn"><?= __('register') ?></a>
  </main>

  <section id="about">
    <h3><?= __('about_h') ?></h3>
    <div class="highlight-box"><p><?= __('about_p') ?></p></div>
  </section>

  <section id="faq">
    <h3><?= __('faq_h') ?></h3>
    <div class="highlight-box">
      <?php for($i=1;$i<=5;$i++): ?>
        <div class="faq-item">
          <h4 onclick="toggleAnswer(this)"><?= __('q'.$i) ?></h4>
          <div class="answer"><?= __('a'.$i) ?></div>
        </div>
      <?php endfor; ?>
    </div>
  </section>

  <section id="contact">
    <h3 style="text-align:center;"><?= __('contact_h') ?></h3>
    <div class="highlight-box" style="text-align:center; line-height:1.6;">
      <?php 
        $contacts = ['2231 2007', '2231 1966', '2231 7841'];
        $firstNumber = preg_replace('/\s+/', '', $contacts[0]);
      ?>
      <p><strong>CONTACTS:</strong><br><?= implode('<br>', $contacts) ?></p>
      <p>
        <strong>PHYSICAL ADDRESS:</strong><br>
        HOUSE NUMBER 71<br>QOQOLOSING STREET<br>MASERU - WEST
      </p>
      <p><strong>EMAIL:</strong>
        <a href="mailto:info@pca.org.ls" style="color:var(--primary);">info@pca.org.ls</a>
      </p>
      <a href="tel:+266<?= $firstNumber ?>" class="btn" style="display:inline-block; margin-top:10px;">
        <?= __('call_btn') ?>
      </a>
    </div>
  </section>

<?php else: /* ───────────── SERVICE PAGES (INLINE) ───────────── */ ?>

  <div class="breadcrumb">
    <a href="./?lang=<?= $lang ?>" style="text-decoration:none;"><strong><?= __('home') ?></strong></a> ›
    <?php if (in_array($page, ['investigation','remedial','awareness','hr','community'])): ?>
        <span><strong><?= __('services') ?></strong></span>
    <?php elseif (strpos($page,'crime_') === 0): ?>
        <span><strong><?= __('resources') ?></strong></span>
    <?php else: ?>
        <span><strong><?= __('services') ?></strong></span>
    <?php endif; ?>
</div>

  <?php if ($page === 'investigation'): ?>
    <section id="services-investigation">
      <h3><strong><?= __('investigation') ?></strong></h3>
      <div class="highlight-box">
        <p>
          PCA receives, registers, and investigates complaints about alleged misconduct by members of the LMPS. 
          Typical matters include: deaths in custody or following police action, assault and ill-treatment, sexual offences, 
          corruption or theft, abuse of power, unlawful arrest or detention, and negligence or poor service delivery.
        </p>

        <div class="kpi-cards">
          <div class="kpi">
            <h4><strong>What we do during investigations</strong></h4>
            <ul class="list-tight">
              <li>Register the complaint and issue a unique case/reference number (e.g., GCR).</li>
              <li>Conduct intake interviews and preserve digital/physical evidence (photos, videos, medical notes).</li>
              <li>Request records from LMPS (occurrence books, custody logs, use-of-force forms) where appropriate.</li>
              <li>Interview complainants, witnesses, and implicated officers.</li>
              <li>Undertake site inspections and scene reconstruction where needed.</li>
            </ul>
          </div>
          <div class="kpi">
            <h4><strong>Guiding principles</strong></h4>
            <p><span class="badge">Independence</span><span class="badge">Impartiality</span><span class="badge">Lawfulness</span><span class="badge">Confidentiality</span></p>
            <p>We aim to ensure fairness to both complainants and officers while protecting the public interest.</p>
          </div>
        </div>

        <div class="callout">
          <strong>Evidence uploads:</strong> You may submit photos, videos, or documents that support your allegation.
        </div>

        <h4><strong>Investigation outcomes</strong></h4>
        <ul class="list-tight">
          <li>Findings report with facts established and analysis.</li>
          <li>Recommendations to the Police Authority/Commissioner (see “Remedial Actions”).</li>
          <li>Referral to other bodies where relevant (e.g., prosecution or specialist services).</li>
        </ul>
        <!-- Horizontal Statistics Cards -->
        <div class="kpi-cards">
          <div class="kpi">
            <h4><strong>Total Complaints Received</strong></h4>
            <p><strong>125</strong></p> <!-- Replace with dynamic PHP variable if needed -->
          </div>
          <div class="kpi">
            <h4><strong>Ongoing Investigations</strong></h4>
            <p><strong>45</strong></p> <!-- Replace with dynamic PHP variable if needed -->
          </div>
          <div class="kpi">
            <h4><strong>Closed Cases</strong></h4>
            <p><strong>75</strong></p> <!-- Replace with dynamic PHP variable if needed -->
          </div>
          <div class="kpi">
            <h4><strong>Recommendations Made</strong></h4>
            <p><strong>20</strong></p> <!-- Replace with dynamic PHP variable if needed -->
          </div>
        </div>
        <p style="margin-top:16px">
          <a class="btn" href="registration?lang=<?= $lang ?>"><strong>File a Complaint</strong></a>
        </p>
      </div>
    </section>

  <?php elseif ($page === 'remedial'): ?>
    <section id="services-remedial">
      <h3><strong><?= __('remedial') ?></strong></h3>
      <div class="highlight-box">
        <p>
          Following each investigation, PCA prepares a report and issues recommendations to the competent authority. 
          Recommendations are tailored to the gravity of misconduct, systemic risks identified, and the need to prevent recurrence.
        </p>

        <h4><strong>Types of recommendations</strong></h4>
        <ul class="list-tight">
          <li><strong>Disciplinary:</strong> warning, suspension, demotion, or dismissal in line with applicable procedures.</li>
          <li><strong>Criminal referral:</strong> refer a matter for prosecutorial consideration when criminal conduct is indicated.</li>
          <li><strong>Administrative & policy reform:</strong> amend SOPs, reporting lines, custody management, and record-keeping.</li>
          <li><strong>Training & supervision:</strong> targeted human-rights training, command oversight, and mentorship.</li>
        </ul>

        <div class="callout">
          <strong>Follow-up & monitoring:</strong> PCA may seek updates on implementation progress and record compliance.
        </div>

        <h4><strong>What complainants can expect</strong></h4>
        <ul class="list-tight">
          <li>Notification that the investigation has concluded.</li>
          <li>High-level summary of findings, subject to legal/privacy limits.</li>
          <li>Whether recommendations have been issued to the relevant authority.</li>
        </ul>
      </div>
    </section>

  <?php elseif ($page === 'awareness'): ?>
    <section id="services-awareness">
      <h3><strong><?= __('awareness') ?></strong></h3>
      <div class="highlight-box">
        <p>
          PCA conducts outreach to inform communities and stakeholders about rights, responsibilities, and complaint pathways. 
          Outreach strengthens trust between the public and policing services and encourages early reporting.
        </p>

        <h4><strong>Core activities</strong></h4>
        <ul class="list-tight">
          <li>Community meetings and roadshows explaining how to report misconduct.</li>
          <li>Information materials: leaflets, radio spots, and social media notices.</li>
          <li>Engagements with public authorities, NGOs, and traditional leaders.</li>
          <li>School and youth sessions on rights during police encounters.</li>
        </ul>

        <div class="kpi-cards">
          <div class="kpi">
            <h4><strong>Key messages</strong></h4>
            <ul class="list-tight">
              <li>Respect for human rights and the rule of law.</li>
              <li>Accountability and professionalism in policing.</li>
              <li>How to document incidents safely and lawfully.</li>
            </ul>
          </div>
          <div class="kpi">
            <h4><strong>Impact</strong></h4>
            <p>Better reporting quality, earlier intervention, and improved community-police relations.</p>
          </div>
        </div>
      </div>
    </section>

  <?php elseif ($page === 'hr'): ?>
    <section id="services-hr">
      <h3><strong><?= __('hr') ?></strong></h3>
      <div class="highlight-box">
        <p>
          PCA supports human-rights sensitization across policing and communities. 
          Sessions emphasise lawful arrest and detention, proportional use of force, non-discrimination, and dignity.
        </p>

        <h4><strong>Who we train</strong></h4>
        <ul class="list-tight">
          <li>Police officers (recruits and in-service).</li>
          <li>Community leaders, civil society partners, and public officials.</li>
          <li>Youth and vulnerable groups on safeguards and complaint mechanisms.</li>
        </ul>

        <h4><strong>Training focus areas</strong></h4>
        <ul class="list-tight">
          <li>Rights on arrest, custody safeguards, and record-keeping.</li>
          <li>Prohibition of torture and ill-treatment; duty of care.</li>
          <li>Sexual-offence handling standards and survivor-centred approaches.</li>
          <li>Professional standards, ethics, and anti-corruption.</li>
        </ul>
      </div>
    </section>

  <?php elseif ($page === 'community'): ?>
    <section id="services-community">
      <h3><strong><?= __('community') ?></strong></h3>
      <div class="highlight-box">
        <p>
          PCA collaborates with local councils, chiefs, civil society, and faith-based organisations to address recurring concerns and promote safety. 
          Community dialogues help surface patterns, support early resolution, and build mutual trust.
        </p>

        <h4><strong>Engagement methods</strong></h4>
        <ul class="list-tight">
          <li>Community complaint days and mobile help-desks.</li>
          <li>Issue-specific forums (e.g., youth safety, GBV, custody conditions).</li>
          <li>Feedback loops on recommendations and implementation progress.</li>
        </ul>

        <div class="callout">
          <strong>Want to host an outreach or dialogue?</strong>
          Email <a href="mailto:info@pca.org.ls">info@pca.org.ls</a> with the subject “Community Engagement”.
        </div>
      </div>
    </section>
<?php elseif (strpos($page,'crime_') === 0): ?>
  <section id="<?= e($page) ?>">
    <div class="breadcrumb">
      <a href="./?lang=<?= $lang ?>"><strong><?= __('home') ?></strong></a> ›
      <span><strong><?= __('resources') ?></strong></span>
    </div>

    <h3><strong><?= __('resources') ?></strong></h3>
    <div class="highlight-box">
      <?php
        switch($page){
          case 'crime_death_custody':
            echo '<h4>Death in Police Custody</h4>
                  <p>Every person has the right to life. When someone dies while in police custody, PCA investigates to see what happened. This includes checking if the person was treated properly, given medical care, and if the death could have been prevented.</p>
                  <p><strong>Example:</strong> A person arrested for theft collapses in the holding cell and dies. PCA will investigate whether the police provided water, medical attention, and safe conditions.</p>';
            break;

          case 'crime_police_action':
            echo '<h4>Death from Police Action</h4>
                  <p>Sometimes police may use force during arrests or crowd control. The Constitution allows police to protect the public but not to harm people unnecessarily. PCA checks whether the force was reasonable and legal.</p>
                  <p><strong>Example:</strong> During a protest, police fire rubber bullets, and someone dies. PCA will investigate if the officers acted according to the law.</p>';
            break;

          case 'crime_theft':
            echo '<h4>Theft by Police</h4>
                  <p>Police officers are not allowed to steal from citizens. Taking someone\'s property without permission is illegal. PCA investigates complaints of theft to hold officers accountable.</p>
                  <p><strong>Example:</strong> An officer takes money from a person they stopped for questioning. PCA can investigate and recommend disciplinary action or prosecution.</p>';
            break;

          case 'crime_sexual':
            echo '<h4>Sexual Offences (including rape)</h4>
                  <p>Everyone has the right to be safe from sexual abuse. Police officers cannot force or harass anyone sexually. PCA investigates these crimes to protect victims and enforce the law.</p>
                  <p><strong>Example:</strong> A complainant reports that an officer touched them inappropriately during questioning. PCA will investigate and take appropriate action.</p>';
            break;

          case 'crime_abuse_power':
            echo '<h4>Abuse of Power</h4>
                  <p>Police officers must follow the law and not misuse their authority. Misuse of power includes threatening people, demanding bribes, or arresting people without reason.</p>
                  <p><strong>Example:</strong> An officer arrests someone just to get money from their family. PCA investigates to stop abuse and hold the officer accountable.</p>';
            break;

          case 'crime_assault':
            echo '<h4>Assault (GBH & common)</h4>
                  <p>Everyone has the right to physical safety. Assault is when someone causes harm or injury to another person. PCA investigates cases of assault by police officers.</p>
                  <p><strong>Example:</strong> An officer hits a person during a dispute, causing injury. PCA will look into the case, gather evidence, and recommend action.</p>';
            break;

          case 'crime_service_delivery':
            echo '<h4>Poor Service Delivery</h4>
                  <p>Police have a duty to serve the public properly. Poor service includes ignoring complaints, delaying investigations, or not following up on reports.</p>
                  <p><strong>Example:</strong> A person reports a theft, but the police do not investigate for weeks. PCA may intervene to ensure the complaint is addressed.</p>';
            break;

          case 'crime_negligence':
            echo '<h4>Negligence of Duty</h4>
                  <p>Negligence is when officers fail to do their job properly, which can harm people. PCA investigates these cases to prevent mistakes and protect rights.</p>
                  <p><strong>Example:</strong> An officer fails to document a crime scene correctly, destroying evidence. PCA can take action to ensure accountability.</p>';
            break;

          case 'crime_other':
            echo '<h4>Other Misconducts</h4>
                  <p>This includes any other actions by police that violate the law or Constitution but are not listed above. PCA handles complaints to ensure justice.</p>
                  <p><strong>Example:</strong> Officers using offensive language, harassment, or discrimination against citizens. PCA investigates and provides guidance or disciplinary measures.</p>';
            break;

          default:
            echo '<p>No information available.</p>';
        }
      ?>
    </div>
  </section>

  <?php else: ?>
    <section>
      <h3><strong><?= __('services') ?></strong></h3>
      <div class="highlight-box">
        <p>Invalid or missing service. Please choose a service from the menu.</p>
      </div>
    </section>
  <?php endif; ?>

<?php endif; /* end router */ ?>


<footer>
  <div class="footer-container">
    <div class="footer-section">
      <img src="assets/PCA logo.webp" class="footer-logo" alt="PCA Logo">
      <p><strong><?= __('system') ?></strong></p>
      <p><?= __('footer_txt') ?></p>
      <a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a>
    </div>
    <div class="footer-section">
      <h4><?= __('quick') ?></h4>
      <ul>
        <li><a href="./?lang=<?= $lang ?>#about"><?= __('about') ?></a></li>
        <li><a href="./?lang=<?= $lang ?>#contact"><?= __('contact') ?></a></li>
        <li><a href="privacy_policy?lang=<?= $lang ?>"><?= __('privacy') ?></a></li>
        <li><a href="./?lang=<?= $lang ?>#faq"><?= __('faqs') ?></a></li>
      </ul>
    </div>
    <div class="footer-section">
      <h4><?= __('follow') ?></h4>
      <a href="https://web.facebook.com/profile.php?id=61565181047044"
         target="_blank" rel="noopener noreferrer"
         style="display:inline-flex; align-items:center; text-decoration:none; color:inherit;">
        <img src="assets/facebook.png" style="height:30px; margin-right:10px;" alt="Facebook">
        Facebook Page
      </a>
    </div>
  </div>

  <div class="footer-bottom">
    © <span id="year"></span> Police Complaints Authority Lesotho. All Rights Reserved.
  </div>
</footer>

<script>
function toggleAnswer(el){
  const ans=el.nextElementSibling;
  el.classList.toggle('open');
  ans.classList.toggle('visible');
}
document.addEventListener('DOMContentLoaded',()=>{
  document.getElementById('year').textContent=new Date().getFullYear();
});
</script>
</body>
</html>