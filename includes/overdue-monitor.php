
<?php

function checkOverdueCycles(mysqli $conn): void
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn->query("SET time_zone = '+08:00'");

        $cycleResult = $conn->query(
            "SELECT id
             FROM cycles
             WHERE status = 'pending'
               AND is_paused = 0"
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
                    "SELECT id, is_paused, paused_slot_id
                     FROM cycles
                     WHERE id = ?
                       AND status = 'pending'
                     FOR UPDATE"
                );

                $cycleStmt->bind_param('i', $cycleId);
                $cycleStmt->execute();

                $cycle = $cycleStmt->get_result()->fetch_assoc();
                $cycleStmt->close();

                if (!$cycle || (int) $cycle['is_paused'] === 1) {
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
                       AND ct.status <> 'pending'"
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
