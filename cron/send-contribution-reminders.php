
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../admin/db.php';
require_once __DIR__ . '/../includes/mail-config.php';

$timezone = new DateTimeZone('Asia/Manila');

$now = new DateTimeImmutable('now', $timezone);
$nowString = $now->format('Y-m-d H:i:s');

$reminderWindowStart = $now->modify('-2 minutes');

function isReminderDue(
    string $frequency,
    string $scheduledDate,
    DateTimeImmutable $now,
    DateTimeImmutable $windowStart,
    DateTimeZone $timezone
): bool {

    $dueDate = new DateTimeImmutable(
        $scheduledDate,
        $timezone
    );

    if ($frequency === '5_minutes') {
        $reminderDate = $dueDate->modify('-1 minute');
    } else {
        $reminderDate = $dueDate->modify('-1 day');
    }

    return (
        $reminderDate <= $now &&
        $reminderDate > $windowStart
    );
}

$sql = "
    SELECT
        con.id AS contribution_id,
        con.amount,
        con.status AS contribution_status,

        m.fullname,
        m.email,

        c.name AS cycle_name,
        c.frequency,
        c.is_paused,
        c.archived_at,

        s.slot_number,
        s.scheduled_date,

        EXISTS (
            SELECT 1
            FROM payout p
            WHERE p.cycle_id = con.cycle_id
            AND p.slot_id = con.slot_id
            AND p.status = 'released'
        ) AS payout_released

    FROM contribution con

    INNER JOIN cycles c
        ON con.cycle_id = c.id

    INNER JOIN cycle_slots s
        ON con.slot_id = s.id
        AND con.cycle_id = s.cycle_id

    INNER JOIN member_log m
        ON con.member_id = m.id

    WHERE con.status = 'pending'
    AND c.is_paused = 0
    AND c.archived_at IS NULL
    AND s.scheduled_date >= ?

    AND NOT EXISTS (
        SELECT 1
        FROM payout p
        WHERE p.cycle_id = con.cycle_id
        AND p.slot_id = con.slot_id
        AND p.status = 'released'
    )
";

try {

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param("s", $nowString);

    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $contributionId = (int) $row['contribution_id'];

        // Check whether this is the correct reminder time.
        if (!isReminderDue(
            $row['frequency'],
            $row['scheduled_date'],
            $now,
            $reminderWindowStart,
            $timezone
        )) {
            continue;
        }

        // Verify payment and schedule again before sending.
        $check = $conn->prepare("
            SELECT
                con.status,
                c.frequency,
                c.is_paused,
                c.archived_at,
                s.scheduled_date,

                EXISTS (
                    SELECT 1
                    FROM payout p
                    WHERE p.cycle_id = con.cycle_id
                    AND p.slot_id = con.slot_id
                    AND p.status = 'released'
                ) AS payout_released

            FROM contribution con

            INNER JOIN cycles c
                ON con.cycle_id = c.id

            INNER JOIN cycle_slots s
                ON con.slot_id = s.id
                AND con.cycle_id = s.cycle_id

            WHERE con.id = ?
        ");

        if (!$check) {
            error_log($conn->error);
            continue;
        }

        $check->bind_param("i", $contributionId);
        $check->execute();

        $current = $check->get_result()->fetch_assoc();

        $check->close();

        if (
            !$current ||
            $current['status'] !== 'pending' ||
            (int) $current['is_paused'] === 1 ||
            $current['archived_at'] !== null ||
            (int) $current['payout_released'] === 1
        ) {
            continue;
        }

        // Recalculate using the latest scheduled date.
        if (!isReminderDue(
            $current['frequency'],
            $current['scheduled_date'],
            $now,
            $reminderWindowStart,
            $timezone
        )) {
            continue;
        }

        // Reserve this reminder to prevent duplicates.
        $tracking = $conn->prepare("
            INSERT IGNORE INTO contribution_reminders
            (contribution_id)
            VALUES (?)
        ");

        if (!$tracking) {
            error_log($conn->error);
            continue;
        }

        $tracking->bind_param("i", $contributionId);
        $tracking->execute();

        $reserved = ($tracking->affected_rows === 1);

        $tracking->close();

        if (!$reserved) {
            continue;
        }

        try {

            $mail = createPondoLinkMailer();

            $mail->CharSet = 'UTF-8';

            $mail->addAddress(
                $row['email'],
                $row['fullname']
            );

            $name = htmlspecialchars(
                $row['fullname'],
                ENT_QUOTES,
                'UTF-8'
            );

            $cycle = htmlspecialchars(
                $row['cycle_name'],
                ENT_QUOTES,
                'UTF-8'
            );

            $amount = number_format(
                (float) $row['amount'],
                2
            );

            $dueDate = new DateTimeImmutable(
                $current['scheduled_date'],
                $timezone
            );

            $formattedDate = $dueDate->format(
                'F d, Y - g:i A'
            );

            $mail->Subject = 'PondoLink Contribution Due Reminder';

            $mail->Body = "
                <h2>Hello {$name}!</h2>

                <p>
                    This is a friendly reminder that your
                    contribution for your PondoLink cycle
                    is approaching its due date.
                </p>

                <p>
                    <strong>Cycle:</strong> {$cycle}<br>
                    <strong>Slot:</strong> {$row['slot_number']}<br>
                    <strong>Contribution:</strong> ₱{$amount}<br>
                    <strong>Due Date:</strong> {$formattedDate}
                </p>

                <p>
                    Please submit your contribution before
                    the scheduled deadline.
                </p>

                <p>Thank you for using PondoLink!</p>
            ";

            $mail->AltBody =
                "Hello {$row['fullname']}!\n\n" .
                "Your contribution for {$row['cycle_name']} " .
                "is approaching its due date.\n\n" .
                "Slot: {$row['slot_number']}\n" .
                "Amount: PHP {$amount}\n" .
                "Due Date: {$formattedDate}\n\n" .
                "Please submit your contribution on time.\n\n" .
                "PondoLink";

            $mail->send();

            echo "Reminder sent to {$row['email']}\n";

        } catch (Throwable $error) {

            // Allow retry if sending fails.
            $delete = $conn->prepare("
                DELETE FROM contribution_reminders
                WHERE contribution_id = ?
            ");

            if ($delete) {
                $delete->bind_param("i", $contributionId);
                $delete->execute();
                $delete->close();
            }

            error_log(
                "PondoLink reminder failed for contribution " .
                $contributionId . ": " . $error->getMessage()
            );
        }
    }

    $stmt->close();

} catch (Throwable $error) {

    error_log(
        "PondoLink reminder cron error: " .
        $error->getMessage()
    );

    exit(1);
}

exit(0);
