<?php
/**
 * private/config.sample.php  ->  copy to  private/config.php  and fill in.
 *
 * config.php lives OUTSIDE public_html, so the web server never serves it.
 * Every value can alternatively be set as an environment variable named
 * PCA_<KEY_IN_CAPS>  (e.g. PCA_DB_PASS).  Environment variables win.
 *
 * NEVER commit config.php to git or e-mail it around.
 */
return [
    // 'production' hides all errors and forces HTTPS. Use 'development' only on XAMPP.
    'env'       => 'production',

    // Public address of the site, no trailing slash. Used in e-mailed links
    // (verify e-mail, reset password) and HTTPS redirects. REQUIRED in production.
    'app_url'   => 'https://complaints.example.org.ls',

    // Database - create a dedicated MySQL user with ONLY SELECT/INSERT/UPDATE/DELETE
    // (+ CREATE for the first rate_limits table creation) on this one database. Never use root.
    'db_host'   => 'localhost',
    'db_user'   => 'pca_app',
    'db_pass'   => 'CHANGE-ME',
    'db_name'   => 'policedb',

    // E-mail (SMTP). Use a transactional provider (Brevo/Mailgun/SendGrid/your host's SMTP).
    'mail_host' => 'smtp.example.com',
    'mail_port' => 587,
    'mail_secure' => 'tls',            // 'tls' (STARTTLS, port 587) or 'ssl' (port 465)
    'mail_user' => 'noreply@example.org.ls',
    'mail_pass' => 'CHANGE-ME',
    'mail_from' => 'noreply@example.org.ls',
    'mail_from_name' => 'Police Complaints Authority - Lesotho',

    // Largest evidence file accepted, in MB (must also fit PHP upload_max_filesize,
    // post_max_size and MySQL max_allowed_packet).
    'max_upload_mb' => 15,

    // Only set if you sit behind a reverse proxy / load balancer that sets this header,
    // e.g. 'HTTP_X_FORWARDED_FOR'. Leave null otherwise (the header can be forged).
    'client_ip_header' => null,
];
