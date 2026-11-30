
<?php

function checkOverdueCycles(mysqli $conn): void
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn->query("SET time_zone = '+08:00'");

       $cycleResult = $conn->query(
    "SELECT id
     FROM cycles
     WHERE status = 'pending'"
);

        $cycleIds = [];

        while ($row = $cycleResult->fetch_assoc()) {
            $cycleIds[] = (int) $row['id'];
        }

        $cycleResult->free();

        foreach ($cycleIds as $cycleId) {
            $transactionStarted = false;

            try {
                $conn->begin_transaction();
                $transactionStarted = true;

                // LOCK THE CYCLE
                $cycleStmt = $conn->prepare(
                    "SELECT id, is_paused, paused_slot_id, pause_reason
 FROM cycles
 WHERE id = ?
   AND status = 'pending'
 FOR UPDATE"
                );

                $cycleStmt->bind_param('i', $cycleId);
                $cycleStmt->execute();

                $cycle = $cycleStmt->get_result()->fetch_assoc();
                $cycleStmt->close();

                if (!$cycle) {
    $conn->commit();
    $transactionStarted = false;
    continue;
}

// Skip suspended members' unpaid contributions.
$skipSuspendedStmt = $conn->prepare(
    "UPDATE contribution ct
     INNER JOIN cycle_member_participation cmp
        ON cmp.cycle_id = ct.cycle_id
       AND cmp.member_id = ct.member_id
     SET ct.status = 'skipped'
     WHERE ct.cycle_id = ?
       AND cmp.status = 'suspended'
       AND ct.status IN ('pending', 'overdue')"
);

$skipSuspendedStmt->bind_param('i', $cycleId);
$skipSuspendedStmt->execute();
$skipSuspendedStmt->close();

// Handle cycles already paused for overdue contributions.
if ((int) $cycle['is_paused'] === 1) {

    if (
        $cycle['pause_reason'] !== 'overdue_contribution' ||
        $cycle['paused_slot_id'] === null
    ) {
        $conn->commit();
        $transactionStarted = false;
        continue;
    }

    $pausedSlotId = (int) $cycle['paused_slot_id'];

    $activeOverdueStmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM contribution ct
         WHERE ct.cycle_id = ?
           AND ct.slot_id = ?
           AND ct.status IN ('pending', 'overdue')
           AND EXISTS (
               SELECT 1
               FROM cycle_member_participation cmp
               WHERE cmp.cycle_id = ct.cycle_id
                 AND cmp.member_id = ct.member_id
                 AND cmp.status = 'active'
           )"
    );

    $activeOverdueStmt->bind_param(
        'ii',
        $cycleId,
        $pausedSlotId
    );

    $activeOverdueStmt->execute();

    $activeOverdueCount = (int) $activeOverdueStmt
        ->get_result()
        ->fetch_assoc()['total'];

    $activeOverdueStmt->close();

    if ($activeOverdueCount === 0) {

        $resumeStmt = $conn->prepare(
            "UPDATE cycles
             SET is_paused = 0,
                 paused_slot_id = NULL,
                 paused_at = NULL,
                 pause_reason = NULL
             WHERE id = ?
               AND is_paused = 1
               AND pause_reason = 'overdue_contribution'"
        );

        $resumeStmt->bind_param('i', $cycleId);
        $resumeStmt->execute();

        if ($resumeStmt->affected_rows !== 1) {
            throw new RuntimeException(
                "Unable to resume cycle {$cycleId}."
            );
        }

        $resumeStmt->close();

        $historyStmt = $conn->prepare(
            "UPDATE cycle_pause_history
             SET resumed_at = NOW(),
                 delay_seconds = TIMESTAMPDIFF(
                     SECOND,
                     paused_at,
                     NOW()
                 )
             WHERE cycle_id = ?
               AND slot_id = ?
               AND pause_reason = 'overdue_contribution'
               AND resumed_at IS NULL
             ORDER BY id DESC
             LIMIT 1"
        );

        $historyStmt->bind_param(
            'ii',
            $cycleId,
            $pausedSlotId
        );

        $historyStmt->execute();
        $historyStmt->close();
    }

    $conn->commit();
    $transactionStarted = false;
    continue;
}

                if ($cycle['paused_slot_id'] !== null) {
                    throw new RuntimeException(
                        "Cycle {$cycleId} has an inconsistent pause state."
                    );
                }

                // CHECK PARTICIPATION STATUS
                $participantStmt = $conn->prepare(
                    "SELECT member_id, status
                     FROM cycle_member_participation
                     WHERE cycle_id = ?
                     ORDER BY member_id
                     FOR UPDATE"
                );

                $participantStmt->bind_param('i', $cycleId);
                $participantStmt->execute();

                $participantResult = $participantStmt->get_result();

                $totalParticipants = 0;
                $activeParticipants = 0;

                while ($participant = $participantResult->fetch_assoc()) {
                    $totalParticipants++;

                    if ($participant['status'] === 'active') {
                        $activeParticipants++;
                    }
                }

                $participantStmt->close();

                if ($totalParticipants === 0) {
                    throw new RuntimeException(
                        "Cycle {$cycleId} has no participation records."
                    );
                }

                // GET THE EARLIEST PENDING PAYOUT SLOT
                $slotStmt = $conn->prepare(
                    "SELECT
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
                     FOR UPDATE"
                );

                $slotStmt->bind_param('i', $cycleId);
                $slotStmt->execute();

                $slot = $slotStmt->get_result()->fetch_assoc();
                $slotStmt->close();

                if (!$slot) {
                    $conn->commit();
                    $transactionStarted = false;
                    continue;
                }

                $slotId = (int) $slot['slot_id'];
                $deadline = $slot['scheduled_date'];

                // CASE 1: NO ACTIVE PARTICIPANTS
                if ($activeParticipants === 0) {

                    $pauseStmt = $conn->prepare(
                        "UPDATE cycles
                         SET is_paused = 1,
                             paused_slot_id = ?,
                             paused_at = NOW(),
                             pause_reason = 'no_active_participant'
                         WHERE id = ?
                           AND is_paused = 0"
                    );

                    $pauseStmt->bind_param('ii', $slotId, $cycleId);
                    $pauseStmt->execute();

                    if ($pauseStmt->affected_rows !== 1) {
                        throw new RuntimeException(
                            "Unable to pause cycle {$cycleId} because there are no active participants."
                        );
                    }

                    $pauseStmt->close();

                    $historyStmt = $conn->prepare(
                        "INSERT INTO cycle_pause_history
                            (
                                cycle_id,
                                slot_id,
                                deadline_at,
                                paused_at,
                                pause_reason
                            )
                         VALUES (?, ?, ?, NOW(), 'no_active_participant')"
                    );

                    $historyStmt->bind_param(
                        'iis',
                        $cycleId,
                        $slotId,
                        $deadline
                    );

                    $historyStmt->execute();
                    $historyStmt->close();

                    $conn->commit();
                    $transactionStarted = false;
                    continue;
                }

                // CHECK WHETHER THE PAYOUT DEADLINE HAS PASSED
                $deadlineStmt = $conn->prepare(
                    "SELECT ? <= NOW() AS is_due"
                );

                $deadlineStmt->bind_param('s', $deadline);
                $deadlineStmt->execute();

                $isDue = (int) $deadlineStmt
                    ->get_result()
                    ->fetch_assoc()['is_due'];

                $deadlineStmt->close();

                if (!$isDue) {
                    $conn->commit();
                    $transactionStarted = false;
                    continue;
                }

                // GET ACTIVE PARTICIPANTS' CONTRIBUTIONS ONLY
                $contributionsStmt = $conn->prepare(
                    "SELECT ct.id, ct.status
                     FROM contribution ct
                     INNER JOIN cycle_member_participation cmp
                        ON cmp.cycle_id = ct.cycle_id
                       AND cmp.member_id = ct.member_id
                       AND cmp.status = 'active'
                     WHERE ct.cycle_id = ?
                       AND ct.slot_id = ?
                     ORDER BY ct.id
                     FOR UPDATE"
                );

                $contributionsStmt->bind_param(
                    'ii',
                    $cycleId,
                    $slotId
                );

                $contributionsStmt->execute();

                $result = $contributionsStmt->get_result();

                $totalContributions = 0;
                $unpaidCount = 0;

                while ($contribution = $result->fetch_assoc()) {
                    $totalContributions++;

                    if (
    $contribution['status'] === 'pending' ||
    $contribution['status'] === 'overdue'
) {
    $unpaidCount++;
}
                }

                $contributionsStmt->close();

                if ($totalContributions === 0) {
                    throw new RuntimeException(
                        "No active participant contributions found for slot {$slotId}."
                    );
                }

                if ($unpaidCount === 0) {
                    $conn->commit();
                    $transactionStarted = false;
                    continue;
                }

                // MARK ONLY ACTIVE PARTICIPANTS' CONTRIBUTIONS OVERDUE
               $overdueStmt = $conn->prepare(
    "UPDATE contribution ct
     INNER JOIN cycle_member_participation cmp
        ON cmp.cycle_id = ct.cycle_id
       AND cmp.member_id = ct.member_id
       AND cmp.status = 'active'
     SET ct.status = 'overdue'
     WHERE ct.cycle_id = ?
       AND ct.slot_id = ?
       AND ct.status IN ('pending', 'overdue')"
);
                $overdueStmt->bind_param('ii', $cycleId, $slotId);
                $overdueStmt->execute();
                $overdueStmt->close();

                // CASE 2: OVERDUE CONTRIBUTION
                $pauseStmt = $conn->prepare(
                    "UPDATE cycles
                     SET is_paused = 1,
                         paused_slot_id = ?,
                         paused_at = NOW(),
                         pause_reason = 'overdue_contribution'
                     WHERE id = ?
                       AND is_paused = 0"
                );

                $pauseStmt->bind_param('ii', $slotId, $cycleId);
                $pauseStmt->execute();

                if ($pauseStmt->affected_rows !== 1) {
                    throw new RuntimeException(
                        "Unable to pause cycle {$cycleId}."
                    );
                }

                $pauseStmt->close();

                // RECORD PAUSE HISTORY
                $historyStmt = $conn->prepare(
                    "INSERT INTO cycle_pause_history
                        (
                            cycle_id,
                            slot_id,
                            deadline_at,
                            paused_at,
                            pause_reason
                        )
                     VALUES (?, ?, ?, NOW(), 'overdue_contribution')"
                );

                $historyStmt->bind_param(
                    'iis',
                    $cycleId,
                    $slotId,
                    $deadline
                );

                $historyStmt->execute();
                $historyStmt->close();

                $conn->commit();
                $transactionStarted = false;

            } catch (Throwable $e) {
                if ($transactionStarted) {
                    $conn->rollback();
                }

                error_log(
                    "Cycle {$cycleId} monitor error: " .
                    $e->getMessage()
                );
            }
        }

    } catch (Throwable $e) {
        error_log(
            "Overdue monitor error: " . $e->getMessage()
        );
    }
}
