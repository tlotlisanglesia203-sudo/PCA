<?php
/**
 * private/mail.php - sendAppMail() using PHPMailer + the SMTP settings in config.php.
 * Credentials are NOT stored here any more.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

function sendAppMail(string $to, string $subject, string $bodyHtml, string $bodyPlain = ''): bool
{
    $user = (string) pca_cfg('mail_user', '');
    $pass = (string) pca_cfg('mail_pass', '');
    if ($user === '' || $pass === '' || $pass === 'CHANGE-ME') {
        error_log('sendAppMail: SMTP not configured in private/config.php - e-mail not sent.');
        return false;
    }
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = (string) pca_cfg('mail_host', 'localhost');
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->SMTPSecure = pca_cfg('mail_secure', 'tls') === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) pca_cfg('mail_port', 587);
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string) pca_cfg('mail_from', $user), (string) pca_cfg('mail_from_name', 'PCA'));
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $bodyHtml;
        $mail->AltBody = $bodyPlain !== '' ? $bodyPlain : strip_tags($bodyHtml);
        $mail->send();
        return true;
    } catch (PHPMailerException $e) {
        error_log('sendAppMail failed: ' . $mail->ErrorInfo);
        return false;
    }
}
