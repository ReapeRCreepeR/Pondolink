<?php

date_default_timezone_set('Asia/Manila');

session_start();

require_once "../db.php";


/*
=====================================
CHECK ADMIN LOGIN
=====================================
*/

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];


/*
=====================================
GET CYCLE ID
=====================================
*/

$cycle_id = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;


if ($cycle_id <= 0) {
    die("Invalid cycle ID.");
}


/*
=====================================
GET CYCLE
=====================================
*/

$stmt = $conn->prepare("
    SELECT
        id,
        name,
        contribution_amount,
        frequency,
        start_date,
        total_payout,
        status
    FROM cycles
    WHERE id = ?
    AND group_id = ?
");

$stmt->bind_param(
    "ii",
    $cycle_id,
    $group_id
);

$stmt->execute();

$result = $stmt->get_result();

$cycle = $result->fetch_assoc();

$stmt->close();


/*
=====================================
CHECK IF CYCLE EXISTS
=====================================
*/

if (!$cycle) {
    die("Cycle not found or you do not have permission to edit it.");
}


/*
=====================================
CHECK IF CYCLE HAS STARTED
=====================================
*/

$cycleStarted =
    strtotime($cycle['start_date']) <= time();


/*
=====================================
GET CYCLE SLOTS
=====================================
*/

$slotStmt = $conn->prepare("
    SELECT
        cs.id,
        cs.slot_number,
        cs.member_id,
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
    $cycle_id
);

$slotStmt->execute();

$slotsResult =
    $slotStmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <link
        rel="stylesheet"
        href="edit-cycle.css"
    >

    <link
        rel="stylesheet"
        href="../dashboard_adm.css"
    >

    <title>Edit Cycle</title>

</head>


<body>

<div class="dashboard-container">

    <?php include '../navbar.php'; ?>


    <div class="main-wrapper">


        <!-- SIDEBAR -->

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


        <button
            class="menu-toggle-out"
            onclick="toggleSidebar()"
        >
            ☰
        </button>


        <!-- MAIN CONTENT -->

        <main class="content">

            <div class="container">

                <div class="group-box group-pending">


                    <div class="page-title">

                        <h1>Edit Cycle</h1>

                        <p>
                            Modify your existing paluwagan cycle.
                        </p>

                    </div>


                    <?php if ($cycleStarted): ?>

                        <div class="cycle-locked-message">

                            <strong>Cycle Started</strong>

                            <p>
                                This cycle has already started.
                                Only the cycle name can be edited.
                            </p>

                        </div>

                    <?php else: ?>

                        <div class="cycle-editable-message">

                            <strong>Cycle Not Started</strong>

                            <p>
                                Cycle settings can still be edited
                                before the cycle starts.
                            </p>

                        </div>

                    <?php endif; ?>


                    <!-- CYCLE FORM -->

                    <form
                        id="editCycleForm"
                        method="POST"
                        action="update-cycle.php"
                    >

                        <input
                            type="hidden"
                            name="cycle_id"
                            value="<?= (int) $cycle['id'] ?>"
                        >


                        <!-- CYCLE NAME -->

                        <div class="form-group">

                            <label for="cycle_name">
                                Cycle Name
                            </label>

                            <input
                                type="text"
                                id="cycle_name"
                                name="cycle_name"
                                value="<?= htmlspecialchars($cycle['name']) ?>"
                            >

                        </div>


                        <!-- DEPOSIT -->

                        <div class="form-group">

                            <label for="deposit">
                                Deposit (Hulog)
                            </label>

                            <input
                                type="number"
                                id="deposit"
                                name="deposit"
                                min="1"
                                max="5000"
                                step="1"
                                value="<?= (int) $cycle['contribution_amount'] ?>"
                                <?= $cycleStarted ? 'readonly' : '' ?>
                            >

                            <?php if ($cycleStarted): ?>

                                <small class="locked-message">

                                    This field is locked because
                                    the cycle has already started.

                                </small>

                            <?php endif; ?>

                        </div>


                        <!-- FREQUENCY -->

                        <div class="form-group">

                            <label for="schedule_type">
                                Schedule Type
                            </label>

                            <select
                                id="schedule_type"
                                name="schedule_type"
                                <?= $cycleStarted ? 'disabled' : '' ?>
                            >

                                <option
                                    value="weekly"
                                    <?= $cycle['frequency'] === 'weekly'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    Weekly
                                </option>


                                <option
                                    value="monthly"
                                    <?= $cycle['frequency'] === 'monthly'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    Monthly
                                </option>


                                <option
                                    value="custom"
                                    <?= $cycle['frequency'] === 'custom'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    Custom
                                </option>


                                <option
                                    value="5_minutes"
                                    <?= $cycle['frequency'] === '5_minutes'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    5 Minutes (Testing)
                                </option>

                            </select>


                            <?php if ($cycleStarted): ?>

                                <small class="locked-message">

                                    Schedule type is locked because
                                    the cycle has already started.

                                </small>

                            <?php endif; ?>

                        </div>


                        <!-- START DATE -->

                        <div class="form-group">

                            <label>
                                Cycle Start
                            </label>

                            <input
                                type="text"
                                class="readonly-box"
                                value="<?= htmlspecialchars($cycle['start_date']) ?>"
                                readonly
                            >

                            <small class="locked-message">

                                Cycle start date cannot be changed
                                from this page.

                            </small>

                        </div>


                        <!-- CURRENT SLOTS -->

                        <div class="schedule-section">

                            <h2>
                                Current Payout Schedule
                            </h2>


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
                                    $slot =
                                    $slotsResult->fetch_assoc()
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

                                            <?php if (
                                                $cycle['frequency']
                                                === '5_minutes'
                                            ): ?>

                                                <?= date(
                                                    "M j, Y g:i A",
                                                    strtotime(
                                                        $slot['scheduled_date']
                                                    )
                                                ) ?>

                                            <?php else: ?>

                                                <?= date(
                                                    "M j, Y",
                                                    strtotime(
                                                        $slot['scheduled_date']
                                                    )
                                                ) ?>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                                </tbody>

                            </table>

                        </div>


                        <!-- BUTTONS -->

                        <div class="action-buttons">

                            <a
                                href="view-cycles.php"
                                class="cancel-btn"
                            >
                                Cancel
                            </a>

                            <button
                                type="submit"
                                class="save-btn"
                            >
                                Save Changes
                            </button>

                        </div>


                    </form>

                </div>

            </div>

        </main>

    </div>

</div>


</body>

</html>


<?php

$slotStmt->close();

$conn->close();

?>