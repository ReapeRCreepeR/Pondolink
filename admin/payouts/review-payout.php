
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
$scheduledDate = null;

try {

    // Retrieve payout information and calculate required contributions.
    // Skipped contributions are excluded from all payout calculations.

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
            c.contribution_amount,

            s.slot_number,
            s.scheduled_date,
            s.member_id AS assigned_member_id,

            m.fullname AS recipient_name,

            cmp.status AS recipient_participation_status,

            COALESCE(cs.total_contributions, 0) AS total_contributions,
            COALESCE(cs.paid_contributions, 0) AS paid_contributions,
            COALESCE(cs.collected_amount, 0) AS collected_amount,
            COALESCE(cs.invalid_amount_count, 0) AS invalid_amount_count,

            (
                SELECT COUNT(*)
                FROM payout p2
                WHERE p2.cycle_id = p.cycle_id
                  AND p2.slot_id = p.slot_id
            ) AS payout_records_for_slot,

            (
                SELECT COUNT(*)
                FROM payout p3
                WHERE p3.cycle_id = p.cycle_id
                  AND p3.recipient_id = p.recipient_id
                  AND p3.status = 'released'
            ) AS released_payout_count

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

                SUM(
                    CASE
                        WHEN ct.status <> 'skipped' THEN 1
                        ELSE 0
                    END
                ) AS total_contributions,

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

                SUM(
                    CASE
                        WHEN ct.status <> 'skipped'
                         AND ct.amount <> c.contribution_amount
                        THEN 1
                        ELSE 0
                    END
                ) AS invalid_amount_count

            FROM contribution ct

            INNER JOIN cycles c
                ON c.id = ct.cycle_id

            GROUP BY ct.cycle_id, ct.slot_id

        ) cs
            ON cs.cycle_id = p.cycle_id
            AND cs.slot_id = p.slot_id

        WHERE p.id = ?
          AND c.group_id = ?

        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $payout_id, $group_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $payout = $result->fetch_assoc();

    $stmt->close();

    if (!$payout) {
        throw new Exception("Payout record not found or does not belong to this admin.");
    }

    // Retrieve individual contribution records for display.

    $contributionSql = "
        SELECT
            ct.id AS contribution_id,
            ct.member_id,
            ct.amount,
            ct.status AS contribution_status,
            COALESCE(ml.fullname, 'Unknown member') AS member_name

        FROM contribution ct

        LEFT JOIN member_log ml
            ON ml.id = ct.member_id

        WHERE ct.cycle_id = ?
          AND ct.slot_id = ?

        ORDER BY member_name ASC
    ";

    $stmt = $conn->prepare($contributionSql);

    $stmt->bind_param(
        "ii",
        $payout['cycle_id'],
        $payout['slot_id']
    );

    $stmt->execute();

    $result = $stmt->get_result();
    $contributions = $result->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

 
// Check whether an earlier payout is still unfinished.
// An earlier payout is finished only when the recipient confirms receipt.

$orderSql = "
    SELECT COUNT(*) AS earlier_pending

    FROM payout p

    INNER JOIN cycle_slots s
        ON s.id = p.slot_id
        AND s.cycle_id = p.cycle_id

    WHERE p.cycle_id = ?
      AND s.slot_number < ?
      AND (
          p.status = 'pending'
          OR (
              p.status = 'released'
              AND COALESCE(
                  p.recipient_confirmation_status,
                  'not_requested'
              ) <> 'confirmed'
          )
      )
";


    $stmt = $conn->prepare($orderSql);

    $stmt->bind_param(
        "ii",
        $payout['cycle_id'],
        $payout['slot_number']
    );

    $stmt->execute();

    $orderResult = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $earlierPending = (int) ($orderResult['earlier_pending'] ?? 0);

    // Convert monetary values to cents to avoid floating-point comparisons.

    $contributionAmountCents = (int) round(
        (float) $payout['contribution_amount'] * 100
    );

    $payoutAmountCents = (int) round(
        (float) $payout['payout_amount'] * 100
    );

    $collectedAmountCents = (int) round(
        (float) $payout['collected_amount'] * 100
    );

    $totalContributions = (int) $payout['total_contributions'];
    $paidContributions = (int) $payout['paid_contributions'];

    $invalidAmountCount = (int) $payout['invalid_amount_count'];

    $expectedPayoutCents =
        $contributionAmountCents * $totalContributions;

    $scheduledDate = new DateTimeImmutable(
        $payout['scheduled_date'],
        $timezone
    );

    // Check payout eligibility in a strict order.

    if ($payout['payout_status'] === 'released') {

        $eligibilityMessage = "This payout has already been released.";

    } elseif ((int) $payout['is_paused'] === 1) {

        $eligibilityMessage = "This cycle is currently paused.";

    } elseif ($payout['recipient_participation_status'] !== 'active') {

        $eligibilityMessage = "The payout recipient is suspended or has no active participation record.";

    } elseif ((int) $payout['assigned_member_id'] !== (int) $payout['recipient_id']) {

        $eligibilityMessage = "The payout recipient does not match the member assigned to this slot. Admin review is required.";

    } elseif ((int) $payout['payout_records_for_slot'] !== 1) {

        $eligibilityMessage = "This slot has duplicate or invalid payout records. Admin review is required.";

    } elseif ((int) $payout['released_payout_count'] > 0) {

        $eligibilityMessage = "This recipient has already received a payout in this cycle.";

    }elseif ($earlierPending > 0) {

    $eligibilityMessage = "An earlier payout must be released and confirmed by its recipient before this payout can proceed.";

    } elseif ($scheduledDate > $now) {

        $eligibilityMessage = "The scheduled payout date has not arrived yet.";

    } elseif ($totalContributions === 0) {

        $eligibilityMessage = "There are no required contributions for this payout slot.";

    } elseif ($paidContributions !== $totalContributions) {

        $eligibilityMessage = "Some required member contributions are still unpaid.";

    } elseif ($invalidAmountCount > 0) {

        $eligibilityMessage = "One or more required contributions have an incorrect amount. Admin review is required.";

    } elseif ($collectedAmountCents !== $expectedPayoutCents) {

        $eligibilityMessage = "The collected contribution amount does not match the expected payout amount.";

    } elseif ($payoutAmountCents !== $expectedPayoutCents) {

        $eligibilityMessage = "The payout record amount does not match the expected payout amount. Admin review is required.";

    } else {

        $canConfirm = true;
        $eligibilityMessage = "All payout requirements have been satisfied.";

    }

} catch (Throwable $error) {

    error_log("Review payout error: " . $error->getMessage());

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
                    <?= htmlspecialchars($_SESSION['admin_fullname'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?>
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

                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>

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
                                    <?= htmlspecialchars($payout['cycle_name'], ENT_QUOTES, 'UTF-8') ?>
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
                                    <?= htmlspecialchars($payout['recipient_name'], ENT_QUOTES, 'UTF-8') ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Scheduled Date
                                </span>

                                <span class="detail-value">
                                    <?= htmlspecialchars($scheduledDate->format("M d, Y - g:i A"), ENT_QUOTES, 'UTF-8') ?>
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
                                    Expected Payout
                                </span>

                                <span class="detail-value">
                                    ₱<?= number_format($expectedPayoutCents / 100, 2) ?>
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
                                    <?= $paidContributions ?>
                                    /
                                    <?= $totalContributions ?>
                                    Required Contributions Paid
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Cycle Frequency
                                </span>

                                <span class="detail-value">
                                    <?= htmlspecialchars($payout['frequency'], ENT_QUOTES, 'UTF-8') ?>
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
                                                'skipped' => 'status-skipped',
                                                default => 'status-pending'
                                            };

                                            ?>

                                            <tr>

                                                <td>
                                                    <?= htmlspecialchars($contribution['member_name'], ENT_QUOTES, 'UTF-8') ?>
                                                </td>

                                                <td>
                                                    ₱<?= number_format((float) $contribution['amount'], 2) ?>
                                                </td>

                                                <td>

                                                    <span class="contribution-status <?= $statusClass ?>">
                                                        <?= htmlspecialchars(ucfirst($contributionStatus), ENT_QUOTES, 'UTF-8') ?>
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

                            <?= htmlspecialchars($eligibilityMessage, ENT_QUOTES, 'UTF-8') ?>

                        </div>

                        <div class="action-buttons">

                            <a
                                href="../payout-schedule.php"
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
                                        value="<?= htmlspecialchars($_SESSION['payout_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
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
