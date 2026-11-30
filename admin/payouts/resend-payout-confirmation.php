
<?php

session_start();
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../../includes/mail-config.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: payout-schedule.php");
    exit;
}

// 1. VALIDATE CSRF

if (
    !isset($_SESSION['payout_csrf_token'], $_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['payout_csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['payout_message'] = "Invalid request. Please refresh the page.";
    header("Location: payout-schedule.php");
    exit;
}

// 2. VALIDATE PAYOUT ID

$payout_id = filter_var(
    $_POST['payout_id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$payout_id || $payout_id <= 0) {
    $_SESSION['payout_message'] = "Invalid payout record.";
    header("Location: payout-schedule.php");
    exit;
}

$admin_id = (int) $_SESSION['admin_id'];

$transactionStarted = false;

$failureMessage = "Unable to resend confirmation email. Please try again.";

// 3. VALIDATE PUBLIC RESPONSE URL BEFORE DATABASE CHANGES

$host = $_SERVER['HTTP_HOST'] ?? '';

$parsedHost = parse_url(
    'https://' . $host,
    PHP_URL_HOST
);

if (
    !$parsedHost ||
    !filter_var(
        $parsedHost,
        FILTER_VALIDATE_DOMAIN,
        FILTER_FLAG_HOSTNAME
    )
) {
    $_SESSION['payout_message'] = "Invalid request hostname.";
    header("Location: payout-schedule.php");
    exit;
}

$forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';

if ($forwardedProto !== '') {
    $scheme = strtolower(trim(explode(',', $forwardedProto)[0]));
} else {
    $scheme = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    ) ? 'https' : 'http';
}

if (!in_array($scheme, ['http', 'https'], true)) {
    $scheme = 'https';
}

$scriptDirectory = str_replace(
    '\\',
    '/',
    dirname($_SERVER['SCRIPT_NAME'])
);

$scriptDirectory = rtrim($scriptDirectory, '/');

$responseEndpoint = $scheme . '://' . $parsedHost .
    $scriptDirectory . '/payout-response.php';

try {

    $conn->query("SET time_zone = '+08:00'");

    $now = new DateTimeImmutable(
        "now",
        new DateTimeZone("Asia/Manila")
    );

    $currentTime = $now->format("Y-m-d H:i:s");

    $expiresAt = $now->modify("+24 hours")
        ->format("Y-m-d H:i:s");

    // 4. GET CYCLE ID

    $lookupStmt = $conn->prepare("
        SELECT cycle_id
        FROM payout
        WHERE id = ?
        LIMIT 1
    ");

    $lookupStmt->bind_param("i", $payout_id);
    $lookupStmt->execute();

    $lookup = $lookupStmt->get_result()->fetch_assoc();

    $lookupStmt->close();

    if (!$lookup) {
        $failureMessage = "Payout record not found.";
        throw new Exception("Payout lookup failed.");
    }

    $cycle_id = (int) $lookup['cycle_id'];

    // 5. LOCK CYCLE AND VERIFY ADMIN OWNERSHIP

    $cycleStmt = $conn->prepare("
        SELECT
            id,
            group_id,
            is_paused,
            paused_slot_id,
            pause_reason,
            status,
            archived_at

        FROM cycles

        WHERE id = ?
          AND group_id = ?
          AND status = 'pending'
          AND archived_at IS NULL

        LIMIT 1
        FOR UPDATE
    ");

    $cycleStmt->bind_param(
        "ii",
        $cycle_id,
        $admin_id
    );

    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();

    $cycleStmt->close();

    if (!$cycle) {
        $failureMessage = "Payout not found or you are not authorized.";
        throw new Exception("Cycle unavailable or unauthorized.");
    }

    // 6. VERIFY THE EXACT PAUSE REASON

    if (
        (int) $cycle['is_paused'] !== 1 ||
        $cycle['pause_reason'] !== 'awaiting_recipient_confirmation'
    ) {
        $failureMessage = "This cycle is not paused for recipient confirmation. Resending is not allowed.";
        throw new Exception("Incorrect cycle pause reason.");
    }

    // 7. LOCK PAYOUT AND GET RECIPIENT DETAILS

    $payoutStmt = $conn->prepare("
        SELECT
            p.id,
            p.cycle_id,
            p.slot_id,
            p.recipient_id,
            p.amount,
            p.status,
            p.recipient_confirmation_status,

            s.member_id AS slot_member_id,
            s.slot_number,

            m.fullname,
            m.email

        FROM payout p

        INNER JOIN cycle_slots s
            ON s.id = p.slot_id
           AND s.cycle_id = p.cycle_id

        INNER JOIN member_log m
            ON m.id = p.recipient_id
           AND m.group_id = ?

        WHERE p.id = ?
          AND p.cycle_id = ?

        LIMIT 1
        FOR UPDATE
    ");

    $payoutStmt->bind_param(
        "iii",
        $admin_id,
        $payout_id,
        $cycle_id
    );

    $payoutStmt->execute();

    $payout = $payoutStmt->get_result()->fetch_assoc();

    $payoutStmt->close();

    if (!$payout) {
        $failureMessage = "Payout recipient or record could not be verified.";
        throw new Exception("Payout or recipient unavailable.");
    }

    // 8. VERIFY SLOT ASSIGNMENT

    if (
        (int) $payout['recipient_id'] !==
        (int) $payout['slot_member_id']
    ) {
        $failureMessage = "Payout recipient does not match the assigned slot.";
        throw new Exception("Recipient mismatch.");
    }

    // 9. ONLY ALLOW RESENDING FOR RELEASED PAYOUTS

    if ($payout['status'] !== 'released') {
        $failureMessage = "Only an already released payout can have its confirmation resent.";
        throw new Exception("Payout has not been released.");
    }

    $confirmationStatus = $payout['recipient_confirmation_status'];

    if (!in_array(
        $confirmationStatus,
        ['pending', 'not_received'],
        true
    )) {
        $failureMessage = "This payout does not require another confirmation request.";
        throw new Exception("Invalid confirmation status.");
    }

    // 10. VERIFY THE PAUSED SLOT MATCHES THIS PAYOUT

    if (
        (int) $cycle['paused_slot_id'] !==
        (int) $payout['slot_id']
    ) {
        $failureMessage = "The paused cycle slot does not match this payout.";
        throw new Exception("Paused slot mismatch.");
    }

    // 11. VERIFY RECIPIENT EMAIL

    if (!filter_var($payout['email'], FILTER_VALIDATE_EMAIL)) {
        $failureMessage = "The recipient email address is missing or invalid.";
        throw new Exception("Invalid recipient email.");
    }

    $recipientName = $payout['fullname'];
    $recipientEmail = $payout['email'];

    // 12. GENERATE NEW SECURE TOKEN

    $plainToken = bin2hex(random_bytes(32));

    $tokenHash = hash('sha256', $plainToken);

    // 13. INVALIDATE PREVIOUS UNUSED ATTEMPTS

    $invalidateStmt = $conn->prepare("
        UPDATE payout_confirmation_attempts

        SET invalidated_at = ?

        WHERE payout_id = ?
          AND responded_at IS NULL
          AND invalidated_at IS NULL
    ");

    $invalidateStmt->bind_param(
        "si",
        $currentTime,
        $payout_id
    );

    $invalidateStmt->execute();
    $invalidateStmt->close();

    // 14. CREATE NEW CONFIRMATION ATTEMPT

    $attemptStmt = $conn->prepare("
        INSERT INTO payout_confirmation_attempts (
            payout_id,
            token_hash,
            expires_at
        )
        VALUES (?, ?, ?)
    ");

    $attemptStmt->bind_param(
        "iss",
        $payout_id,
        $tokenHash,
        $expiresAt
    );

    $attemptStmt->execute();
    $attemptStmt->close();

    // 15. RESET CONFIRMATION STATUS
    // The payout remains released. No second payout is created.

    $updateStmt = $conn->prepare("
        UPDATE payout

        SET recipient_confirmation_status = 'pending',
            recipient_confirmed_at = NULL

        WHERE id = ?
          AND cycle_id = ?
          AND status = 'released'
          AND recipient_confirmation_status IN (
              'pending',
              'not_received'
          )
    ");

    $updateStmt->bind_param(
        "ii",
        $payout_id,
        $cycle_id
    );

   $updateStmt->execute();
$updateStmt->close();

    // 16. UPDATE THE OPEN PAUSE DEADLINE
    // Keep the cycle paused. Do not create another pause record.

    $historyStmt = $conn->prepare("
        UPDATE cycle_pause_history

        SET deadline_at = ?

        WHERE cycle_id = ?
          AND slot_id = ?
          AND pause_reason = 'awaiting_recipient_confirmation'
          AND resumed_at IS NULL
    ");

    $historyStmt->bind_param(
        "sii",
        $expiresAt,
        $cycle_id,
        $payout['slot_id']
    );

    $historyStmt->execute();
    $historyStmt->close();

    // 17. COMMIT DATABASE CHANGES

    $conn->commit();

    $transactionStarted = false;

    // 18. BUILD NEW RESPONSE LINKS

    $yesUrl = $responseEndpoint .
        '?token=' . urlencode($plainToken) .
        '&response=yes';

    $noUrl = $responseEndpoint .
        '?token=' . urlencode($plainToken) .
        '&response=no';

    // 19. SEND NEW EMAIL

    $emailSent = false;

    try {

        $mail = createPondoLinkMailer();

        $mail->addAddress(
            $recipientEmail,
            $recipientName
        );

        $safeName = htmlspecialchars(
            $recipientName,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeAmount = number_format(
            (float) $payout['amount'],
            2
        );

        $mail->Subject = "PondoLink - Payout Confirmation Reminder";

        $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;color:#333;'>
                <h2 style='color:#2563eb;'>PondoLink Payout Confirmation</h2>

                <p>Hello {$safeName},</p>

                <p>
                    This is a reminder to confirm whether you received
                    your previously released paluwagan payout.
                </p>

                <p>
                    <strong>Payout amount:</strong>
                    &#8369;{$safeAmount}
                </p>

                <p>
                    Please select the correct response below.
                </p>

                <div style='margin:30px 0;text-align:center;'>
                    <a href='{$yesUrl}'
   style='display:inline-block;
          background:#2563eb;
          color:#ffffff;
          padding:14px 24px;
          text-decoration:none;
          border-radius:7px;
          font-weight:bold;'>
    PROCEED TO CONFIRMATION PAGE
</a>
                </div>

                <p>
                    These links expire after 24 hours.
                    The cycle will remain paused until confirmation.
                </p>

                <hr>

                <p style='font-size:12px;color:#777;'>
                    This is an automated message from PondoLink.
                </p>
            </div>
        ";

        $mail->AltBody =
            "Hello {$recipientName},\n\n" .
            "Please confirm whether you received your payout of PHP {$safeAmount}.\n\n" .
            "YES: {$yesUrl}\n" .
            "NO: {$noUrl}\n\n" .
            "These links expire after 24 hours. The cycle remains paused until confirmation.";

        $mail->send();

        $emailSent = true;

    } catch (Throwable $mailError) {

        error_log(
            "Payout resend email error for payout {$payout_id}: " .
            $mailError->getMessage()
        );
    }

    if ($emailSent) {

        $_SESSION['payout_message'] =
            "A new confirmation email was sent to the recipient. The previous unused confirmation link is invalid.";

    } else {

        $_SESSION['payout_message'] =
            "The new confirmation attempt was saved, but the email could not be sent. You can safely resend it again.";

    }

    header("Location: payout-schedule.php");
    exit;

} catch (Throwable $error) {

    if ($transactionStarted) {

        try {
            $conn->rollback();

        } catch (Throwable $rollbackError) {

            error_log(
                "Payout resend rollback error: " .
                $rollbackError->getMessage()
            );
        }
    }

    error_log(
        "Payout resend error: " .
        $error->getMessage()
    );

    $_SESSION['payout_message'] = $failureMessage;

    header("Location: payout-schedule.php");
    exit;
}

?>
