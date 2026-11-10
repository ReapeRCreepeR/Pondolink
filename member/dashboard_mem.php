
<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../includes/overdue-monitor.php';

if (!isset($_SESSION['member_id'])) {
    header("Location: ../homepage.php");
    exit;
}

date_default_timezone_set("Asia/Manila");

checkOverdueCycles($conn);

$member_id = (int) $_SESSION['member_id'];

// CREATE CSRF TOKEN

if (empty($_SESSION['notification_csrf_token'])) {
    $_SESSION['notification_csrf_token'] = bin2hex(random_bytes(32));
}

// GET ONE UNREAD NOTIFICATION

$notification = null;

$notificationStmt = $conn->prepare("
    SELECT id, title, message
    FROM notifications
    WHERE member_id = ?
    AND is_read = 0
    ORDER BY created_at ASC, id ASC
    LIMIT 1
");

$notificationStmt->bind_param("i", $member_id);
$notificationStmt->execute();

$notification = $notificationStmt->get_result()->fetch_assoc();

$notificationStmt->close();


// GET TOTAL MEMBERS IN THE SAME GROUP

$totalMembers = 0;

$memberStmt = $conn->prepare("
    SELECT COUNT(*) AS total_members
    FROM member_log
    WHERE group_id = (
        SELECT group_id
        FROM member_log
        WHERE id = ?
    )
");

$memberStmt->bind_param("i", $member_id);
$memberStmt->execute();

$memberRow = $memberStmt->get_result()->fetch_assoc();

$totalMembers = (int) ($memberRow['total_members'] ?? 0);

$memberStmt->close();


// GET ACTIVE CYCLES JOINED BY THIS MEMBER

$activeCycles = 0;

$activeStmt = $conn->prepare("
    SELECT COUNT(DISTINCT c.id) AS total
    FROM cycles c
    INNER JOIN contribution con
        ON con.cycle_id = c.id
    WHERE con.member_id = ?
    AND c.status = 'pending'
    AND c.archived_at IS NULL
");

$activeStmt->bind_param("i", $member_id);
$activeStmt->execute();

$activeRow = $activeStmt->get_result()->fetch_assoc();

$activeCycles = (int) ($activeRow['total'] ?? 0);

$activeStmt->close();


// GET TOTAL PAID CONTRIBUTIONS OF THIS MEMBER

$totalContributions = 0;

$contributionStmt = $conn->prepare("
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM contribution
    WHERE member_id = ?
    AND status = 'paid'
");

$contributionStmt->bind_param("i", $member_id);
$contributionStmt->execute();

$contributionRow = $contributionStmt->get_result()->fetch_assoc();

$totalContributions = (float) ($contributionRow['total'] ?? 0);

$contributionStmt->close();


// GET NEXT UNRELEASED PAYOUT ASSIGNED TO THIS MEMBER

$upcomingPayout = null;

$payoutStmt = $conn->prepare("
    SELECT
        p.amount,
        s.scheduled_date,
        c.name AS cycle_name,
        s.slot_number
    FROM payout p
    INNER JOIN cycle_slots s
        ON p.slot_id = s.id
        AND p.cycle_id = s.cycle_id
    INNER JOIN cycles c
        ON p.cycle_id = c.id
    WHERE p.recipient_id = ?
    AND p.status = 'pending'
    ORDER BY s.scheduled_date ASC, s.slot_number ASC
    LIMIT 1
");

$payoutStmt->bind_param("i", $member_id);
$payoutStmt->execute();

$upcomingPayout = $payoutStmt->get_result()->fetch_assoc();

$payoutStmt->close();


// GET OVERDUE CONTRIBUTIONS OF THIS MEMBER

$latePayments = 0;

$lateStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM contribution
    WHERE member_id = ?
    AND status = 'overdue'
");

$lateStmt->bind_param("i", $member_id);
$lateStmt->execute();

$lateRow = $lateStmt->get_result()->fetch_assoc();

$latePayments = (int) ($lateRow['total'] ?? 0);

$lateStmt->close();


// GET COMPLETED CYCLES JOINED BY THIS MEMBER

$completedCycles = 0;

$completedStmt = $conn->prepare("
    SELECT COUNT(DISTINCT c.id) AS total
    FROM cycles c
    INNER JOIN contribution con
        ON con.cycle_id = c.id
    WHERE con.member_id = ?
    AND c.status = 'finalized'
");

$completedStmt->bind_param("i", $member_id);
$completedStmt->execute();

$completedRow = $completedStmt->get_result()->fetch_assoc();

$completedCycles = (int) ($completedRow['total'] ?? 0);

$completedStmt->close();


// GET TOTAL PAYOUTS RECEIVED BY THIS MEMBER

$totalPayoutReceived = 0;

$receivedStmt = $conn->prepare("
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM payout
    WHERE recipient_id = ?
    AND status = 'released'
");

$receivedStmt->bind_param("i", $member_id);
$receivedStmt->execute();

$receivedRow = $receivedStmt->get_result()->fetch_assoc();

$totalPayoutReceived = (float) ($receivedRow['total'] ?? 0);

$receivedStmt->close();


// FORMAT UPCOMING PAYOUT DISPLAY

$upcomingPayoutDate = "No upcoming payout";
$upcomingPayoutAmount = null;

if ($upcomingPayout) {
    $upcomingPayoutDate = date(
        "M d, Y",
        strtotime($upcomingPayout['scheduled_date'])
    );

    $upcomingPayoutAmount = (float) $upcomingPayout['amount'];
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_mem.css">

    <script src="function.js" defer></script>

    <title>Member Dashboard</title>
</head>

<body>

    <div class="dashboard-container">

        <?php include 'navbar.php'; ?>

        <div class="main-wrapper">

            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>

                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>

                    <?php include 'sidebar.php'; ?>
                </ul>
            </aside>

            <main class="content">

                <span>
                    Name: <?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?>
                </span>


<section class="summary-cards">

    <div class="card">
        <h3>Total Members</h3>
        <p class="card-value">
            <strong><?= $totalMembers ?></strong>
        </p>
    </div>

    <div class="card">
        <h3>Active Cycles</h3>
        <p class="card-value">
            <strong><?= $activeCycles ?></strong>
        </p>
    </div>

    <div class="card">
        <h3>Total Contributions</h3>
        <p class="card-value">
            <strong>
                ₱<?= number_format($totalContributions, 2) ?>
            </strong>
        </p>
    </div>

    <div class="card">
        <h3>Upcoming Payout</h3>

        <p class="card-value">
            <?php if ($upcomingPayout): ?>

                <strong>
                    <?= htmlspecialchars($upcomingPayoutDate, ENT_QUOTES, 'UTF-8') ?>
                </strong>

                <br>

                <small>
                    ₱<?= number_format($upcomingPayoutAmount, 2) ?>
                </small>

            <?php else: ?>

                <strong>None</strong>

            <?php endif; ?>
        </p>
    </div>

    <div class="card">
        <h3>Late Payments</h3>
        <p class="card-value alert">
            <strong><?= $latePayments ?></strong>
        </p>
    </div>

    <div class="card">
        <h3>Completed Cycles</h3>
        <p class="card-value">
            <strong><?= $completedCycles ?></strong>
        </p>
    </div>

    <div class="card">
        <h3>Total Payout Received</h3>
        <p class="card-value">
            <strong>
                ₱<?= number_format($totalPayoutReceived, 2) ?>
            </strong>
        </p>
    </div>

</section>


            </main>
        </div>
    </div>

    <?php if ($notification): ?>

        <div class="payday-overlay">

            <div class="payday-popup">

                <div class="payday-icon">🎉</div>

                <h2>
                    <?= htmlspecialchars($notification['title'], ENT_QUOTES, 'UTF-8') ?>
                </h2>

                <p>
                    <?= htmlspecialchars($notification['message'], ENT_QUOTES, 'UTF-8') ?>
                </p>

                <form action="mark-notification-read.php" method="POST">

                    <input
                        type="hidden"
                        name="notification_id"
                        value="<?= (int) $notification['id'] ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['notification_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <button type="submit" class="payday-button">
                        Got it
                    </button>

                </form>

            </div>

        </div>

    <?php endif; ?>

</body>
</html>
