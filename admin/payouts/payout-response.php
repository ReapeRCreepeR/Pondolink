
<?php

session_start();
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../../includes/mail-config.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn->query("SET time_zone = '+08:00'");

function showPage(string $title, string $message, string $content = ''): void
{
    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . " - PondoLink</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background: #f3f4f6;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                margin: 0;
                padding: 20px;
                box-sizing: border-box;
            }
            .container {
                background: white;
                width: 100%;
                max-width: 480px;
                padding: 30px;
                border-radius: 12px;
                box-shadow: 0 4px 15px rgba(0,0,0,.08);
                text-align: center;
            }
            h2 { color: #1f2937; }
            p { color: #4b5563; line-height: 1.6; }
            button {
                border: 0;
                padding: 14px 20px;
                border-radius: 7px;
                color: white;
                font-weight: bold;
                cursor: pointer;
                width: 100%;
                margin-top: 12px;
                font-size: 15px;
            }
            .yes { background: #16a34a; }
            .no { background: #dc2626; }
            .notice { margin-top: 20px; font-size: 13px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <h2>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</h2>
            <p>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</p>
            {$content}
            <p class='notice'>PondoLink - Online Paluwagan Management System</p>
        </div>
    </body>
    </html>";

    exit;
}

// 1. GET AND VALIDATE TOKEN

$plainToken = $_POST['token'] ?? $_GET['token'] ?? '';

if (
    !is_string($plainToken) ||
    !preg_match('/^[a-f0-9]{64}$/', $plainToken)
) {
    showPage(
        "Invalid Link",
        "This payout confirmation link is invalid."
    );
}

$tokenHash = hash('sha256', $plainToken);

// 2. DISPLAY CONFIRMATION PAGE

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $stmt = $conn->prepare("
        SELECT
            a.id,
            a.expires_at,
            a.responded_at,
            a.invalidated_at,
            p.recipient_confirmation_status,
            p.status AS payout_status,
            p.amount

        FROM payout_confirmation_attempts a

        INNER JOIN payout p
            ON p.id = a.payout_id

        WHERE a.token_hash = ?
        LIMIT 1
    ");

    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();

    $attempt = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$attempt) {
        showPage("Invalid Link", "This confirmation link does not exist.");
    }

    if ($attempt['responded_at'] !== null) {
        showPage(
            "Already Responded",
            "This confirmation link has already been used."
        );
    }

    if ($attempt['invalidated_at'] !== null) {
        showPage(
            "Link No Longer Valid",
            "A newer confirmation request has replaced this link."
        );
    }

    if (strtotime($attempt['expires_at']) <= time()) {
        showPage(
            "Link Expired",
            "This confirmation link has expired. Please contact your administrator for a new confirmation email."
        );
    }

    if (
        $attempt['payout_status'] !== 'released' ||
        $attempt['recipient_confirmation_status'] !== 'pending'
    ) {
        showPage(
            "Confirmation Unavailable",
            "This payout is no longer awaiting confirmation."
        );
    }

    if (
        !isset($_SESSION['payout_response_csrf']) ||
        !is_string($_SESSION['payout_response_csrf'])
    ) {
        $_SESSION['payout_response_csrf'] = bin2hex(random_bytes(32));
    }

    $csrfToken = $_SESSION['payout_response_csrf'];

    $amount = number_format((float) $attempt['amount'], 2);

    $content = "
        <p><strong>Payout amount: &#8369;{$amount}</strong></p>

        <p>Did you truly receive this payout from your paluwagan administrator?</p>

        <form method='POST'>
            <input type='hidden' name='token'
                value='" . htmlspecialchars($plainToken, ENT_QUOTES, 'UTF-8') . "'>

            <input type='hidden' name='csrf_token'
                value='" . htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') . "'>

            <button class='yes' type='submit' name='response' value='yes'>
                YES, I RECEIVED THE MONEY
            </button>

            <button class='no' type='submit' name='response' value='no'>
                NO, I DID NOT RECEIVE THE MONEY
            </button>
        </form>
    ";

    showPage("Payout Confirmation", "Please review your response before submitting.", $content);
}

// 3. ONLY ALLOW POST FOR ACTUAL RESPONSES

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    showPage("Invalid Request", "Please use the confirmation link from your email.");
}

// 4. VALIDATE CSRF

if (
    !isset($_SESSION['payout_response_csrf'], $_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals(
        $_SESSION['payout_response_csrf'],
        $_POST['csrf_token']
    )
) {
    showPage(
        "Invalid Request",
        "Your session expired or the request is invalid. Please reopen the email link."
    );
}

// 5. VALIDATE RESPONSE

$response = $_POST['response'] ?? '';

if (!in_array($response, ['yes', 'no'], true)) {
    showPage("Invalid Response", "Please select a valid response.");
}

$now = date("Y-m-d H:i:s");

$adminEmail = null;
$adminName = "Administrator";
$recipientName = "Member";
$payoutAmount = 0;
$cycleId = 0;
$adminId = 0;
$slotId = 0;

$transactionStarted = false;

try {

    // 6. START TRANSACTION

    $conn->begin_transaction();
    $transactionStarted = true;

    // 7. LOCK THE CONFIRMATION ATTEMPT, PAYOUT, AND CYCLE

    $stmt = $conn->prepare("
        SELECT
            a.id AS attempt_id,
            a.payout_id,
            a.expires_at,
            a.responded_at,
            a.invalidated_at,

            p.cycle_id,
            p.slot_id,
            p.recipient_id,
            p.amount,
            p.status AS payout_status,
            p.recipient_confirmation_status,

            c.group_id,
            c.is_paused,
            c.pause_reason,
            c.paused_at

        FROM payout_confirmation_attempts a

        INNER JOIN payout p
            ON p.id = a.payout_id

        INNER JOIN cycles c
            ON c.id = p.cycle_id

        WHERE a.token_hash = ?

        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();

    $record = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$record) {
        throw new Exception("Confirmation attempt not found.");
    }

    if ($record['responded_at'] !== null) {
        throw new Exception("This confirmation link has already been used.");
    }

    if ($record['invalidated_at'] !== null) {
        throw new Exception("This confirmation link is no longer valid.");
    }

    if (strtotime($record['expires_at']) <= time()) {
        throw new Exception("This confirmation link has expired.");
    }

    if (
        $record['payout_status'] !== 'released' ||
        $record['recipient_confirmation_status'] !== 'pending'
    ) {
        throw new Exception("This payout is not awaiting confirmation.");
    }

    if (
        (int) $record['is_paused'] !== 1 ||
        $record['pause_reason'] !== 'awaiting_recipient_confirmation'
    ) {
        throw new Exception("The cycle is no longer awaiting this confirmation.");
    }

    $attemptId = (int) $record['attempt_id'];
    $payoutId = (int) $record['payout_id'];
    $cycleId = (int) $record['cycle_id'];
    $slotId = (int) $record['slot_id'];
    $recipientId = (int) $record['recipient_id'];
    $adminId = (int) $record['group_id'];

    $payoutAmount = (float) $record['amount'];

    // 8. GET RECIPIENT NAME

    $memberStmt = $conn->prepare("
        SELECT fullname
        FROM member_log
        WHERE id = ?
        LIMIT 1
    ");

    $memberStmt->bind_param("i", $recipientId);
    $memberStmt->execute();

    $member = $memberStmt->get_result()->fetch_assoc();

    $memberStmt->close();

    if (!$member) {
        throw new Exception("Recipient account not found.");
    }

    $recipientName = $member['fullname'];

    // 9. RECORD THE RESPONSE

    $responseStmt = $conn->prepare("
        UPDATE payout_confirmation_attempts

        SET response = ?,
            responded_at = ?

        WHERE id = ?
          AND responded_at IS NULL
          AND invalidated_at IS NULL
    ");

    $responseStmt->bind_param(
        "ssi",
        $response,
        $now,
        $attemptId
    );

    $responseStmt->execute();

    if ($responseStmt->affected_rows !== 1) {
        $responseStmt->close();
        throw new Exception("Unable to record recipient response.");
    }

    $responseStmt->close();

    // 10. PROCESS YES

    if ($response === 'yes') {

        $confirmStmt = $conn->prepare("
            UPDATE payout

            SET recipient_confirmation_status = 'confirmed',
                recipient_confirmed_at = ?

            WHERE id = ?
              AND recipient_confirmation_status = 'pending'
              AND status = 'released'
        ");

        $confirmStmt->bind_param("si", $now, $payoutId);
        $confirmStmt->execute();

        if ($confirmStmt->affected_rows !== 1) {
            $confirmStmt->close();
            throw new Exception("Unable to confirm payout.");
        }

        $confirmStmt->close();

        // Close the existing confirmation pause history.

        $historyStmt = $conn->prepare("
            UPDATE cycle_pause_history

            SET resumed_at = ?,
                delay_seconds = GREATEST(
                    0,
                    TIMESTAMPDIFF(SECOND, paused_at, ?)
                )

            WHERE cycle_id = ?
              AND slot_id = ?
              AND pause_reason = 'awaiting_recipient_confirmation'
              AND resumed_at IS NULL
        ");

        $historyStmt->bind_param(
            "ssii",
            $now,
            $now,
            $cycleId,
            $slotId
        );

        $historyStmt->execute();

        $historyStmt->close();

        // Check active participants before resuming.

        $activeStmt = $conn->prepare("
            SELECT COUNT(*) AS active_count

            FROM cycle_member_participation

            WHERE cycle_id = ?
              AND status = 'active'
        ");

        $activeStmt->bind_param("i", $cycleId);
        $activeStmt->execute();

        $activeCount = (int) $activeStmt
            ->get_result()
            ->fetch_assoc()['active_count'];

        $activeStmt->close();

        // No active participants: keep the cycle paused.

        if ($activeCount === 0) {

            $newReason = 'no_active_participant';
            $newSlotId = $slotId;
            $deadlineAt = $now;

        } else {

            // Check the next pending payout for overdue contributions.

            $nextStmt = $conn->prepare("
                SELECT
                    p.slot_id,
                    s.scheduled_date,

                    SUM(
                        CASE
                            WHEN cmp.status = 'active'
                             AND ct.status IN ('pending', 'overdue')
                            THEN 1
                            ELSE 0
                        END
                    ) AS unpaid_count,

                    SUM(
                        CASE
                            WHEN cmp.status = 'active'
                             AND ct.status = 'overdue'
                            THEN 1
                            ELSE 0
                        END
                    ) AS overdue_count

                FROM payout p

                INNER JOIN cycle_slots s
                    ON s.id = p.slot_id
                   AND s.cycle_id = p.cycle_id

                LEFT JOIN contribution ct
                    ON ct.cycle_id = p.cycle_id
                   AND ct.slot_id = p.slot_id

                LEFT JOIN cycle_member_participation cmp
                    ON cmp.cycle_id = ct.cycle_id
                   AND cmp.member_id = ct.member_id

                WHERE p.cycle_id = ?
                  AND p.status = 'pending'
                  AND s.slot_number > (
                      SELECT current_slot.slot_number
                      FROM cycle_slots current_slot
                      WHERE current_slot.id = ?
                        AND current_slot.cycle_id = ?
                  )

                GROUP BY p.id, p.slot_id, s.scheduled_date

                ORDER BY s.slot_number ASC

                LIMIT 1
            ");

            $nextStmt->bind_param(
                "iii",
                $cycleId,
                $slotId,
                $cycleId
            );

            $nextStmt->execute();

            $nextPayout = $nextStmt->get_result()->fetch_assoc();

            $nextStmt->close();

            $newReason = null;
            $newSlotId = null;
            $deadlineAt = null;

            if ($nextPayout) {

                $unpaidCount = (int) $nextPayout['unpaid_count'];
                $overdueCount = (int) $nextPayout['overdue_count'];

                $nextDeadline = $nextPayout['scheduled_date'];

                if (
                    $overdueCount > 0 ||
                    (
                        $unpaidCount > 0 &&
                        strtotime($nextDeadline) <= strtotime($now)
                    )
                ) {

                    $newReason = 'overdue_contribution';
                    $newSlotId = (int) $nextPayout['slot_id'];
                    $deadlineAt = $nextDeadline;
                }
            }
        }

        // Apply the appropriate cycle state.

        if ($newReason !== null) {

            $pauseStmt = $conn->prepare("
                UPDATE cycles

                SET is_paused = 1,
                    paused_slot_id = ?,
                    paused_at = ?,
                    pause_reason = ?

                WHERE id = ?
            ");

            $pauseStmt->bind_param(
                "issi",
                $newSlotId,
                $now,
                $newReason,
                $cycleId
            );

            $pauseStmt->execute();
            $pauseStmt->close();

            $newHistoryStmt = $conn->prepare("
                INSERT INTO cycle_pause_history (
                    cycle_id,
                    slot_id,
                    deadline_at,
                    paused_at,
                    delay_seconds,
                    pause_reason
                )

                VALUES (?, ?, ?, ?, 0, ?)
            ");

            $newHistoryStmt->bind_param(
                "iisss",
                $cycleId,
                $newSlotId,
                $deadlineAt,
                $now,
                $newReason
            );

            $newHistoryStmt->execute();
            $newHistoryStmt->close();

        } else {

            $resumeStmt = $conn->prepare("
                UPDATE cycles

                SET is_paused = 0,
                    paused_slot_id = NULL,
                    paused_at = NULL,
                    pause_reason = NULL

                WHERE id = ?
                  AND pause_reason = 'awaiting_recipient_confirmation'
            ");

            $resumeStmt->bind_param("i", $cycleId);
            $resumeStmt->execute();
            $resumeStmt->close();
        }
    }

    // 11. PROCESS NO

    if ($response === 'no') {

        $noStmt = $conn->prepare("
            UPDATE payout

            SET recipient_confirmation_status = 'not_received',
                recipient_confirmed_at = NULL

            WHERE id = ?
              AND recipient_confirmation_status = 'pending'
              AND status = 'released'
        ");

        $noStmt->bind_param("i", $payoutId);
        $noStmt->execute();

        if ($noStmt->affected_rows !== 1) {
            $noStmt->close();
            throw new Exception("Unable to record payout dispute.");
        }

        $noStmt->close();

        // Get administrator email.

        $adminStmt = $conn->prepare("
            SELECT adm_fname, adm_email
            FROM admin_log
            WHERE id = ?
            LIMIT 1
        ");

        $adminStmt->bind_param("i", $adminId);
        $adminStmt->execute();

        $admin = $adminStmt->get_result()->fetch_assoc();

        $adminStmt->close();

        if ($admin) {
            $adminName = $admin['adm_fname'];
            $adminEmail = $admin['adm_email'];
        }

        // Create admin dashboard notification.

        $title = "Payout Not Received";

        $message =
            $recipientName .
            " reported that payout #" .
            $payoutId .
            " was not received. Please review and resend confirmation after verification.";

        $adminNotificationStmt = $conn->prepare("
            INSERT INTO admin_notifications (
                admin_id,
                payout_id,
                title,
                message,
                is_read
            )

            VALUES (?, ?, ?, ?, 0)
        ");

        $adminNotificationStmt->bind_param(
            "iiss",
            $adminId,
            $payoutId,
            $title,
            $message
        );

        $adminNotificationStmt->execute();
        $adminNotificationStmt->close();
    }

    // 12. COMMIT RESPONSE

    $conn->commit();
    $transactionStarted = false;

    // 13. SEND ADMIN EMAIL AFTER COMMIT

    if (
        $response === 'no' &&
        $adminEmail &&
        filter_var($adminEmail, FILTER_VALIDATE_EMAIL)
    ) {

        try {

            $mail = createPondoLinkMailer();

            $mail->addAddress($adminEmail, $adminName);

            $safeAdminName = htmlspecialchars(
                $adminName,
                ENT_QUOTES,
                'UTF-8'
            );

            $safeRecipientName = htmlspecialchars(
                $recipientName,
                ENT_QUOTES,
                'UTF-8'
            );

            $safeAmount = number_format($payoutAmount, 2);

            $mail->Subject = "PondoLink - Recipient Reported Payout Not Received";

            $mail->Body = "
                <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;color:#333;'>
                    <h2 style='color:#dc2626;'>Payout Dispute Reported</h2>

                    <p>Hello {$safeAdminName},</p>

                    <p>
                        A recipient has reported that they did not receive
                        their released payout.
                    </p>

                    <p><strong>Recipient:</strong> {$safeRecipientName}</p>
                    <p><strong>Payout ID:</strong> {$payoutId}</p>
                    <p><strong>Amount:</strong> &#8369;{$safeAmount}</p>

                    <p>
                        The cycle remains paused. Please investigate the
                        payout before sending another confirmation request.
                    </p>

                    <p>
                        Log in to your PondoLink administrator account
                        to review this issue.
                    </p>
                </div>
            ";

            $mail->AltBody =
                "A recipient reported that their payout was not received.\n" .
                "Recipient: {$recipientName}\n" .
                "Payout ID: {$payoutId}\n" .
                "Amount: PHP {$safeAmount}\n\n" .
                "The cycle remains paused. Please investigate.";

            $mail->send();

        } catch (Throwable $mailError) {

            error_log(
                "Admin payout dispute email error: " .
                $mailError->getMessage()
            );
        }
    }

    // 14. SHOW RESULT

    if ($response === 'yes') {

        showPage(
            "Payout Confirmed",
            "Thank you! Your confirmation has been recorded successfully. Your administrator can now proceed according to the cycle's remaining requirements."
        );

    } else {

        showPage(
            "Response Recorded",
            "Your report has been sent to your administrator. The cycle remains paused while the payout issue is reviewed."
        );
    }

} catch (Throwable $error) {

    if ($transactionStarted) {

        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log("Response rollback error: " . $rollbackError->getMessage());
        }
    }

    error_log(
        "Payout response error: " .
        $error->getMessage()
    );

   showPage(
    "Unable to Process Response",
    "We could not process your response. Please try again or contact your administrator."
);
}

?>
