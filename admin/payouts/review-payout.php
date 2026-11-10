
<?php

session_start();
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

if (!isset($_SESSION['payout_csrf_token'])) {
    $_SESSION['payout_csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . "/../db.php";

$group_id = (int) $_SESSION['admin_id'];

$payout_id = filter_input(INPUT_GET, 'payout_id', FILTER_VALIDATE_INT);

if (!$payout_id || $payout_id <= 0) {
    header("Location: ../payout-schedule.php");
    exit;
}

$timezone = new DateTimeZone("Asia/Manila");
$now = new DateTimeImmutable("now", $timezone);

$payout = null;
$contributions = [];
$errorMessage = null;
$canConfirm = false;
$eligibilityMessage = "";

try {

    $sql = "
        SELECT
            p.id AS payout_id,
            p.cycle_id,
            p.slot_id,
            p.recipient_id,
            p.amount AS payout_amount,
            p.status AS payout_status,
            p.released_at,

            c.name AS cycle_name,
            c.frequency,
            c.is_paused,

            s.slot_number,
            s.scheduled_date,

            m.fullname AS recipient_name,

            COALESCE(cs.total_contributions, 0) AS total_contributions,
            COALESCE(cs.paid_contributions, 0) AS paid_contributions,
            COALESCE(cs.collected_amount, 0) AS collected_amount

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

        WHERE p.id = ?
        AND c.group_id = ?

        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param("ii", $payout_id, $group_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $payout = $result->fetch_assoc();

    $stmt->close();

    if (!$payout) {
        throw new Exception("Payout record not found.");
    }

    // Retrieve individual member contributions.

    $contributionSql = "
        SELECT
            ct.id AS contribution_id,
            ct.member_id,
            ct.amount,
            ct.status AS contribution_status,
            ml.fullname AS member_name

        FROM contribution ct

        INNER JOIN member_log ml
            ON ct.member_id = ml.id

        WHERE ct.cycle_id = ?
        AND ct.slot_id = ?

        ORDER BY ml.fullname ASC
    ";

    $stmt = $conn->prepare($contributionSql);

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param(
        "ii",
        $payout['cycle_id'],
        $payout['slot_id']
    );

    $stmt->execute();

    $result = $stmt->get_result();
    $contributions = $result->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    // Check whether an earlier payout is still pending.

    $orderSql = "
        SELECT COUNT(*) AS earlier_pending

        FROM payout p

        INNER JOIN cycle_slots s
            ON p.slot_id = s.id

        WHERE p.cycle_id = ?
        AND p.status = 'pending'
        AND s.slot_number < ?
    ";

    $stmt = $conn->prepare($orderSql);

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param(
        "ii",
        $payout['cycle_id'],
        $payout['slot_number']
    );

    $stmt->execute();

    $orderResult = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $earlierPending = (int) ($orderResult['earlier_pending'] ?? 0);

    // Calculate eligibility.

    $totalContributions = (int) $payout['total_contributions'];
    $paidContributions = (int) $payout['paid_contributions'];

    $collectedAmount = (float) $payout['collected_amount'];
    $payoutAmount = (float) $payout['payout_amount'];

    $scheduledDate = new DateTimeImmutable(
        $payout['scheduled_date'],
        $timezone
    );

    if ($payout['payout_status'] === 'released') {

        $eligibilityMessage = "This payout has already been released.";

    } elseif ((int) $payout['is_paused'] === 1) {

        $eligibilityMessage = "This cycle is currently paused.";

    } elseif ($earlierPending > 0) {

        $eligibilityMessage = "An earlier payout must be released first.";

    } elseif ($scheduledDate > $now) {

        $eligibilityMessage = "The scheduled payout date has not arrived yet.";

    } elseif (
        $totalContributions === 0 ||
        $paidContributions !== $totalContributions
    ) {

        $eligibilityMessage = "Some member contributions are still unpaid.";

    } elseif (abs($collectedAmount - $payoutAmount) > 0.01) {

        $eligibilityMessage = "The collected contribution amount does not match the payout amount.";

    } else {

        $canConfirm = true;
        $eligibilityMessage = "All payout requirements have been satisfied.";

    }

} catch (Throwable $error) {

    error_log($error->getMessage());

    $errorMessage = "Unable to load the payout details. Please try again.";

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/OnlinePaluwaganSystem/admin/payouts/payouts.css">
    <link rel="stylesheet" href="../dashboard_adm.css">

    <title>Review Payout | PondoLink</title>



</head>

<body>

    <div class="dashboard-container">

        <nav class="navbar">

            <div class="navbar-left">
                <div class="logo">PondoLink</div>
            </div>

            <div class="navbar-right">

                <p>
                    Date:
                    <span id="currentDate1"></span>
                </p>

                <span>
                    Name:
                    <?= htmlspecialchars($_SESSION['admin_fullname'] ?? 'Admin') ?>
                </span>

            </div>

            <form action="../logout.php" method="post">

                <button type="submit" class="logout-btn">
                    Logout
                </button>

            </form>

        </nav>

    </div>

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

            <div class="review-page">

                <h1>Review Payout</h1>

                <p class="description">
                    Review the payout information and member contributions before confirming its release.
                </p>

                <?php if ($errorMessage): ?>

                    <div class="error-state">
                        <?= htmlspecialchars($errorMessage) ?>

                        <br><br>

                        <a href="../payout-schedule.php">
                            Back to Payout Schedule
                        </a>
                    </div>

                <?php else: ?>

                    <div class="review-card">

                        <h2>Payout Information</h2>

                        <div class="details-grid">

                            <div class="detail-item">

                                <span class="detail-label">
                                    Cycle Name
                                </span>

                                <span class="detail-value">
                                    <?= htmlspecialchars($payout['cycle_name']) ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Payout Slot
                                </span>

                                <span class="detail-value">
                                    Slot <?= (int) $payout['slot_number'] ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Recipient
                                </span>

                                <span class="detail-value">
                                    <?= htmlspecialchars($payout['recipient_name']) ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Scheduled Date
                                </span>

                                <span class="detail-value">
                                    <?= $scheduledDate->format("M d, Y - g:i A") ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Payout Amount
                                </span>

                                <span class="detail-value">
                                    ₱<?= number_format((float) $payout['payout_amount'], 2) ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Collected Contributions
                                </span>

                                <span class="detail-value">
                                    ₱<?= number_format((float) $payout['collected_amount'], 2) ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Contribution Progress
                                </span>

                                <span class="detail-value">
                                    <?= (int) $payout['paid_contributions'] ?>
                                    /
                                    <?= (int) $payout['total_contributions'] ?>
                                    Paid
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Cycle Frequency
                                </span>

                                <span class="detail-value">
                                    <?= htmlspecialchars($payout['frequency']) ?>
                                </span>

                            </div>

                        </div>

                    </div>

                    <div class="review-card">

                        <h2>Member Contributions</h2>

                        <?php if (empty($contributions)): ?>

                            <p>No contribution records found.</p>

                        <?php else: ?>

                            <div class="contribution-table-container">

                                <table class="contribution-table">

                                    <thead>

                                        <tr>
                                            <th>Member</th>
                                            <th>Contribution Amount</th>
                                            <th>Status</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php foreach ($contributions as $contribution): ?>

                                            <?php

                                            $contributionStatus = $contribution['contribution_status'];

                                            $statusClass = match ($contributionStatus) {
                                                'paid' => 'status-paid',
                                                'overdue' => 'status-overdue',
                                                default => 'status-pending'
                                            };

                                            ?>

                                            <tr>

                                                <td>
                                                    <?= htmlspecialchars($contribution['member_name']) ?>
                                                </td>

                                                <td>
                                                    ₱<?= number_format((float) $contribution['amount'], 2) ?>
                                                </td>

                                                <td>

                                                    <span class="contribution-status <?= $statusClass ?>">
                                                        <?= htmlspecialchars(ucfirst($contributionStatus)) ?>
                                                    </span>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="review-card">

                        <h2>Payout Confirmation</h2>

                        <div class="eligibility-message <?= $canConfirm ? 'eligibility-ready' : 'eligibility-blocked' ?>">

                            <?= htmlspecialchars($eligibilityMessage) ?>

                        </div>

                        <div class="action-buttons">

                            <a
                                href="payout-schedule.php"
                                class="back-btn"
                            >
                                Back to Schedule
                            </a>

                            <?php if ($canConfirm): ?>

                                <form
                                    action="confirm-payout.php"
                                    method="POST"
                                    onsubmit="return confirm('Are you sure you want to confirm the release of this payout?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['payout_csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="payout_id"
                                        value="<?= (int) $payout['payout_id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="confirm-btn"
                                    >
                                        Confirm Payout
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </main>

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
