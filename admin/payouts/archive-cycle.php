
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

$cycle_id = filter_var(
    $_POST['cycle_id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$cycle_id || $cycle_id <= 0) {
    $_SESSION['payout_message'] = "Invalid cycle.";
    header("Location: payout-schedule.php");
    exit;
}

$admin_id = (int) $_SESSION['admin_id'];
$transactionStarted = false;

$failureMessage = "Unable to archive this cycle. Please try again.";

try {

    $conn->query("SET time_zone = '+08:00'");
    $conn->begin_transaction();
    $transactionStarted = true;

    $cycleStmt = $conn->prepare("
        SELECT id, is_paused, archived_at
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
        $failureMessage = "Cycle not found or you are not authorized.";
        throw new Exception("Cycle ownership verification failed.");
    }

    if ($cycle['archived_at'] !== null) {
        $failureMessage = "This cycle has already been archived.";
        throw new Exception("Cycle already archived.");
    }

    if ((int) $cycle['is_paused'] === 1) {
        $failureMessage = "A paused cycle cannot be archived.";
        throw new Exception("Cycle is paused.");
    }

    $slotStmt = $conn->prepare("
        SELECT id
        FROM cycle_slots
        WHERE cycle_id = ?
        FOR UPDATE
    ");

    $slotStmt->bind_param("i", $cycle_id);
    $slotStmt->execute();

    $slots = $slotStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $slotStmt->close();

    $totalSlots = count($slots);

    if ($totalSlots < 2) {
        $failureMessage = "The cycle does not have valid slot records.";
        throw new Exception("Invalid cycle slot count.");
    }

    $slotIds = [];

    foreach ($slots as $slot) {
        $slotIds[(int) $slot['id']] = [
            'payout_count' => 0,
            'released_count' => 0,
            'contribution_count' => 0,
            'paid_count' => 0,
            'skipped_count' => 0
        ];
    }

    $payoutStmt = $conn->prepare("
        SELECT id, slot_id, status
        FROM payout
        WHERE cycle_id = ?
        FOR UPDATE
    ");

    $payoutStmt->bind_param("i", $cycle_id);
    $payoutStmt->execute();

    $payouts = $payoutStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $payoutStmt->close();

    foreach ($payouts as $payout) {

        $slotId = (int) $payout['slot_id'];

        if (!isset($slotIds[$slotId])) {
            throw new Exception("Invalid payout slot reference.");
        }

        $slotIds[$slotId]['payout_count']++;

        if ($payout['status'] === 'released') {
            $slotIds[$slotId]['released_count']++;
        }
    }

    $contributionStmt = $conn->prepare("
        SELECT id, slot_id, status
        FROM contribution
        WHERE cycle_id = ?
        ORDER BY slot_id, id
        FOR UPDATE
    ");

    $contributionStmt->bind_param("i", $cycle_id);
    $contributionStmt->execute();

    $contributions = $contributionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $contributionStmt->close();

    foreach ($contributions as $contribution) {

        $slotId = (int) $contribution['slot_id'];

        if (!isset($slotIds[$slotId])) {
            throw new Exception("Invalid contribution slot reference.");
        }

        $slotIds[$slotId]['contribution_count']++;

        if ($contribution['status'] === 'paid') {
            $slotIds[$slotId]['paid_count']++;
        } elseif ($contribution['status'] === 'skipped') {
            $slotIds[$slotId]['skipped_count']++;
        }
    }

    foreach ($slotIds as $slot) {

        if (
            $slot['payout_count'] !== 1 ||
            $slot['released_count'] !== 1
        ) {
            $failureMessage = "All payouts must be released before archiving.";
            throw new Exception("Incomplete payout records.");
        }

        $resolvedCount =
            $slot['paid_count'] +
            $slot['skipped_count'];

        if (
            $slot['contribution_count'] !== $totalSlots ||
            $resolvedCount !== $totalSlots
        ) {
            $failureMessage = "All contributions must be paid or legitimately skipped before archiving.";
            throw new Exception("Unresolved contribution records.");
        }
    }

    $archiveStmt = $conn->prepare("
        UPDATE cycles
        SET status = 'finalized',
            archived_at = NOW()
        WHERE id = ?
        AND group_id = ?
        AND archived_at IS NULL
        AND is_paused = 0
    ");

    $archiveStmt->bind_param("ii", $cycle_id, $admin_id);
    $archiveStmt->execute();

    if ($archiveStmt->affected_rows !== 1) {
        $archiveStmt->close();
        throw new Exception("Cycle archive update failed.");
    }

    $archiveStmt->close();

    $conn->commit();
    $transactionStarted = false;

    $_SESSION['payout_message'] = "Cycle successfully archived.";

    header("Location: payout-schedule.php");
    exit;

} catch (Throwable $error) {

    if ($transactionStarted) {
        $conn->rollback();
    }

    error_log(
        "Cycle archive error: " . $error->getMessage()
    );

    $_SESSION['payout_message'] = $failureMessage;

    header("Location: payout-schedule.php");
    exit;
}

?>
