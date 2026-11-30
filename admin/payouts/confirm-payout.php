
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

// 1. VALIDATE CSRF TOKEN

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

$failureMessage = "Unable to confirm payout. Please try again.";

try {

    $conn->query("SET time_zone = '+08:00'");

// BUILD AND VALIDATE RESPONSE URL BEFORE RELEASING PAYOUT

$host = $_SERVER['HTTP_HOST'] ?? '';

$parsedHost = parse_url('https://' . $host, PHP_URL_HOST);

if (
    !$parsedHost ||
    !filter_var($parsedHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
) {
    throw new RuntimeException("Invalid request hostname.");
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



    // 3. START TRANSACTION

    $conn->begin_transaction();
    $transactionStarted = true;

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
        $failureMessage = "Payout not found.";
        throw new Exception("Payout lookup failed.");
    }

    $cycle_id = (int) $lookup['cycle_id'];

    // 5. LOCK CYCLE AND VERIFY ADMIN OWNERSHIP

    $cycleStmt = $conn->prepare("
        SELECT
            id,
            contribution_amount,
            is_paused,
            frequency,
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

    $cycleStmt->bind_param("ii", $cycle_id, $admin_id);
    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();

    $cycleStmt->close();

    if (!$cycle) {
        $failureMessage = "Payout not found or you are not authorized.";
        throw new Exception("Cycle not found, archived, or unauthorized.");
    }

    if ((int) $cycle['is_paused'] === 1) {
        $failureMessage = "This cycle is paused. Payout release is temporarily blocked.";
        throw new Exception("Cycle is paused.");
    }

    // 6. LOCK PAYOUT AND VERIFY SLOT ASSIGNMENT

    $stmt = $conn->prepare("
        SELECT
            p.id AS payout_id,
            p.cycle_id,
            p.slot_id,
            p.recipient_id,
            p.amount AS payout_amount,
            p.status AS payout_status,

            s.member_id AS slot_recipient_id,
            s.slot_number,
            s.scheduled_date

        FROM payout p

        INNER JOIN cycle_slots s
            ON s.id = p.slot_id
           AND s.cycle_id = p.cycle_id

        WHERE p.id = ?
          AND p.cycle_id = ?

        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param("ii", $payout_id, $cycle_id);
    $stmt->execute();

    $payout = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$payout) {
        $failureMessage = "Payout record not found.";
        throw new Exception("Payout record missing.");
    }

    if ($payout['payout_status'] !== 'pending') {
        $failureMessage = "This payout has already been released or is no longer pending.";
        throw new Exception("Payout is not pending.");
    }

    if (
        (int) $payout['recipient_id'] !==
        (int) $payout['slot_recipient_id']
    ) {
        $failureMessage = "Payout recipient does not match the assigned slot member.";
        throw new Exception("Payout recipient mismatch.");
    }

    $slot_id = (int) $payout['slot_id'];
    $slot_number = (int) $payout['slot_number'];
    $recipient_id = (int) $payout['recipient_id'];

    // 7. PREVENT DUPLICATE PAYOUT RECORDS FOR THE SAME SLOT

    $duplicateStmt = $conn->prepare("
        SELECT id
        FROM payout
        WHERE cycle_id = ?
          AND slot_id = ?
        ORDER BY id ASC
        FOR UPDATE
    ");

    $duplicateStmt->bind_param("ii", $cycle_id, $slot_id);
    $duplicateStmt->execute();

    $duplicateResult = $duplicateStmt->get_result();

    $payoutRecordCount = 0;

    while ($duplicateResult->fetch_assoc()) {
        $payoutRecordCount++;
    }

    $duplicateStmt->close();

    if ($payoutRecordCount !== 1) {
        $failureMessage = "This payout slot contains duplicate or invalid payout records. Admin review is required.";
        throw new Exception("Duplicate payout records detected.");
    }

    // 8. VERIFY RECIPIENT PARTICIPATION

    $recipientStmt = $conn->prepare("
        SELECT status
        FROM cycle_member_participation
        WHERE cycle_id = ?
          AND member_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $recipientStmt->bind_param("ii", $cycle_id, $recipient_id);
    $recipientStmt->execute();

    $recipient = $recipientStmt->get_result()->fetch_assoc();

    $recipientStmt->close();

    if (!$recipient || $recipient['status'] !== 'active') {
        $failureMessage = "The assigned payout recipient is suspended or inactive.";
        throw new Exception("Payout recipient is not active.");
    }

    // 9. PREVENT A SECOND PAYOUT TO THE SAME MEMBER

    $releasedCheck = $conn->prepare("
        SELECT id
        FROM payout
        WHERE cycle_id = ?
          AND recipient_id = ?
          AND status = 'released'
        LIMIT 1
        FOR UPDATE
    ");

    $releasedCheck->bind_param("ii", $cycle_id, $recipient_id);
    $releasedCheck->execute();

    $previouslyReleased = $releasedCheck->get_result()->fetch_assoc();

    $releasedCheck->close();

    if ($previouslyReleased) {
        $failureMessage = "This member has already received a payout in this cycle.";
        throw new Exception("Recipient already received a payout.");
    }

    // 10. ENFORCE PAYOUT ORDER AND RECIPIENT CONFIRMATION

    $previousStmt = $conn->prepare("
        SELECT p.id
        FROM payout p

        INNER JOIN cycle_slots s
            ON s.id = p.slot_id
           AND s.cycle_id = p.cycle_id

        WHERE p.cycle_id = ?
          AND s.slot_number < ?
          AND (
              COALESCE(p.status, 'pending') <> 'released'
              OR p.recipient_confirmation_status <> 'confirmed'
          )

        ORDER BY s.slot_number ASC
        LIMIT 1
        FOR UPDATE
    ");

    $previousStmt->bind_param("ii", $cycle_id, $slot_number);
    $previousStmt->execute();

    $previousPayout = $previousStmt->get_result()->fetch_assoc();

    $previousStmt->close();

    if ($previousPayout) {
        $failureMessage = "The previous recipient must confirm receiving their payout before the next payout can proceed.";
        throw new Exception("Previous payout recipient has not confirmed.");
    }

    // 11. CHECK SCHEDULED DATE

    $timezone = new DateTimeZone("Asia/Manila");

    $scheduledDate = new DateTimeImmutable(
        $payout['scheduled_date'],
        $timezone
    );

    $confirmedAt = new DateTimeImmutable("now", $timezone);

    if ($scheduledDate > $confirmedAt) {
        $failureMessage = "This payout is not due yet.";
        throw new Exception("Payout scheduled date has not arrived.");
    }

    // 12. LOCK AND VERIFY ALL CONTRIBUTIONS

    $contributionStmt = $conn->prepare("
        SELECT
            member_id,
            amount,
            status

        FROM contribution

        WHERE cycle_id = ?
          AND slot_id = ?

        ORDER BY member_id ASC
        FOR UPDATE
    ");

    $contributionStmt->bind_param("ii", $cycle_id, $slot_id);
    $contributionStmt->execute();

    $contributionResult = $contributionStmt->get_result();

    $requiredContributions = 0;
    $paidContributions = 0;
    $collectedAmount = 0;
    $invalidAmountCount = 0;

    $expectedContributionCents = (int) round(
        (float) $cycle['contribution_amount'] * 100
    );

    while ($row = $contributionResult->fetch_assoc()) {

        if ($row['status'] === 'skipped') {
            continue;
        }

        $requiredContributions++;

        $rowAmountCents = (int) round(
            (float) $row['amount'] * 100
        );

        if ($rowAmountCents !== $expectedContributionCents) {
            $invalidAmountCount++;
        }

        if ($row['status'] === 'paid') {

            $paidContributions++;

            $collectedAmount += $rowAmountCents;
        }
    }

    $contributionStmt->close();

    if ($requiredContributions === 0) {
        $failureMessage = "There are no required contributions for this payout slot.";
        throw new Exception("No required contributions found.");
    }

    if ($invalidAmountCount > 0) {
        $failureMessage = "One or more required contributions have an incorrect amount. Admin review is required.";
        throw new Exception("Invalid individual contribution amount.");
    }

    if ($paidContributions !== $requiredContributions) {
        $failureMessage = "Not all required contributions have been paid.";
        throw new Exception("Some required contributions are still unpaid.");
    }

    // 13. VERIFY EXPECTED PAYOUT AMOUNT

    $expectedPayoutAmount =
        $expectedContributionCents * $requiredContributions;

    $actualPayoutAmount = (int) round(
        (float) $payout['payout_amount'] * 100
    );

    if ($actualPayoutAmount !== $expectedPayoutAmount) {
        $failureMessage = "Payout amount does not match the required contributions for this slot.";
        throw new Exception("Expected payout amount mismatch.");
    }

    if ($collectedAmount !== $expectedPayoutAmount) {
        $failureMessage = "Collected contributions do not match the expected payout amount.";
        throw new Exception("Collected amount verification failed.");
    }

    // 14. GET RECIPIENT EMAIL

    $memberStmt = $conn->prepare("
        SELECT fullname, email
        FROM member_log
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $memberStmt->bind_param("i", $recipient_id);
    $memberStmt->execute();

    $member = $memberStmt->get_result()->fetch_assoc();

    $memberStmt->close();

    if (
        !$member ||
        !filter_var($member['email'], FILTER_VALIDATE_EMAIL)
    ) {
        $failureMessage = "The recipient's email address is missing or invalid. Payout was not released.";
        throw new Exception("Recipient email unavailable.");
    }

    $recipientName = $member['fullname'];
    $recipientEmail = $member['email'];

    // 15. GENERATE SECURE CONFIRMATION TOKEN

    $plainToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $plainToken);

    $expiresAt = $confirmedAt->modify('+24 hours')
        ->format("Y-m-d H:i:s");

    $releasedAt = $confirmedAt->format("Y-m-d H:i:s");

    // 16. RELEASE PAYOUT AND REQUIRE RECIPIENT CONFIRMATION

    $releaseStmt = $conn->prepare("
        UPDATE payout

        SET status = 'released',
            released_at = ?,
            recipient_confirmation_status = 'pending',
            recipient_confirmed_at = NULL

        WHERE id = ?
          AND cycle_id = ?
          AND status = 'pending'
    ");

    $releaseStmt->bind_param(
        "sii",
        $releasedAt,
        $payout_id,
        $cycle_id
    );

    $releaseStmt->execute();

    if ($releaseStmt->affected_rows !== 1) {
        $releaseStmt->close();

        $failureMessage = "Unable to release payout. Please try again.";
        throw new Exception("Payout release update failed.");
    }

    $releaseStmt->close();

    // 17. SAVE CONFIRMATION ATTEMPT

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

    // 18. PAUSE CYCLE UNTIL RECIPIENT RESPONDS

    $pauseStmt = $conn->prepare("
        UPDATE cycles

        SET is_paused = 1,
            paused_slot_id = ?,
            paused_at = ?,
            pause_reason = 'awaiting_recipient_confirmation'

        WHERE id = ?
          AND group_id = ?
          AND is_paused = 0
    ");

    $pauseStmt->bind_param(
        "isii",
        $slot_id,
        $releasedAt,
        $cycle_id,
        $admin_id
    );

    $pauseStmt->execute();

    if ($pauseStmt->affected_rows !== 1) {
        $pauseStmt->close();

        $failureMessage = "Unable to pause the cycle for recipient confirmation.";
        throw new Exception("Cycle pause failed.");
    }

    $pauseStmt->close();

    // 19. RECORD PAUSE HISTORY

    $historyStmt = $conn->prepare("
        INSERT INTO cycle_pause_history (
            cycle_id,
            slot_id,
            deadline_at,
            paused_at,
            delay_seconds,
            pause_reason
        )

        VALUES (
            ?,
            ?,
            ?,
            ?,
            0,
            'awaiting_recipient_confirmation'
        )
    ");

    $historyStmt->bind_param(
        "iiss",
        $cycle_id,
        $slot_id,
        $expiresAt,
        $releasedAt
    );

    $historyStmt->execute();
    $historyStmt->close();

    // 20. CREATE PAYDAY NOTIFICATION

    $title = "It's your payday!";

    $message = "Your paluwagan payout has been released. Please confirm whether you received the money through your email.";

    $notificationStmt = $conn->prepare("
        INSERT INTO notifications (
            member_id,
            payout_id,
            title,
            message,
            type,
            is_read
        )

        VALUES (?, ?, ?, ?, 'payday', 0)
    ");

    $notificationStmt->bind_param(
        "iiss",
        $recipient_id,
        $payout_id,
        $title,
        $message
    );

    $notificationStmt->execute();
    $notificationStmt->close();

    // 21. ADJUST FUTURE PAYOUT SCHEDULES FOR 5-MINUTE CYCLES

    if ($cycle['frequency'] === '5_minutes') {

        $adjustStmt = $conn->prepare("
            UPDATE cycle_slots s

            INNER JOIN payout p
                ON p.slot_id = s.id
               AND p.cycle_id = s.cycle_id

            SET s.scheduled_date = DATE_ADD(
                ?,
                INTERVAL ((s.slot_number - ?) * 5) MINUTE
            )

            WHERE s.cycle_id = ?
              AND s.slot_number > ?
              AND p.status = 'pending'
        ");

        $adjustStmt->bind_param(
            "siii",
            $releasedAt,
            $slot_number,
            $cycle_id,
            $slot_number
        );

        $adjustStmt->execute();
        $adjustStmt->close();
    }

    // 22. COMMIT DATABASE CHANGES

    $conn->commit();

    $transactionStarted = false;

// 23. BUILD CURRENT PUBLIC RESPONSE URL

    $yesUrl = $responseEndpoint .
        '?token=' . urlencode($plainToken) .
        '&response=yes';

    $noUrl = $responseEndpoint .
        '?token=' . urlencode($plainToken) .
        '&response=no';

    // 24. SEND RECIPIENT CONFIRMATION EMAIL

    $emailSent = false;

    try {

        $mail = createPondoLinkMailer();

        $mail->addAddress($recipientEmail, $recipientName);

        $safeName = htmlspecialchars(
            $recipientName,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeAmount = number_format(
            (float) $payout['payout_amount'],
            2
        );

        $mail->Subject = "PondoLink - Please Confirm Your Payout";

        $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;color:#333;'>
                <h2 style='color:#2563eb;'>PondoLink Payout Confirmation</h2>

                <p>Hello {$safeName},</p>

                <p>
                    The admin has marked your paluwagan payout as released.
                </p>

                <p>
                    <strong>Payout amount:</strong>
                    &#8369;{$safeAmount}
                </p>

                <p>
                    Please confirm whether you truly received the money.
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
                    These links expire after 24 hours. If you do not respond,
                    the cycle will remain paused.
                </p>

                <p>
                    If you did not expect this email, please contact your
                    paluwagan administrator.
                </p>

                <hr>

                <p style='font-size:12px;color:#777;'>
                    This is an automated message from PondoLink.
                </p>
            </div>
        ";

        $mail->AltBody =
            "Hello {$recipientName},\n\n" .
            "Your payout of PHP {$safeAmount} has been marked as released.\n\n" .
            "Confirm that you received it:\n" .
            "YES: {$yesUrl}\n" .
            "NO: {$noUrl}\n\n" .
            "The links expire after 24 hours. The cycle remains paused until confirmation.";

        $mail->send();

        $emailSent = true;

    } catch (Throwable $mailError) {

        error_log(
            "Payout confirmation email error for payout {$payout_id}: " .
            $mailError->getMessage()
        );
    }

    if ($emailSent) {
        $_SESSION['payout_message'] =
            "Payout released. Confirmation email sent to the recipient. The cycle is now paused until they respond.";
    } else {
        $_SESSION['payout_message'] =
            "Payout released and cycle paused, but the confirmation email could not be sent. Please resend the confirmation email.";
    }

    header("Location: payout-schedule.php");
    exit;

} catch (Throwable $error) {

    if ($transactionStarted) {

        try {
            $conn->rollback();

        } catch (Throwable $rollbackError) {

            error_log(
                "Payout rollback error: " .
                $rollbackError->getMessage()
            );
        }
    }

    error_log(
        "Payout confirmation error: " .
        $error->getMessage()
    );

    $_SESSION['payout_message'] = $failureMessage;

    header("Location: payout-schedule.php");
    exit;
}

?>
