<?php
/**
 * admin_logout.php - ends the STAFF session (PCA_OFFICE) and removes its cookie.
 * (Previously this opened the default session, so staff stayed logged in after "Logout".)
 */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_OFFICE');
pca_session_destroy();
pca_nocache();
header('Location: admin_login');
exit();
