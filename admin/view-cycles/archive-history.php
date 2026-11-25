
<?php
session_start();

require_once "../db.php";

if (empty($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];

// Get archived cycles
$stmt = $conn->prepare("
    SELECT id, name, contribution_amount, frequency,
           start_date, total_payout, status, archived_at
    FROM cycles
    WHERE group_id = ?
    AND archived_at IS NOT NULL
    ORDER BY archived_at DESC
");

$stmt->bind_param("i", $group_id);
$stmt->execute();

$cyclesResult = $stmt->get_result();

// Prepare slot query
$slotStmt = $conn->prepare("
    SELECT cs.slot_number, cs.scheduled_date, ml.fullname
    FROM cycle_slots cs
    INNER JOIN member_log ml ON cs.member_id = ml.id
    WHERE cs.cycle_id = ?
    ORDER BY cs.slot_number ASC
");

function formatArchiveDate($date, $frequency, $long = false)
{
    $withTime = ($frequency === '5_minutes');

    if ($long) {
        return date(
            $withTime ? "F j, Y g:i A" : "F j, Y",
            strtotime($date)
        );
    }

    return date(
        $withTime ? "M j, Y g:i A" : "M j, Y",
        strtotime($date)
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="view-cycles.css">
    <link rel="stylesheet" href="../dashboard_adm.css">

    <title>Archive History</title>
</head>

<body>

<div class="dashboard-container">

    <?php include '../navbar.php'; ?>

    <div class="main-wrapper">

        <aside class="sidebar">
            <ul class="menu">
                <br><br><br>
                <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                <?php include '../sidebar.php'; ?>
            </ul>
        </aside>

        <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>

        <main class="content">

            <br>

            <div class="container">

                <div class="group-box group-pending">

                    <div class="page-title">

                        <div>
                            <h1>Archive History</h1>
                            <p>Review your organization's previously completed cycles.</p>
                        </div>

        
                    </div>

                    <?php if ($cyclesResult->num_rows > 0): ?>

                        <?php while ($cycle = $cyclesResult->fetch_assoc()): ?>

                            <div class="cycle-card">

                                <h2 class="cycle-name">
                                    <?= htmlspecialchars($cycle['name']) ?>
                                </h2>

                                <div class="cycle-info">

                                    <div class="info-box">
                                        <span class="info-label">Contribution</span>
                                        <span class="info-value">
                                            ₱<?= number_format($cycle['contribution_amount'], 2) ?>
                                        </span>
                                    </div>

                                    <div class="info-box">
                                        <span class="info-label">Frequency</span>
                                        <span class="info-value">
                                            <?= htmlspecialchars(ucfirst($cycle['frequency'])) ?>
                                        </span>
                                    </div>

                                    <div class="info-box">
                                        <span class="info-label">Start Date</span>
                                        <span class="info-value">
                                            <?= formatArchiveDate(
                                                $cycle['start_date'],
                                                $cycle['frequency'],
                                                true
                                            ) ?>
                                        </span>
                                    </div>

                                    <div class="info-box">
                                        <span class="info-label">Total Payout</span>
                                        <span class="info-value">
                                            ₱<?= number_format($cycle['total_payout'], 2) ?>
                                        </span>
                                    </div>

                                    <div class="info-box">
                                        <span class="info-label">Status</span>
                                        <span class="status">
                                            <?= htmlspecialchars($cycle['status']) ?>
                                        </span>
                                    </div>

                                    <div class="info-box">
                                        <span class="info-label">Archived At</span>
                                        <span class="info-value">
                                            <?= date(
                                                "M j, Y g:i A",
                                                strtotime($cycle['archived_at'])
                                            ) ?>
                                        </span>
                                    </div>

                                </div>

                                <h3 class="schedule-title">Payout Schedule</h3>

                                <?php
                                $slotStmt->bind_param("i", $cycle['id']);
                                $slotStmt->execute();
                                $slotsResult = $slotStmt->get_result();
                                ?>

                                <?php if ($slotsResult->num_rows > 0): ?>

                                    <table class="schedule-table">

                                        <thead>
                                            <tr>
                                                <th>Slot</th>
                                                <th>Member</th>
                                                <th>Payout Date</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php while ($slot = $slotsResult->fetch_assoc()): ?>

                                                <tr>
                                                    <td>
                                                        <?= (int) $slot['slot_number'] ?>
                                                    </td>

                                                    <td>
                                                        <?= htmlspecialchars($slot['fullname']) ?>
                                                    </td>

                                                    <td>
                                                        <?= formatArchiveDate(
                                                            $slot['scheduled_date'],
                                                            $cycle['frequency']
                                                        ) ?>
                                                    </td>
                                                </tr>

                                            <?php endwhile; ?>

                                        </tbody>

                                    </table>

                                <?php else: ?>

                                    <p>No payout schedule found.</p>

                                <?php endif; ?>

                                <div class="cycle-actions">
                                    <span class="status">
                                        Archived Cycle
                                    </span>
                                </div>

                            </div>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <div class="empty">
                            <h3>No Archived Cycles</h3>
                            <p>Your archived cycles will appear here.</p>
                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </main>

    </div>

</div>

</body>
</html>

<?php
$slotStmt->close();
$stmt->close();
?>
