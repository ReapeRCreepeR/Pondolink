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

/* ------------------------------------------------------------------
 * HELPERS
 * ------------------------------------------------------------------ */

/** Escape output for HTML. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Run a prepared SELECT and return all rows. */
function dbFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        error_log('Dashboard query failed: ' . $conn->error);
        return [];
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/** Run a prepared SELECT and return the first row (or null). */
function dbFetchOne(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    return dbFetchAll($conn, $sql, $types, $params)[0] ?? null;
}

/** Work out the label / CSS class / badge for a reminder card. */
function getReminderState(array $r, DateTime $now): array
{
    $dueDate       = new DateTime($r['scheduled_date']);
    $paymentStatus = $r['payment_status'];

    // Status line (shown under the due date)
    if ((int) $r['is_paused'] === 1) {
        $status = ['Cycle Paused', 'paused'];
    } elseif ($paymentStatus === 'pending') {
        $status = ['Waiting for Admin Approval', 'pending'];
    } elseif ($paymentStatus === 'rejected') {
        $status = ['Payment Rejected - Resubmit', 'overdue'];
    } elseif ($r['status'] === 'overdue' || $dueDate < $now) {
        $status = ['Overdue - Payment Required', 'overdue'];
    } elseif ($dueDate->format('Y-m-d') === $now->format('Y-m-d')) {
        $status = ['Due Today', 'due-today'];
    } else {
        $status = ['Upcoming', 'upcoming'];
    }

    // Badge (top-right of the card) + message (bottom of the card)
    if ($paymentStatus === 'pending') {
        $badge   = ['PENDING PAYMENT', 'pending'];
        $message = ['pending-message', 'Your payment has been submitted and is waiting for administrator approval.'];
    } elseif ($paymentStatus === 'rejected') {
        $badge   = ['RESUBMIT PAYMENT', 'overdue'];
        $message = ['unpaid-message', 'Your payment was rejected. Please submit a new payment.'];
    } elseif ($r['status'] === 'overdue') {
        $badge   = ['LATE CONTRIBUTION', 'overdue'];
        $message = ['unpaid-message', 'You currently have an unpaid contribution.'];
    } else {
        $badge   = ['UNPAID', 'unpaid'];
        $message = ['unpaid-message', 'You currently have an unpaid contribution.'];
    }

    return [
        'dueDate'      => $dueDate,
        'statusText'   => $status[0],
        'statusClass'  => $status[1],
        'badgeText'    => $badge[0],
        'badgeClass'   => $badge[1],
        'messageClass' => $message[0],
        'messageText'  => $message[1],
    ];
}

/* ------------------------------------------------------------------
 * CSRF TOKEN
 * ------------------------------------------------------------------ */

if (empty($_SESSION['notification_csrf_token'])) {
    $_SESSION['notification_csrf_token'] = bin2hex(random_bytes(32));
}

/* ------------------------------------------------------------------
 * DATA
 * ------------------------------------------------------------------ */

// One unread notification (oldest first)
$notification = dbFetchOne($conn, "
    SELECT id, title, message
    FROM notifications
    WHERE member_id = ?
      AND is_read = 0
    ORDER BY created_at ASC, id ASC
    LIMIT 1
", "i", [$member_id]);

// Total members in the same group
$row = dbFetchOne($conn, "
    SELECT COUNT(*) AS total_members
    FROM member_log
    WHERE group_id = (SELECT group_id FROM member_log WHERE id = ?)
", "i", [$member_id]);
$totalMembers = (int) ($row['total_members'] ?? 0);

// Paid total + overdue count (single pass over contribution)
$row = dbFetchOne($conn, "
    SELECT
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount END), 0) AS total_paid,
        COALESCE(SUM(status = 'overdue'), 0)                        AS late_count
    FROM contribution
    WHERE member_id = ?
", "i", [$member_id]);
$totalContributions = (float) ($row['total_paid'] ?? 0);
$latePayments       = (int)   ($row['late_count'] ?? 0);

// Active + completed cycles joined by this member
$row = dbFetchOne($conn, "
    SELECT
        COUNT(DISTINCT CASE WHEN c.status = 'pending' AND c.archived_at IS NULL THEN c.id END) AS active_cycles,
        COUNT(DISTINCT CASE WHEN c.status = 'finalized' THEN c.id END)                         AS completed_cycles
    FROM cycles c
    INNER JOIN contribution con ON con.cycle_id = c.id
    WHERE con.member_id = ?
", "i", [$member_id]);
$activeCycles    = (int) ($row['active_cycles'] ?? 0);
$completedCycles = (int) ($row['completed_cycles'] ?? 0);

// Total payouts already released to this member
$row = dbFetchOne($conn, "
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM payout
    WHERE recipient_id = ?
      AND status = 'released'
", "i", [$member_id]);
$totalPayoutReceived = (float) ($row['total'] ?? 0);

// Next unreleased payout
$upcomingPayout = dbFetchOne($conn, "
    SELECT p.amount, s.scheduled_date, c.name AS cycle_name, s.slot_number
    FROM payout p
    INNER JOIN cycle_slots s ON p.slot_id = s.id AND p.cycle_id = s.cycle_id
    INNER JOIN cycles c      ON p.cycle_id = c.id
    WHERE p.recipient_id = ?
      AND p.status = 'pending'
    ORDER BY s.scheduled_date ASC, s.slot_number ASC
    LIMIT 1
", "i", [$member_id]);

$upcomingPayoutDate   = $upcomingPayout ? date("M d, Y", strtotime($upcomingPayout['scheduled_date'])) : null;
$upcomingPayoutAmount = $upcomingPayout ? (float) $upcomingPayout['amount'] : null;

// Current unpaid contribution reminders (current slot of each pending cycle)
$upcomingReminders = dbFetchAll($conn, "
    SELECT
        con.id AS contribution_id,
        con.amount,
        con.status,
        s.scheduled_date,
        s.slot_number,
        c.name AS cycle_name,
        c.is_paused,
        (
            SELECT p.status
            FROM payment p
            WHERE p.contribution_id = con.id
            ORDER BY p.id DESC
            LIMIT 1
        ) AS payment_status
    FROM contribution con
    INNER JOIN cycle_slots s
        ON con.cycle_id = s.cycle_id
       AND con.slot_id  = s.id
    INNER JOIN cycles c
        ON con.cycle_id = c.id
    INNER JOIN (
        SELECT p.cycle_id, MIN(s2.slot_number) AS current_slot
        FROM payout p
        INNER JOIN cycle_slots s2
            ON p.slot_id = s2.id
           AND p.cycle_id = s2.cycle_id
        WHERE p.status = 'pending'
        GROUP BY p.cycle_id
    ) current_slots
        ON current_slots.cycle_id = c.id
       AND current_slots.current_slot = s.slot_number
    WHERE con.member_id = ?
      AND con.status IN ('pending', 'overdue')
      AND c.status = 'pending'
      AND c.archived_at IS NULL
      AND NOT EXISTS (
          SELECT 1
          FROM payment approved_payment
          WHERE approved_payment.contribution_id = con.id
            AND approved_payment.status = 'approved'
      )
    ORDER BY s.scheduled_date ASC
", "i", [$member_id]);

$now = new DateTime();

// Summary cards, defined once and rendered in a loop below
$summaryCards = [
    ['Total Members',         (string) $totalMembers,                                '',      null],
    ['Active Cycles',         (string) $activeCycles,                                '',      null],
    ['Total Contributions',   '₱' . number_format($totalContributions, 2),           '',      null],
    ['Upcoming Payout',       $upcomingPayout ? $upcomingPayoutDate : 'None',        '',      $upcomingPayout ? '₱' . number_format($upcomingPayoutAmount, 2) : null],
    ['Late Payments',         (string) $latePayments,                                'alert', null],
    ['Completed Cycles',      (string) $completedCycles,                             '',      null],
    ['Total Payout Received', '₱' . number_format($totalPayoutReceived, 2),          '',      null],
];

$notification = dbFetchOne($conn, "
    SELECT id, title, message, type
    FROM notifications
    WHERE member_id = ?
      AND is_read = 0
    ORDER BY created_at ASC, id ASC
    LIMIT 1
", "i", [$member_id]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member Dashboard</title>

    <link rel="stylesheet" href="dashboard_mem.css">
    <script src="function.js" defer></script>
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

            <div class="nameDateMobile">
                <span>My ID: <?= e($member_id) ?></span>
                <span>Name: <?= e($fullname ?? '') ?></span>
            </div>

            <!-- SUMMARY CARDS -->
            <section class="summary-cards">
                <?php foreach ($summaryCards as [$title, $value, $extraClass, $subValue]): ?>
                    <div class="card">
                        <h3><?= e($title) ?></h3>
                        <p class="card-value <?= e($extraClass) ?>">
                            <strong><?= e($value) ?></strong>
                            <?php if ($subValue !== null): ?>
                                <br><small><?= e($subValue) ?></small>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </section>

            <!-- CONTRIBUTION REMINDERS -->
            <div class="card-reminder">

                <?php if ($upcomingReminders): ?>
                    <div class="reminder-list">

                        <?php foreach ($upcomingReminders as $reminder):
                            $state    = getReminderState($reminder, $now);
                            $isPaused = (int) $reminder['is_paused'] === 1;
                        ?>
                            <div class="reminder-card">

                                <div class="reminder-card-header">
                                    <h3><?= e($reminder['cycle_name']) ?></h3>
                                    <span class="payment-status <?= e($state['badgeClass']) ?>">
                                        <?= e($state['badgeText']) ?>
                                    </span>
                                </div>

                                <p class="slot-label">
                                    Contribution for Slot <?= (int) $reminder['slot_number'] ?>
                                </p>

                                <h2 class="reminder-amount">
                                    ₱<?= number_format((float) $reminder['amount'], 2) ?>
                                </h2>

                                <p class="reminder-date">
                                    <strong>Due:</strong>
                                    <?= e($state['dueDate']->format('M d, Y h:i A')) ?>
                                </p>

                                <?php if ($isPaused): ?>
                                    <div class="cycle-status paused">
                                        <strong>Cycle Status: Paused</strong>
                                        <p>
                                            Your cycle is temporarily paused while waiting for
                                            the administrator to take action. Please wait for
                                            the cycle to resume.
                                        </p>
                                        
                                    </div>
                                <?php else: ?>
                                    <span class="reminder-status <?= e($state['statusClass']) ?>">
                                        <?= e($state['statusText']) ?>
                                    </span>
                                    
                                <?php endif; ?>

                                <p class="<?= e($state['messageClass']) ?>">
                                    <?= e($state['messageText']) ?>
                                </p>
                                <br>
<a href="/OnlinePaluwaganSystem/member/contributions/my-contributions.php" class="contribution-btn">Go to Contribution</a>

                                

                            </div>
                        <?php endforeach; ?>

                    </div>
                <?php else: ?>
                    <div class="no-reminders">
                        <p>You have no unpaid contribution deadlines.</p>
                        
                    </div>
                <?php endif; ?>
            </div>

        </main>
    </div>
</div>


<!-- PAYDAY / NOTIFICATION POPUP -->
<?php if ($notification):
    $notifType = (string) ($notification['type'] ?? '');

    // Any type containing "reject" gets the red style; everything else is green
    $isRejected  = strpos($notifType, 'reject') !== false;
    $popupClass  = $isRejected ? 'rejected' : 'approved';
    $popupIcon   = match (true) {
        $isRejected              => '❌',
        $notifType === 'payday'  => '💰',
        default                  => '🎉',
    };
?>
    <div class="payday-overlay">
        <div class="payday-popup <?= e($popupClass) ?>">

            <div class="payday-icon"><?= $popupIcon ?></div>

            <h2><?= e($notification['title']) ?></h2>
            <p><?= e($notification['message']) ?></p>

            <form action="mark-notification-read.php" method="POST">
                <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['notification_csrf_token']) ?>">

                <button type="submit" class="payday-button">Got it</button>
            </form>

        </div>
    </div>
<?php endif; ?>
</body>
</html>