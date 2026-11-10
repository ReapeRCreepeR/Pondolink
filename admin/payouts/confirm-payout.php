
<?php

session_start();
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: payout-schedule.php");
    exit;
}

if (
    !isset($_SESSION['payout_csrf_token'], $_POST['csrf_token']) ||
    !hash_equals($_SESSION['payout_csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['payout_message'] = "Invalid request. Please refresh the page.";
    header("Location: payout-schedule.php");
    exit;
}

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

    $conn->begin_transaction();
    $transactionStarted = true;

    // GET CYCLE ID

    $lookupStmt = $conn->prepare("
        SELECT cycle_id
        FROM payout
        WHERE id = ?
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

    // LOCK CYCLE AND VERIFY ADMIN OWNERSHIP

    $cycleStmt = $conn->prepare("
        SELECT id, is_paused, frequency
        FROM cycles
        WHERE id = ?
        AND group_id = ?
        FOR UPDATE
    ");

    $cycleStmt->bind_param("ii", $cycle_id, $admin_id);
    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();
    $cycleStmt->close();

    if (!$cycle) {
        $failureMessage = "Payout not found or you are not authorized.";
        throw new Exception("Cycle not found or unauthorized.");
    }

    if ((int) $cycle['is_paused'] === 1) {
        $failureMessage = "This cycle is paused. Payout release is temporarily blocked.";
        throw new Exception("Payout release blocked: cycle is paused.");
    }

    // LOCK PAYOUT AND SLOT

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
            ON p.slot_id = s.id
            AND p.cycle_id = s.cycle_id
        WHERE p.id = ?
        AND p.cycle_id = ?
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
    $recipient_id = (int) $payout['slot_recipient_id'];

    // ENFORCE PAYOUT ORDER

    $previousStmt = $conn->prepare("
        SELECT p.id
        FROM payout p
        INNER JOIN cycle_slots s
            ON p.slot_id = s.id
            AND p.cycle_id = s.cycle_id
        WHERE p.cycle_id = ?
        AND s.slot_number < ?
        AND p.status <> 'released'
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

    // CHECK SCHEDULED DATE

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

    // CHECK EXPECTED CONTRIBUTION COUNT

    $slotCountStmt = $conn->prepare("
        SELECT id
        FROM cycle_slots
        WHERE cycle_id = ?
        FOR UPDATE
    ");

    $slotCountStmt->bind_param("i", $cycle_id);
    $slotCountStmt->execute();

    $expectedCount = $slotCountStmt->get_result()->num_rows;
    $slotCountStmt->close();

    if ($expectedCount < 2) {
        $failureMessage = "Invalid cycle member count.";
        throw new Exception("Invalid cycle member count.");
    }

    // LOCK AND VERIFY CONTRIBUTIONS

    $contributionStmt = $conn->prepare("
        SELECT amount, status
        FROM contribution
        WHERE cycle_id = ?
        AND slot_id = ?
        ORDER BY id ASC
        FOR UPDATE
    ");

    $contributionStmt->bind_param("ii", $cycle_id, $slot_id);
    $contributionStmt->execute();

    $contributionResult = $contributionStmt->get_result();

    $totalContributions = 0;
    $paidContributions = 0;
    $collectedAmount = 0;

    while ($row = $contributionResult->fetch_assoc()) {

        $totalContributions++;

        if ($row['status'] === 'paid') {

            $paidContributions++;

            $parts = explode('.', (string) $row['amount'], 2);

            $whole = (int) $parts[0];

            $decimal = str_pad(
                substr($parts[1] ?? '0', 0, 2),
                2,
                '0'
            );

            $collectedAmount +=
                ($whole * 100) + (int) $decimal;
        }
    }

    $contributionStmt->close();

    if ($totalContributions !== $expectedCount) {
        $failureMessage = "Contribution records are incomplete. Payout cannot be released.";
        throw new Exception("Contribution count mismatch.");
    }

    if ($paidContributions !== $expectedCount) {
        $failureMessage = "Not all members have completed their contributions.";
        throw new Exception("Some contributions are still unpaid.");
    }

    // VERIFY PAYOUT AMOUNT

    $payoutParts = explode('.', (string) $payout['payout_amount'], 2);

    $payoutWhole = (int) $payoutParts[0];

    $payoutDecimal = str_pad(
        substr($payoutParts[1] ?? '0', 0, 2),
        2,
        '0'
    );

    $payoutAmount =
        ($payoutWhole * 100) + (int) $payoutDecimal;

    if ($collectedAmount !== $payoutAmount) {
        $failureMessage = "Collected contributions do not match the payout amount.";
        throw new Exception("Payout amount verification failed.");
    }

    // RELEASE PAYOUT

    $releasedAt = $confirmedAt->format("Y-m-d H:i:s");

    $releaseStmt = $conn->prepare("
        UPDATE payout
        SET status = 'released',
            released_at = ?
        WHERE id = ?
        AND status = 'pending'
    ");

    $releaseStmt->bind_param("si", $releasedAt, $payout_id);
    $releaseStmt->execute();

    if ($releaseStmt->affected_rows !== 1) {
        $releaseStmt->close();
        $failureMessage = "Unable to release payout. Please try again.";
        throw new Exception("Payout release update failed.");
    }

    $releaseStmt->close();

    // CREATE PAYDAY NOTIFICATION FOR RECIPIENT ONLY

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

    // ADJUST FUTURE PAYOUT SCHEDULES FOR 5-MINUTE CYCLES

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

    // COMMIT PAYOUT, NOTIFICATION, AND SCHEDULE CHANGES

    $conn->commit();
    $transactionStarted = false;

    $_SESSION['payout_message'] = "Payout successfully marked as released.";

    header("Location: payout-schedule.php");
    exit;

} catch (Throwable $error) {

    if ($transactionStarted) {
        $conn->rollback();
    }

    error_log(
        "Payout confirmation error: " . $error->getMessage()
    );

    $_SESSION['payout_message'] = $failureMessage;

    header("Location: payout-schedule.php");
    exit;
}

?>
