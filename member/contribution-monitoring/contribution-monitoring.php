
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . "../../db.php";

// INITIALIZE VARIABLES

$accessDenied = false;
$hasGroup = true;
$account_type = '';
$group_id = 0;
$member_id = 0;

$cycle = null;
$slots = [];
$contributions = [];
$selectedSlot = null;

$paidCount = 0;
$pendingCount = 0;
$notPaidCount = 0;
$rejectedCount = 0;
$totalMembers = 0;

// CHECK ACCOUNT SESSION

if (isset($_SESSION['admin_id'])) {

    $group_id = (int) $_SESSION['admin_id'];
    $account_type = 'admin';

} elseif (isset($_SESSION['member_id'])) {

    $member_id = (int) $_SESSION['member_id'];
    $account_type = 'member';

    $memberStmt = $conn->prepare("
        SELECT group_id
        FROM member_log
        WHERE id = ?
        LIMIT 1
    ");

    $memberStmt->bind_param("i", $member_id);
    $memberStmt->execute();

    $member = $memberStmt->get_result()->fetch_assoc();
    $memberStmt->close();

    if (!$member || $member['group_id'] === null) {

        $hasGroup = false;

    } else {

        $group_id = (int) $member['group_id'];

    }

} else {

    header("Location: ../../homepage.php");
    exit;
}

// GET LATEST ACTIVE CYCLE

if ($hasGroup) {

    $cycleStmt = $conn->prepare("
        SELECT *
        FROM cycles
        WHERE group_id = ?
        AND archived_at IS NULL
        ORDER BY id DESC
        LIMIT 1
    ");

    $cycleStmt->bind_param("i", $group_id);
    $cycleStmt->execute();

    $cycle = $cycleStmt->get_result()->fetch_assoc();

    $cycleStmt->close();
}

// CHECK MEMBER ACCESS

if ($cycle) {

    $cycle_id = (int) $cycle['id'];

    if ($account_type === 'member') {

        $accessStmt = $conn->prepare("
            SELECT id
            FROM contribution
            WHERE cycle_id = ?
            AND member_id = ?
            LIMIT 1
        ");

        $accessStmt->bind_param(
            "ii",
            $cycle_id,
            $member_id
        );

        $accessStmt->execute();

        $membership = $accessStmt->get_result();

        if ($membership->num_rows === 0) {
            $accessDenied = true;
        }

        $accessStmt->close();
    }

    // GET CYCLE SLOTS

    if (!$accessDenied) {

        $slotStmt = $conn->prepare("
            SELECT
                id,
                slot_number,
                scheduled_date,
                member_id
            FROM cycle_slots
            WHERE cycle_id = ?
            ORDER BY slot_number ASC
        ");

        $slotStmt->bind_param("i", $cycle_id);
        $slotStmt->execute();

        $slotResult = $slotStmt->get_result();

        while ($row = $slotResult->fetch_assoc()) {
            $slots[] = $row;
        }

        $slotStmt->close();

        // SELECT SLOT

        if (!empty($slots)) {

            $requestedSlot = filter_var(
                $_GET['slot_id'] ?? $slots[0]['id'],
                FILTER_VALIDATE_INT
            );

            foreach ($slots as $slot) {

                if (
                    $requestedSlot &&
                    (int) $slot['id'] === (int) $requestedSlot
                ) {

                    $selectedSlot = $slot;
                    break;

                }
            }

            if (!$selectedSlot) {
                $selectedSlot = $slots[0];
            }

            $slot_id = (int) $selectedSlot['id'];

            // GET CONTRIBUTIONS AND LATEST PAYMENT

            $contributionStmt = $conn->prepare("
                SELECT
                    con.id AS contribution_id,
                    con.amount,
                    con.status AS contribution_status,
                    con.created_at,

                    m.id AS member_id,
                    m.fullname AS member_name,

                    p.id AS payment_id,
                    p.payment_method AS payment_method,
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

                ORDER BY m.fullname ASC
            ");

            $contributionStmt->bind_param(
                "ii",
                $cycle_id,
                $slot_id
            );

            $contributionStmt->execute();

            $contributionResult = $contributionStmt->get_result();

            while ($row = $contributionResult->fetch_assoc()) {

                $paymentStatus = $row['payment_status'];
                $contributionStatus = $row['contribution_status'];

                if (
                    $contributionStatus === 'paid' ||
                    $paymentStatus === 'approved'
                ) {

                    $row['display_status'] = 'Paid';
                    $paidCount++;

                } elseif ($paymentStatus === 'pending') {

                    $row['display_status'] = 'Pending';
                    $pendingCount++;

                } elseif ($paymentStatus === 'rejected') {

                    $row['display_status'] = 'Rejected';
                    $rejectedCount++;

                } else {

                    $row['display_status'] = 'Not Paid';
                    $notPaidCount++;

                }

                $contributions[] = $row;
            }

            $contributionStmt->close();

            $totalMembers = count($contributions);
        }
    }
}

// HTML ESCAPE FUNCTION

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
    <link rel="stylesheet" href="contribution-monitoring.css">

    <script src="../function.js" defer></script>

    <title>Contribution Monitoring</title>

    <style>

        @media (min-width: 426px) and (max-width: 768px) {

            .content {
                padding-left: 30px;
            }

        }

        @media (min-width: 769px) and (max-width: 2560px) {

            .content {
                padding-left: 260px;
            }

        }

    </style>

</head>

<body>

    <?php include '../navbar.php'; ?>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <button
                    class="menu-toggle-in"
                    onclick="toggleSidebar()"
                >
                    ☰
                </button>

                <?php include '../sidebar.php'; ?>

            </ul>

        </aside>

        <main class="content">

            <div class="container">

                <?php if (!$hasGroup): ?>

                    <div class="empty-state">

                        <div class="access-icon">
                            <span>👥</span>
                        </div>

                        <h2>No Group Joined</h2>

                        <p>
                            You haven't joined any paluwagan group yet.
                            Join a group to access contribution monitoring.
                        </p>

                        <br>

                        <a
                            href="../dashboard_mem.php"
                            class="back-button"
                        >
                            Back to Dashboard
                        </a>

                    </div>

<?php elseif ($accessDenied): ?>

    <div class="empty-state">

        <div class="access-icon">
            <span>👥</span>
        </div>

        <h2>Not Part of This Cycle</h2>

        <p>
            You are not currently part of this contribution cycle.
            Only members included in the cycle can view its contribution monitoring.
        </p>

        <br>

        <a
            href="../dashboard_mem.php"
            class="back-button"
        >
            Back to Dashboard
        </a>

    </div>
                <?php else: ?>

                    <div class="page-header">

                        <div>

                            <h1>Contribution Monitoring</h1>

                            <p>
                                Monitor the contribution status of your group members.
                            </p>

                        </div>

                    </div>

                    <?php if (!$cycle): ?>

                        <div class="empty-state">

                            <h2>No Active Cycle</h2>

                            <p>
                                Your group currently has no contribution cycle.
                            </p>

                        </div>

                    <?php elseif (empty($slots)): ?>

                        <div class="empty-state">

                            <h2>No Contribution Slots</h2>

                            <p>
                                No slots have been created for this cycle.
                            </p>

                        </div>

                    <?php else: ?>

                        <div class="cycle-info">

                            <h2>
                                <?= e($cycle['name']) ?>
                            </h2>

                            <p>
                                Contribution:

                                <strong>
                                    ₱<?= number_format(
                                        (float) $cycle['contribution_amount'],
                                        2
                                    ) ?>
                                </strong>
                            </p>

                        </div>

                        <div class="slot-selector">

                            <form method="GET" action="">

                                <label for="slotSelector">
                                    Select Contribution Slot
                                </label>

                                <select
                                    id="slotSelector"
                                    name="slot_id"
                                    onchange="this.form.submit()"
                                >

                                    <?php foreach ($slots as $slot): ?>

                                        <option
                                            value="<?= (int) $slot['id'] ?>"
                                            <?= (
                                                (int) $slot['id'] ===
                                                (int) $selectedSlot['id']
                                            ) ? 'selected' : '' ?>
                                        >
                                            Slot <?= (int) $slot['slot_number'] ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <noscript>
                                    <button type="submit">
                                        View Slot
                                    </button>
                                </noscript>

                            </form>

                        </div>

                        <div class="slot-details">

                            <h2>
                                Slot <?= (int) $selectedSlot['slot_number'] ?>
                            </h2>

                            <p>
                                Due Date:

                                <strong>
                                    <?= e(date(
                                        "F d, Y - g:i A",
                                        strtotime($selectedSlot['scheduled_date'])
                                    )) ?>
                                </strong>
                            </p>

                        </div>

                        <div class="summary-grid">

                            <div class="summary-card paid">

                                <span>Paid</span>

                                <h2><?= $paidCount ?></h2>

                            </div>

                            <div class="summary-card pending">

                                <span>Pending</span>

                                <h2><?= $pendingCount ?></h2>

                            </div>

                            <div class="summary-card unpaid">

                                <span>Not Paid</span>

                                <h2><?= $notPaidCount ?></h2>

                            </div>

                            <div class="summary-card rejected">

                                <span>Rejected</span>

                                <h2><?= $rejectedCount ?></h2>

                            </div>

                        </div>

                        <div class="table-section">

                            <div class="table-header">

                                <h2>Member Contributions</h2>

                                <span>
                                    <?= $totalMembers ?> Members
                                </span>

                            </div>

                            <div class="table-container">

                                <table>

                                    <thead>

                                        <tr>
                                            <th>#</th>
                                            <th>Member Name</th>
                                            <th>Amount</th>
                                            <th>Payment Method</th>
                                            <th>Payment Date</th>
                                            <th>Status</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php if (empty($contributions)): ?>

                                            <tr>

                                                <td colspan="6" class="empty-row">
                                                    No contribution records found.
                                                </td>

                                            </tr>

                                        <?php else: ?>

                                            <?php foreach (
                                                $contributions as $index => $contribution
                                            ): ?>

                                                <?php

                                                    $statusClass = strtolower(
                                                        str_replace(
                                                            ' ',
                                                            '-',
                                                            $contribution['display_status']
                                                        )
                                                    );

                                                ?>

                                                <tr>

                                                    <td>
                                                        <?= $index + 1 ?>
                                                    </td>

                                                    <td>
                                                        <?= e($contribution['member_name']) ?>
                                                    </td>

                                                    <td>
                                                        ₱<?= number_format(
                                                            (float) $contribution['amount'],
                                                            2
                                                        ) ?>
                                                    </td>

                                                    <td>

                                                        <?= !empty($contribution['payment_method'])
                                                            ? e(ucfirst($contribution['payment_method']))
                                                            : '—' ?>

                                                    </td>

                                                    <td>

                                                        <?= !empty($contribution['payment_date'])
                                                            ? e(date(
                                                                "M d, Y h:i A",
                                                                strtotime($contribution['payment_date'])
                                                            ))
                                                            : '—' ?>

                                                    </td>

                                                    <td>

                                                        <span class="status <?= e($statusClass) ?>">
                                                            <?= e($contribution['display_status']) ?>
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

                <?php endif; ?>

            </div>

        </main>

    </div>

</body>
</html>
