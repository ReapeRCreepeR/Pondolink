
<?php
session_start();

// Make sure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit();
}

require_once "../db.php";

$adminId = $_SESSION['admin_id'];

// Get members belonging to this admin's group
$stmt = $conn->prepare("
    SELECT id, fullname
    FROM member_log
    WHERE group_id = ?
    ORDER BY id ASC
");

$stmt->bind_param("i", $adminId);
$stmt->execute();

$result = $stmt->get_result();

$members = [];

while ($row = $result->fetch_assoc()) {
    $members[] = [
        "id" => (int)$row["id"],
        "name" => $row["fullname"]
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_adm.css">
    <link rel="stylesheet" href="create-cycle.css">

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
             <a class="action-btn-back" href="../member-count.php" >⬅️Back</a>

    <div class="group-box group-pending">

    <h1>Create Paluwagan Cycle</h1>

    <form id="cycleForm">

        <!-- Cycle Name -->
        <div class="form-group">

            <label for="cycle_name">
                Cycle Name
            </label>

            <input
                type="text"
                id="cycle_name"
                name="cycle_name"
                placeholder="Example: Weekly Paluwagan"
            >

        </div>


        <!-- Hulog -->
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
                inputmode="numeric"
                placeholder="Enter ₱1 - ₱5,000"
            >

            <div class="info-box">
                Maximum Hulog for the free Paluwagan system:
                <strong>₱5,000</strong>
            </div>

            <!-- Automatically Calculated Sahod -->
            <div class="sahod-box">

                Calculated Sahod:
                <strong id="sahodAmount">
                    ₱0
                </strong>

            </div>

        </div>


        <!-- Description -->
        <div class="form-group">

            <label for="description">
                Description
            </label>

            <textarea
                id="description"
                name="description"
                placeholder="Enter cycle description..."
            ></textarea>

        </div>


        <!-- Member Count -->
        <div class="form-group">
            <div class="member-counter">

    <input
        type="number"
        id="member_count"
        name="member_count"
        value="1"
        min="1"
        max="10"
        readonly
    >
    <button type="button" id="decreaseMember">
        −
    </button>


    <button type="button" id="increaseMember">
        +
    </button>

</div>

            <div class="info-box">
                Maximum of <strong>10 members</strong> for the free
                Paluwagan system.
            </div>

            
        </div>


        <!-- Created On -->
        <div class="form-group">

            <label for="created_date">
                Created On
            </label>

            <input
                type="text"
                id="created_date"
                class="readonly-box"
                readonly
            >

        </div>


        <!-- Cycle Start -->
        <div class="form-group">

            <label for="cycle_start">
                Cycle Start
            </label>

            <input
                type="text"
                id="cycle_start"
                class="readonly-box"
                readonly
                placeholder="Select a schedule type"
            >

            <div
                class="info-box"
                id="startInfo"
            >
                Weekly, Monthly, and Custom cycles start
                7 days after creation.
            </div>

        </div>


        <!-- Schedule Type -->
        <div class="form-group">

            <label for="schedule_type">
                Schedule Type
            </label>

            <select
                id="schedule_type"
                name="schedule_type"
            >

                <option value="">
                    Select schedule
                </option>

                <option value="weekly">
                    Weekly
                </option>

                <option value="monthly">
                    Monthly
                </option>

                <option value="custom">
                    Custom
                </option>

                <option value="5_minutes">
                    5 Minutes (Testing)
                </option>

            </select>


            <!-- Custom Schedule -->
            <div
                class="custom-box"
                id="customBox"
            >

                <label for="custom_days">
                    Payout Interval
                </label>

                <input
                    type="number"
                    id="custom_days"
                    name="custom_days"
                    min="7"
                    max="30"
                    step="1"
                    inputmode="numeric"
                    placeholder="Enter 7-30 days only"
                >

                <small>
                    Custom payout interval must be between
                    7 and 30 days.
                </small>

            </div>


            <!-- Testing Schedule -->
            <div
                class="testing-box"
                id="testingBox"
            >

                <label for="testing_start">
                    Testing Start
                </label>

                <input
                    type="text"
                    id="testing_start"
                    class="readonly-box"
                    readonly
                >

                <small>
                    Testing starts exactly 5 minutes after
                    creation and repeats every 5 minutes.
                </small>

            </div>

        </div>


        <!-- Payout Schedule -->
        <div
            class="schedule-section"
            id="scheduleSection"
        >

            <h2>
                Payout Schedule
            </h2>

            <p id="scheduleDescription">
                The payout schedule will be generated automatically.
            </p>


            <table class="schedule-table">

                <thead>

                    <tr>
                        <th>Slot</th>
                        <th>Payout Date</th>
                        <th>member</th>
                    </tr>

                </thead>

                <tbody id="scheduleBody"></tbody>

            </table>


            <div class="action-buttons">

                <button
                    type="button"
                    class="raffle-btn"
                    onclick="raffleSlots()"
                >
                    Raffle / Rolleta
                </button>

                <button
                    type="submit"
                    class="create-btn"
                >
                    Create Cycle
                </button>

            </div>

        </div>

    </form>

    <!-- Member Selection Modal -->
<div class="member-modal" id="memberModal">

    <div class="member-modal-content">

        <h2>Select Member</h2>

        <p id="selectedSlotInfo"></p>

        <div id="memberList"></div>

        <div class="member-modal-buttons">

            <button
                type="button"
                id="cancelMemberBtn"
            >
                Cancel
            </button>

            <button
                type="button"
                id="confirmMemberBtn"
            >
                Select
            </button>

        </div>

    </div>

</div>


    <a
        href="cycles.php"
        class="back-link"
    >
        Back to Cycles
    </a>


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

<script>
const members = <?php echo json_encode($members); ?>;
</script>
    <script src="create-cycle.js" defer></script>
                    

     
</body>
</html>