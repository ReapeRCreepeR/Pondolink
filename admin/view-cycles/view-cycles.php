
<?php
session_start();

require_once "../db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];


// FLASH MESSAGE
$message = $_SESSION['cycle_message'] ?? null;
$messageType = $_SESSION['cycle_message_type'] ?? 'success';

unset($_SESSION['cycle_message'], $_SESSION['cycle_message_type']);


// CHECK IF AN ACTIVE CYCLE EXISTS
$activeStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM cycles
    WHERE group_id = ?
    AND status != 'finalized'
    AND archived_at IS NULL
");

$activeStmt->bind_param("i", $group_id);
$activeStmt->execute();

$activeCount = (int) $activeStmt->get_result()->fetch_assoc()['total'];

$activeStmt->close();


// GET ALL NON-ARCHIVED CYCLES
$stmt = $conn->prepare("
    SELECT
        cycles.id,
        cycles.name,
        cycles.contribution_amount,
        cycles.frequency,
        cycles.start_date,
        cycles.total_payout,
        cycles.status,
        cycles.created_at,

        EXISTS (
            SELECT 1
            FROM payment p
            INNER JOIN contribution c
                ON c.id = p.contribution_id
            WHERE c.cycle_id = cycles.id
        ) AS has_payments,

        CASE
            WHEN cycles.status = 'finalized'
                OR cycles.archived_at IS NOT NULL
                OR EXISTS (
                    SELECT 1
                    FROM payment p
                    INNER JOIN contribution c
                        ON c.id = p.contribution_id
                    WHERE c.cycle_id = cycles.id
                )
                OR EXISTS (
                    SELECT 1
                    FROM contribution c
                    WHERE c.cycle_id = cycles.id
                    AND c.status = 'paid'
                )
                OR EXISTS (
                    SELECT 1
                    FROM payout p
                    WHERE p.cycle_id = cycles.id
                    AND p.status = 'released'
                )
            THEN 0
            ELSE 1
        END AS can_delete

    FROM cycles

    WHERE cycles.group_id = ?
    AND cycles.archived_at IS NULL

    ORDER BY cycles.id DESC
");
$stmt->bind_param("i", $group_id);
$stmt->execute();

$cyclesResult = $stmt->get_result();


// PREPARE SLOT QUERY
$slotStmt = $conn->prepare("
    SELECT cs.slot_number, cs.scheduled_date, ml.fullname
    FROM cycle_slots cs
    INNER JOIN member_log ml ON cs.member_id = ml.id
    WHERE cs.cycle_id = ?
    ORDER BY cs.slot_number ASC
");


// DATE FORMAT
function formatDate(string $date, string $frequency, bool $long = false): string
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

    <title>My Cycles | PondoLink</title>

    <style>
        .cycle-notice {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 15px 18px;
            margin: 20px 0;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-left: 4px solid #2563eb;
            border-radius: 8px;
            color: #1e3a8a;
        }

        .cycle-notice-icon {
            font-size: 20px;
            font-weight: bold;
        }

        .cycle-notice-content strong {
            display: block;
            margin-bottom: 5px;
        }

        .cycle-notice-content p {
            margin: 0;
            font-size: 14px;
            line-height: 1.5;
        }

        .cycle-notice.no-active {
            background: #f0fdf4;
            border-color: #bbf7d0;
            border-left-color: #16a34a;
            color: #166534;
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <!-- TOP NAVBAR -->
    <?php include '../navbar.php'; ?>


    <div class="main-wrapper">

        <!-- SIDEBAR -->
        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <button class="menu-toggle-in" onclick="toggleSidebar()">
                    ☰
                </button>

                <?php include '../sidebar.php'; ?>

            </ul>

        </aside>

        <button class="menu-toggle-out" onclick="toggleSidebar()">
            ☰
        </button>


        <!-- MAIN CONTENT -->
        <main class="content">

            <br>

            <div class="container">

                <div class="group-box group-pending">

                    <!-- PAGE TITLE -->
                    <div class="page-title">

                        <div>
                            <h1>My Cycles</h1>

                            <p>
                                View your organization's paluwagan cycles and payout schedules.
                            </p>
                        </div>

                    </div>


                    <!-- CYCLE NOTICE -->
                    <?php if ($activeCount > 0): ?>

                        <div class="cycle-notice">

                            <div class="cycle-notice-icon">!</div>

                            <div class="cycle-notice-content">

                                <strong>Active Cycle Notice</strong>

                                <p>
                                    You cannot create a new cycle while you still have an active cycle.
                                    Please complete and archive your current cycle before creating another one.
                                </p>

                            </div>

                        </div>

                    <?php else: ?>

                        <div class="cycle-notice no-active">

                            <div class="cycle-notice-icon">✓</div>

                            <div class="cycle-notice-content">

                                <strong>Ready for a New Cycle</strong>

                                <p>
                                    You currently have no active cycles.
                                    You may now create a new paluwagan cycle.
                                </p>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- CYCLE LIST -->
                    <?php if ($cyclesResult->num_rows > 0): ?>

                        <?php while ($cycle = $cyclesResult->fetch_assoc()): ?>

                            <div class="cycle-card">

                                <h2 class="cycle-name">
                                    <?= htmlspecialchars($cycle['name']) ?>
                                </h2>


                                <!-- CYCLE INFORMATION -->
                                <div class="cycle-info">

                                    <div class="info-box">

                                        <span class="info-label">
                                            Contribution
                                        </span>

                                        <span class="info-value">
                                            ₱<?= number_format($cycle['contribution_amount'], 2) ?>
                                        </span>

                                    </div>


                                    <div class="info-box">

                                        <span class="info-label">
                                            Frequency
                                        </span>

                                        <span class="info-value">
                                            <?= ucfirst(htmlspecialchars($cycle['frequency'])) ?>
                                        </span>

                                    </div>


                                    <div class="info-box">

                                        <span class="info-label">
                                            Start Date
                                        </span>

                                        <span class="info-value">
                                            <?= formatDate(
                                                $cycle['start_date'],
                                                $cycle['frequency'],
                                                true
                                            ) ?>
                                        </span>

                                    </div>


                                    <div class="info-box">

                                        <span class="info-label">
                                            Total Payout
                                        </span>

                                        <span class="info-value">
                                            ₱<?= number_format($cycle['total_payout'], 2) ?>
                                        </span>

                                    </div>


                                    <div class="info-box">

                                        <span class="info-label">
                                            Status
                                        </span>

                                        <span class="status">
                                            <?= htmlspecialchars($cycle['status']) ?>
                                        </span>

                                    </div>

                                </div>


                                <!-- PAYOUT SCHEDULE -->
                                <h3 class="schedule-title">
                                    Payout Schedule
                                </h3>


                                <?php
                                $cycleId = (int) $cycle['id'];

                                $slotStmt->bind_param("i", $cycleId);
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
                                                        <?= formatDate(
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


                                <!-- CYCLE ACTIONS -->
                                <div class="cycle-actions">

                                    <?php if (!(bool) $cycle['has_payments']): ?>

    <a
        href="edit-cycle.php?id=<?= (int) $cycle['id'] ?>"
        class="edit-cycle-btn"
    >
        Edit Cycle
    </a>

<?php else: ?>

    <button
        type="button"
        class="edit-cycle-btn"
        disabled
        title="A member has already submitted a payment."
    >
        Editing Locked
    </button>

<?php endif; ?>


                                  <?php if ((bool) $cycle['can_delete']): ?>

    <button
        type="button"
        class="delete-cycle-btn"
        onclick="showDeleteConfirmation(<?= (int) $cycle['id'] ?>)"
    >
        Delete Cycle
    </button>

<?php else: ?>

    <button
        type="button"
        class="delete-cycle-btn"
        disabled
        title="This cycle cannot be deleted because it has payment or payout activity."
    >
        Deletion Locked
    </button>

<?php endif; ?>

                                </div>

                            </div>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <div class="empty">

                            <h3>No cycles yet</h3>

                            <p>
                                You haven't created any paluwagan cycles yet.
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </div>


            <!-- DELETE CONFIRMATION -->
            <div class="delete-overlay" id="deleteOverlay">

                <div class="delete-dialog">

                    <div class="delete-icon">!</div>

                    <h3>Delete Cycle?</h3>

                    <p>
                        Are you sure you want to delete this cycle?
                        This action cannot be undone.
                    </p>

                    <div class="delete-actions">

                        <button
                            type="button"
                            class="cancel-delete-btn"
                            onclick="closeDeleteConfirmation()"
                        >
                            Cancel
                        </button>


                        <form action="delete-cycle.php" method="POST">

                            <input
                                type="hidden"
                                name="cycle_id"
                                id="deleteCycleId"
                            >

                            <button
                                type="submit"
                                class="confirm-delete-btn"
                            >
                                Yes, Delete
                            </button>

                        </form>

                    </div>

                </div>

            </div>

        </main>

    </div>

</div>


<!-- SUCCESS / ERROR TOAST -->
<?php if ($message): ?>

    <div
        class="success-toast"
        id="successToast"
        data-type="<?= htmlspecialchars($messageType) ?>"
    >

        <span class="success-icon">
            <?= $messageType === 'success' ? '✓' : '!' ?>
        </span>

        <span>
            <?= htmlspecialchars($message) ?>
        </span>

    </div>

<?php endif; ?>


<script>

// DELETE CONFIRMATION
const deleteOverlay = document.getElementById("deleteOverlay");
const deleteCycleId = document.getElementById("deleteCycleId");

function showDeleteConfirmation(cycleId) {

    deleteCycleId.value = cycleId;

    deleteOverlay.classList.add("show");

}

function closeDeleteConfirmation() {

    deleteOverlay.classList.remove("show");

}


// CLOSE WHEN CLICKING OUTSIDE
if (deleteOverlay) {

    deleteOverlay.addEventListener("click", function(event) {

        if (event.target === deleteOverlay) {
            closeDeleteConfirmation();
        }

    });

}


// SUCCESS / ERROR TOAST
const successToast = document.getElementById("successToast");

if (successToast) {

    successToast.classList.add("show");

    setTimeout(function() {

        successToast.classList.remove("show");
        successToast.classList.add("hide");

    }, 3000);

}

</script>

</body>
</html>

<?php
$slotStmt->close();
$stmt->close();
?>
