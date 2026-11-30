
<?php
session_start();
date_default_timezone_set("Asia/Manila");

// Check admin authentication first.
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

// CSRF token.
if (!isset($_SESSION['payout_csrf_token'])) {
    $_SESSION['payout_csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../../includes/overdue-monitor.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Use Philippine time for database comparisons.
$conn->query("SET time_zone = '+08:00'");

// Check overdue cycles.
checkOverdueCycles($conn);

$group_id = (int) $_SESSION['admin_id'];

$now = new DateTimeImmutable(
    "now",
    new DateTimeZone("Asia/Manila")
);

$payoutRows = [];
$cycleCompletion = [];
$loadError = false;
$sql = "
    SELECT
        p.id AS payout_id,
        p.cycle_id,
        p.slot_id,
        p.recipient_id,
        p.status AS payout_status,
        p.released_at,
        p.recipient_confirmation_status,
        p.recipient_confirmed_at,

        -- Released payouts keep their frozen amount.
        -- Pending payouts use the live amount from the counting rules.
        CASE
            WHEN p.status = 'released' THEN p.amount
            ELSE COALESCE(cs.expected_amount, 0)
        END AS payout_amount,

        c.name AS cycle_name,
        c.is_paused,
        c.pause_reason,

        s.slot_number,
        s.scheduled_date,

        m.fullname AS recipient_name,
        cmp.status AS recipient_participation_status,

        COALESCE(cs.total_contributions, 0) AS total_contributions,
        COALESCE(cs.paid_contributions, 0) AS paid_contributions,
        COALESCE(cs.collected_amount, 0) AS collected_amount,

        CASE
            WHEN COALESCE(cs.total_contributions, 0) > 0
             AND COALESCE(cs.paid_contributions, 0) =
                 COALESCE(cs.total_contributions, 0)
             AND COALESCE(cs.collected_amount, 0) =
                 CASE
                     WHEN p.status = 'released' THEN p.amount
                     ELSE COALESCE(cs.expected_amount, 0)
                 END
            THEN 1
            ELSE 0
        END AS contributions_complete

    FROM payout p

    INNER JOIN cycles c
        ON c.id = p.cycle_id

    INNER JOIN cycle_slots s
        ON s.id = p.slot_id
       AND s.cycle_id = p.cycle_id

    INNER JOIN member_log m
        ON m.id = p.recipient_id
       AND m.group_id = c.group_id

    LEFT JOIN cycle_member_participation cmp
        ON cmp.cycle_id = p.cycle_id
       AND cmp.member_id = p.recipient_id

    LEFT JOIN (
        SELECT
            ct.cycle_id,
            ct.slot_id,

            COUNT(*) AS total_contributions,

            SUM(CASE WHEN ct.status = 'paid' THEN 1 ELSE 0 END)
                AS paid_contributions,

            SUM(CASE WHEN ct.status = 'paid' THEN ct.amount ELSE 0 END)
                AS collected_amount,

            -- Everything that counts: paid + unpaid from active members.
            SUM(ct.amount) AS expected_amount

        FROM contribution ct

        WHERE
            ct.status = 'paid'
            OR (
                ct.status IN ('pending', 'overdue')
                AND EXISTS (
                    SELECT 1
                    FROM cycle_member_participation cmp_check
                    WHERE cmp_check.cycle_id = ct.cycle_id
                      AND cmp_check.member_id = ct.member_id
                      AND cmp_check.status = 'active'
                )
            )

        GROUP BY
            ct.cycle_id,
            ct.slot_id

    ) cs
        ON cs.cycle_id = p.cycle_id
       AND cs.slot_id = p.slot_id

    WHERE c.group_id = ?
      AND c.archived_at IS NULL

    ORDER BY s.scheduled_date ASC, s.slot_number ASC
";

try {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $payoutRows = $result->fetch_all(MYSQLI_ASSOC);

    // Check completion of every cycle.
    foreach ($payoutRows as $row) {
        $cycleId = (int) $row['cycle_id'];

        if (!isset($cycleCompletion[$cycleId])) {
            $cycleCompletion[$cycleId] = [
                'complete' => true,
                'payout_count' => 0
            ];
        }

        $cycleCompletion[$cycleId]['payout_count']++;

                if (
            $row['payout_status'] !== 'released' ||
            $row['recipient_confirmation_status'] !== 'confirmed' ||
            (int) $row['contributions_complete'] !== 1 ||
            (int) $row['is_paused'] === 1
        ) {
            $cycleCompletion[$cycleId]['complete'] = false;
        }
    }

    $stmt->close();

} catch (Throwable $error) {
    error_log(
        "Payout schedule loading error: " . $error->getMessage()
    );

    $loadError = true;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="payouts.css">
    <link rel="stylesheet" href="../dashboard_adm.css">

    <title>Payout Schedule | PondoLink</title>
</head>

<body>

<div class="dashboard-container">

    <?php include '../navbar.php'; ?>

    <button
        class="menu-toggle-out"
        type="button"
        onclick="toggleSidebar()"
    >
        ☰
    </button>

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

            <div class="payout-page">

                <h1>Payout Schedule</h1>

                <p class="description">
                    Monitor scheduled payouts and check contribution eligibility.
                </p>

                <?php if ($loadError): ?>

                    <div class="error-state">
                        Unable to load the payout schedule.
                        Please try again later.
                    </div>

                <?php elseif (empty($payoutRows)): ?>

                    <div class="empty-state">
                        No active payout records found.
                        Create a cycle to generate new payout records.
                        Completed and archived cycles can be viewed in Archive History.
                    </div>

                <?php else: ?>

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

                                <?php
                                // Prevent duplicate archive buttons per cycle.
                                $archiveButtonShown = [];
                                ?>

                                <?php foreach ($payoutRows as $row): ?>

                                    <?php

                                    $cycleId = (int) $row['cycle_id'];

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

                                    $recipientIsActive =
                                        $row['recipient_participation_status'] === 'active';
                                        $participationStatus =
    $row['recipient_participation_status'] ?? 'unknown';

if ($participationStatus === 'active') {
    $participationClass = 'participation-active';
} elseif ($participationStatus === 'suspended') {
    $participationClass = 'participation-suspended';
} else {
    $participationClass = 'participation-unknown';
}

                                    $isCycleComplete =
                                        isset($cycleCompletion[$cycleId]) &&
                                        $cycleCompletion[$cycleId]['complete'] === true &&
                                        $cycleCompletion[$cycleId]['payout_count'] > 0;

                                    // Determine payout status.
                                            if ($row['payout_status'] === 'released') {

                                                if ($row['recipient_confirmation_status'] === 'confirmed') {

                                                    $status = "Recipient Confirmed";
                                                    $statusClass = "status-released";

                                                } elseif ($row['recipient_confirmation_status'] === 'not_received') {

                                                    $status = "Not Received";
                                                    $statusClass = "status-paused";

                                                } else {

                                                    $status = "Awaiting Confirmation";
                                                    $statusClass = "status-paused";

                                                }

                                            } elseif ((int) $row['is_paused'] === 1) {

                                                $status = "Cycle Paused";
                                                $statusClass = "status-paused";

                                            } elseif (!$recipientIsActive) {

                                                $status = "Recipient Suspended";
                                                $statusClass = "status-paused";

                                            } elseif (!$dateHasArrived) {

                                                $status = "Scheduled";
                                                $statusClass = "status-scheduled";

                                            } elseif ((int) $row['contributions_complete'] === 1) {

                                                $status = "Ready for Payout";
                                                $statusClass = "status-ready";

                                            } else {

                                                $status = "Waiting for Contributions";
                                                $statusClass = "status-waiting";

                                            }

                                    ?>

                                    <tr>

                                        <!-- ACTION -->
                                        <td>
                                          
                                            <?php if ($isCycleComplete): ?>

                                                <?php if (empty($archiveButtonShown[$cycleId])): ?>

                                                    <?php
                                                    $archiveButtonShown[$cycleId] = true;
                                                    ?>

                                                    <form
                                                        action="archive-cycle.php"
                                                        method="POST"
                                                        onsubmit="return confirm('Are you sure you want to archive this completed cycle? Its financial records will be preserved.');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= htmlspecialchars(
                                                                $_SESSION['payout_csrf_token'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="cycle_id"
                                                            value="<?= $cycleId ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="archive-cycle-btn"
                                                        >
                                                            Archive Cycle
                                                        </button>

                                                    </form>

                                                <?php else: ?>

                                                    <span>Completed</span>

                                                <?php endif; ?>

                                            <?php elseif (
                                                $row['payout_status'] === 'pending' &&
                                                (int) $row['is_paused'] === 0 &&
                                                $recipientIsActive &&
                                                $dateHasArrived &&
                                                (int) $row['contributions_complete'] === 1
                                            ): ?>

                                                <a
                                                    href="review-payout.php?payout_id=<?= (int) $row['payout_id'] ?>"
                                                    class="review-payout-btn"
                                                >
                                                    Review Payout
                                                </a>

                                           <?php elseif ($row['payout_status'] === 'released'): ?>

    <?php if ($row['recipient_confirmation_status'] === 'confirmed'): ?>

        <span>Confirmed</span>

    <?php else: ?>

        <span>
            <?= $row['recipient_confirmation_status'] === 'not_received'
                ? 'Not Received'
                : 'Awaiting Response' ?>
        </span>

        <?php if (
            (int) $row['is_paused'] === 1 &&
            $row['pause_reason'] === 'awaiting_recipient_confirmation' &&
            in_array(
                $row['recipient_confirmation_status'],
                ['pending', 'not_received'],
                true
            )
        ): ?>

            <form
                action="resend-payout-confirmation.php"
                method="POST"
                onsubmit="return confirm('Send a new payout confirmation email to this recipient? The previous confirmation link will become invalid.');"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['payout_csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <input
                    type="hidden"
                    name="payout_id"
                    value="<?= (int) $row['payout_id'] ?>"
                >

                <button
                    type="submit"
                    class="review-payout-btn"
                >
                    Resend Confirmation
                </button>

            </form>

        <?php endif; ?>

    <?php endif; ?>

                                            <?php else: ?>

                                                <span>Not Available</span>

                                            <?php endif; ?>

                                        </td>

                                        <!-- CYCLE -->
                                        <td>
                                            <?= htmlspecialchars(
                                                $row['cycle_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <!-- SLOT -->
                                        <td>
                                            Slot <?= (int) $row['slot_number'] ?>
                                        </td>

                                        <!-- RECIPIENT -->
                                        <td>
                                            <?= htmlspecialchars(
                                                $row['recipient_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>
                                        <!-- PARTICIPATION STATUS -->
                                            <!-- PARTICIPATION STATUS -->
<td>
    <span class="participation-badge <?= $participationClass ?>">
        <?= htmlspecialchars(
            ucfirst($participationStatus),
            ENT_QUOTES,
            'UTF-8'
        ) ?>
    </span>
</td>

                                        <!-- SCHEDULED DATE -->
                                        <td>
                                            <?= $scheduledDate->format("M d, Y - g:i A") ?>
                                        </td>

                                        <!-- PAYOUT AMOUNT -->
                                        <td>
                                            ₱<?= number_format($payoutAmount, 2) ?>
                                        </td>

                                        <!-- COLLECTED -->
                                        <td>
                                            ₱<?= number_format($collectedAmount, 2) ?>
                                            /
                                            ₱<?= number_format($payoutAmount, 2) ?>
                                        </td>

                                        <!-- CONTRIBUTIONS -->
                                        <td>
                                            <?= $paidContributions ?>
                                            /
                                            <?= $totalContributions ?>
                                        </td>

                                        <!-- STATUS -->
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

const currentDate = document.getElementById('currentDate1');

if (currentDate) {
    currentDate.textContent = new Date().toDateString();
}

</script>

</body>
</html>
