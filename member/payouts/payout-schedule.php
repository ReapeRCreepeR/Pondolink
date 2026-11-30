
<?php
session_start();
date_default_timezone_set("Asia/Manila");

// =========================================
// 1. MEMBER AUTHENTICATION
// =========================================

if (!isset($_SESSION['member_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

require_once __DIR__ . '/../db.php';

$member_id = (int) $_SESSION['member_id'];

$now = new DateTimeImmutable(
    "now",
    new DateTimeZone("Asia/Manila")
);

$payoutRows = [];
$loadError = false;

// =========================================
// 2. LOAD PAYOUT SCHEDULE
// =========================================

$sql = "
    SELECT
        p.id AS payout_id,
        p.cycle_id,
        p.slot_id,
        p.recipient_id,

        COALESCE(
            (
                SELECT cmp.status
                FROM cycle_member_participation cmp
                WHERE cmp.cycle_id = p.cycle_id
                  AND cmp.member_id = p.recipient_id
                LIMIT 1
            ),
            'unknown'
        ) AS participation_status,

        CASE
            WHEN p.status = 'released' THEN p.amount
            ELSE COALESCE(cs.expected_amount, 0)
        END AS payout_amount,

        p.status AS payout_status,
        p.released_at,

        c.name AS cycle_name,
        c.is_paused,
        c.archived_at,

        s.slot_number,
        s.scheduled_date,

        m.fullname AS recipient_name,

        COALESCE(cs.total_contributions, 0)
            AS total_contributions,

        COALESCE(cs.paid_contributions, 0)
            AS paid_contributions,

        COALESCE(cs.collected_amount, 0)
            AS collected_amount,

        CASE
            WHEN COALESCE(cs.total_contributions, 0) > 0
             AND cs.paid_contributions = cs.total_contributions
             AND cs.collected_amount = CASE
                    WHEN p.status = 'released' THEN p.amount
                    ELSE COALESCE(cs.expected_amount, 0)
                 END
            THEN 1
            ELSE 0
        END AS contributions_complete

    FROM payout p

    INNER JOIN cycles c
        ON p.cycle_id = c.id

    INNER JOIN cycle_slots s
        ON p.slot_id = s.id
       AND p.cycle_id = s.cycle_id

    INNER JOIN member_log m
        ON p.recipient_id = m.id

    LEFT JOIN (
        SELECT
            ct.cycle_id,
            ct.slot_id,

            COUNT(*) AS total_contributions,

            SUM(
                CASE
                    WHEN ct.status = 'paid' THEN 1
                    ELSE 0
                END
            ) AS paid_contributions,

            SUM(
                CASE
                    WHEN ct.status = 'paid' THEN ct.amount
                    ELSE 0
                END
            ) AS collected_amount,

            SUM(ct.amount) AS expected_amount

        FROM contribution ct

        WHERE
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

        GROUP BY
            ct.cycle_id,
            ct.slot_id

    ) cs
        ON cs.cycle_id = p.cycle_id
       AND cs.slot_id = p.slot_id

    WHERE c.archived_at IS NULL

      AND EXISTS (
          SELECT 1
          FROM cycle_slots member_slots
          WHERE member_slots.cycle_id = p.cycle_id
            AND member_slots.member_id = ?
      )

    ORDER BY
        s.scheduled_date ASC,
        s.slot_number ASC
";

// =========================================
// 3. EXECUTE QUERY
// =========================================

$stmt = null;

try {

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param("i", $member_id);

    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }

    $result = $stmt->get_result();

    $payoutRows = $result->fetch_all(MYSQLI_ASSOC);

} catch (Throwable $error) {

    error_log(
        "Member payout schedule error: " . $error->getMessage()
    );

    $loadError = true;

} finally {

    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <link rel="stylesheet" href="../../admin/payouts/payouts.css">

    <link
        rel="stylesheet"
        href="../dashboard_mem.css"
    >

    <script src="../function.js"></script>

    <title>My Payout Schedule | PondoLink</title>

</head>

<body>

<div class="dashboard-container">

    <!-- =========================================
         4. NAVIGATION
    ========================================== -->

    <?php
    if (file_exists(__DIR__ . '/../navbar.php')) {
        include __DIR__ . '/../navbar.php';
    }
    ?>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <?php
                if (file_exists(__DIR__ . '/../sidebar.php')) {
                    include __DIR__ . '/../sidebar.php';
                }
                ?>

            </ul>

        </aside>

        <!-- =========================================
             5. MAIN CONTENT
        ========================================== -->

        <main class="content">

            <div class="payout-page">

                <h1>My Payout Schedule</h1>

                <p class="description">
                    View your organization's payout schedule,
                    recipients, contribution progress, and payout history.
                </p>

                <?php if ($loadError): ?>

                    <div class="error-state">
                        Unable to load your payout schedule.
                        Please try again later.
                    </div>

                <?php elseif (empty($payoutRows)): ?>

                    <div class="empty-state">
                        No payout records found for your participating cycles.
                    </div>

                <?php else: ?>

                    <!-- =========================================
                         6. PAYOUT TABLE
                    ========================================== -->

                    <div class="payout-table-container">

                        <table class="payout-table">

                            <thead>

                                <tr>
                                    <th>Action</th>
                                    <th>Cycle</th>
                                    <th>Slot</th>
                                    <th>Recipient</th>
                                    <th>Participation</th>
                                    <th>Scheduled Date</th>
                                    <th>Payout Amount</th>
                                    <th>Collected</th>
                                    <th>Contributions</th>
                                    <th>Status</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($payoutRows as $row): ?>

                                    <?php

                                    // =========================================
                                    // 7. PREPARE ROW DATA
                                    // =========================================

                                    $scheduledDate = new DateTimeImmutable(
                                        $row['scheduled_date'],
                                        new DateTimeZone("Asia/Manila")
                                    );

                                    $dateHasArrived = $scheduledDate <= $now;

                                    $totalContributions =
                                        (int) $row['total_contributions'];

                                    $paidContributions =
                                        (int) $row['paid_contributions'];

                                    $collectedAmount =
                                        (float) $row['collected_amount'];

                                    $payoutAmount =
                                        (float) $row['payout_amount'];

                                    $participationStatus =
                                        $row['participation_status'];

                                    // =========================================
                                    // 8. DETERMINE PAYOUT STATUS
                                    // =========================================

                                    if ($row['payout_status'] === 'released') {

                                        $status = "Released";
                                        $statusClass = "status-released";

                                    } elseif ((int) $row['is_paused'] === 1) {

                                        $status = "Cycle Paused";
                                        $statusClass = "status-paused";

                                    } elseif (!$dateHasArrived) {

                                        $status = "Scheduled";
                                        $statusClass = "status-scheduled";

                                    } elseif (
                                        (int) $row['contributions_complete'] === 1
                                    ) {

                                        $status = "Ready for Payout";
                                        $statusClass = "status-ready";

                                    } else {

                                        $status = "Waiting for Contributions";
                                        $statusClass = "status-waiting";

                                    }

                                    // =========================================
                                    // 9. PARTICIPATION BADGE
                                    // =========================================

                                    if ($participationStatus === 'active') {

                                        $participationClass =
                                            'participation-active';

                                    } elseif ($participationStatus === 'suspended') {

                                        $participationClass =
                                            'participation-suspended';

                                    } else {

                                        $participationClass =
                                            'participation-unknown';

                                    }

                                    ?>

                                    <tr>

                                        <!-- Action -->

                                        <td>
                                            <span>Not Available</span>
                                        </td>

                                        <!-- Cycle -->

                                        <td>
                                            <?= htmlspecialchars(
                                                $row['cycle_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <!-- Slot -->

                                        <td>
                                            Slot <?= (int) $row['slot_number'] ?>
                                        </td>

                                        <!-- Recipient -->

                                        <td>
                                            <?= htmlspecialchars(
                                                $row['recipient_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <!-- Participation -->

                                        <td>

                                            <span class="participation-badge <?= $participationClass ?>">

                                                <?= htmlspecialchars(
                                                    ucfirst($participationStatus),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Scheduled Date -->

                                        <td>
                                            <?= $scheduledDate->format("M d, Y - g:i A") ?>
                                        </td>

                                        <!-- Payout Amount -->

                                        <td>
                                            ₱<?= number_format($payoutAmount, 2) ?>
                                        </td>

                                        <!-- Collected Amount -->

                                        <td>
                                            ₱<?= number_format($collectedAmount, 2) ?>
                                            /
                                            ₱<?= number_format($payoutAmount, 2) ?>
                                        </td>

                                        <!-- Contributions -->

                                        <td>
                                            <?= $paidContributions ?>
                                            /
                                            <?= $totalContributions ?>
                                        </td>

                                        <!-- Payout Status -->

                                        <td>

                                            <span class="payout-status <?= htmlspecialchars(
                                                $statusClass,
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>">

                                                <?= htmlspecialchars(
                                                    $status,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

        </main>

    </div>

</div>

<script>

function toggleSidebar() {
    document.querySelector('.sidebar')?.classList.toggle('active');
}

</script>

</body>
</html>
