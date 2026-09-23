
<?php
session_start();

// Make sure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Paluwagan Cycle</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            font-family: Arial, sans-serif;
            background: #f4f4f4;
        }

        .container {
            width: 100%;
            max-width: 700px;
            margin: 20px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        h1 {
            margin: 0 0 30px;
            text-align: center;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 15px;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #555;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .readonly-box {
            background: #f1f1f1;
            cursor: not-allowed;
        }

        .sahod-box {
            margin-top: 10px;
            padding: 13px;
            background: #f1f1f1;
            border-radius: 7px;
        }

        .sahod-box strong {
            font-size: 18px;
        }

        .info-box {
            margin-top: 10px;
            padding: 12px;
            background: #f8f8f8;
            border-radius: 7px;
            color: #555;
            line-height: 1.5;
        }

        .custom-box {
            display: none;
            margin-top: 10px;
        }

        .custom-box small {
            display: block;
            margin-top: 6px;
            color: #666;
        }

        .testing-box {
            display: none;
            margin-top: 10px;
        }

        .testing-box small {
            display: block;
            margin-top: 6px;
            color: #666;
        }

        .schedule-section {
            display: none;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 1px solid #ddd;
        }

        .schedule-section h2 {
            margin-top: 0;
        }

        .schedule-table {
            width: 100%;
            margin-top: 15px;
            border-collapse: collapse;
        }

        .schedule-table th,
        .schedule-table td {
            padding: 10px;
            border: 1px solid #ddd;
            text-align: left;
        }

        .schedule-table th {
            background: #f0f0f0;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .action-buttons button {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 7px;
            font-size: 15px;
            cursor: pointer;
        }

        .raffle-btn {
            background: #555;
            color: white;
        }

        .create-btn {
            background: #222;
            color: white;
        }

        .back-link {
            display: block;
            margin-top: 20px;
            color: #555;
            text-align: center;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 600px) {

            .container {
                padding: 20px;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<div class="container">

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

            <label for="member_count">
                Member Count
            </label>

            <input
                type="number"
                id="member_count"
                name="member_count"
                min="1"
                max="10"
                step="1"
                inputmode="numeric"
                placeholder="Maximum of 10 members"
            >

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


    <a
        href="cycles.php"
        class="back-link"
    >
        Back to Cycles
    </a>

</div>


<script>

    /*
    =========================================
    ELEMENTS
    =========================================
    */

    const cycleForm =
        document.getElementById("cycleForm");

    const deposit =
        document.getElementById("deposit");

    const memberCount =
        document.getElementById("member_count");

    const sahodAmount =
        document.getElementById("sahodAmount");

    const createdDate =
        document.getElementById("created_date");

    const cycleStart =
        document.getElementById("cycle_start");

    const startInfo =
        document.getElementById("startInfo");

    const scheduleType =
        document.getElementById("schedule_type");

    const customDays =
        document.getElementById("custom_days");

    const customBox =
        document.getElementById("customBox");

    const testingBox =
        document.getElementById("testingBox");

    const testingStart =
        document.getElementById("testing_start");

    const scheduleSection =
        document.getElementById("scheduleSection");

    const scheduleBody =
        document.getElementById("scheduleBody");

    const scheduleDescription =
        document.getElementById("scheduleDescription");


    /*
    =========================================
    CREATION DATE AND TIME
    =========================================
    */

    const createdAt =
        new Date();


    createdDate.value =
        formatDateTime(createdAt);


    /*
    =========================================
    CALCULATE SAHOD
    =========================================

    Sahod = Hulog × Member Count
    */

    function calculateSahod() {

        const depositValue =
            parseInt(deposit.value) || 0;

        const memberValue =
            parseInt(memberCount.value) || 0;


        const total =
            depositValue * memberValue;


        sahodAmount.textContent =
            "₱" +
            total.toLocaleString("en-PH");

    }


    deposit.addEventListener(
        "input",
        function () {

            /*
            Maximum Hulog = ₱5,000
            */

            if (
                parseInt(deposit.value) > 5000
            ) {

                deposit.value = 5000;

            }


            /*
            Minimum Hulog = ₱1
            */

            if (
                parseInt(deposit.value) < 1 &&
                deposit.value !== ""
            ) {

                deposit.value = 1;

            }


            calculateSahod();

        }
    );


    /*
    =========================================
    MEMBER COUNT
    =========================================
    */

    memberCount.addEventListener(
        "input",
        function () {

            /*
            Maximum 10 members
            */

            if (
                parseInt(memberCount.value) > 10
            ) {

                memberCount.value = 10;

            }


            /*
            Minimum 1 member
            */

            if (
                parseInt(memberCount.value) < 1 &&
                memberCount.value !== ""
            ) {

                memberCount.value = 1;

            }


            calculateSahod();

            generateSchedule();

        }
    );


    /*
    =========================================
    SCHEDULE TYPE
    =========================================
    */

    scheduleType.addEventListener(
        "change",
        function () {

            customBox.style.display =
                "none";

            testingBox.style.display =
                "none";

            customDays.value = "";


            /*
            Custom
            */

            if (
                this.value === "custom"
            ) {

                customBox.style.display =
                    "block";

            }


            /*
            5-minute testing
            */

            if (
                this.value === "5_minutes"
            ) {

                testingBox.style.display =
                    "block";

            }


            generateSchedule();

        }
    );


    customDays.addEventListener(
        "input",
        function () {

            /*
            Keep custom interval
            between 7 and 30 days.
            */

            if (
                parseInt(customDays.value) > 30
            ) {

                customDays.value = 30;

            }

            generateSchedule();

        }
    );


    /*
    =========================================
    GET CYCLE START
    =========================================

    Weekly  = Creation + 7 days
    Monthly = Creation + 7 days
    Custom  = Creation + 7 days
    Testing = Creation + 5 minutes
    */

    function getCycleStart() {

        const type =
            scheduleType.value;


        const start =
            new Date(createdAt);


        /*
        WEEKLY
        */

        if (
            type === "weekly"
        ) {

            start.setDate(
                start.getDate() + 7
            );

        }


        /*
        MONTHLY
        */

        else if (
            type === "monthly"
        ) {

            start.setDate(
                start.getDate() + 7
            );

        }


        /*
        CUSTOM
        */

        else if (
            type === "custom"
        ) {

            /*
            All real cycles get the same
            7-day preparation period.
            */

            start.setDate(
                start.getDate() + 7
            );

        }


        /*
        5 MINUTES TESTING
        */

        else if (
            type === "5_minutes"
        ) {

            start.setMinutes(
                start.getMinutes() + 5
            );

        }


        else {

            return null;

        }


        return start;

    }


    /*
    =========================================
    MONTHLY PAYOUT
    =========================================

    Slot 1 is the cycle start date.

    Following slots are the same day
    of the following months.

    If the original day doesn't exist
    in a month, the last valid day
    of that month is used.
    */

    function getMonthlyPayout(
        cycleStartDate,
        monthOffset
    ) {

        const originalDay =
            cycleStartDate.getDate();


        const payout =
            new Date(cycleStartDate);


        /*
        Move to the first day first
        so dates like January 31 don't
        overflow unexpectedly.
        */

        payout.setDate(1);


        payout.setMonth(
            payout.getMonth() + monthOffset
        );


        /*
        Find the last valid day
        of the target month.
        */

        const lastDay =
            new Date(
                payout.getFullYear(),
                payout.getMonth() + 1,
                0
            ).getDate();


        /*
        Use the original day when possible.
        Otherwise use the month's last day.
        */

        payout.setDate(
            Math.min(
                originalDay,
                lastDay
            )
        );


        return payout;

    }


    /*
    =========================================
    GENERATE SCHEDULE
    =========================================
    */

    function generateSchedule() {

        const count =
            parseInt(memberCount.value);

        const type =
            scheduleType.value;


        /*
        Require member count
        and schedule type.
        */

        if (
            !count ||
            !type
        ) {

            scheduleSection.style.display =
                "none";

            cycleStart.value =
                "";

            startInfo.textContent =
                "Weekly, Monthly, and Custom cycles start 7 days after creation.";

            return;

        }


        /*
        Maximum 10 members
        */

        if (
            count > 10
        ) {

            memberCount.value = 10;

        }


        /*
        Custom validation
        */

        if (
            type === "custom"
        ) {

            const days =
                parseInt(customDays.value);


            if (
                !days ||
                days < 7 ||
                days > 30
            ) {

                scheduleSection.style.display =
                    "none";

                cycleStart.value =
                    "";

                startInfo.textContent =
                    "Enter a custom payout interval between 7 and 30 days.";

                return;

            }

        }


        /*
        Get cycle start
        */

        const start =
            getCycleStart();


        if (!start) {

            scheduleSection.style.display =
                "none";

            return;

        }


        /*
        Display cycle start
        */

        cycleStart.value =
            formatDateTime(start);


        /*
        =====================================
        INFORMATION
        =====================================
        */

        if (
            type === "weekly"
        ) {

            startInfo.textContent =
                "The cycle starts 7 days after creation. Slot 1 is paid on the cycle start date, then every 7 days.";

            scheduleDescription.textContent =
                "Weekly payouts occur every 7 days.";

        }


        else if (
            type === "monthly"
        ) {

            startInfo.textContent =
                "The cycle starts 7 days after creation. Slot 1 is paid on the cycle start date, then on the same day each month.";

            scheduleDescription.textContent =
                "Monthly payouts occur on the same day each month.";

        }


        else if (
            type === "custom"
        ) {

            const days =
                parseInt(customDays.value);


            startInfo.textContent =
                "The cycle starts 7 days after creation. After the cycle starts, Slot 1 is paid after " +
                days +
                " days, then every " +
                days +
                " days.";

            scheduleDescription.textContent =
                "Payouts occur every " +
                days +
                " days after the cycle starts.";

        }


        else if (
            type === "5_minutes"
        ) {

            testingStart.value =
                formatDateTime(start);


            startInfo.textContent =
                "The testing cycle starts exactly 5 minutes after creation.";

            scheduleDescription.textContent =
                "Testing payouts occur every 5 minutes.";

        }


        /*
        Clear old schedule
        */

        scheduleBody.innerHTML = "";


        /*
        =====================================
        CREATE PAYOUT SLOTS
        =====================================
        */

        for (
            let i = 0;
            i < parseInt(memberCount.value);
            i++
        ) {

            let payoutDate;


            /*
            =================================
            WEEKLY
            =================================

            Slot 1 = Cycle Start
            Slot 2 = +7 days
            Slot 3 = +14 days
            */

            if (
                type === "weekly"
            ) {

                payoutDate =
                    new Date(start);


                payoutDate.setDate(
                    payoutDate.getDate()
                    + (i * 7)
                );

            }


            /*
            =================================
            MONTHLY
            =================================

            Slot 1 = Cycle Start
            Slot 2 = Next Month
            Slot 3 = Following Month
            */

            else if (
                type === "monthly"
            ) {

                payoutDate =
                    getMonthlyPayout(
                        start,
                        i
                    );

            }


            /*
            =================================
            CUSTOM
            =================================

            Slot 1 = 1 interval after
            cycle start.

            Example:
            Cycle Start Sep 30
            Custom = 14 days

            Slot 1 → Oct 14
            Slot 2 → Oct 28
            Slot 3 → Nov 11
            */

            else if (
                type === "custom"
            ) {

                const days =
                    parseInt(customDays.value);


                payoutDate =
                    new Date(start);


                payoutDate.setDate(
                    payoutDate.getDate()
                    + ((i + 1) * days)
                );

            }


            /*
            =================================
            5 MINUTES TESTING
            =================================

            Slot 1 = 5 minutes after creation
            Slot 2 = +5 minutes
            Slot 3 = +10 minutes
            */

            else if (
                type === "5_minutes"
            ) {

                payoutDate =
                    new Date(start);


                payoutDate.setMinutes(
                    payoutDate.getMinutes()
                    + (i * 5)
                );

            }


            /*
            =================================
            DISPLAY DATE
            =================================
            */

            let displayDate;


            if (
                type === "5_minutes"
            ) {

                displayDate =
                    formatDateTime(
                        payoutDate
                    );

            } else {

                displayDate =
                    formatDateOnly(
                        payoutDate
                    );

            }


            /*
            =================================
            TABLE ROW
            =================================
            */

            const row =
                document.createElement("tr");


            row.innerHTML = `
                <td>Slot ${i + 1}</td>
                <td>${displayDate}</td>
            `;


            scheduleBody.appendChild(row);

        }


        /*
        Show schedule
        */

        scheduleSection.style.display =
            "block";

    }


    /*
    =========================================
    FORMAT DATE ONLY
    =========================================
    */

    function formatDateOnly(date) {

        return date.toLocaleDateString(
            "en-US",
            {
                year: "numeric",
                month: "short",
                day: "numeric"
            }
        );

    }


    /*
    =========================================
    FORMAT DATE + TIME
    =========================================
    */

    function formatDateTime(date) {

        return date.toLocaleDateString(
            "en-US",
            {
                year: "numeric",
                month: "short",
                day: "numeric"
            }
        )
        +
        " "
        +
        date.toLocaleTimeString(
            "en-US",
            {
                hour: "numeric",
                minute: "2-digit"
            }
        );

    }


    /*
    =========================================
    RAFFLE / ROLLETA
    =========================================
    */

    function raffleSlots() {

        alert(
            "Raffle / Rolleta feature will be added next."
        );

    }


    /*
    =========================================
    FORM VALIDATION
    =========================================
    */

    cycleForm.addEventListener(
        "submit",
        function(event) {

            event.preventDefault();


            /*
            Cycle Name
            */

            const cycleName =
                document
                    .getElementById("cycle_name")
                    .value
                    .trim();


            if (!cycleName) {

                alert(
                    "Cycle name is empty."
                );

                document
                    .getElementById("cycle_name")
                    .focus();

                return;

            }


            /*
            Hulog
            */

            if (
                !deposit.value
            ) {

                alert(
                    "Deposit (Hulog) is empty."
                );

                deposit.focus();

                return;

            }


            const depositValue =
                parseInt(deposit.value);


            if (
                depositValue < 1 ||
                depositValue > 5000
            ) {

                alert(
                    "Deposit (Hulog) must be between ₱1 and ₱5,000."
                );

                deposit.focus();

                return;

            }


            /*
            Member Count
            */

            if (
                !memberCount.value
            ) {

                alert(
                    "Member count is empty."
                );

                memberCount.focus();

                return;

            }


            const memberValue =
                parseInt(memberCount.value);


            if (
                memberValue < 1 ||
                memberValue > 10
            ) {

                alert(
                    "Member count must be between 1 and 10."
                );

                memberCount.focus();

                return;

            }


            /*
            Schedule Type
            */

            if (
                !scheduleType.value
            ) {

                alert(
                    "Please select a schedule type."
                );

                scheduleType.focus();

                return;

            }


            /*
            Custom
            */

            if (
                scheduleType.value === "custom"
            ) {

                const days =
                    parseInt(customDays.value);


                if (
                    !days ||
                    days < 7 ||
                    days > 30
                ) {

                    alert(
                        "Custom payout interval must be between 7 and 30 days."
                    );

                    customDays.focus();

                    return;

                }

            }


            /*
            Everything is valid
            */

            alert(
                "Cycle information is complete. Database saving will be connected next."
            );

        }
    );


    /*
    Initial Sahod
    */

    calculateSahod();

</script>

</body>
</html>
