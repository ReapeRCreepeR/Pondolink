
<?php
require_once __DIR__ . "../../db.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../homepage.php");
    exit;
}

$admin_id = (int) $_SESSION['admin_id'];

$cycle = null;
$slots = [];
$contributions = [];
$selectedSlot = null;
$totalCollected = 0;
$totalPending = 0;
$totalMembers = 0;
$paidCount = 0;
$pendingCount = 0;
$rejectedCount = 0;
$notPaidCount = 0;
$errorMessage = "";

$stmt = $conn->prepare("
    SELECT *
    FROM cycles
    WHERE group_id = ?
      AND status = 'pending'
      AND archived_at IS NULL
    ORDER BY id DESC
    LIMIT 1
");

$stmt->bind_param("i", $admin_id);
$stmt->execute();

$cycleResult = $stmt->get_result();
$cycle = $cycleResult->fetch_assoc();
$stmt->close();

if ($cycle) {

    $cycle_id = (int) $cycle['id'];

    $stmt = $conn->prepare("
        SELECT id, slot_number, scheduled_date, member_id
        FROM cycle_slots
        WHERE cycle_id = ?
        ORDER BY slot_number ASC
    ");

    $stmt->bind_param("i", $cycle_id);
    $stmt->execute();

    $slotResult = $stmt->get_result();

    while ($row = $slotResult->fetch_assoc()) {
        $slots[] = $row;
    }

    $stmt->close();

// CHECK IF ADMIN MANUALLY SELECTED A SLOT
$requestedSlot = isset($_GET['slot_id'])
    ? (int) $_GET['slot_id']
    : 0;

foreach ($slots as $slot) {
    if ((int) $slot['id'] === $requestedSlot) {
        $selectedSlot = $slot;
        break;
    }
}


// AUTOMATICALLY SELECT THE CURRENT UNRELEASED SLOT
if (!$selectedSlot) {

    $currentSlotStmt = $conn->prepare("
        SELECT
            cs.id,
            cs.slot_number,
            cs.scheduled_date,
            cs.member_id
        FROM cycle_slots cs
        WHERE cs.cycle_id = ?
          AND NOT EXISTS (
              SELECT 1
              FROM payout p
              WHERE p.cycle_id = cs.cycle_id
                AND p.slot_id = cs.id
                AND p.status = 'released'
          )
        ORDER BY cs.slot_number ASC
        LIMIT 1
    ");

    $currentSlotStmt->bind_param("i", $cycle_id);
    $currentSlotStmt->execute();

    $currentSlot = $currentSlotStmt
        ->get_result()
        ->fetch_assoc();

    if ($currentSlot) {
        $selectedSlot = $currentSlot;
    }

    $currentSlotStmt->close();
}
    if ($selectedSlot) {

        $slot_id = (int) $selectedSlot['id'];

        $stmt = $conn->prepare("
            SELECT
                con.id AS contribution_id,
                con.amount,
                con.status AS contribution_status,
                con.created_at,
                m.id AS member_id,
                m.fullname AS member_name,
                p.id AS payment_id,
                p.payment_method,
                p.payment_date,
                p.status AS payment_status
            FROM contribution con
            INNER JOIN member_log m
                ON con.member_id = m.id
            LEFT JOIN payment p
                ON p.id = (
                    SELECT MAX(p2.id)
                    FROM payment p2
                    WHERE p2.contribution_id = con.id
                )
            WHERE con.cycle_id = ?
              AND con.slot_id = ?
              AND m.group_id = ?
            ORDER BY m.fullname ASC
        ");

        $stmt->bind_param("iii", $cycle_id, $slot_id, $admin_id);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $contributionStatus = strtolower($row['contribution_status'] ?? '');
            $paymentStatus = strtolower($row['payment_status'] ?? '');

            if ($contributionStatus === 'paid' || $paymentStatus === 'approved') {
                $row['display_status'] = 'Paid';
                $totalCollected += (float) $row['amount'];
                $paidCount++;
            } elseif ($paymentStatus === 'pending') {
                $row['display_status'] = 'Pending';
                $pendingCount++;
                $totalPending += (float) $row['amount'];
            } elseif ($paymentStatus === 'rejected') {
                $row['display_status'] = 'Rejected';
                $rejectedCount++;
                $totalPending += (float) $row['amount'];
            } else {
                $row['display_status'] = 'Not Paid';
                $notPaidCount++;
                $totalPending += (float) $row['amount'];
            }

            $contributions[] = $row;
        }

        $stmt->close();

        $totalMembers = count($contributions);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_adm.css">
    <link rel="stylesheet" href="contribution-monitoring.css">

    <title>Document</title>
</head>
<body>


    <?php include '../navbar.php'; ?>


        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include '../sidebar.php'; ?>
                </ul>
            </aside>
    <button
        class="menu-toggle-out"
        type="button"
        onclick="toggleSidebar()"
    >
        ☰
    </button>
            <!-- MAIN CONTENT -->
            <main class="content">
 

    
<div class="container">

        <div class="page-header">
            <div>
                <h1>Contribution Monitoring</h1>
                <p>Monitor member contributions and payment progress.</p>
            </div>
        </div>

        <?php if (!$cycle): ?>

            <div class="empty-state">
                <h2>No Active Cycle</h2>
                <p>You currently have no cycle to monitor.</p>
            </div>

        <?php elseif (empty($slots)): ?>
            <?php elseif (!$selectedSlot): ?>

    <div class="empty-state">
        <h2>All Payouts Released</h2>
        <p>All payout slots in this cycle have already been released.</p>
    </div>

            <div class="empty-state">
                <h2>No Payout Slots</h2>
                <p>No payout slots were found for this cycle.</p>
            </div>

        <?php else: ?>

            <div class="cycle-information">
                <div>
                    <span>Cycle Name</span>
                    <h3><?= htmlspecialchars($cycle['name']) ?></h3>
                </div>

                <div>
                    <span>Contribution Amount</span>
                    <h3>₱<?= number_format((float) $cycle['contribution_amount'], 2) ?></h3>
                </div>

                <div>
                    <span>Total Members</span>
                    <h3><?= $totalMembers ?></h3>
                </div>
            </div>

            <div class="slot-section">

                <div class="slot-heading">
                    <div>
                        <h2>Payout Slot Contributions</h2>
                        <p>Select a slot to view its contribution records.</p>
                    </div>
<select id="slotSelector" onchange="changeSlot(this.value)">
    <?php foreach ($slots as $slot): ?>
        <option
            value="<?= (int) $slot['id'] ?>"
            <?= ((int) $selectedSlot['id'] === (int) $slot['id']) ? 'selected' : '' ?>
        >
            Slot <?= (int) $slot['slot_number'] ?>
        </option>
    <?php endforeach; ?>
</select>
                </div>

                <div class="slot-details">
                    <div>
                        <span>Selected Slot</span>
                        <strong>Slot <?= (int) $selectedSlot['slot_number'] ?></strong>
                    </div>

                    <div>
                        <span>Scheduled Payout Date</span>
                        <strong>
                            <?= htmlspecialchars(
                                date('F d, Y', strtotime($selectedSlot['scheduled_date']))
                            ) ?>
                        </strong>
                    </div>
                </div>

            </div>

            <div class="summary-grid">

                <div class="summary-card collected">
                    <span>Total Collected</span>
                    <h2>₱<?= number_format($totalCollected, 2) ?></h2>
                    <small><?= $paidCount ?> paid</small>
                </div>

                <div class="summary-card pending">
                    <span>Pending Contributions</span>
                    <h2>₱<?= number_format($totalPending, 2) ?></h2>
                    <small><?= $pendingCount ?> pending payment submissions</small>
                </div>

                <div class="summary-card rejected">
                    <span>Rejected Payments</span>
                    <h2><?= $rejectedCount ?></h2>
                    <small>Requires member action</small>
                </div>

                <div class="summary-card unpaid">
                    <span>Not Paid</span>
                    <h2><?= $notPaidCount ?></h2>
                    <small>Awaiting payment submission</small>
                </div>

            </div>

            <div class="table-section">

                <div class="table-heading">
                    <div>
                        <h2>Member Contributions</h2>
                        <p>Payment records for the selected slot.</p>
                    </div>
                </div>

                <div class="table-container">

                    <table>
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Amount</th>
                                <th>Payment Method</th>
                                <th>Payment Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($contributions)): ?>

                                <tr>
                                    <td colspan="5" class="no-data">
                                        No contribution records found for this slot.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($contributions as $contribution): ?>

                                    <tr>
                                        <td>
                                            <strong>
                                                <?= htmlspecialchars($contribution['member_name']) ?>
                                            </strong>
                                        </td>

                                        <td>
                                            ₱<?= number_format((float) $contribution['amount'], 2) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $contribution['payment_method'] ?: '—'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= !empty($contribution['payment_date'])
                                                ? htmlspecialchars(date(
                                                    'M d, Y h:i A',
                                                    strtotime($contribution['payment_date'])
                                                ))
                                                : '—' ?>
                                        </td>

                                        <td>
                                            <span class="status <?= strtolower(str_replace(' ', '-', $contribution['display_status'])) ?>">
                                                <?= htmlspecialchars($contribution['display_status']) ?>
                                            </span>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>
                    </table>

                </div>

            </div>

        <?php endif; ?>

    </div>
</div>
</main>

<script>
    function toggleSidebar() {
        document.querySelector('.sidebar')?.classList.toggle('active');
    }

    const currentDate = new Date().toDateString();

    const date1 = document.getElementById('currentDate1');
    const date2 = document.getElementById('currentDate2');

    if (date1) {
        date1.textContent = currentDate;
    }

    if (date2) {
        date2.textContent = currentDate;
    }

    function changeSlot(slotId) {
        window.location.href = "?slot_id=" + encodeURIComponent(slotId);
    }
</script>
    
</body>
</html>