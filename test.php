<?php
require_once __DIR__ . '/config.php'; // lädt auch functions.php

$cfg = loadConfig();
$emailCfg = $cfg['email_config'] ?? [];

// PHPMailer verwenden, falls vorhanden
try {
    require_once __DIR__ . '/lib/phpmailer/Exception.php';
    require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';
    require_once __DIR__ . '/lib/phpmailer/SMTP.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    if (!empty($emailCfg['smtp_host'])) {
        $mail->isSMTP();
        $mail->Host = $emailCfg['smtp_host'];
        $mail->Port = $emailCfg['smtp_port'] ?? 25;
        $secure = $emailCfg['smtp_secure'] ?? '';
        if ($secure === 'ssl' || $secure === 'smtps') $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        elseif ($secure === 'tls' || $secure === 'starttls') $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

        $mail->SMTPAuth = !empty($emailCfg['smtp_user']);
        if ($mail->SMTPAuth) {
            $mail->Username = $emailCfg['smtp_user'];
            $mail->Password = $emailCfg['smtp_password'] ?? '';
        }
    }

    $fromEmail = $emailCfg['from_email'] ?? ('noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $fromName = $emailCfg['from_name'] ?? 'PlatzFrei';
    $mail->setFrom($fromEmail, $fromName);
    $mail->addAddress('st.my@t-online.de');

    $mail->Subject = 'Mail Test';
    $mail->Body    = 'Dies ist nur ein Test';
    $mail->AltBody = 'Dies ist nur ein Test';

    $sent = $mail->send();
    echo $sent ? "E-Mail gesendet." : "Senden fehlgeschlagen.";
} catch (Exception $e) {
    // PHPMailer nicht verfügbar oder Fehler — versuche mail()
    $to = 'st.my@t-online.de';
    $subject = 'Mail Test';
    $message = 'Dies ist nur ein Test';
    $headers = 'From: ' . ($emailCfg['from_email'] ?? 'noreply@localhost') . "\r\n";
    $ok = mail($to, $subject, $message, $headers);
    echo $ok ? "E-Mail gesendet (mail())." : "Senden fehlgeschlagen (mail()).";
}
