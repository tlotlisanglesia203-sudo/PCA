<?php
/**
 * complaint_form
 * Public complaint-filing form (multi-field, bilingual en/st). This file
 * handles its own submission directly (see the POST block below) - the
 * separate submit_form.php file is NOT used by this form (see the note on
 * submit_form.php itself).
 *
 * The form is a 3-step wizard: Section A (your details), Section B
 * (complaint details), Section C (review everything + submit). Progress
 * is auto-saved to the browser's localStorage as the user fills it in, so
 * if their connection drops or their phone switches off, reopening this
 * page restores their answers and returns them to the section they were
 * on (file selections can't be restored - the resume banner tells the
 * user to re-attach files if needed).
 *
 * Complainants can now identify with either a National ID or a Passport,
 * and give either a phone number or an email as their contact. Requires
 * the `complaints.ID Type` and `complaints.Contact Type` columns added in
 * db_migrations.sql. Uses assets/pca-forms.css for the numbered-step
 * wizard, button/input styling, tooltips and required-field markers -
 * keep this page's design in sync with registration, login and
 * track.
 * Access: public.
 */

/* --- Public Session --- */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_force_https();

/* --- Language Handling --- */
if (isset($_GET['lang'])) {
    $_SESSION['lang'] = ($_GET['lang'] === 'st') ? 'st' : 'en';
}
$lang = $_SESSION['lang'] ?? 'en';

/* --- Translation Dictionary --- */
$tr = [
    'en' => [
        'form_title' => 'Complaint Form',
        'full_name' => 'Full Name:',
        'contact' => 'Contact Info:',
        'id_number' => 'National ID',
        'id_type' => 'Identification Type:',
        'id_type_national' => 'National ID',
        'id_type_passport' => 'Passport',
        'id_number_passport' => 'Passport Number',
        'contact_type' => 'Contact Type:',
        'contact_type_phone' => 'Phone Number',
        'contact_type_email' => 'Email Address',
        'contact_phone_label' => 'Contact Info (Phone Number):',
        'contact_email_label' => 'Contact Info (Email Address):',
        'district_other' => 'Please specify your district:',
        'region' => 'Region:',
        'select_region' => 'Select Region',
        'north' => 'North',
        'central' => 'Central',
        'south' => 'South',
        'complaint_type' => 'Type of Complaint:',
        'select_type' => 'Select',
        'abuse' => 'Abuse of Power',
        'negligence' => 'Negligence of duty',
        'assault' => 'Assault-GBH and common',
        'theft' => 'Theft',
        'service' => 'Poor Service Delivery',
        'offence' => 'Sexual offences',
        'death' => 'Death in police custody',
        'other' => 'Other',
        'incident_date' => 'Date & Time of Incident:',
        'location' => 'Incident Location (where the incident occurred):',
        'description' => 'Description (write full details of the incident):',
        'officers_involved' => 'Officers Involved (if known):',
        'evidence' => 'Upload Evidence (PDF, images, video, audio, Word, etc.) (optional):',
        'submit_btn' => 'Submit Complaint',
        'success_msg' => '✅ Complaint submitted successfully. GCR Number:',
        'error_prefix' => 'Error:',
        'quick_links' => 'Quick Links',
        'follow_us' => 'Follow Us',
        'about_us' => 'About Us',
        'contact_us' => 'Contact',
        'privacy' => 'Privacy Policy',
        'faqs' => 'FAQs',
        'footer_text' => 'Managing police complaints transparently and efficiently across Lesotho.',
        /* NEW KEYS */
        'district' => 'District:',
        'region_auto' => 'Region:',
        'gender' => 'Gender:',
        'male' => 'Male',
        'female' => 'Female',
        'current_location' => 'Current Location (where you live):',
        'witness_name' => 'Witness Full Name (must be 18+):',
        'witness_over18' => 'I confirm the witness is 18 years or older.',
        'witness_contacts' => 'Witness Contacts:',
        'next_of_kin_name' => 'Next of Kin Full Names(write relationship with this individual in brackets):',
        'next_of_kin_address' => 'Next of Kin Address:',
        'id_photo' => 'Upload ID Photo:',
        'oath' => 'I understand and agree that providing false information is a serious offense and may lead to legal consequences.',
        /* SECTION WIZARD */
        'section_a_title' => 'Section A: Your Details',
        'section_b_title' => 'Section B: Complaint Details',
        'section_c_title' => 'Section C: Review & Submit',
        'step_label' => 'Step',
        'of_label' => 'of',
        'next_btn' => 'Next',
        'back_btn' => 'Back',
        'edit_btn' => 'Edit',
        'review_intro' => 'Please review the information below. Click "Edit" next to any section to make changes before submitting.',
        'review_section_a' => 'Your Details',
        'review_section_b' => 'Complaint Details',
        'not_provided' => 'Not provided',
        /* SAVE / RESUME */
        'resume_banner' => "We found a saved draft from your last visit. You can continue where you left off below. Note: any file you'd selected before will need to be re-attached.",
        'start_over_btn' => 'Start Over',
        'autosave_note' => 'Your progress on this form is saved automatically on this device, so you can safely continue later if you lose your connection.',
    ],
    'st' => [
        'form_title' => 'Foromo ea Tletlebo',
        'full_name' => 'Mabitso le Felletseng:',
        'contact' => 'Linomoro tsa Mohala:',
        'id_number' => 'ID ea Naha',
        'id_type' => 'Mofuta oa Boitsebiso:',
        'id_type_national' => 'ID ea Naha',
        'id_type_passport' => 'Passport',
        'id_number_passport' => 'Nomoro ea Passport',
        'contact_type' => 'Mofuta oa Boikopanyo:',
        'contact_type_phone' => 'Nomoro ea Mohala',
        'contact_type_email' => 'Aterese ea Imeile',
        'contact_phone_label' => 'Boikopanyo (Nomoro ea Mohala):',
        'contact_email_label' => 'Boikopanyo (Aterese ea Imeile):',
        'district_other' => 'Ka kopo bolela setereke sa hau:',
        'region' => 'Sebaka:',
        'select_region' => 'Khetha Sebaka',
        'north' => 'Leboea',
        'central' => 'Bohareng',
        'south' => 'Boroa',
        'complaint_type' => 'Mofuta oa Tletlebo:',
        'select_type' => 'Khetha',
        'bribery' => 'Tjotjo',
        'abuse' => 'Tšebeliso e Mpe ea Matla',
        'negligence' => 'Ho se Tsotelle',
        'assault' => 'Ho Khakhatha',
        'rape' => 'Tlhekefetso ka Motabo',
        'service' => 'Tšebeletso e Mpe',
        'other' => 'Tse Ling',
        'incident_date' => 'Letsatsi le Nako ea Ketsahalo:',
        'location' => 'Sebaka sa Ketsahalo (moo ketsahalo e etsahetseng):',
        'description' => 'Tlhaloso (ngola lintlha tsohle ka botlalo):',
        'officers' => 'Mapolesa a Amelang:',
        'evidence' => 'Kenya Bopaki (PDF, litšoantšo, livideo, molumo, Word, jj.) (bo ikhethang):',
        'submit_btn' => 'Romela Tletlebo',
        'success_msg' => '✅ Tletlebo e rometsoe ka katleho. Nomoro ea GCR:',
        'error_prefix' => 'Phoso:',
        'quick_links' => 'Likhokahanyo tse Potlakileng',
        'follow_us' => 'Re Latelle',
        'about_us' => 'Ka Rona',
        'contact_us' => 'Re letesetse',
        'privacy' => 'Leano la Lekunutu',
        'faqs' => 'Lipotso tse Botsoang Hangata',
        'footer_text' => 'Re sebetsana ka ponaletso le katleho litletlebo tsa sepolesa ho phatlalla le Lesotho.',
        /* NEW KEYS */
        'district' => 'Setereke:',
        'region_auto' => 'Sebaka:',
        'gender' => 'Boleng:',
        'male' => 'Monna',
        'female' => 'Mosali',
        'current_location' => 'Sebaka sa hajoale (moo u lulang):',
        'witness_name' => 'Lebitso la Paki (e be kaholimo ho 18):',
        'witness_over18' => 'Ke netefatsa hore paki e kaholimo ho lilemo tse 18.',
        'witness_contacts' => 'Lintlha tsa Paki:',
        'next_of_kin_name' => 'Mabitso a Mohau:',
        'next_of_kin_address' => 'Aterese ea Mohau:',
        'id_photo' => 'Kenya Foto ea ID:',
        'oath' => 'Kea utloisisa hore ho fana ka tlhaiso-leseling e fosahetseng ke phoso e tebileng ’me ho ka fella ka likotlo tsa molao.',
        /* SECTION WIZARD */
        'section_a_title' => 'Karolo A: Lintlha tsa Hau',
        'section_b_title' => 'Karolo B: Lintlha tsa Tletlebo',
        'section_c_title' => 'Karolo C: Hlahloba u be u Romele',
        'step_label' => 'Mohato',
        'of_label' => 'ho',
        'next_btn' => 'E latelang',
        'back_btn' => 'Morao',
        'edit_btn' => 'Fetola',
        'review_intro' => 'Ka kopo hlahloba lintlha tse ka tlase. Tobetsa "Fetola" haufi le karolo efe kapa efe ho etsa liphetoho pele u romela.',
        'review_section_a' => 'Lintlha tsa Hau',
        'review_section_b' => 'Lintlha tsa Tletlebo',
        'not_provided' => 'Ha e a fanoe',
        /* SAVE / RESUME */
        'resume_banner' => 'Re fumane foromo eo u neng u e tlatsa ha u ne u tla lekhetlong le fetileng. U ka tsoela pele moo u neng u khaotse teng ka tlase. Hlokomela: lifaele tseo u neng u li khethile pele li tla hloka ho kenngoa hape.',
        'start_over_btn' => 'Qala Hosasa',
        'autosave_note' => 'Tsoelo-pele ea hau foromong ena e bolokoa ka boitsebo sesebelisoang sena, e le hore u ka tsoela pele hamorao haeba kamano ea hau ea inthanete e khaotse.',
    ]
];

function __($key) {
    global $tr, $lang;
    return $tr[$lang][$key] ?? $key;
}

// --- DB logic ---
$success = false;
$error = "";
$sessUser = $_SESSION['user'] ?? null;
$prefilledIdNumber = $sessUser['id_number'] ?? '';
$prefilledFullName = $sessUser['full_name'] ?? '';

// Show the result of a successful submission once (Post/Redirect/Get - a refresh can't file it twice).
if (!empty($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

const PCA_COMPLAINT_TYPES = ['Death in police custody', 'Negligence of duty', 'Assault-GBH and Common', 'Theft',
                             'Poor Service Delivery', 'Abuse of Power', 'Sexual offences', 'Other'];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["oath"])) {
    csrf_verify();
    require_once __DIR__ . '/../private/db.php';

    $en = ($lang === 'en');
    $errs = [];

    // Honeypot: real people never fill this hidden field.
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $_SESSION['flash_success'] = __('success_msg') . ' X-' . date('Y') . '-0000';
        header('Location: complaint_form');
        exit();
    }
    if (pca_rate_limited($conn, 'complaint', 10, 3600)) {
        $errs[] = $en ? 'Too many submissions from your network. Please try again later.' : 'Litletlebo tse ngata haholo. Ka kopo leka hape hamorao.';
    }

    $name        = pca_clean((string) ($_POST["name"] ?? ''), 150);
    $id_type     = ($_POST["id_type"] ?? 'national_id') === 'passport' ? 'passport' : 'national_id';
    $id_number   = pca_clean((string) ($_POST["id_number"] ?? ''), 20);
    $contact_type= ($_POST["contact_type"] ?? 'phone') === 'email' ? 'email' : 'phone';
    $contact     = pca_clean((string) ($_POST["contact"] ?? ''), 150);
    $type        = pca_clean((string) ($_POST["type"] ?? ''), 150);
    $incidentLoc = pca_clean((string) ($_POST["location"] ?? ''), 255);
    $currentLoc  = pca_clean((string) ($_POST["current_location"] ?? ''), 255);
    $description = pca_clean((string) ($_POST["description"] ?? ''), 8000);
    $officers    = pca_clean((string) ($_POST["officers"] ?? ''), 2000);
    $region_raw  = pca_clean((string) ($_POST["region"] ?? ''), 100);
    $gender      = (string) ($_POST["gender"] ?? '');
    $witnessName = pca_clean((string) ($_POST["witness_name"] ?? ''), 150);
    $witnessTel  = pca_clean((string) ($_POST["witness_contacts"] ?? ''), 150);
    $kinName     = pca_clean((string) ($_POST["next_of_kin_name"] ?? ''), 150);
    $kinAddress  = pca_clean((string) ($_POST["next_of_kin_address"] ?? ''), 255);
    $district    = ($_POST["district"] ?? '') === 'Other'
        ? pca_clean((string) ($_POST["district_other"] ?? ''), 100)
        : pca_clean((string) ($_POST["district"] ?? ''), 100);

    if ($name === '' || $description === '' || $incidentLoc === '' || $currentLoc === '' || $district === '' || $region_raw === '') {
        $errs[] = $en ? 'Please fill in all required fields.' : 'Ka kopo tlatsa libaka tsohle tse hlokahalang.';
    }
    if (!in_array($gender, ['Male', 'Female'], true)) { $errs[] = $en ? 'Please select a gender.' : 'Ka kopo khetha bong.'; }
    if (!in_array($type, PCA_COMPLAINT_TYPES, true)) { $errs[] = $en ? 'Please select a complaint type.' : 'Ka kopo khetha mofuta oa tletlebo.'; }
    if ($contact_type === 'email' ? !pca_valid_email($contact) : !preg_match('/^[0-9+()\- ]{6,20}$/', $contact)) {
        $errs[] = $en ? 'Please enter a valid contact phone number or email address.' : 'Ka kopo kenya nomoro ea mohala kapa imeile e nepahetseng.';
    }
    if ($id_number !== '') {
        $okId = $id_type === 'national_id' ? preg_match('/^\d{12}$/', $id_number) : preg_match('/^[A-Za-z0-9]{6,12}$/', $id_number);
        if (!$okId) { $errs[] = $en ? 'The ID / passport number format is not valid.' : 'Sebopeho sa nomoro ea ID/pasepoto ha se nepahale.'; }
    }

    $incidentTs = trim((string) ($_POST["incident_date"] ?? '')) !== '' ? strtotime((string) $_POST["incident_date"]) : time();
    if ($incidentTs === false || $incidentTs > time() + 86400 || $incidentTs < strtotime('1990-01-01')) {
        $errs[] = $en ? 'The incident date is not valid.' : 'Letsatsi la ketsahalo ha le nepahale.';
        $incidentTs = time();
    }
    $incident_date  = date("Y-m-d H:i:s", $incidentTs);
    $submitted_date = date("Y-m-d H:i:s");

    // Evidence + ID photo (validated by real content type and size)
    $ev = $_FILES['evidence'] ?? null;
    if ($ev && is_array($ev['error'])) {   // tolerate <input name="evidence[]">
        $ev = ['name' => $ev['name'][0] ?? '', 'type' => $ev['type'][0] ?? '', 'tmp_name' => $ev['tmp_name'][0] ?? '', 'error' => $ev['error'][0] ?? UPLOAD_ERR_NO_FILE, 'size' => $ev['size'][0] ?? 0];
    }
    $evidence = pca_read_upload($ev);
    $idPhoto  = pca_read_upload($_FILES['id_photo'] ?? null);
    if (is_string($evidence)) { $errs[] = $evidence; $evidence = null; }
    if (is_string($idPhoto))  { $errs[] = $idPhoto;  $idPhoto = null; }

    // Region abbreviation for the GCR number
    $region_clean = strtolower($region_raw);
    $region_abbr = strpos($region_clean, 'north') !== false ? 'N'
                 : (strpos($region_clean, 'central') !== false ? 'C'
                 : (strpos($region_clean, 'south') !== false ? 'S' : 'X'));
    $region_district = $region_abbr . " - " . $district;

    $userId = !empty($sessUser['id']) ? (int) $sessUser['id'] : null;
    $oath = 1;
    $status = "Pending";

    if (!$errs) {
        pca_rate_hit($conn, 'complaint');
        $conn->begin_transaction();
        $tmpGcr = 'TMP-' . bin2hex(random_bytes(8));
        $sql = "INSERT INTO complaints
            (`GCR Number`, `Region`, `Full Name`, `Gender`, `Contact Info`, `Contact Type`, `ID Number`, `ID Type`, `user_id`,
             `Type of Complaint`, `DATE`, `Location`, `Current Location`, `Description`, `Evidence`, `ID Photo`,
             `Officers Involved`, `Witness Name`, `Witness Contacts`, `Next of Kin Name`, `Next of Kin Address`,
             `Status`, `submitted_date`, `Oath Accepted`)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $conn->prepare($sql);
        $noBlob = null;
        $stmt->bind_param("ssssssssi" . "sssss" . "bb" . "sssss" . "ss" . "i",
            $tmpGcr, $region_district, $name, $gender, $contact, $contact_type, $id_number, $id_type, $userId,
            $type, $incident_date, $incidentLoc, $currentLoc, $description, $noBlob, $noBlob,
            $officers, $witnessName, $witnessTel, $kinName, $kinAddress,
            $status, $submitted_date, $oath);
        if ($evidence) { $stmt->send_long_data(14, $evidence['data']); }
        if ($idPhoto)  { $stmt->send_long_data(15, $idPhoto['data']); }
        $ok = $stmt->execute();
        $newId = $ok ? (int) $conn->insert_id : 0;
        $stmt->close();

        if ($ok && $newId > 0) {
            // GCR comes from the row's own auto-increment id -> unique even under simultaneous submissions.
            $gcr = $region_abbr . '-' . date('Y') . '-' . str_pad((string) $newId, 4, '0', STR_PAD_LEFT);
            $u = $conn->prepare("UPDATE complaints SET `GCR Number` = ? WHERE id = ?");
            $u->bind_param("si", $gcr, $newId);
            $ok = $u->execute();
            $u->close();
        }
        if ($ok) {
            $conn->commit();
            $_SESSION['flash_success'] = __('success_msg') . " " . $gcr;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: complaint_form?lang=' . $lang);
            exit();
        }
        $conn->rollback();
        error_log('complaint_form insert failed: ' . $conn->error);
        $errs[] = $en ? 'We could not save your complaint. Please try again, and contact us if it keeps happening.' : 'Ha re khone ho boloka tletlebo ea hau. Ka kopo leka hape.';
    }
    $error = implode(' ', $errs);
}
?>

<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
  <meta charset="UTF-8">
  <title><?= __('form_title') ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="assets/pca-forms.css">
  <style>
    body {
      background: var(--light-bg);
      padding: 20px;
      margin: 0;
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
      padding: 36px;
      max-width: 700px;
      margin: 0 auto 40px auto;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }
    h2 {
      text-align: center;
      color: var(--primary);
      margin-top: 0;
    }
    label {
      margin-top: 16px;
      font-weight: bold;
      display: block;
      color: var(--primary);
    }
    .message {
      margin: 20px auto;
      text-align: center;
      max-width: 700px;
      padding: 14px;
      font-weight: bold;
      border-radius: var(--radius-sm);
    }
    .success { background: #d4edda; color: #155724; }
    .error { background: #f8d7da; color: #721c24; }
    .consent { margin-top: 20px; }
    input[type="checkbox"] {
      transform: scale(1.2);
      cursor: pointer;
    }
    .optional-tag {
      font-weight: normal;
      color: #777;
      font-size: 0.85rem;
    }
    .section-title {
      color: var(--primary);
      border-bottom: 2px solid var(--accent);
      padding-bottom: 8px;
      margin-top: 0;
    }
    .section-nav {
      display: flex;
      justify-content: space-between;
      margin-top: 28px;
    }
    .review-block {
      background: #f7f9fc;
      border-radius: var(--radius-sm);
      padding: 16px 18px;
      margin-bottom: 15px;
    }
    .review-block-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 8px;
    }
    .review-block p { margin: 4px 0; font-size: 0.95rem; }
    .edit-btn { padding: 6px 14px; font-size: 0.82rem; }
    .review-intro { color: #555; font-size: 0.9rem; }
    .autosave-note {
      text-align: center;
      font-size: 0.8rem;
      color: #888;
      margin-top: 15px;
    }
    footer {
      background: var(--primary);
      color: white;
      padding: 40px 0;
      width: 100vw;
      position: relative;
      left: 50%;
      right: 50%;
      margin-left: -50vw;
      margin-right: -50vw;
      box-sizing: border-box;
    }
    .footer-container {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-around;
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
      gap: 40px;
      align-items: flex-start;
    }
    .footer-section {
      flex: 1 1 250px;
    }
    .footer-section h4 {
      font-size: 1rem;
      margin-bottom: 10px;
      color: var(--accent);
    }
    .footer-section ul { list-style: none; padding: 0; margin: 0; }
    .footer-section ul li { margin-bottom: 8px; }
    .footer-section ul li a,
    .footer-section a { color: #ccc; text-decoration: none; font-size: 0.9rem; transition: color 0.3s ease; }
    .footer-section ul li a:hover,
    .footer-section a:hover { text-decoration: underline; color: #fff; }
    .footer-logo { height: 50px; margin-bottom: 10px; }
    .footer-bottom {
      text-align: center; font-size: 0.8rem; padding: 15px; color: #ccc; border-top: 1px solid #334; margin-top: 20px;
    }
  </style>
</head>
<body>

<?php include __DIR__ . '/../private/partials/cookie_banner.php'; ?>

<div class="lang-switcher-fixed"><?php include __DIR__ . '/../private/partials/lang_switcher.php'; ?></div>
<div class="logo-container">
  <a href="./">
    <img src="assets/PCA logo.webp" alt="PCA Logo" />
  </a>
</div>

<?php if ($success): ?>
  <div class="message success">
    <?= e($success) ?>
    <?php if (isset($_SESSION['user'])): ?>
      <p><strong><?= $lang === 'en' ? 'You can track this complaint, or file another one, from your account.' : 'U ka latela tletlebo ena, kapa u tlatse e nngwe, ho tsoa akhaontong ea hau.' ?></strong></p>
      <p style="text-align:center; margin-top:14px;">
        <a href="track?lang=<?= $lang ?>" class="btn-primary" style="display:inline-block; text-decoration:none;"><?= $lang === 'en' ? 'Go to My Complaints' : 'Ea ho Litletlebo tsa Ka' ?></a>
      </p>
    <?php else: ?>
      <p><strong><?= $lang === 'en' ? 'Click the logo to return to the home page, and then click "Login" to track your complaint using your credentials.' : 'Tobetsa lets\'oao ho khutlela leqepheng la lapeng, ebe u tobetsa "Kena" ho latela tletlebo ea hau.' ?></strong></p>
    <?php endif; ?>
  </div>
<?php elseif ($error): ?>
  <div class="message error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" id="complaintForm">
  <?= csrf_field() ?>
  <div style="position:absolute;left:-9999px;top:-9999px" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
    <h2 style="margin:0;"><?= __('form_title') ?></h2>
    <button type="button" id="startOverBtn" class="btn-secondary" style="display:none; padding:6px 14px; font-size:0.82rem;"><?= __('start_over_btn') ?></button>
  </div>

  <div class="stepper" id="stepper">
    <div class="step active" data-step="0">
      <div class="step-circle">1</div>
      <span class="step-label"><?= __('section_a_title') ?></span>
    </div>
    <div class="step" data-step="1">
      <div class="step-circle">2</div>
      <span class="step-label"><?= __('section_b_title') ?></span>
    </div>
    <div class="step" data-step="2">
      <div class="step-circle">3</div>
      <span class="step-label"><?= __('section_c_title') ?></span>
    </div>
  </div>

  <!-- ============ SECTION A: Your Details ============ -->
  <div class="form-section" id="section-a" data-section="0">
    <h3 class="section-title"><?= __('section_a_title') ?></h3>

    <div class="callout">
      <strong><?= $lang === 'en' ? 'Please note:' : 'Hlokomela:' ?></strong>
      <?= $lang === 'en'
          ? ' enter your name and ID/Passport number exactly as they appear on your identification document.'
          : ' kenya lebitso la hau le nomoro ea ID/Passport kamoo li leng kateng tokomaneng ea hau ea boitsebiso.' ?>
    </div>

    <label><?= __('full_name') ?><span class="required-star">*</span></label>
    <input type="text" name="name" value="<?= pca_h($prefilledFullName) ?>" required>

    <label><?= __('gender') ?><span class="required-star">*</span></label>
    <select name="gender" required>
      <option value="" disabled selected><?= __('select_type') ?></option>
      <option value="Male"><?= __('male') ?></option>
      <option value="Female"><?= __('female') ?></option>
    </select>

    <div class="form-row">
      <div>
        <label><?= __('id_type') ?> <span class="optional-tag">(<?= $lang === 'en' ? 'optional' : 'ha e hlokahale' ?>)</span></label>
        <select id="id_type" name="id_type" onchange="toggleIdType()">
          <option value="national_id" selected><?= __('id_type_national') ?></option>
          <option value="passport"><?= __('id_type_passport') ?></option>
        </select>
      </div>
      <div>
        <label id="id_number_label"><?= __('id_number') ?> <span class="optional-tag">(<?= $lang === 'en' ? 'optional' : 'ha e hlokahale' ?>)</span>
          <span class="tip" data-tip="<?= $lang === 'en' ? 'Not required, but adding it can help match this complaint to your account.' : 'Ha e hlokahale, empa ho e kenya ho ka thusa ho hokahanya tletlebo ena le akhaonto ea hau.' ?>">?</span>
        </label>
        <input type="text" id="id_number" name="id_number" value="<?= pca_h($prefilledIdNumber) ?>">
      </div>
    </div>

    <div class="form-row">
      <div>
        <label><?= __('contact_type') ?><span class="required-star">*</span></label>
        <select id="contact_type" name="contact_type" required onchange="toggleContactType()">
          <option value="phone" selected><?= __('contact_type_phone') ?></option>
          <option value="email"><?= __('contact_type_email') ?></option>
        </select>
      </div>
      <div>
        <label id="contact_label"><?= __('contact_phone_label') ?><span class="required-star">*</span></label>
        <input
          type="tel"
          id="contact"
          name="contact"
          inputmode="tel"
          placeholder="e.g. +266 5xxx xxxx"
          required
          title="Enter a valid phone number">
      </div>
    </div>

    <div class="form-row">
      <div>
        <label><?= __('district') ?><span class="required-star">*</span></label>
        <select id="district" name="district" required onchange="handleDistrictChange()">
          <option value="">Select District</option>
          <option value="Mokhotlong">Mokhotlong</option>
          <option value="Leribe">Leribe</option>
          <option value="Botha Bothe">Botha Bothe</option>
          <option value="Berea">Berea</option>
          <option value="Maseru">Maseru</option>
          <option value="Mafeteng">Mafeteng</option>
          <option value="Thaba-Tseka">Thaba-Tseka</option>
          <option value="Mohale's Hoek">Mohale's Hoek</option>
          <option value="Qacha's Nek">Qacha's Nek</option>
          <option value="Quthing">Quthing</option>
          <option value="Other"><?= __('other') ?></option>
        </select>
      </div>
      <div>
        <label><?= __('region_auto') ?><span class="required-star">*</span></label>
        <input type="text" id="region" name="region" readonly required />
      </div>
    </div>

    <div id="districtOtherWrap" style="display:none;">
      <label><?= __('district_other') ?><span class="required-star">*</span></label>
      <input type="text" id="district_other" name="district_other" placeholder="<?= __('district_other') ?>">
    </div>

    <label><?= __('current_location') ?><span class="required-star">*</span></label>
    <input type="text" name="current_location" placeholder="Your residential address or area" required>

    <div class="section-nav">
      <span></span>
      <button type="button" class="btn-primary next-btn" onclick="goToSection(1)"><?= __('next_btn') ?></button>
    </div>
  </div>

  <!-- ============ SECTION B: Complaint Details ============ -->
  <div class="form-section" id="section-b" data-section="1" style="display:none;">
    <h3 class="section-title"><?= __('section_b_title') ?></h3>

    <label><?= __('complaint_type') ?><span class="required-star">*</span></label>
    <select name="type" required>
      <option value="" disabled selected><?= __('select_type') ?></option>
      <option value="Death in police custody"><?= __('death') ?></option>
      <option value="Negligence of duty"><?= __('negligence') ?></option>
      <option value="Assault-GBH and Common"><?= __('assault') ?></option>
      <option value="Theft"><?= __('theft') ?></option>
      <option value="Poor Service Delivery"><?= __('service') ?></option>
      <option value="Abuse of Power"><?= __('abuse') ?></option>
      <option value="Sexual offences"><?= __('offence') ?></option>
      <option value="Other"><?= __('other') ?></option>
    </select>

    <label><?= __('incident_date') ?><span class="required-star">*</span></label>
    <input type="datetime-local" name="incident_date" required>

    <label><?= __('location') ?><span class="required-star">*</span></label>
    <input type="text" name="location" placeholder="e.g., Street name, village/area where the incident occurred" required>

    <label><?= __('description') ?><span class="required-star">*</span>
      <span class="tip" data-tip="<?= $lang === 'en' ? 'The more detail you give, the easier it is for investigators to act on your complaint.' : 'Ha u fana ka lintlha tse ngata, ho bonolo hore baithuti ba etse ketso.' ?>">?</span>
    </label>
    <textarea name="description" placeholder="Include dates, times, what happened, who was involved, and any other relevant details." required></textarea>

    <label>Officers Involved (if known):</label>
    <input type="text" name="officers" placeholder="Rank/Name/Badge if known">

    <div class="form-row">
      <div>
        <label><?= __('witness_name') ?> <span class="optional-tag">(optional)</span></label>
        <input type="text" name="witness_name" placeholder="Witness full name">
      </div>
      <div>
        <label><?= __('witness_contacts') ?> <span class="optional-tag">(optional)</span></label>
        <input
          type="text"
          name="witness_contacts"
          placeholder="8-digit phone number"
          maxlength="8"
          pattern="\d{8}"
          oninput="this.value = this.value.replace(/[^0-9]/g, '')"
          title="Enter exactly 8 digits">
      </div>
    </div>

    <div class="form-row">
      <div>
        <label><?= __('next_of_kin_name') ?></label>
        <input type="text" name="next_of_kin_name" placeholder="Full names of next of kin">
      </div>
      <div>
        <label><?= __('next_of_kin_address') ?></label>
        <input type="text" name="next_of_kin_address" placeholder="Address of next of kin">
      </div>
    </div>

    <label><?= __('id_photo') ?></label>
    <input type="file" name="id_photo" accept="image/*">

    <label><?= __('evidence') ?></label>
    <!-- keep your existing name but make it accept all common types; supports array or single -->
    <input type="file" name="evidence[]"
           accept=".pdf,application/pdf,image/*,video/*,audio/*,.doc,.docx,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,.txt,text/plain,.zip,application/zip">

    <div class="section-nav">
      <button type="button" class="btn-secondary back-btn" onclick="goToSection(0)"><?= __('back_btn') ?></button>
      <button type="button" class="btn-primary next-btn" onclick="goToSection(2)"><?= __('next_btn') ?></button>
    </div>
  </div>

  <!-- ============ SECTION C: Review & Submit ============ -->
  <div class="form-section" id="section-c" data-section="2" style="display:none;">
    <h3 class="section-title"><?= __('section_c_title') ?></h3>
    <p class="review-intro"><?= __('review_intro') ?></p>

    <div class="review-block">
      <div class="review-block-header">
        <strong><?= __('review_section_a') ?></strong>
        <button type="button" class="btn-secondary edit-btn" onclick="goToSection(0)"><?= __('edit_btn') ?></button>
      </div>
      <div id="reviewA"></div>
    </div>

    <div class="review-block">
      <div class="review-block-header">
        <strong><?= __('review_section_b') ?></strong>
        <button type="button" class="btn-secondary edit-btn" onclick="goToSection(1)"><?= __('edit_btn') ?></button>
      </div>
      <div id="reviewB"></div>
    </div>

    <div class="consent">
      <label>
        <input type="checkbox" name="oath" required>
        <?= __('oath') ?>
      </label>
    </div>

    <div class="section-nav">
      <button type="button" class="btn-secondary back-btn" onclick="goToSection(1)"><?= __('back_btn') ?></button>
      <button type="submit" class="btn-primary"><?= __('submit_btn') ?></button>
    </div>
  </div>

  <p class="autosave-note"><?= __('autosave_note') ?></p>
</form>

<script>
  /* ===================================================================
     District -> Region auto-fill (with "Other" support)
     =================================================================== */
  const districtToRegionMap = {
    "Mokhotlong": "Northern Region",
    "Leribe": "Northern Region",
    "Botha Bothe": "Northern Region",
    "Berea": "Central Region",
    "Maseru": "Central Region",
    "Mafeteng": "Southern Region",
    "Thaba-Tseka": "Central Region",
    "Mohale's Hoek": "Southern Region",
    "Qacha's Nek": "Southern Region",
    "Quthing": "Southern Region"
  };

  function handleDistrictChange() {
    const district = document.getElementById("district").value;
    const regionInput = document.getElementById("region");
    const otherWrap = document.getElementById("districtOtherWrap");
    const otherInput = document.getElementById("district_other");

    if (district === "Other") {
      otherWrap.style.display = "block";
      otherInput.required = true;
      regionInput.readOnly = false;
      regionInput.value = "";
      regionInput.placeholder = "Enter your region";
    } else {
      otherWrap.style.display = "none";
      otherInput.required = false;
      otherInput.value = "";
      regionInput.readOnly = true;
      regionInput.value = districtToRegionMap[district] || "";
    }
  }

  /* ===================================================================
     ID Type toggle (National ID <-> Passport)
     =================================================================== */
  const tIdNational = <?= json_encode(__('id_number')) ?>;
  const tIdPassport = <?= json_encode(__('id_number_passport')) ?>;
  function toggleIdType() {
    const type = document.getElementById("id_type").value;
    const label = document.getElementById("id_number_label");
    label.textContent = (type === "passport") ? tIdPassport : tIdNational;
  }

  /* ===================================================================
     Contact Type toggle (Phone <-> Email)
     =================================================================== */
  const tContactPhone = <?= json_encode(__('contact_phone_label')) ?>;
  const tContactEmail = <?= json_encode(__('contact_email_label')) ?>;
  function toggleContactType() {
    const type = document.getElementById("contact_type").value;
    const label = document.getElementById("contact_label");
    const input = document.getElementById("contact");
    if (type === "email") {
      label.textContent = tContactEmail;
      input.type = "email";
      input.placeholder = "e.g. name@example.com";
      input.removeAttribute("pattern");
    } else {
      label.textContent = tContactPhone;
      input.type = "tel";
      input.placeholder = "e.g. +266 5xxx xxxx";
      input.setAttribute("pattern", "[0-9+ \\-]{7,15}");
    }
    input.value = "";
  }

  /* ===================================================================
     Section wizard (A -> B -> C)
     =================================================================== */
  const sectionIds = ["section-a", "section-b", "section-c"];
  let currentSection = 0;

  function updateStepLabel() {
    document.querySelectorAll('#stepper .step').forEach((el, idx) => {
      el.classList.remove('active', 'completed');
      if (idx < currentSection) el.classList.add('completed');
      else if (idx === currentSection) el.classList.add('active');
    });
  }

  function sectionIsValid(index) {
    const section = document.getElementById(sectionIds[index]);
    const fields = section.querySelectorAll("input, select, textarea");
    let firstInvalid = null;
    for (const field of fields) {
      const valid = field.checkValidity();
      field.classList.toggle("field-error", !valid);
      if (!valid && !firstInvalid) firstInvalid = field;
    }
    if (firstInvalid) {
      firstInvalid.reportValidity();
      firstInvalid.scrollIntoView({ behavior: "smooth", block: "center" });
      return false;
    }
    return true;
  }

  function goToSection(index) {
    // Only validate when moving forward; always allow moving back or to edit.
    if (index > currentSection && !sectionIsValid(currentSection)) return;

    document.getElementById(sectionIds[currentSection]).style.display = "none";
    document.getElementById(sectionIds[index]).style.display = "block";
    currentSection = index;
    updateStepLabel();

    if (index === 2) buildReview();
    saveDraft();
    window.scrollTo({ top: document.getElementById("complaintForm").offsetTop - 20, behavior: "smooth" });
  }

  function fieldLabelText(name) {
    const el = document.querySelector(`[name="${name}"]`);
    if (!el) return "";
    const label = el.closest("label") || (el.previousElementSibling && el.previousElementSibling.tagName === "LABEL" ? el.previousElementSibling : null);
    return label ? label.textContent.replace(/[:*]/g, "").trim() : name;
  }

  function reviewRow(name) {
    const el = document.querySelector(`[name="${name}"]`);
    if (!el) return "";
    let value = el.value ? el.value : "";
    if (el.tagName === "SELECT" && el.selectedIndex >= 0) {
      value = el.options[el.selectedIndex].text;
    }
    const notProvided = <?= json_encode(__('not_provided')) ?>;
    return `<p><strong>${fieldLabelText(name)}:</strong> ${value ? value : '<em>' + notProvided + '</em>'}</p>`;
  }

  function buildReview() {
    const districtVal = document.getElementById("district").value === "Other"
      ? document.getElementById("district_other").value
      : document.getElementById("district").value;

    document.getElementById("reviewA").innerHTML =
      reviewRow("name") +
      reviewRow("gender") +
      reviewRow("id_number") +
      reviewRow("contact") +
      `<p><strong>${<?= json_encode(__('district')) ?>.replace(':','')}:</strong> ${districtVal || '<em>' + <?= json_encode(__('not_provided')) ?> + '</em>'}</p>` +
      reviewRow("region") +
      reviewRow("current_location");

    document.getElementById("reviewB").innerHTML =
      reviewRow("type") +
      reviewRow("incident_date") +
      reviewRow("location") +
      reviewRow("description") +
      reviewRow("officers") +
      reviewRow("witness_name") +
      reviewRow("witness_contacts") +
      reviewRow("next_of_kin_name") +
      reviewRow("next_of_kin_address");
  }

  /* ===================================================================
     Save-progress / resume-later (localStorage)
     File inputs can't be restored for security reasons in any browser -
     the resume banner tells the user to re-attach files if needed.
     =================================================================== */
  const DRAFT_KEY = "pca_complaint_draft";

  function saveDraft() {
    const form = document.getElementById("complaintForm");
    const data = {};
    form.querySelectorAll("input, select, textarea").forEach(el => {
      if (el.type === "file") return;
      if (el.type === "checkbox") { data[el.name] = el.checked; return; }
      data[el.name] = el.value;
    });
    localStorage.setItem(DRAFT_KEY, JSON.stringify({ fields: data, section: currentSection }));
  }

  function restoreDraft() {
    const raw = localStorage.getItem(DRAFT_KEY);
    if (!raw) return;
    let draft;
    try { draft = JSON.parse(raw); } catch (e) { return; }
    if (!draft || !draft.fields) return;

    const form = document.getElementById("complaintForm");
    Object.keys(draft.fields).forEach(name => {
      const el = form.querySelector(`[name="${name}"]`);
      if (!el || el.type === "file") return;
      if (el.type === "checkbox") { el.checked = !!draft.fields[name]; return; }
      el.value = draft.fields[name];
    });

    // Re-run dynamic UI so labels/visibility match the restored values.
    toggleIdType();
    toggleContactType();
    handleDistrictChange();
    if (draft.fields.district && draft.fields.district !== "Other") {
      document.getElementById("region").value = draft.fields.region || districtToRegionMap[draft.fields.district] || "";
    }

    // Load quietly - no banner - just reveal the small Start Over link
    // since there's now something worth clearing.
    document.getElementById("startOverBtn").style.display = "inline-block";
    goToSection(draft.section || 0);
  }

  function clearDraft() {
    localStorage.removeItem(DRAFT_KEY);
  }

  document.getElementById("startOverBtn").addEventListener("click", function () {
    clearDraft();
    document.getElementById("complaintForm").reset();
    this.style.display = "none";
    toggleIdType();
    toggleContactType();
    handleDistrictChange();
    goToSection(0);
  });

  document.getElementById("complaintForm").addEventListener("input", saveDraft);
  document.getElementById("complaintForm").addEventListener("change", saveDraft);
  document.getElementById("complaintForm").addEventListener("input", function (e) {
    if (e.target.classList.contains("field-error") && e.target.checkValidity()) {
      e.target.classList.remove("field-error");
    }
  });

  document.getElementById("complaintForm").addEventListener("submit", function () {
    clearDraft();
    setTimeout(() => { this.reset(); }, 10);
  });

  // If the form was just submitted successfully, don't offer to resume a stale draft.
  <?php if ($success): ?>
    clearDraft();
  <?php endif; ?>

  // Initialize dynamic field state (labels/patterns) to match the defaults
  // shown in the HTML, then layer a saved draft on top if one exists.
  toggleIdType();
  toggleContactType();
  handleDistrictChange();
  updateStepLabel();
  restoreDraft();
</script>

<footer>
  <div class="footer-container">
    <div class="footer-section">
      <img src="assets/PCA logo.webp" class="footer-logo" alt="PCA Logo">
      <p><strong>PCA System</strong></p>
      <p><?= __('footer_text') ?></p>
      <a href="mailto:contact@pca.org.ls">contact@pca.org.ls</a>
    </div>
    <div class="footer-section">
      <h4><?= __('quick_links') ?></h4>
      <ul>
        <li><a href="./#about"><?= __('about_us') ?></a></li>
        <li><a href="./#contact"><?= __('contact_us') ?></a></li>
        <li><a href="./#privacy"><?= __('privacy') ?></a></li>
        <li><a href="./#faq"><?= __('faqs') ?></a></li>
      </ul>
    </div>
    <div class="footer-section">
      <h4><?= __('follow_us') ?></h4>
      <a href="https://web.facebook.com/profile.php?id=61565181047044" target="_blank" rel="noopener noreferrer" style="display:inline-flex; align-items:center; text-decoration:none; color:inherit;">
        <img src="assets/facebook.png" style="height:30px; margin-right:10px;">
        Facebook Page
      </a>
    </div>
  </div>
  <div class="footer-bottom">
    © <?= date("Y") ?> Police Complaints Authority Lesotho. All Rights Reserved.
  </div>
</footer>

</body>
</html>












