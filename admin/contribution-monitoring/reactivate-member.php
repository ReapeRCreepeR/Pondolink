<?php
session_start();
date_default_timezone_set("Asia/Manila");

require_once "../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Expected business-rule failure. The message is logged, the code is shown to
 * the admin (as a redirect parameter), and no database details are exposed.
 */
class ReactivationException extends Exception
{
    private string $errorCode;

    public function __construct(string $message, string $errorCode)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/**
 * Lock and return every pending payout with its slot, ordered by slot number.
 * LEFT JOIN on participation so a recipient with no participation row is
 * detected instead of silently disappearing from the queue.
 */
function lockPendingQueue(mysqli $conn, int $cycleId): array
{
    $stmt = $conn->prepare("
        SELECT
            p.id AS payout_id,
            p.slot_id,
            cs.slot_number,
            p.recipient_id,
            cs.member_id AS assigned_member_id,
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
    $stmt->bind_param("i", $cycleId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/** Members who already have a released payout in this cycle (id => true). */
function releasedRecipients(mysqli $conn, int $cycleId): array
{
    $stmt = $conn->prepare("
        SELECT DISTINCT recipient_id
        FROM payout
        WHERE cycle_id = ?
          AND status = 'released'
    ");
    $stmt->bind_param("i", $cycleId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $set = [];
    foreach ($rows as $row) {
        $set[(int) $row['recipient_id']] = true;
    }
    return $set;
}

/**
 * Active participants with no payout row at all in this cycle. Used only to
 * refill a pending slot whose recipient already received a payout.
 */
function eligibleReplacements(mysqli $conn, int $cycleId): array
{
    $stmt = $conn->prepare("
        SELECT cmp.member_id
        FROM cycle_member_participation cmp
        WHERE cmp.cycle_id = ?
          AND cmp.status = 'active'
          AND NOT EXISTS (
              SELECT 1
              FROM payout p
              WHERE p.cycle_id = cmp.cycle_id
                AND p.recipient_id = cmp.member_id
          )
        ORDER BY cmp.id ASC
    ");
    $stmt->bind_param("i", $cycleId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map(static fn($r) => (int) $r['member_id'], $rows);
}

/* ------------------------------------------------------------------ */
/* Request validation                                                  */
/* ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Invalid request method.");
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id  = (int) $_SESSION['admin_id'];
$cycle_id  = (int) ($_POST['cycle_id'] ?? 0);
$member_id = (int) ($_POST['member_id'] ?? 0);

if ($cycle_id <= 0 || $member_id <= 0) {
    exit("Invalid cycle or member.");
}

if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    exit("Invalid security token. Please refresh the page.");
}

/* ------------------------------------------------------------------ */
/* Reactivation                                                        */
/* ------------------------------------------------------------------ */

try {
    $conn->query("SET time_zone = '+08:00'");
    $conn->begin_transaction();

    // 1. VERIFY CYCLE OWNERSHIP AND LOCK THE CYCLE (always first lock)
    $cycleStmt = $conn->prepare("
        SELECT id, status, is_paused, paused_slot_id, pause_reason
        FROM cycles
        WHERE id = ?
          AND group_id = ?
          AND archived_at IS NULL
        LIMIT 1
        FOR UPDATE
    ");
    $cycleStmt->bind_param("ii", $cycle_id, $group_id);
    $cycleStmt->execute();
    $cycle = $cycleStmt->get_result()->fetch_assoc();
    $cycleStmt->close();

    if (!$cycle) {
        throw new ReactivationException(
            "Cycle $cycle_id not found or not owned by group $group_id.",
            "reactivate_not_allowed"
        );
    }

    if ($cycle['status'] !== 'pending') {
        throw new ReactivationException(
            "Cycle $cycle_id is not pending.",
            "reactivate_not_allowed"
        );
    }

    // 2. VERIFY AND LOCK PARTICIPATION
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
        throw new ReactivationException(
            "No participation record for member $member_id in cycle $cycle_id.",
            "reactivate_not_allowed"
        );
    }

    if ($member['status'] !== 'suspended') {
        throw new ReactivationException(
            "Member $member_id is not suspended in cycle $cycle_id.",
            "reactivate_not_allowed"
        );
    }


// 2.1 PREVENT REACTIVATION AFTER RECEIVING A PAYOUT
$releasedStmt = $conn->prepare("
    SELECT id
    FROM payout
    WHERE cycle_id = ?
      AND recipient_id = ?
      AND status = 'released'
    LIMIT 1
    FOR UPDATE
");
$releasedStmt->bind_param("ii", $cycle_id, $member_id);
$releasedStmt->execute();

$hasReleasedPayout = $releasedStmt->get_result()->fetch_assoc();
$releasedStmt->close();

if ($hasReleasedPayout) {
    throw new ReactivationException(
        "This member already received a payout and cannot rejoin this cycle.",
        "reactivate_after_payout"
    );
}

    // 3. REACTIVATE PARTICIPATION
    $updateStmt = $conn->prepare("
        UPDATE cycle_member_participation
        SET status = 'active',
            suspension_reason = NULL,
            reactivated_at = NOW()
        WHERE cycle_id = ?
          AND member_id = ?
          AND status = 'suspended'
    ");
    $updateStmt->bind_param("ii", $cycle_id, $member_id);
    $updateStmt->execute();

    // status and reactivated_at both change, so exactly one row is affected.
    if ($updateStmt->affected_rows !== 1) {
        $updateStmt->close();
        throw new Exception("Participation update affected an unexpected number of rows.");
    }
    $updateStmt->close();

    // 4. RESTORE ONLY FUTURE SKIPPED CONTRIBUTIONS (Rule 2)

// 4. RESTORE SKIPPED CONTRIBUTIONS

// Restore all skipped contributions belonging to this member.
// Past or due slots become overdue; future slots become pending.
$restoreStmt = $conn->prepare("
    UPDATE contribution ct
    INNER JOIN cycle_slots cs
        ON cs.id = ct.slot_id
       AND cs.cycle_id = ct.cycle_id
    SET ct.status = CASE
        WHEN cs.scheduled_date <= NOW() THEN 'overdue'
        ELSE 'pending'
    END
    WHERE ct.cycle_id = ?
      AND ct.member_id = ?
      AND ct.status = 'skipped'
");

$restoreStmt->bind_param("ii", $cycle_id, $member_id);
$restoreStmt->execute();
$restoreStmt->close();


// Restore the skipped contribution for the currently paused slot.
// If its scheduled date has passed, mark it overdue.
if ($cycle['paused_slot_id'] !== null) {

    $pausedSlotId = (int) $cycle['paused_slot_id'];

    $restorePausedStmt = $conn->prepare("
        UPDATE contribution ct
        INNER JOIN cycle_slots cs
            ON cs.id = ct.slot_id
           AND cs.cycle_id = ct.cycle_id
        SET ct.status = CASE
            WHEN cs.scheduled_date <= NOW() THEN 'overdue'
            ELSE 'pending'
        END
        WHERE ct.cycle_id = ?
          AND ct.member_id = ?
          AND ct.slot_id = ?
          AND ct.status = 'skipped'
    ");

    $restorePausedStmt->bind_param(
        "iii",
        $cycle_id,
        $member_id,
        $pausedSlotId
    );

    $restorePausedStmt->execute();
    $restorePausedStmt->close();
}
// Restore skipped contribution for the paused slot
if ($cycle['paused_slot_id'] !== null) {

    $pausedSlotId = (int) $cycle['paused_slot_id'];

    $restorePausedStmt = $conn->prepare("
        UPDATE contribution ct
        INNER JOIN cycle_slots cs
            ON cs.id = ct.slot_id
           AND cs.cycle_id = ct.cycle_id
        SET ct.status = CASE
            WHEN cs.scheduled_date <= NOW() THEN 'overdue'
            ELSE 'pending'
        END
        WHERE ct.cycle_id = ?
          AND ct.member_id = ?
          AND ct.slot_id = ?
          AND ct.status = 'skipped'
    ");

    $restorePausedStmt->bind_param(
        "iii",
        $cycle_id,
        $member_id,
        $pausedSlotId
    );

    $restorePausedStmt->execute();
    $restorePausedStmt->close();
}

    // 6. REBUILD THE PENDING PAYOUT QUEUE (Rules 3-6)
    $released = releasedRecipients($conn, $cycle_id);
    $slots    = lockPendingQueue($conn, $cycle_id);

    $activeRecipients    = [];
    $suspendedRecipients = [];
    $invalidSlotCount    = 0;   // pending slots owned by an already-paid member
    $reactivatedId       = null;
    $seenRecipients      = [];

    foreach ($slots as $row) {
        $recipientId = (int) $row['recipient_id'];
        $assignedId  = (int) $row['assigned_member_id'];

        if ($recipientId !== $assignedId) {
            throw new ReactivationException(
                "Slot {$row['slot_id']} member ($assignedId) and payout recipient ($recipientId) disagree.",
                "reactivate_queue_review"
            );
        }

        if (isset($seenRecipients[$recipientId])) {
            throw new ReactivationException(
                "Member $recipientId appears in more than one pending payout.",
                "reactivate_queue_review"
            );
        }
        $seenRecipients[$recipientId] = true;

        // Already paid: this pending slot must not stay with this member.
        if (isset($released[$recipientId])) {
            $invalidSlotCount++;
            continue;
        }

        if ($recipientId === $member_id) {
            $reactivatedId = $recipientId;
        } elseif ($row['participation_status'] === 'active') {
            $activeRecipients[] = $recipientId;
        } elseif ($row['participation_status'] === 'suspended') {
            $suspendedRecipients[] = $recipientId;
        } else {
            throw new ReactivationException(
                "Pending payout recipient $recipientId has no valid participation status.",
                "reactivate_queue_review"
            );
        }
    }

    // Refill slots whose recipient already received a payout, or stop safely
    // and ask for administrator review if no eligible member exists.
    $replacements = [];
    if ($invalidSlotCount > 0) {
        $candidates = eligibleReplacements($conn, $cycle_id);

        if (count($candidates) < $invalidSlotCount) {
            throw new ReactivationException(
                "$invalidSlotCount pending slot(s) belong to already-paid members and no eligible replacement exists.",
                "reactivate_queue_review"
            );
        }

        $replacements = array_slice($candidates, 0, $invalidSlotCount);
    }

    // Final order: active recipients, replacements, reactivated, suspended.
    $orderedIds = array_merge($activeRecipients, $replacements);
    if ($reactivatedId !== null) {
        $orderedIds[] = $reactivatedId;
    }
    $orderedIds = array_merge($orderedIds, $suspendedRecipients);

    if (
        count($orderedIds) !== count($slots) ||
        count(array_unique($orderedIds)) !== count($orderedIds)
    ) {
        throw new ReactivationException(
            "Rebuilt queue does not match the pending slots.",
            "reactivate_queue_review"
        );
    }

    // Assign ordered[i] to the i-th pending slot (by slot number).
    // Slot IDs and slot numbers never change; released payouts are not touched.
    $updateSlotStmt = $conn->prepare("
        UPDATE cycle_slots
        SET member_id = ?
        WHERE id = ?
          AND cycle_id = ?
    ");
    $updatePayoutStmt = $conn->prepare("
        UPDATE payout
        SET recipient_id = ?
        WHERE id = ?
          AND cycle_id = ?
          AND status = 'pending'
    ");

    $expected = []; // payout_id => recipient_id

    foreach ($slots as $i => $row) {
        $targetId = $orderedIds[$i];
        $slotId   = (int) $row['slot_id'];
        $payoutId = (int) $row['payout_id'];

        $expected[$payoutId] = $targetId;

        if ((int) $row['recipient_id'] === $targetId) {
            continue; // nothing to change for this slot
        }

        $updateSlotStmt->bind_param("iii", $targetId, $slotId, $cycle_id);
        $updateSlotStmt->execute();

        $updatePayoutStmt->bind_param("iii", $targetId, $payoutId, $cycle_id);
        $updatePayoutStmt->execute();
    }

    $updateSlotStmt->close();
    $updatePayoutStmt->close();

    // Verify the result by re-reading it (affected_rows is unreliable when a
    // value is unchanged). Slot member and payout recipient must agree.
    $verifyStmt = $conn->prepare("
        SELECT p.id AS payout_id, p.recipient_id, cs.member_id AS slot_member_id
        FROM payout p
        INNER JOIN cycle_slots cs
            ON cs.id = p.slot_id
           AND cs.cycle_id = p.cycle_id
        WHERE p.cycle_id = ?
          AND p.status = 'pending'
    ");
    $verifyStmt->bind_param("i", $cycle_id);
    $verifyStmt->execute();
    $verifyRows = $verifyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $verifyStmt->close();

    if (count($verifyRows) !== count($expected)) {
        throw new Exception("Pending payout count changed during reordering.");
    }

    foreach ($verifyRows as $row) {
        $payoutId = (int) $row['payout_id'];
        $actual   = (int) $row['recipient_id'];

        if (
            !isset($expected[$payoutId]) ||
            $expected[$payoutId] !== $actual ||
            (int) $row['slot_member_id'] !== $actual
        ) {
            throw new Exception("Payout queue verification failed for payout $payoutId.");
        }
    }

    // 7. COUNT ACTIVE PARTICIPANTS
    $activeStmt = $conn->prepare("
        SELECT COUNT(*) AS active_count
        FROM cycle_member_participation
        WHERE cycle_id = ?
          AND status = 'active'
    ");
    $activeStmt->bind_param("i", $cycle_id);
    $activeStmt->execute();
    $activeCount = (int) $activeStmt->get_result()->fetch_assoc()['active_count'];
    $activeStmt->close();
// 7.1 RECALCULATE PENDING PAYOUT AMOUNTS

$amountStmt = $conn->prepare("
    UPDATE payout p
    SET p.amount = COALESCE(
        (
            SELECT SUM(ct.amount)
            FROM contribution ct
            WHERE ct.cycle_id = p.cycle_id
              AND ct.slot_id = p.slot_id
              AND (
                  ct.status = 'paid'
                  OR (
                      ct.status IN ('pending', 'overdue')
                      AND EXISTS (
                          SELECT 1
                          FROM cycle_member_participation cmp
                          WHERE cmp.cycle_id = ct.cycle_id
                            AND cmp.member_id = ct.member_id
                            AND cmp.status = 'active'
                      )
                  )
              )
        ),
        0
    )
    WHERE p.cycle_id = ?
      AND p.status = 'pending'
");

$amountStmt->bind_param("i", $cycle_id);
$amountStmt->execute();
$amountStmt->close();

    // 8. RESUME ONLY A CYCLE PAUSED FOR "no_active_participant".
    // An overdue_contribution pause is never cleared here.
    if (
        (int) $cycle['is_paused'] === 1 &&
        $cycle['pause_reason'] === 'no_active_participant' &&
        $activeCount > 0
    ) {
        // Overdue contributions of ACTIVE participants block the resume.
        // Scoped to the paused slot when known, otherwise the whole cycle.
        $pausedSlotId = $cycle['paused_slot_id'] !== null
            ? (int) $cycle['paused_slot_id']
            : null;

        if ($pausedSlotId !== null) {
            $overdueStmt = $conn->prepare("
                SELECT COUNT(*) AS overdue_count
                FROM contribution ct
                INNER JOIN cycle_member_participation cmp
                    ON cmp.cycle_id = ct.cycle_id
                   AND cmp.member_id = ct.member_id
                WHERE ct.cycle_id = ?
                  AND ct.slot_id = ?
                  AND cmp.status = 'active'
                  AND ct.status = 'overdue'
            ");
            $overdueStmt->bind_param("ii", $cycle_id, $pausedSlotId);
        } else {
            $overdueStmt = $conn->prepare("
                SELECT COUNT(*) AS overdue_count
                FROM contribution ct
                INNER JOIN cycle_member_participation cmp
                    ON cmp.cycle_id = ct.cycle_id
                   AND cmp.member_id = ct.member_id
                WHERE ct.cycle_id = ?
                  AND cmp.status = 'active'
                  AND ct.status = 'overdue'
            ");
            $overdueStmt->bind_param("i", $cycle_id);
        }

        $overdueStmt->execute();
        $overdueCount = (int) $overdueStmt->get_result()->fetch_assoc()['overdue_count'];
        $overdueStmt->close();

        if ($overdueCount > 0) {
            // Stay paused, but record the real reason.
            $pauseStmt = $conn->prepare("
                UPDATE cycles
                SET pause_reason = 'overdue_contribution'
                WHERE id = ?
                  AND is_paused = 1
                  AND pause_reason = 'no_active_participant'
            ");
            $pauseStmt->bind_param("i", $cycle_id);
            $pauseStmt->execute();
            $pauseStmt->close();

            $historyPauseStmt = $conn->prepare("
                UPDATE cycle_pause_history
                SET pause_reason = 'overdue_contribution'
                WHERE cycle_id = ?
                  AND pause_reason = 'no_active_participant'
                  AND resumed_at IS NULL
                ORDER BY id DESC
                LIMIT 1
            ");
            $historyPauseStmt->bind_param("i", $cycle_id);
            $historyPauseStmt->execute();
            $historyPauseStmt->close();
        } else {
            // Close the pause history row, then resume the cycle.
            $resumeHistoryStmt = $conn->prepare("
                UPDATE cycle_pause_history
                SET resumed_at = NOW(),
                    delay_seconds = GREATEST(
                        TIMESTAMPDIFF(SECOND, paused_at, NOW()),
                        0
                    )
                WHERE cycle_id = ?
                  AND pause_reason = 'no_active_participant'
                  AND resumed_at IS NULL
                ORDER BY id DESC
                LIMIT 1
            ");
            $resumeHistoryStmt->bind_param("i", $cycle_id);
            $resumeHistoryStmt->execute();
            $resumeHistoryStmt->close();

            $resumeStmt = $conn->prepare("
                UPDATE cycles
                SET is_paused = 0,
                    paused_slot_id = NULL,
                    paused_at = NULL,
                    pause_reason = NULL
                WHERE id = ?
                  AND is_paused = 1
                  AND pause_reason = 'no_active_participant'
            ");
            $resumeStmt->bind_param("i", $cycle_id);
            $resumeStmt->execute();
            $resumeStmt->close();
        }
    }

    $conn->commit();

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id .
        "&success=reactivated"
    );
    exit;

} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        error_log("Member reactivation rollback error: " . $rollbackError->getMessage());
    }

    error_log(
        "Member reactivation error (cycle $cycle_id, member $member_id): " .
        $e->getMessage()
    );

    $errorCode = $e instanceof ReactivationException
        ? $e->getErrorCode()
        : "reactivate_failed";

    header(
        "Location: manage-cycle-members.php?id=" .
        $cycle_id .
        "&error=" . urlencode($errorCode)
    );
    exit;
}