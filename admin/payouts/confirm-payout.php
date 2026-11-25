
<?php

session_start();
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../db.php";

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

    // 10. ENFORCE PAYOUT ORDER

    $previousStmt = $conn->prepare("
        SELECT p.id
        FROM payout p

        INNER JOIN cycle_slots s
            ON s.id = p.slot_id
           AND s.cycle_id = p.cycle_id

        WHERE p.cycle_id = ?
          AND s.slot_number < ?
          AND COALESCE(p.status, 'pending') <> 'released'

        ORDER BY s.slot_number ASC
        LIMIT 1
        FOR UPDATE
    ");

    $previousStmt->bind_param("ii", $cycle_id, $slot_number);
    $previousStmt->execute();

    $previousPayout = $previousStmt->get_result()->fetch_assoc();

    $previousStmt->close();

    if ($previousPayout) {
        $failureMessage = "The previous slot payout must be released first.";
        throw new Exception("Previous payout has not been released.");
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

    // Skipped contributions are excluded.
    // Every non-skipped contribution must be paid.
    // Every non-skipped contribution must have the correct amount.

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

        // Skip contributions that were officially skipped.

        if ($row['status'] === 'skipped') {
            continue;
        }

        $requiredContributions++;

        // Validate individual contribution amount.

        $rowAmountCents = (int) round(
            (float) $row['amount'] * 100
        );

        if ($rowAmountCents !== $expectedContributionCents) {
            $invalidAmountCount++;
        }

        // Only paid contributions count as collected.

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

    // 14. RELEASE PAYOUT

    $releasedAt = $confirmedAt->format("Y-m-d H:i:s");

    $releaseStmt = $conn->prepare("
        UPDATE payout

        SET status = 'released',
            released_at = ?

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

    // 15. CREATE PAYDAY NOTIFICATION FOR RECIPIENT ONLY

    $title = "It's your payday!";

    $message = "Your paluwagan payout has been released. Check your payout details.";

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

    // 16. ADJUST FUTURE PAYOUT SCHEDULES FOR 5-MINUTE CYCLES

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

    // 17. COMMIT ALL CHANGES

    $conn->commit();

    $transactionStarted = false;

    $_SESSION['payout_message'] = "Payout successfully marked as released.";

    header("Location: payout-schedule.php");
    exit;

} catch (Throwable $error) {

    // ROLLBACK ALL CHANGES IF ANY VALIDATION OR QUERY FAILS.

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
