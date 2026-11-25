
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
        custom_days,
        start_date,
        total_payout,
        status
    FROM cycles
    WHERE id = ?
    AND group_id = ?
");

if (!$stmt) {
    die("Failed to retrieve cycle: " . $conn->error);
}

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

    die(
        "Cycle not found or you do not have permission to edit it."
    );

}


/*
=====================================
CHECK IF ANY PAYMENT WAS SUBMITTED
=====================================
*/

$paymentCheck = $conn->prepare("
    SELECT p.id
    FROM payment p

    INNER JOIN contribution c
        ON p.contribution_id = c.id

    WHERE c.cycle_id = ?

    LIMIT 1
");

if (!$paymentCheck) {
    die("Payment check failed: " . $conn->error);
}

$paymentCheck->bind_param(
    "i",
    $cycle_id
);

$paymentCheck->execute();

$paymentResult = $paymentCheck->get_result();

$hasPayments = $paymentResult->num_rows > 0;

$paymentCheck->close();


/*
=====================================
CYCLE EDITING STATUS
=====================================
*/

$cycleLocked = $hasPayments;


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

if (!$slotStmt) {
    die("Failed to retrieve cycle slots: " . $conn->error);
}

$slotStmt->bind_param(
    "i",
    $cycle_id
);

$slotStmt->execute();

$slotsResult = $slotStmt->get_result();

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


                    <!-- PAGE TITLE -->

                    <div class="page-title">

                        <h1>Edit Cycle</h1>

                        <p>
                            Modify your existing paluwagan cycle.
                        </p>

                    </div>


                    <!-- CYCLE STATUS -->

                    <?php if ($cycleLocked): ?>

                        <div class="cycle-locked-message">

                            <strong>Cycle Locked</strong>

                            <p>
                                This cycle can no longer be edited
                                because a member has already submitted
                                a payment.
                            </p>

                        </div>

                    <?php else: ?>

                        <div class="cycle-editable-message">

                            <strong>Cycle Editable</strong>

                            <p>
                                You can modify this cycle until a member
                                submits their first payment.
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
                                value="<?= htmlspecialchars(
                                    $cycle['name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                required
                                <?= $cycleLocked ? 'readonly' : '' ?>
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
                                required
                                <?= $cycleLocked ? 'readonly' : '' ?>
                            >

                        </div>


                        <!-- FREQUENCY -->

                        <div class="form-group">

                            <label for="schedule_type">
                                Schedule Type
                            </label>

                            <select
                                id="schedule_type"
                                name="schedule_type"
                                <?= $cycleLocked ? 'disabled' : '' ?>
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

                        </div>


                        <!-- CUSTOM DAYS -->

                        <div
                            class="form-group"
                            id="customDaysBox"
                            style="<?= $cycle['frequency'] === 'custom'
                                ? 'display:block;'
                                : 'display:none;' ?>"
                        >

                            <label for="custom_days">
                                Custom Interval (Days)
                            </label>

                            <input
                                type="number"
                                id="custom_days"
                                name="custom_days"
                                min="7"
                                max="30"
                                value="<?= (int) ($cycle['custom_days'] ?? 7) ?>"
                                <?= $cycleLocked ? 'disabled' : '' ?>
                            >

                            <small>
                                Choose an interval between 7 and 30 days.
                            </small>

                        </div>


                        <!-- START DATE -->

                        <div class="form-group">

                            <label>
                                Cycle Start
                            </label>

                            <input
                                type="text"
                                class="readonly-box"
                                value="<?= htmlspecialchars(
                                    $cycle['start_date'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                readonly
                            >

                            <small class="locked-message">
                                Cycle start date cannot be changed
                                from this page.
                            </small>

                        </div>


                        <!-- CURRENT PAYOUT SCHEDULE -->

                        <div class="schedule-section">

                            <h2>
                                Current Payout Schedule
                            </h2>


                            <table class="schedule-table">

                                <thead>

                                    <tr>

                                        <th>Slot</th>

                                        <th>Member</th>

                                        <th>Payout Date</th>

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
                                                $slot['fullname'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>


                                        <td>

                                            <?php if (
                                                $cycle['frequency'] === '5_minutes'
                                            ): ?>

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

                        </div>


                        <!-- BUTTONS -->

                        <div class="action-buttons">

                            <a
                                href="view-cycles.php"
                                class="cancel-btn"
                            >
                                Cancel
                            </a>


                            <?php if (!$cycleLocked): ?>

                                <button
                                    type="submit"
                                    class="save-btn"
                                >
                                    Save Changes
                                </button>

                            <?php endif; ?>

                        </div>


                    </form>

                </div>

            </div>

        </main>

    </div>

</div>


<!-- CUSTOM DAYS JAVASCRIPT -->

<script>

const scheduleType = document.getElementById("schedule_type");

const customDaysBox = document.getElementById("customDaysBox");

scheduleType.addEventListener("change", function () {

    if (this.value === "custom") {

        customDaysBox.style.display = "block";

    } else {

        customDaysBox.style.display = "none";

    }

});

</script>

</body>

</html>


<?php

$slotStmt->close();

$conn->close();

?>
