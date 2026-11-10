<?php

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';

function createPondoLinkMailer(): PHPMailer
{
    $smtpUsername = getenv('PONDOLINK_BREVO_USER');
    $smtpPassword = getenv('PONDOLINK_BREVO_KEY');

    if (!$smtpUsername || !$smtpPassword) {
        throw new RuntimeException('SMTP credentials are not configured.');
    }

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = 'smtp-relay.brevo.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $smtpUsername;
    $mail->Password   = $smtpPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    $mail->setFrom('pondolink0101@gmail.com', 'PondoLink');
    $mail->isHTML(true);

    return $mail;
}
