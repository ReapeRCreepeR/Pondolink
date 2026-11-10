
<?php

session_start();

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . "/../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: pending-payments.php");
    exit;
}

// Verify CSRF token.
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    die("Invalid request. Please refresh the page.");
}

$admin_id = (int) $_SESSION['admin_id'];
$payment_id = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';

if (
    !$payment_id ||
    !in_array($action, ['approve', 'reject'], true)
) {
    header("Location: pending-payments.php?message=invalid");
    exit;
}

$transactionStarted = false;

try {

    $conn->begin_transaction();
    $transactionStarted = true;

    // 1. Find the payment and its related cycle.
    $lookupStmt = $conn->prepare(
        "SELECT
            p.contribution_id,
            con.cycle_id,
            con.slot_id
         FROM payment p
         INNER JOIN contribution con
            ON p.contribution_id = con.id
         INNER JOIN cycles c
            ON con.cycle_id = c.id
         WHERE p.id = ?
           AND c.group_id = ?
           AND p.status = 'pending'
         LIMIT 1"
    );

    $lookupStmt->bind_param("ii", $payment_id, $admin_id);
    $lookupStmt->execute();

    $paymentInfo = $lookupStmt->get_result()->fetch_assoc();
    $lookupStmt->close();

    if (!$paymentInfo) {
        throw new Exception("Payment not found or already reviewed.");
    }

    $contribution_id = (int) $paymentInfo['contribution_id'];
    $cycle_id = (int) $paymentInfo['cycle_id'];
    $slot_id = (int) $paymentInfo['slot_id'];

    // 2. Lock the cycle first.
    $cycleStmt = $conn->prepare(
        "SELECT id, is_paused, paused_slot_id
         FROM cycles
         WHERE id = ?
           AND group_id = ?
           AND status = 'pending'
         FOR UPDATE"
    );

    $cycleStmt->bind_param("ii", $cycle_id, $admin_id);
    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();
    $cycleStmt->close();

    if (!$cycle) {
        throw new Exception("Cycle not found.");
    }

    $isPaused = (int) $cycle['is_paused'] === 1;

    $pausedSlotId = $cycle['paused_slot_id'] !== null
        ? (int) $cycle['paused_slot_id']
        : null;

    // 3. Lock the earliest unreleased payout slot.
    $earliestStmt = $conn->prepare(
        "SELECT
            cs.id AS slot_id,
            cs.slot_number,
            cs.scheduled_date
         FROM cycle_slots cs
         INNER JOIN payout p
            ON p.slot_id = cs.id
           AND p.cycle_id = cs.cycle_id
         WHERE cs.cycle_id = ?
           AND p.status = 'pending'
         ORDER BY cs.slot_number ASC
         LIMIT 1
         FOR UPDATE"
    );

    $earliestStmt->bind_param("i", $cycle_id);
    $earliestStmt->execute();

    $earliestSlot = $earliestStmt->get_result()->fetch_assoc();
    $earliestStmt->close();

    // 4. Verify the cycle's pause information.
    if ($isPaused) {

        if (
            !$earliestSlot ||
            (int) $earliestSlot['slot_id'] !== $pausedSlotId
        ) {
            throw new Exception(
                "Paused cycle slot does not match the earliest pending payout slot."
            );
        }

    } elseif ($pausedSlotId !== null) {

        throw new Exception(
            "Cycle pause information is inconsistent."
        );
    }

    // 5. Lock the payment's slot.
    $slotStmt = $conn->prepare(
        "SELECT id
         FROM cycle_slots
         WHERE id = ?
           AND cycle_id = ?
         FOR UPDATE"
    );

    $slotStmt->bind_param("ii", $slot_id, $cycle_id);
    $slotStmt->execute();

    $slotExists = $slotStmt->get_result()->fetch_assoc();
    $slotStmt->close();

    if (!$slotExists) {
        throw new Exception("Contribution slot not found.");
    }

    // 6. Lock the contribution.
    $conStmt = $conn->prepare(
        "SELECT id, status
         FROM contribution
         WHERE id = ?
           AND cycle_id = ?
           AND slot_id = ?
         FOR UPDATE"
    );

    $conStmt->bind_param(
        "iii",
        $contribution_id,
        $cycle_id,
        $slot_id
    );

    $conStmt->execute();

    $contribution = $conStmt->get_result()->fetch_assoc();
    $conStmt->close();

    if (!$contribution) {
        throw new Exception("Contribution not found.");
    }

    // 7. Lock and verify the payment.
    $paymentStmt = $conn->prepare(
        "SELECT id, status
         FROM payment
         WHERE id = ?
           AND contribution_id = ?
         FOR UPDATE"
    );

    $paymentStmt->bind_param(
        "ii",
        $payment_id,
        $contribution_id
    );

    $paymentStmt->execute();

    $payment = $paymentStmt->get_result()->fetch_assoc();
    $paymentStmt->close();

    if (!$payment || $payment['status'] !== 'pending') {
        throw new Exception("Payment not found or already reviewed.");
    }

    // 8. Approve or reject the payment.
    if ($action === 'approve') {

        if ($contribution['status'] === 'paid') {
            throw new Exception("This contribution is already paid.");
        }

        $updatePayment = $conn->prepare(
            "UPDATE payment
             SET status = 'approved',
                 reviewed_at = NOW()
             WHERE id = ?
               AND status = 'pending'"
        );

        $updatePayment->bind_param("i", $payment_id);
        $updatePayment->execute();

        if ($updatePayment->affected_rows !== 1) {
            throw new Exception("Payment approval failed.");
        }

        $updatePayment->close();

        $updateContribution = $conn->prepare(
            "UPDATE contribution
             SET status = 'paid'
             WHERE id = ?
               AND status IN ('pending', 'overdue')"
        );

        $updateContribution->bind_param("i", $contribution_id);
        $updateContribution->execute();

        if ($updateContribution->affected_rows !== 1) {
            throw new Exception("Unable to update contribution.");
        }

        $updateContribution->close();

    } else {

        $updatePayment = $conn->prepare(
            "UPDATE payment
             SET status = 'rejected',
                 reviewed_at = NOW()
             WHERE id = ?
               AND status = 'pending'"
        );

        $updatePayment->bind_param("i", $payment_id);
        $updatePayment->execute();

        if ($updatePayment->affected_rows !== 1) {
            throw new Exception("Payment rejection failed.");
        }

        $updatePayment->close();
    }

    // 9. Check whether the earliest payout slot is overdue.
    if ($earliestSlot) {

        $earliestSlotId = (int) $earliestSlot['slot_id'];
        $slotNumber = (int) $earliestSlot['slot_number'];
        $deadline = $earliestSlot['scheduled_date'];

        $dueStmt = $conn->prepare(
            "SELECT ? <= NOW() AS is_due"
        );

        $dueStmt->bind_param("s", $deadline);
        $dueStmt->execute();

        $isDue = (int) $dueStmt
            ->get_result()
            ->fetch_assoc()['is_due'];

        $dueStmt->close();

        if ($isDue) {

            // Lock all contributions belonging to this slot.
            $contributionsStmt = $conn->prepare(
                "SELECT id, status
                 FROM contribution
                 WHERE cycle_id = ?
                   AND slot_id = ?
                 ORDER BY id
                 FOR UPDATE"
            );

            $contributionsStmt->bind_param(
                "ii",
                $cycle_id,
                $earliestSlotId
            );

            $contributionsStmt->execute();

            $contributionsResult = $contributionsStmt->get_result();

            $totalContributions = 0;
            $unpaidCount = 0;

            while ($row = $contributionsResult->fetch_assoc()) {

                $totalContributions++;

                if ($row['status'] !== 'paid') {
                    $unpaidCount++;
                }
            }

            $contributionsStmt->close();

            if ($totalContributions === 0) {
                throw new Exception(
                    "No contributions found for the scheduled slot."
                );
            }

            // 10. Pause the cycle if someone is still unpaid.
            if ($unpaidCount > 0) {

                if (!$isPaused) {

                    // Mark unpaid contributions as overdue.
                    $overdueStmt = $conn->prepare(
                        "UPDATE contribution
                         SET status = 'overdue'
                         WHERE cycle_id = ?
                           AND slot_id = ?
                           AND status <> 'paid'"
                    );

                    $overdueStmt->bind_param(
                        "ii",
                        $cycle_id,
                        $earliestSlotId
                    );

                    $overdueStmt->execute();
                    $overdueStmt->close();

                    // Pause the cycle.
                    $pauseStmt = $conn->prepare(
                        "UPDATE cycles
                         SET is_paused = 1,
                             paused_slot_id = ?,
                             paused_at = NOW()
                         WHERE id = ?
                           AND is_paused = 0"
                    );

                    $pauseStmt->bind_param(
                        "ii",
                        $earliestSlotId,
                        $cycle_id
                    );

                    $pauseStmt->execute();

                    if ($pauseStmt->affected_rows !== 1) {
                        throw new Exception("Unable to pause cycle.");
                    }

                    $pauseStmt->close();

                    // Record the pause.
                    $historyStmt = $conn->prepare(
                        "INSERT INTO cycle_pause_history
                            (cycle_id, slot_id, deadline_at, paused_at)
                         VALUES (?, ?, ?, NOW())"
                    );

                    $historyStmt->bind_param(
                        "iis",
                        $cycle_id,
                        $earliestSlotId,
                        $deadline
                    );

                    $historyStmt->execute();
                    $historyStmt->close();

                } else {

                    // The cycle is already paused for this slot.
                    // Keep unpaid contributions marked as overdue.
                    $overdueStmt = $conn->prepare(
                        "UPDATE contribution
                         SET status = 'overdue'
                         WHERE cycle_id = ?
                           AND slot_id = ?
                           AND status <> 'paid'"
                    );

                    $overdueStmt->bind_param(
                        "ii",
                        $cycle_id,
                        $earliestSlotId
                    );

                    $overdueStmt->execute();
                    $overdueStmt->close();
                }

            } else {

                // 11. All contributions are paid.
                // Resume if the cycle was paused for this slot.
                $shouldResume = (
                    $isPaused &&
                    $pausedSlotId === $earliestSlotId
                );

                // Handle the case where the monitor did not run
                // before the final contribution was approved.
                $shouldCreateImmediateHistory = (
                    !$isPaused &&
                    $action === 'approve' &&
                    $slot_id === $earliestSlotId
                );

                if ($shouldResume || $shouldCreateImmediateHistory) {

                    if ($shouldCreateImmediateHistory) {

                        // Record the missed pause so its delay
                        // can still be calculated accurately.
                        $historyInsert = $conn->prepare(
                            "INSERT INTO cycle_pause_history
                                (cycle_id, slot_id, deadline_at, paused_at)
                             VALUES (?, ?, ?, NOW())"
                        );

                        $historyInsert->bind_param(
                            "iis",
                            $cycle_id,
                            $earliestSlotId,
                            $deadline
                        );

                        $historyInsert->execute();

                        $historyId = $conn->insert_id;

                        $historyInsert->close();

                    } else {

                        // Find the active pause history.
                        $historySelect = $conn->prepare(
                            "SELECT id, deadline_at
                             FROM cycle_pause_history
                             WHERE cycle_id = ?
                               AND slot_id = ?
                               AND resumed_at IS NULL
                             ORDER BY id DESC
                             LIMIT 1
                             FOR UPDATE"
                        );

                        $historySelect->bind_param(
                            "ii",
                            $cycle_id,
                            $earliestSlotId
                        );

                        $historySelect->execute();

                        $history = $historySelect
                            ->get_result()
                            ->fetch_assoc();

                        $historySelect->close();

                        if (!$history) {
                            throw new Exception(
                                "Active pause history record not found."
                            );
                        }

                        $historyId = (int) $history['id'];
                        $deadline = $history['deadline_at'];
                    }

                    // 12. Calculate the exact delay in seconds.
                    $delayStmt = $conn->prepare(
                        "SELECT GREATEST(
                            0,
                            TIMESTAMPDIFF(SECOND, ?, NOW())
                        ) AS delay_seconds"
                    );

                    $delayStmt->bind_param("s", $deadline);
                    $delayStmt->execute();

                    $delaySeconds = (int) $delayStmt
                        ->get_result()
                        ->fetch_assoc()['delay_seconds'];

                    $delayStmt->close();

                    // 13. Shift future pending payout schedules only.
                    if ($delaySeconds > 0) {

                        $shiftStmt = $conn->prepare(
                            "UPDATE cycle_slots cs
                             SET cs.scheduled_date =
                                 TIMESTAMPADD(
                                     SECOND,
                                     ?,
                                     cs.scheduled_date
                                 )
                             WHERE cs.cycle_id = ?
                               AND cs.slot_number > ?
                               AND EXISTS (
                                   SELECT 1
                                   FROM payout p
                                   WHERE p.cycle_id = cs.cycle_id
                                     AND p.slot_id = cs.id
                                     AND p.status = 'pending'
                               )"
                        );

                        $shiftStmt->bind_param(
                            "iii",
                            $delaySeconds,
                            $cycle_id,
                            $slotNumber
                        );

                        $shiftStmt->execute();
                        $shiftStmt->close();
                    }

                    // 14. Complete the pause history.
                    $historyUpdate = $conn->prepare(
                        "UPDATE cycle_pause_history
                         SET resumed_at = NOW(),
                             delay_seconds = ?
                         WHERE id = ?
                           AND resumed_at IS NULL"
                    );

                    $historyUpdate->bind_param(
                        "ii",
                        $delaySeconds,
                        $historyId
                    );

                    $historyUpdate->execute();

                    if ($historyUpdate->affected_rows !== 1) {
                        throw new Exception(
                            "Unable to complete pause history."
                        );
                    }

                    $historyUpdate->close();

                    // 15. Clear the cycle's paused state.
                    if ($shouldResume) {

                        $resumeStmt = $conn->prepare(
                            "UPDATE cycles
                             SET is_paused = 0,
                                 paused_slot_id = NULL,
                                 paused_at = NULL
                             WHERE id = ?
                               AND is_paused = 1
                               AND paused_slot_id = ?"
                        );

                        $resumeStmt->bind_param(
                            "ii",
                            $cycle_id,
                            $earliestSlotId
                        );

                        $resumeStmt->execute();

                        if ($resumeStmt->affected_rows !== 1) {
                            throw new Exception("Unable to resume cycle.");
                        }

                        $resumeStmt->close();
                    }
                }
            }
        }
    }

    // 16. Commit all changes.
    $conn->commit();
    $transactionStarted = false;

    $message = $action === 'approve' ? 'approved' : 'rejected';

    header(
        "Location: pending-payments.php?message=" . $message
    );
    exit;

} catch (Throwable $error) {

    if ($transactionStarted) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log(
                "Payment action rollback error: " .
                $rollbackError->getMessage()
            );
        }
    }

    error_log(
        "Payment action error: " . $error->getMessage()
    );

    header("Location: pending-payments.php?message=error");
    exit;
}
