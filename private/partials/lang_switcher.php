<?php
/**
 * lang_switcher.php
 * Shared compact language toggle (EN/ST), included on every public page
 * instead of each page re-implementing (and re-styling) its own copy.
 * Expects $lang to already be set by the including page. Styling lives
 * in assets/pca-forms.css (.lang-switcher / .lang-switcher-fixed).
 *
 * Usage:
 *   <div class="lang-switcher-fixed"><?php include __DIR__ . '/lang_switcher.php'; ?></div>
 * or, embedded inline inside another bar (e.g. track.php's user-bar):
 *   <?php include __DIR__ . '/lang_switcher.php'; ?>
 */
?>
<div class="lang-switcher">
  <span>🌐</span>
  <?php if ($lang === 'en'): ?>
    <a href="?lang=st">ST</a>
  <?php else: ?>
    <a href="?lang=en">EN</a>
  <?php endif; ?>
</div>
