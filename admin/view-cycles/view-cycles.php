<?php

session_start();

require_once "../db.php";

// Make sure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];


// Get all cycles belonging to this organization
$stmt = $conn->prepare("
    SELECT
        id,
        name,
        contribution_amount,
        frequency,
        start_date,
        total_payout,
        status,
        created_at
    FROM cycles
    WHERE group_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $group_id);
$stmt->execute();

$cyclesResult = $stmt->get_result();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <link rel="stylesheet" href="view-cycles.css">
    <link rel="stylesheet" href="../dashboard_adm.css">

    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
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
            
            <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


            <!-- MAIN CONTENT -->
            <main class="content">
                <br>


<div class="container">

<div class="group-box group-pending">
    



    <div class="page-title">

        <h1>My Cycles</h1>

        
        <p>
            View your organization's paluwagan cycles and payout schedules.
        </p>

    </div>


    <?php if ($cyclesResult->num_rows > 0): ?>


        <?php while ($cycle = $cyclesResult->fetch_assoc()): ?>


            <div class="cycle-card">


                <!-- CYCLE NAME -->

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

                            ₱<?= number_format(
                                $cycle['contribution_amount'],
                                2
                            ) ?>

                        </span>

                    </div>


                    <div class="info-box">

                        <span class="info-label">
                            Frequency
                        </span>

                        <span class="info-value">

                            <?= ucfirst(
                                htmlspecialchars(
                                    $cycle['frequency']
                                )
                            ) ?>

                        </span>

                    </div>


                    <div class="info-box">

                        <span class="info-label">
                            Start Date
                        </span>

                        <span class="info-value">
                            <?php if ($cycle['frequency'] === '5_minutes'): ?>

                                    <?= date(
                                        "F j, Y g:i A",
                                        strtotime($cycle['start_date'])
                                    ) ?>

                                <?php else: ?>

                                    <?= date(
                                        "F j, Y",
                                        strtotime($cycle['start_date'])
                                    ) ?>

                                <?php endif; ?>

                        </span>

                    </div>


                    <div class="info-box">

                        <span class="info-label">
                            Total Payout
                        </span>

                        <span class="info-value">

                            ₱<?= number_format(
                                $cycle['total_payout'],
                                2
                            ) ?>

                        </span>

                    </div>


                    <div class="info-box">

                        <span class="info-label">
                            Status
                        </span>

                        <span class="status">

                            <?= htmlspecialchars(
                                $cycle['status']
                            ) ?>

                        </span>

                    </div>


                </div>


                <!-- PAYOUT SCHEDULE -->

                <h3 class="schedule-title">
                    Payout Schedule
                </h3>


                <?php

                $slotStmt = $conn->prepare("
                    SELECT
                        cs.slot_number,
                        cs.scheduled_date,
                        ml.fullname
                    FROM cycle_slots cs

                    INNER JOIN member_log ml
                        ON cs.member_id = ml.id

                    WHERE cs.cycle_id = ?

                    ORDER BY cs.slot_number ASC
                ");

                $slotStmt->bind_param(
                    "i",
                    $cycle['id']
                );

                $slotStmt->execute();

                $slotsResult =
                    $slotStmt->get_result();

                ?>


                <?php if ($slotsResult->num_rows > 0): ?>


                    <table class="schedule-table">

                        <thead>

                            <tr>

                                <th>
                                    Slot
                                </th>

                                <th>
                                    Member
                                </th>

                                <th>
                                    Payout Date
                                </th>

                            </tr>

                        </thead>


                        <tbody>


                            <?php while (
                                $slot = $slotsResult->fetch_assoc()
                            ): ?>


                                <tr>

                                    <td>

                                        <?= (int) $slot['slot_number'] ?>

                                    </td>


                                    <td>

                                        <?= htmlspecialchars(
                                            $slot['fullname']
                                        ) ?>

                                    </td>


                                    <td>
                                        <?php if ($cycle['frequency'] === '5_minutes'): ?>

                                                <?= date(
                                                    "M j, Y g:i A",
                                                    strtotime($slot['scheduled_date'])
                                                ) ?>

                                            <?php else: ?>

                                                <?= date(
                                                    "M j, Y",
                                                    strtotime($slot['scheduled_date'])
                                                ) ?>

                                            <?php endif; ?>

                                    </td>

                                </tr>


                            <?php endwhile; ?>


                        </tbody>

                    </table>


                <?php else: ?>


                    <p>
                        No payout schedule found.
                    </p>


                <?php endif; ?>

                        <?php

                        $slotStmt->close();

                        ?>

                        <div class="cycle-actions">

                            <a
                                href="edit-cycle.php?id=<?= (int) $cycle['id'] ?>"
                                class="edit-cycle-btn"
                            >
                                Edit Cycle
                            </a>

                        </div>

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

</div>
            </main>


<script>
    document.addEventListener("DOMContentLoaded", function () {
        var toast = document.getElementById("toast");
        if (toast) {
            setTimeout(function () {
                toast.style.display = "none";
            }, 3000);
        }
    });
</script>


     
</body>
</html>

<?php

$stmt->close();

$conn->close();

?>