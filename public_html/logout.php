<?php
/**
 * logout.php - ends the PUBLIC (complainant) session.
 * (Previously this opened the default session, not PCA_PUBLIC, so nobody was ever really logged out.)
 */
require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_PUBLIC');
pca_session_destroy();
pca_nocache();
header('Location: login');
exit();
