
/*
=========================================
1. ELEMENTS
=========================================
*/

const cycleForm = document.getElementById("cycleForm");
const deposit = document.getElementById("deposit");
const memberCount = document.getElementById("member_count");
const sahodAmount = document.getElementById("sahodAmount");

const createdDate = document.getElementById("created_date");
const cycleStart = document.getElementById("cycle_start");
const startInfo = document.getElementById("startInfo");

const scheduleType = document.getElementById("schedule_type");
const customDays = document.getElementById("custom_days");

const customBox = document.getElementById("customBox");
const testingBox = document.getElementById("testingBox");
const testingStart = document.getElementById("testing_start");

const scheduleSection = document.getElementById("scheduleSection");
const scheduleBody = document.getElementById("scheduleBody");
const scheduleDescription = document.getElementById("scheduleDescription");

/*
=========================================
2. MEMBER MODAL ELEMENTS
=========================================
*/

const memberModal = document.getElementById("memberModal");
const selectedSlotInfo = document.getElementById("selectedSlotInfo");
const memberList = document.getElementById("memberList");

const cancelMemberBtn = document.getElementById("cancelMemberBtn");
const confirmMemberBtn = document.getElementById("confirmMemberBtn");

const openMemberModalBtn =
    document.getElementById("openMemberModalBtn");

const selectedMemberSummary =
    document.getElementById("selectedMemberSummary");

/*
=========================================
3. SELECTED MEMBERS
=========================================
*/

let selectedMembers = [];

/*
=========================================
4. CREATION DATE AND TIME
=========================================
*/

const createdAt = new Date();

createdDate.value = formatDateTime(createdAt);

/*
=========================================
5. CALCULATE SAHOD
=========================================
*/

function calculateSahod() {

    const depositValue =
        parseInt(deposit.value) || 0;

    const memberValue =
        parseInt(memberCount.value) || 0;

    const total = depositValue * memberValue;

    sahodAmount.textContent =
        "₱" + total.toLocaleString("en-PH");

}

/*
=========================================
6. UPDATE SELECTED MEMBER SUMMARY
=========================================
*/

function updateParticipantSummary() {

    const count = selectedMembers.length;

    const requiredCount =
        parseInt(memberCount.value) || 0;

    selectedMemberSummary.textContent =
        count + " of " + requiredCount +
        " required participants selected.";

    if (count === requiredCount) {
        selectedMemberSummary.textContent +=
            " Ready to create cycle.";
    }

}

/*
=========================================
7. DEPOSIT INPUT
=========================================
*/

deposit.addEventListener("input", function () {

    if (parseInt(deposit.value) > 5000) {
        deposit.value = 5000;
    }

    if (
        parseInt(deposit.value) < 1 &&
        deposit.value !== ""
    ) {
        deposit.value = 1;
    }

    calculateSahod();

});

/*
=========================================
8. MEMBER COUNT
=========================================
*/

memberCount.addEventListener("input", function () {

    let count = parseInt(memberCount.value) || 0;

    if (count > 10) {
        memberCount.value = 10;
    }

    if (count < 2 && memberCount.value !== "") {
        memberCount.value = 2;
    }

    calculateSahod();
    updateParticipantSummary();
    generateSchedule();

});

/*
=========================================
9. SCHEDULE TYPE
=========================================
*/

scheduleType.addEventListener("change", function () {

    customBox.style.display = "none";
    testingBox.style.display = "none";

    customDays.value = "";

    if (this.value === "custom") {
        customBox.style.display = "block";
    }

    if (this.value === "5_minutes") {
        testingBox.style.display = "block";
    }

    generateSchedule();

});

/*
=========================================
10. CUSTOM DAYS
=========================================
*/

customDays.addEventListener("input", function () {

    if (parseInt(customDays.value) > 30) {
        customDays.value = 30;
    }

    generateSchedule();

});

/*
=========================================
11. GET CYCLE START
=========================================
*/

function getCycleStart() {

    const type = scheduleType.value;

    const start = new Date(createdAt);

    if (type === "weekly") {

        start.setDate(start.getDate() + 7);

    } else if (type === "monthly") {

        start.setDate(1);
        start.setMonth(start.getMonth() + 1);

        const lastDay = new Date(
            start.getFullYear(),
            start.getMonth() + 1,
            0
        ).getDate();

        start.setDate(
            Math.min(createdAt.getDate(), lastDay)
        );

    } else if (type === "custom") {

        start.setDate(start.getDate() + 7);

    } else if (type === "5_minutes") {

        start.setMinutes(start.getMinutes() + 5);

    } else {

        return null;

    }

    return start;

}

/*
=========================================
12. MONTHLY PAYOUT DATE
=========================================
*/

function getMonthlyPayout(cycleStartDate, monthOffset) {

    const originalDay = cycleStartDate.getDate();

    const payout = new Date(cycleStartDate);

    payout.setDate(1);

    payout.setMonth(
        payout.getMonth() + monthOffset
    );

    const lastDay = new Date(
        payout.getFullYear(),
        payout.getMonth() + 1,
        0
    ).getDate();

    payout.setDate(
        Math.min(originalDay, lastDay)
    );

    return payout;

}

/*
=========================================
13. GENERATE SCHEDULE
=========================================
*/

function generateSchedule() {

    const count =
        parseInt(memberCount.value) || 0;

    const type = scheduleType.value;

    if (!count || !type) {

        scheduleSection.style.display = "none";

        cycleStart.value = "";
        testingStart.value = "";

        startInfo.textContent =
            "Select a schedule type and enter the member count.";

        return;

    }

    if (count < 2 || count > 10) {

        scheduleSection.style.display = "none";

        return;

    }

    if (type === "custom") {

        const days = parseInt(customDays.value);

        if (!days || days < 7 || days > 30) {

            scheduleSection.style.display = "none";

            cycleStart.value = "";
            testingStart.value = "";

            startInfo.textContent =
                "Enter a custom payout interval between 7 and 30 days.";

            return;

        }

    }

    const start = getCycleStart();

    if (!start) {
        return;
    }

    cycleStart.value = formatDateTime(start);

    if (type === "5_minutes") {

        testingStart.value = formatDateTime(start);

    } else {

        testingStart.value = "";

    }

    /*
    SCHEDULE INFORMATION
    */

    if (type === "weekly") {

        startInfo.textContent =
            "The cycle starts 7 days after creation. Slot 1 is paid on the cycle start date, then every 7 days.";

        scheduleDescription.textContent =
            "Weekly payouts occur every 7 days.";

    } else if (type === "monthly") {

        startInfo.textContent =
            "The cycle starts one month after creation. Slot 1 is paid on the cycle start date, then on the same day each month.";

        scheduleDescription.textContent =
            "Monthly payouts occur on the same day each month.";

    } else if (type === "custom") {

        const days = parseInt(customDays.value);

        startInfo.textContent =
            "The cycle starts 7 days after creation. Slot 1 is paid " +
            days +
            " days after the cycle starts, then every " +
            days +
            " days.";

        scheduleDescription.textContent =
            "Payouts occur every " + days + " days.";

    } else if (type === "5_minutes") {

        startInfo.textContent =
            "The testing cycle starts exactly 5 minutes after creation.";

        scheduleDescription.textContent =
            "Testing payouts occur every 5 minutes.";

    }

    /*
    CREATE SCHEDULE TABLE
    */

    scheduleBody.innerHTML = "";

    for (let i = 0; i < count; i++) {

        const slotNumber = i + 1;

        let payoutDate;

        if (type === "weekly") {

            payoutDate = new Date(start);

            payoutDate.setDate(
                payoutDate.getDate() + (i * 7)
            );

        } else if (type === "monthly") {

            payoutDate = getMonthlyPayout(start, i);

        } else if (type === "custom") {

            payoutDate = new Date(start);

            payoutDate.setDate(
                payoutDate.getDate() +
                ((i + 1) * parseInt(customDays.value))
            );

        } else if (type === "5_minutes") {

            payoutDate = new Date(start);

            payoutDate.setMinutes(
                payoutDate.getMinutes() + (i * 5)
            );

        }

        const row = document.createElement("tr");

        row.innerHTML = `
            <td>Slot ${slotNumber}</td>
            <td>${formatDateTime(payoutDate)}</td>
            <td>
                <span class="slot-locked">
                    Randomized after creation
                </span>
            </td>
        `;

        scheduleBody.appendChild(row);

    }

    scheduleSection.style.display = "block";

}

/*
=========================================
14. OPEN PARTICIPANT MODAL
=========================================
*/

function openMemberModal() {

    memberList.innerHTML = "";

    selectedSlotInfo.textContent =
        "Select exactly " +
        memberCount.value +
        " participants. Their payout order will be randomized automatically.";

    members.forEach(function (member) {

        const label = document.createElement("label");

        label.className = "member-option";

        const checkbox = document.createElement("input");

        checkbox.type = "checkbox";
        checkbox.name = "selectedMembers";
        checkbox.value = member.id;

        checkbox.checked = selectedMembers.includes(
            Number(member.id)
        );

        const name = document.createTextNode(
            " " + member.name
        );

        label.appendChild(checkbox);
        label.appendChild(name);

        memberList.appendChild(label);

    });

    memberModal.style.display = "flex";

}

openMemberModalBtn.addEventListener(
    "click",
    openMemberModal
);

/*
=========================================
15. CONFIRM PARTICIPANT SELECTION
=========================================
*/

confirmMemberBtn.addEventListener("click", function () {

    const checkedMembers = Array.from(
        memberList.querySelectorAll(
            'input[name="selectedMembers"]:checked'
        )
    );

    const requiredCount =
        parseInt(memberCount.value);

    if (checkedMembers.length !== requiredCount) {

        alert(
            "Please select exactly " +
            requiredCount +
            " participants."
        );

        return;

    }

    selectedMembers = checkedMembers.map(function (checkbox) {

        return Number(checkbox.value);

    });

    updateParticipantSummary();

    memberModal.style.display = "none";

});

/*
=========================================
16. CANCEL PARTICIPANT SELECTION
=========================================
*/

cancelMemberBtn.addEventListener("click", function () {

    memberModal.style.display = "none";

});

/*
=========================================
17. CLOSE MODAL OUTSIDE CLICK
=========================================
*/

memberModal.addEventListener("click", function (event) {

    if (event.target === memberModal) {
        memberModal.style.display = "none";
    }

});

/*
=========================================
18. FORMAT DATE AND TIME
=========================================
*/

function formatDateTime(date) {

    return date.toLocaleDateString("en-US", {

        year: "numeric",
        month: "short",
        day: "numeric"

    }) + " | " + date.toLocaleTimeString("en-US", {

        hour: "numeric",
        minute: "2-digit",
        hour12: true

    });

}

/*
=========================================
19. FORMAT MYSQL DATE AND TIME
=========================================
*/

function formatMySQLDateTime(date) {

    const year = date.getFullYear();

    const month = String(
        date.getMonth() + 1
    ).padStart(2, "0");

    const day = String(
        date.getDate()
    ).padStart(2, "0");

    const hours = String(
        date.getHours()
    ).padStart(2, "0");

    const minutes = String(
        date.getMinutes()
    ).padStart(2, "0");

    const seconds = String(
        date.getSeconds()
    ).padStart(2, "0");

    return (
        year + "-" +
        month + "-" +
        day + " " +
        hours + ":" +
        minutes + ":" +
        seconds
    );

}

/*
=========================================
20. FORM SUBMISSION
=========================================
*/

cycleForm.addEventListener("submit", function (event) {

    event.preventDefault();

    /*
    CYCLE NAME
    */

    const cycleName =
        document.getElementById("cycle_name").value.trim();

    if (!cycleName) {

        alert("Cycle name is empty.");

        document.getElementById("cycle_name").focus();

        return;

    }

    /*
    DEPOSIT
    */

    const depositValue = Number(deposit.value);

    if (
        !Number.isInteger(depositValue) ||
        depositValue < 1 ||
        depositValue > 5000
    ) {

        alert("Deposit must be between ₱1 and ₱5,000.");

        deposit.focus();

        return;

    }

    /*
    MEMBER COUNT
    */

    const memberValue = Number(memberCount.value);

    if (
        !Number.isInteger(memberValue) ||
        memberValue < 2 ||
        memberValue > 10
    ) {

        alert("Member count must be between 2 and 10.");

        memberCount.focus();

        return;

    }

    /*
    SELECTED MEMBERS
    */

    if (selectedMembers.length !== memberValue) {

        alert(
            "Please select exactly " +
            memberValue +
            " participants."
        );

        return;

    }

    if (
        new Set(selectedMembers).size !==
        selectedMembers.length
    ) {

        alert("Duplicate participants are not allowed.");

        return;

    }

    /*
    SCHEDULE TYPE
    */

    if (!scheduleType.value) {

        alert("Please select a schedule type.");

        scheduleType.focus();

        return;

    }

    /*
    CUSTOM VALIDATION
    */

    if (scheduleType.value === "custom") {

        const days = parseInt(customDays.value);

        if (!days || days < 7 || days > 30) {

            alert(
                "Custom payout interval must be between 7 and 30 days."
            );

            customDays.focus();

            return;

        }

    }

    /*
    GET CYCLE START
    */

    const cycleStartDate = getCycleStart();

    if (!cycleStartDate) {

        alert("Please select a valid schedule type.");

        return;

    }

    /*
    PREPARE CYCLE DATA
    */

    const cycleData = {

        cycle_name: cycleName,

        deposit: depositValue,

        member_count: memberValue,

        schedule_type: scheduleType.value,

        custom_days:
            scheduleType.value === "custom"
                ? parseInt(customDays.value)
                : null,

        cycle_start: formatMySQLDateTime(cycleStartDate),

        selected_members: selectedMembers

    };

    /*
    PREVENT DOUBLE SUBMISSION
    */

    const submitButton =
        cycleForm.querySelector('button[type="submit"]');

    submitButton.disabled = true;

    submitButton.textContent = "Creating Cycle...";

    /*
    SEND DATA TO PHP
    */

    fetch("save_cycle.php", {

        method: "POST",

        headers: {
            "Content-Type": "application/json"
        },

        body: JSON.stringify(cycleData)

    })

    .then(function (response) {

        return response.json();

    })

    .then(function (data) {

        if (data.success) {

            alert("Cycle created successfully!");

            window.location.assign(data.redirect);

        } else {

            alert(
                "Failed to create cycle:\n\n" +
                data.message
            );

            submitButton.disabled = false;

            submitButton.textContent = "Create Cycle";

        }

    })

    .catch(function (error) {

        console.error(error);

        alert(
            "Something went wrong while saving the cycle."
        );

        submitButton.disabled = false;

        submitButton.textContent = "Create Cycle";

    });

});

/*
=========================================
21. MEMBER COUNT BUTTONS
=========================================
*/

const decreaseMember =
    document.getElementById("decreaseMember");

const increaseMember =
    document.getElementById("increaseMember");

increaseMember.addEventListener("click", function () {

    let count = parseInt(memberCount.value) || 2;

    if (count < 10) {

        memberCount.value = count + 1;

        calculateSahod();

        updateParticipantSummary();

        generateSchedule();

    }

});

decreaseMember.addEventListener("click", function () {

    let count = parseInt(memberCount.value) || 2;

    if (count > 2) {

        memberCount.value = count - 1;

        calculateSahod();

        updateParticipantSummary();

        generateSchedule();

    }

});

/*
=========================================
22. INITIAL CALCULATIONS
=========================================
*/

calculateSahod();

updateParticipantSummary();
