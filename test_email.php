<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

$mail = new PHPMailer(true);

try {

    // Brevo SMTP
    $mail->isSMTP();
    $mail->Host       = 'smtp-relay.brevo.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'b8d659001@smtp-brevo.com';
    $mail->Password   = 'xsmtpsib-37195a9b8b0f79632ca3febc269a18842871eada36fa810139ba8003e18b89a3-Hoiw3EUqo4cgjmHM';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // Sender
    $mail->setFrom('pondolink0101@gmail.com', 'PondoLink');

    // Test recipient
    $mail->addAddress('davidpereyra254@gmail.com', 'David Pereyra');

    // Email
    $mail->isHTML(true);
    $mail->Subject = 'PondoLink Test Email';
    $mail->Body    = '
        <h2>PondoLink</h2>
        <p>This is a test email from the PondoLink system.</p>
        <p>PHPMailer is working successfully!</p>
    ';

    $mail->send();

    echo "Email sent successfully!";

} catch (Exception $e) {

    echo "Email could not be sent.";
    echo "<br>Error: " . $mail->ErrorInfo;

}