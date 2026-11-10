
<?php
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../homepage.php");
    exit;
}

$member_id = (int) $_SESSION['member_id'];

$payouts = [];
$loadError = false;

$totalReceived = 0;
$releasedCount = 0;
$pendingCount = 0;
$nextPayout = null;

$now = new DateTimeImmutable(
    "now",
    new DateTimeZone("Asia/Manila")
);

// Get payouts assigned to this member
$sql = "
    SELECT
        p.id AS payout_id,
        p.cycle_id,
        p.slot_id,
        p.amount AS payout_amount,
        p.status AS payout_status,
        p.released_at,

        c.name AS cycle_name,
        c.is_paused,
        c.archived_at,

        s.slot_number,
        s.scheduled_date,

        COALESCE(cs.total_contributions, 0) AS total_contributions,
        COALESCE(cs.paid_contributions, 0) AS paid_contributions,
        COALESCE(cs.collected_amount, 0) AS collected_amount,

        CASE
            WHEN COALESCE(cs.total_contributions, 0) > 0
            AND cs.paid_contributions = cs.total_contributions
            AND cs.collected_amount = p.amount
            THEN 1
            ELSE 0
        END AS contributions_complete

    FROM payout p

    INNER JOIN cycles c
        ON p.cycle_id = c.id

    INNER JOIN cycle_slots s
        ON p.slot_id = s.id
        AND p.cycle_id = s.cycle_id

    LEFT JOIN (
        SELECT
            cycle_id,
            slot_id,
            COUNT(*) AS total_contributions,

            SUM(
                CASE
                    WHEN status = 'paid' THEN 1
                    ELSE 0
                END
            ) AS paid_contributions,

            SUM(
                CASE
                    WHEN status = 'paid' THEN amount
                    ELSE 0
                END
            ) AS collected_amount

        FROM contribution
        GROUP BY cycle_id, slot_id

    ) cs
        ON cs.cycle_id = p.cycle_id
        AND cs.slot_id = p.slot_id

    WHERE p.recipient_id = ?

    ORDER BY s.scheduled_date ASC, s.slot_number ASC
";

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

    while ($row = $result->fetch_assoc()) {

        $scheduledDate = new DateTimeImmutable(
            $row['scheduled_date'],
            new DateTimeZone("Asia/Manila")
        );

        $dateHasArrived = $scheduledDate <= $now;

        // Determine payout status using the same rules as admin
        if ($row['payout_status'] === 'released') {

            $row['display_status'] = "Released";
            $row['status_class'] = "released";

            $releasedCount++;
            $totalReceived += (float) $row['payout_amount'];

        } elseif ((int) $row['is_paused'] === 1) {

            $row['display_status'] = "Cycle Paused";
            $row['status_class'] = "paused";

            $pendingCount++;

        } elseif (!$dateHasArrived) {

            $row['display_status'] = "Scheduled";
            $row['status_class'] = "scheduled";

            $pendingCount++;

        } elseif ((int) $row['contributions_complete'] === 1) {

            $row['display_status'] = "Ready for Payout";
            $row['status_class'] = "ready";

            $pendingCount++;

        } else {

            $row['display_status'] = "Waiting for Contributions";
            $row['status_class'] = "waiting";

            $pendingCount++;
        }

        // Identify the next payout not yet released
        if (
            $nextPayout === null &&
            $row['payout_status'] !== 'released'
        ) {
            $nextPayout = $row;
        }

        $payouts[] = $row;
    }

    $stmt->close();

} catch (Throwable $error) {

    error_log($error->getMessage());
    $loadError = true;
}

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="../dashboard_mem.css">
    <script src="../function.js" defer></script>
    <link rel="stylesheet" href="payouts.css">

    <title>My Payouts | PondoLink</title>

</head>

<body>

<div class="dashboard-container">

    <?php include '../navbar.php'; ?>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <button
                    class="menu-toggle-in"
                    type="button"
                    onclick="toggleSidebar()"
                >
                    ☰
                </button>

                <?php include '../sidebar.php'; ?>

            </ul>

        </aside>

        <main class="content">

            <div class="payout-container">

                <div class="page-header">

                    <h1>My Payouts</h1>

                    <p>
                        Track your expected payouts and view your payout history.
                    </p>

                </div>

                <?php if ($loadError): ?>

                    <div class="empty-state">
                        Unable to load your payout records.
                        Please try again later.
                    </div>

                <?php else: ?>

                    <!-- SUMMARY -->

                    <div class="summary-grid">

                        <div class="summary-card">
                            <small>Total Received</small>
                            <h2>
                                ₱<?= number_format($totalReceived, 2) ?>
                            </h2>
                        </div>

                        <div class="summary-card">
                            <small>Released Payouts</small>
                            <h2><?= $releasedCount ?></h2>
                        </div>

                        <div class="summary-card">
                            <small>Pending Payouts</small>
                            <h2><?= $pendingCount ?></h2>
                        </div>

                    </div>

                    <!-- NEXT PAYOUT -->

                    <h2 class="section-title">
                        Upcoming Payout
                    </h2>

                    <?php if ($nextPayout): ?>

                        <div class="next-payout-card">

                            <div>

                                <span class="next-label">
                                    Your Next Payout
                                </span>

                                <h2>
                                    <?= e($nextPayout['cycle_name']) ?>
                                </h2>

                                <p>
                                    Slot <?= (int) $nextPayout['slot_number'] ?>
                                </p>

                            </div>

                            <div class="next-amount">

                                <small>Expected Amount</small>

                                <h2>
                                    ₱<?= number_format(
                                        (float) $nextPayout['payout_amount'],
                                        2
                                    ) ?>
                                </h2>

                            </div>

                            <div class="next-info">

                                <p>
                                    Scheduled Date:
                                    <strong>
                                        <?= e(date(
                                            "F d, Y - g:i A",
                                            strtotime($nextPayout['scheduled_date'])
                                        )) ?>
                                    </strong>
                                </p>

                                <p>
                                    Status:
                                    <span class="payout-status <?= e($nextPayout['status_class']) ?>">
                                        <?= e($nextPayout['display_status']) ?>
                                    </span>
                                </p>

                            </div>

                        </div>

                    <?php else: ?>

                        <div class="empty-state">
                            <h3>No Upcoming Payout</h3>
                            <p>
                                You currently have no unreleased payout records.
                            </p>
                        </div>

                    <?php endif; ?>

                    <!-- PAYOUT HISTORY -->

                    <h2 class="section-title">
                        Payout History
                    </h2>

                    <?php if (!empty($payouts)): ?>

                        <div class="payout-table-container">

                            <table>

                                <thead>

                                    <tr>
                                        <th>Cycle</th>
                                        <th>Slot</th>
                                        <th>Scheduled Date</th>
                                        <th>Amount</th>
                                        <th>Released Date</th>
                                        <th>Status</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($payouts as $payout): ?>

                                        <tr>

                                            <td>
                                                <?= e($payout['cycle_name']) ?>

                                                <?php if (!empty($payout['archived_at'])): ?>
                                                    <span class="archive-tag">
                                                        Archived
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                Slot <?= (int) $payout['slot_number'] ?>
                                            </td>

                                            <td>
                                                <?= e(date(
                                                    "M d, Y - g:i A",
                                                    strtotime($payout['scheduled_date'])
                                                )) ?>
                                            </td>

                                            <td>
                                                ₱<?= number_format(
                                                    (float) $payout['payout_amount'],
                                                    2
                                                ) ?>
                                            </td>

                                            <td>

                                                <?php if ($payout['released_at']): ?>

                                                    <?= e(date(
                                                        "M d, Y - g:i A",
                                                        strtotime($payout['released_at'])
                                                    )) ?>

                                                <?php else: ?>

                                                    —

                                                <?php endif; ?>

                                            </td>

                                            <td>

                                                <span class="payout-status <?= e($payout['status_class']) ?>">
                                                    <?= e($payout['display_status']) ?>
                                                </span>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <div class="empty-state">
                            <h3>No Payout Records</h3>
                            <p>
                                Your assigned payouts will appear here once a cycle is created.
                            </p>
                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </main>

    </div>

</div>

<script src="function.js"></script>

</body>
</html>
