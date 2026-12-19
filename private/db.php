<?php
/**
 * private/db.php - creates the shared $conn (mysqli) from config / environment.
 * Included lazily by pca_db() or directly by pages: require_once __DIR__ . '/../private/db.php';
 */
require_once __DIR__ . '/bootstrap.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = @new mysqli(
        (string) pca_cfg('db_host', 'localhost'),
        (string) pca_cfg('db_user', 'root'),
        (string) pca_cfg('db_pass', ''),
        (string) pca_cfg('db_name', 'policedb')
    );
    if ($conn->connect_errno) {
        error_log('PCA DB connection failed: ' . $conn->connect_error);
        pca_die(503, 'The service is temporarily unavailable. Please try again later.');
    }
    $conn->set_charset('utf8mb4');
}
