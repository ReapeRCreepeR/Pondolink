
<?php
session_start();
date_default_timezone_set("Asia/Manila");

require_once "../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->query("SET time_zone = '+08:00'");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Invalid request method.");
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

// INPUT VALIDATION
$group_id = (int) $_SESSION['admin_id'];
$cycle_id = (int) ($_POST['cycle_id'] ?? 0);
$member_id = (int) ($_POST['member_id'] ?? 0);
$reason = trim($_POST['reason'] ?? '');

if ($cycle_id <= 0 || $member_id <= 0 || $reason === '') {
    exit("Please provide all required information.");
}

if (strlen($reason) > 255) {
    exit("Suspension reason must not exceed 255 characters.");
}

// CSRF VALIDATION
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    exit("Invalid security token. Please refresh the page.");
}

try {

    $conn->begin_transaction();

    // VERIFY AND LOCK CYCLE
    $cycleStmt = $conn->prepare("
        SELECT
            id,
            contribution_amount,
            is_paused,
              paused_slot_id,
    pause_reason
        FROM cycles
        WHERE id = ?
          AND group_id = ?
          AND status = 'pending'
          AND archived_at IS NULL
        LIMIT 1
        FOR UPDATE
    ");

    $cycleStmt->bind_param("ii", $cycle_id, $group_id);
    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();
    $cycleStmt->close();

    if (!$cycle) {
        throw new Exception("Cycle not found or access denied.");
    }

    // VERIFY AND LOCK MEMBER PARTICIPATION
    $memberStmt = $conn->prepare("
        SELECT status
        FROM cycle_member_participation
        WHERE cycle_id = ?
          AND member_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $memberStmt->bind_param("ii", $cycle_id, $member_id);
    $memberStmt->execute();

    $member = $memberStmt->get_result()->fetch_assoc();
    $memberStmt->close();

    if (!$member) {
        throw new Exception("Member participation record not found.");
    }

    if ($member['status'] !== 'active') {
        throw new Exception("This member is already suspended.");
    }
// PREVENT SUSPENSION IF MEMBER HAS A PENDING PAYMENT.
$paymentStmt = $conn->prepare("
    SELECT p.id
    FROM payment p
    INNER JOIN contribution ct
        ON ct.id = p.contribution_id
    WHERE ct.cycle_id = ?
      AND ct.member_id = ?
      AND p.status = 'pending'
    FOR UPDATE
");

$paymentStmt->bind_param("ii", $cycle_id, $member_id);
$paymentStmt->execute();

$pendingPayment = $paymentStmt->get_result()->fetch_assoc();

$paymentStmt->close();

if ($pendingPayment) {
    throw new Exception(
        "This member cannot be suspended because they have a payment awaiting admin review."
    );
}

    // PREVENT SUSPENSION OF THE NEXT PENDING PAYOUT RECIPIENT.
    $nextPayoutStmt = $conn->prepare("
        SELECT
            p.recipient_id,
            cs.member_id AS assigned_member_id
        FROM payout p
        INNER JOIN cycle_slots cs
            ON cs.id = p.slot_id
           AND cs.cycle_id = p.cycle_id
        WHERE p.cycle_id = ?
          AND p.status = 'pending'
        ORDER BY cs.slot_number ASC
        LIMIT 1
        FOR UPDATE
    ");

    $nextPayoutStmt->bind_param("i", $cycle_id);
    $nextPayoutStmt->execute();

    $nextPayout = $nextPayoutStmt
        ->get_result()
        ->fetch_assoc();

    $nextPayoutStmt->close();

    if ($nextPayout) {

        if (
            (int) $nextPayout['recipient_id'] !==
            (int) $nextPayout['assigned_member_id']
        ) {
            throw new Exception(
                "The next payout recipient does not match its assigned cycle slot. Please review the payout queue."
            );
        }

        if ((int) $nextPayout['recipient_id'] === $member_id) {
            throw new Exception(
                "This member cannot be suspended because they are next in the payout queue."
            );
        }
    }

    // SUSPEND MEMBER
    $updateStmt = $conn->prepare("
        UPDATE cycle_member_participation
        SET status = 'suspended',
            suspension_reason = ?,
            suspended_at = NOW(),
            reactivated_at = NULL
        WHERE cycle_id = ?
          AND member_id = ?
          AND status = 'active'
    ");

    $updateStmt->bind_param(
        "sii",
        $reason,
        $cycle_id,
        $member_id
    );

    $updateStmt->execute();

    if ($updateStmt->affected_rows !== 1) {
        throw new Exception("Unable to suspend this member.");
    }

    $updateStmt->close();

    // MARK ALL UNPAID CONTRIBUTIONS AS SKIPPED.
// PRESERVE PAID CONTRIBUTIONS.
$skipStmt = $conn->prepare("
    UPDATE contribution
    SET status = 'skipped'
    WHERE cycle_id = ?
      AND member_id = ?
      AND status IN ('pending', 'overdue')
");

$skipStmt->bind_param("ii", $cycle_id, $member_id);
$skipStmt->execute();
$skipStmt->close();

    // RECORD SUSPENSION HISTORY
    $historyStmt = $conn->prepare("
        INSERT INTO cycle_member_status_history
            (cycle_id, member_id, action, reason)
        VALUES (?, ?, 'suspended', ?)
    ");

    $historyStmt->bind_param(
        "iis",
        $cycle_id,
        $member_id,
        $reason
    );

    $historyStmt->execute();
    $historyStmt->close();

    // COUNT ACTIVE PARTICIPANTS
    $activeStmt = $conn->prepare("
        SELECT COUNT(*) AS active_count
        FROM cycle_member_participation
        WHERE cycle_id = ?
          AND status = 'active'
    ");

    $activeStmt->bind_param("i", $cycle_id);
    $activeStmt->execute();

    $activeCount = (int) $activeStmt
        ->get_result()
        ->fetch_assoc()['active_count'];

    $activeStmt->close();

    // LOCK ALL PENDING PAYOUT ASSIGNMENTS
    $queueStmt = $conn->prepare("
        SELECT
            p.id AS payout_id,
            p.slot_id,
            p.recipient_id,
            cs.member_id AS assigned_member_id,
            cs.slot_number,
            cmp.status AS participation_status
        FROM payout p
        INNER JOIN cycle_slots cs
            ON cs.id = p.slot_id
           AND cs.cycle_id = p.cycle_id
        LEFT JOIN cycle_member_participation cmp
            ON cmp.cycle_id = p.cycle_id
           AND cmp.member_id = p.recipient_id
        WHERE p.cycle_id = ?
          AND p.status = 'pending'
        ORDER BY cs.slot_number ASC
        FOR UPDATE
    ");

    $queueStmt->bind_param("i", $cycle_id);
    $queueStmt->execute();

    $pendingQueue = $queueStmt
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);

    $queueStmt->close();

    $activeRecipients = [];
    $suspendedRecipients = [];

    // VALIDATE AND SEPARATE ACTIVE AND SUSPENDED RECIPIENTS
    foreach ($pendingQueue as $queueItem) {

        $recipientId = (int) $queueItem['recipient_id'];

        if (
            $recipientId <= 0 ||
            (int) $queueItem['assigned_member_id'] !== $recipientId
        ) {
            throw new Exception(
                "A payout recipient does not match its assigned cycle slot."
            );
        }

        if ($queueItem['participation_status'] === null) {
            throw new Exception(
                "A payout recipient has no participation record."
            );
        }

        // PREVENT SECOND PAYOUT TO A MEMBER ALREADY PAID
        $releasedCheck = $conn->prepare("
            SELECT COUNT(*) AS released_count
            FROM payout
            WHERE cycle_id = ?
              AND recipient_id = ?
              AND status = 'released'
        ");

        $releasedCheck->bind_param(
            "ii",
            $cycle_id,
            $recipientId
        );

        $releasedCheck->execute();

        $releasedCount = (int) $releasedCheck
            ->get_result()
            ->fetch_assoc()['released_count'];

        $releasedCheck->close();

        if ($releasedCount > 0) {
            throw new Exception(
                "A pending payout is assigned to a member who already received a payout. Please review the payout queue."
            );
        }

        if ($queueItem['participation_status'] === 'active') {

            $activeRecipients[] = $recipientId;

        } elseif ($queueItem['participation_status'] === 'suspended') {

            $suspendedRecipients[] = $recipientId;

        } else {

            throw new Exception(
                "Invalid participant status found in the payout queue."
            );
        }
    }

    // ACTIVE RECIPIENTS FIRST, SUSPENDED RECIPIENTS LAST
    $orderedRecipients = array_merge(
        $activeRecipients,
        $suspendedRecipients
    );

    if (count($orderedRecipients) !== count($pendingQueue)) {
        throw new Exception(
            "Unable to safely reorder the pending payout queue."
        );
    }

    // REASSIGN ONLY PENDING PAYOUTS
    // KEEP PAYOUT IDS, SLOT IDS, AND SLOT NUMBERS UNCHANGED
    foreach ($pendingQueue as $index => $queueItem) {

        $targetMemberId = $orderedRecipients[$index];
        $slotId = (int) $queueItem['slot_id'];
        $payoutId = (int) $queueItem['payout_id'];

        // UPDATE SLOT ASSIGNMENT IF NEEDED
        if ((int) $queueItem['assigned_member_id'] !== $targetMemberId) {

            $slotUpdateStmt = $conn->prepare("
                UPDATE cycle_slots
                SET member_id = ?
                WHERE id = ?
                  AND cycle_id = ?
            ");

            $slotUpdateStmt->bind_param(
                "iii",
                $targetMemberId,
                $slotId,
                $cycle_id
            );

            $slotUpdateStmt->execute();

            if ($slotUpdateStmt->affected_rows !== 1) {
                $slotUpdateStmt->close();

                throw new Exception(
                    "Unable to update a cycle slot assignment."
                );
            }

            $slotUpdateStmt->close();
        }

        // UPDATE PAYOUT RECIPIENT IF NEEDED
        if ((int) $queueItem['recipient_id'] !== $targetMemberId) {

            $payoutUpdateStmt = $conn->prepare("
                UPDATE payout
                SET recipient_id = ?
                WHERE id = ?
                  AND cycle_id = ?
                  AND status = 'pending'
            ");

            $payoutUpdateStmt->bind_param(
                "iii",
                $targetMemberId,
                $payoutId,
                $cycle_id
            );

            $payoutUpdateStmt->execute();

            if ($payoutUpdateStmt->affected_rows !== 1) {
                $payoutUpdateStmt->close();

                throw new Exception(
                    "Unable to update a pending payout recipient."
                );
            }

            $payoutUpdateStmt->close();
        }
    }

    // RECALCULATE EACH PENDING PAYOUT.
    // SKIPPED CONTRIBUTIONS ARE EXCLUDED.
    $amountStmt = $conn->prepare("
        UPDATE payout p
        INNER JOIN cycles c
            ON c.id = p.cycle_id
        SET p.amount = c.contribution_amount * (
            SELECT COUNT(*)
            FROM contribution ct
            WHERE ct.cycle_id = p.cycle_id
              AND ct.slot_id = p.slot_id
              AND ct.status <> 'skipped'
        )
        WHERE p.cycle_id = ?
          AND p.status = 'pending'
    ");

    $amountStmt->bind_param("i", $cycle_id);
    $amountStmt->execute();
    $amountStmt->close();

    // UPDATE CYCLE TOTAL TO THE EARLIEST PENDING PAYOUT AMOUNT
    $cycleAmountStmt = $conn->prepare("
        UPDATE cycles c
        SET total_payout = COALESCE(
            (
                SELECT p.amount
                FROM payout p
                INNER JOIN cycle_slots cs
                    ON cs.id = p.slot_id
                   AND cs.cycle_id = p.cycle_id
                WHERE p.cycle_id = c.id
                  AND p.status = 'pending'
                ORDER BY cs.slot_number ASC
                LIMIT 1
            ),
            0
        )
        WHERE c.id = ?
    ");

    $cycleAmountStmt->bind_param("i", $cycle_id);
    $cycleAmountStmt->execute();
    $cycleAmountStmt->close();


    // RESUME CYCLE IF ITS OVERDUE CONTRIBUTION BELONGED
    // TO A SUSPENDED MEMBER AND NO ACTIVE OVERDUE REMAINS.
    if (
        (int) $cycle['is_paused'] === 1 &&
        $cycle['pause_reason'] === 'overdue_contribution' &&
        $activeCount > 0
    ) {
        $pausedSlotId = $cycle['paused_slot_id'] !== null
            ? (int) $cycle['paused_slot_id']
            : null;

        if ($pausedSlotId !== null) {
            $overdueCheckStmt = $conn->prepare("
                SELECT COUNT(*) AS overdue_count
                FROM contribution ct
                INNER JOIN cycle_member_participation cmp
                    ON cmp.cycle_id = ct.cycle_id
                   AND cmp.member_id = ct.member_id
                WHERE ct.cycle_id = ?
                  AND ct.slot_id = ?
                  AND ct.status = 'overdue'
                  AND cmp.status = 'active'
            ");

            $overdueCheckStmt->bind_param(
                "ii",
                $cycle_id,
                $pausedSlotId
            );
        } else {
            $overdueCheckStmt = $conn->prepare("
                SELECT COUNT(*) AS overdue_count
                FROM contribution ct
                INNER JOIN cycle_member_participation cmp
                    ON cmp.cycle_id = ct.cycle_id
                   AND cmp.member_id = ct.member_id
                WHERE ct.cycle_id = ?
                  AND ct.status = 'overdue'
                  AND cmp.status = 'active'
            ");

            $overdueCheckStmt->bind_param("i", $cycle_id);
        }

        $overdueCheckStmt->execute();

        $activeOverdueCount = (int) $overdueCheckStmt
            ->get_result()
            ->fetch_assoc()['overdue_count'];

        $overdueCheckStmt->close();

        // Resume only when no active member has an overdue contribution.
        if ($activeOverdueCount === 0) {

            // Close the current overdue pause history.
            $resumeHistoryStmt = $conn->prepare("
                UPDATE cycle_pause_history
                SET resumed_at = NOW(),
                    delay_seconds = GREATEST(
                        TIMESTAMPDIFF(SECOND, paused_at, NOW()),
                        0
                    )
                WHERE cycle_id = ?
                  AND pause_reason = 'overdue_contribution'
                  AND resumed_at IS NULL
                ORDER BY id DESC
                LIMIT 1
            ");

            $resumeHistoryStmt->bind_param("i", $cycle_id);
            $resumeHistoryStmt->execute();
            $resumeHistoryStmt->close();

            // Resume the cycle.
            $resumeStmt = $conn->prepare("
                UPDATE cycles
                SET is_paused = 0,
                    paused_slot_id = NULL,
                    paused_at = NULL,
                    pause_reason = NULL
                WHERE id = ?
                  AND is_paused = 1
                  AND pause_reason = 'overdue_contribution'
            ");

            $resumeStmt->bind_param("i", $cycle_id);
            $resumeStmt->execute();
            $resumeStmt->close();
        }
    }

    // PAUSE CYCLE IF NO ACTIVE PARTICIPANTS REMAIN
    if ($activeCount === 0) {

        if ((int) $cycle['is_paused'] === 1) {

            // PRESERVE EXISTING PAUSE EVENT
            $pauseStmt = $conn->prepare("
                UPDATE cycles
                SET pause_reason = 'no_active_participant'
                WHERE id = ?
            ");

            $pauseStmt->bind_param("i", $cycle_id);
            $pauseStmt->execute();
            $pauseStmt->close();

        } else {

            // FIND EARLIEST PENDING PAYOUT
            $slotStmt = $conn->prepare("
                SELECT
                    cs.id AS slot_id,
                    cs.scheduled_date
                FROM cycle_slots cs
                INNER JOIN payout p
                    ON p.slot_id = cs.id
                   AND p.cycle_id = cs.cycle_id
                WHERE cs.cycle_id = ?
                  AND p.status = 'pending'
                ORDER BY cs.slot_number ASC
                LIMIT 1
                FOR UPDATE
            ");

            $slotStmt->bind_param("i", $cycle_id);
            $slotStmt->execute();

            $slot = $slotStmt
                ->get_result()
                ->fetch_assoc();

            $slotStmt->close();

            if ($slot) {

                $slotId = (int) $slot['slot_id'];
                $deadline = $slot['scheduled_date'];

                $pauseStmt = $conn->prepare("
                    UPDATE cycles
                    SET is_paused = 1,
                        paused_slot_id = ?,
                        paused_at = NOW(),
                        pause_reason = 'no_active_participant'
                    WHERE id = ?
                      AND is_paused = 0
                ");

                $pauseStmt->bind_param(
                    "ii",
                    $slotId,
                    $cycle_id
                );

                $pauseStmt->execute();

                if ($pauseStmt->affected_rows !== 1) {
                    $pauseStmt->close();

                    throw new Exception(
                        "Unable to pause the cycle."
                    );
                }

                $pauseStmt->close();

                // RECORD PAUSE HISTORY
                $pauseHistoryStmt = $conn->prepare("
                    INSERT INTO cycle_pause_history
                    (
                        cycle_id,
                        slot_id,
                        deadline_at,
                        paused_at,
                        pause_reason
                    )
                    VALUES (?, ?, ?, NOW(), 'no_active_participant')
                ");

                $pauseHistoryStmt->bind_param(
                    "iis",
                    $cycle_id,
                    $slotId,
                    $deadline
                );

                $pauseHistoryStmt->execute();
                $pauseHistoryStmt->close();

            } else {

                // NO PENDING PAYOUT SLOT EXISTS
                $pauseStmt = $conn->prepare("
                    UPDATE cycles
                    SET is_paused = 1,
                        paused_slot_id = NULL,
                        paused_at = NOW(),
                        pause_reason = 'no_active_participant'
                    WHERE id = ?
                      AND is_paused = 0
                ");

                $pauseStmt->bind_param("i", $cycle_id);
                $pauseStmt->execute();
                $pauseStmt->close();
            }
        }
    }

    
    // COMMIT ALL CHANGES
    $conn->commit();

    unset($_SESSION['suspend_error']);

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id . "&success=suspended"
    );
    exit;

} catch (Throwable $e) {

    if ($conn->errno === 0 || $conn->connect_errno === 0) {
        // Roll back only if a transaction is active.
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log("Suspension rollback error: " . $rollbackError->getMessage());
        }
    }

    error_log("Member suspension error: " . $e->getMessage());

    // Show intentional validation messages.
    // Hide raw database/server errors from the user.
    if ($e instanceof mysqli_sql_exception) {
        $_SESSION['suspend_error'] =
            "A database error occurred while suspending this member. Please try again.";
    } else {
        $_SESSION['suspend_error'] = $e->getMessage();
    }

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id . "&error=suspend_failed"
    );
    exit;
}

