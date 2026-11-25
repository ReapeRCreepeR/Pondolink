
<?php
session_start();
date_default_timezone_set("Asia/Manila");

require_once "../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Use Philippine time for database date comparisons.
$conn->query("SET time_zone = '+08:00'");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Invalid request method.");
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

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

if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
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
            paused_slot_id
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

    // VERIFY AND LOCK PARTICIPATION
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

    // MARK ALL PENDING CONTRIBUTIONS AS SKIPPED.
    // PRESERVE PAID AND PREVIOUSLY OVERDUE CONTRIBUTIONS.
    $contributionStmt = $conn->prepare("
        UPDATE contribution
        SET status = 'skipped'
        WHERE cycle_id = ?
          AND member_id = ?
          AND status = 'pending'
    ");

    $contributionStmt->bind_param(
        "ii",
        $cycle_id,
        $member_id
    );

    $contributionStmt->execute();
    $contributionStmt->close();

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

        // PREVENT A SECOND PAYOUT TO A MEMBER ALREADY PAID.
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
                "A pending payout is assigned to a member who already received a payout. Please review the payout queue before suspending."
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

    // ACTIVE RECIPIENTS FIRST, SUSPENDED RECIPIENTS LAST.
    // KEEP THE EXISTING ORDER WITHIN EACH GROUP.
    $orderedRecipients = array_merge(
        $activeRecipients,
        $suspendedRecipients
    );

    // REASSIGN ONLY PENDING PAYOUTS.
    // KEEP PAYOUT IDS, SLOT IDS, AND SLOT NUMBERS UNCHANGED.
    foreach ($pendingQueue as $index => $queueItem) {

        $targetMemberId = $orderedRecipients[$index];
        $slotId = (int) $queueItem['slot_id'];
        $payoutId = (int) $queueItem['payout_id'];

        // UPDATE SLOT ONLY WHEN THE ASSIGNMENT CHANGES.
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

        // UPDATE PAYOUT RECIPIENT ONLY WHEN IT CHANGES.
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

// RECALCULATE EACH PENDING PAYOUT BASED ON NON-SKIPPED CONTRIBUTIONS.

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

// total_payout REPRESENTS THE EARLIEST PENDING SLOT'S AMOUNT.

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

    // IF NO ACTIVE PARTICIPANTS REMAIN, PAUSE THE CYCLE.
    if ($activeCount === 0) {

        if ((int) $cycle['is_paused'] === 1) {

            // PRESERVE THE EXISTING PAUSE EVENT.
            $pauseStmt = $conn->prepare("
                UPDATE cycles
                SET pause_reason = 'no_active_participant'
                WHERE id = ?
            ");

            $pauseStmt->bind_param("i", $cycle_id);
            $pauseStmt->execute();
            $pauseStmt->close();

        } else {

            // FIND THE EARLIEST PENDING PAYOUT.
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

                // RECORD PAUSE HISTORY.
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

                // NO PENDING PAYOUT SLOT EXISTS.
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

    $conn->commit();

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id . "&success=suspended"
    );
    exit;

} catch (Throwable $e) {

    $conn->rollback();

    error_log(
        "Member suspension error: " . $e->getMessage()
    );

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id . "&error=suspend_failed"
    );
    exit;
}
