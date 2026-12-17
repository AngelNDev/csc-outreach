<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/../vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\SMTP;

function configure_mailer(PHPMailer $mail): void {
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->Timeout    = 10;
    $mail->SMTPKeepAlive = true;
}

function prepare_mailer(PHPMailer $mail, string $to, string $subject, string $body, bool $withAttachments): void {
    $mail->clearAddresses();
    $mail->clearAttachments();
    $mail->clearCustomHeaders();
    $mail->Subject = '';
    $mail->Body = '';
    $mail->AltBody = '';
    $mail->setFrom(FROM_EMAIL, FROM_NAME);
    $mail->addAddress($to);
    $mail->Subject = $subject;
    $html = nl2br(htmlspecialchars($body));
    $mail->isHTML(true);
    $mail->Body    = $html;
    $mail->AltBody = $body;
    if ($withAttachments) {
        foreach (attachment_list() as $file) {
            $path = ATTACHMENTS_DIR . DIRECTORY_SEPARATOR . $file;
            if (is_file($path)) {
                $mail->addAttachment($path, $file);
            }
        }
    }
}

function test_smtp_connection(string $email, string $password, string $host, int $port): array {
    $smtp = new SMTP();
    $smtp->Timeout = 10;
    try {
        $smtp->connect($host, $port);
        $smtp->hello($host);
        if ($smtp->startTLS()) {
            $smtp->hello($host);
        }
        $ok = $smtp->authenticate($email, $password);
        try { $smtp->quit(); } catch (Throwable $ignored) {}
        if ($ok) {
            return ['ok' => true, 'message' => 'SMTP connected & authenticated successfully'];
        }
        return ['ok' => false, 'error' => 'SMTP authentication failed'];
    } catch (Throwable $e) {
        try { $smtp->quit(); } catch (Throwable $ignored) {}
        return ['ok' => false, 'error' => 'SMTP error: ' . $e->getMessage()];
    }
}

function send_outreach_email(string $to, string $subject, string $body, bool $withAttachments = true, ?PHPMailer $mail = null): array {
    if (!cred_ready()) {
        return ['ok' => false, 'error' => 'Gmail credentials not configured.'];
    }
    $ownsMailer = $mail === null;
    if ($ownsMailer) {
        $mail = new PHPMailer(true);
        configure_mailer($mail);
    }
    try {
        prepare_mailer($mail, $to, $subject, $body, $withAttachments);
        $mail->send();
        return ['ok' => true, 'sender' => SENDER_ACCOUNT];
    } catch (MailerException $e) {
        $err = $mail->ErrorInfo;
        if (stripos($err, '5.1.1') !== false || stripos($err, 'mailbox') !== false) {
            return ['ok' => false, 'error' => 'Recipient address does not exist (550 5.1.1). Check the professor email address.'];
        }
        return ['ok' => false, 'error' => 'Mailer Error: ' . $err];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()];
    }
}
