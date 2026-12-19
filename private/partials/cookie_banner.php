<?php
/**
 * cookie_banner.php
 * Shared cookie-consent banner, included once near the top of <body> on
 * every public page. This site only uses strictly-necessary cookies (the
 * PHP session cookie that keeps you logged in) - there's no tracking or
 * advertising cookies to opt in/out of - so this is a one-button
 * acknowledgement banner rather than a preference center. Dismissal is
 * remembered in the browser's localStorage (not a cookie itself).
 * Styling lives in assets/pca-forms.css (.cookie-banner).
 */
$lang = $_SESSION['lang'] ?? 'en';
$cookieMsg = $lang === 'en'
    ? 'We use only essential cookies to keep you logged in and remember your complaint form progress on this device. We don\'t use tracking or advertising cookies.'
    : 'Re sebelisa li-cookies tse hlokahalang feela ho u boloka u kene le ho hopola tsoelo-pele ea foromo ea hau ea tletlebo sesebelisoang sena. Ha re sebelise li-cookies tsa ho u latela kapa tsa papatso.';
$cookieBtn = $lang === 'en' ? 'Got it' : 'Ke Utloisisitse';
?>
<div id="cookieConsentBanner" class="cookie-banner" style="display:none;">
  <p><?= $cookieMsg ?></p>
  <button type="button" id="cookieAcceptBtn" class="btn-primary"><?= $cookieBtn ?></button>
</div>
<script>
(function () {
  var KEY = 'pca_cookie_consent';
  document.addEventListener('DOMContentLoaded', function () {
    var banner = document.getElementById('cookieConsentBanner');
    if (!banner) return;
    if (!localStorage.getItem(KEY)) banner.style.display = 'flex';
    var btn = document.getElementById('cookieAcceptBtn');
    if (btn) btn.addEventListener('click', function () {
      localStorage.setItem(KEY, '1');
      banner.style.display = 'none';
    });
  });
})();
</script>
