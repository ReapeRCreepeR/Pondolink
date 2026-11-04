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


/*
=========================================
3. SELECTED MEMBERS
=========================================
*/

const slotMembers = {};

let currentSlot = null;


/*
=========================================
4. CREATION DATE AND TIME
=========================================

The creation time stays fixed while
the admin edits the schedule.

All schedule dates are calculated
from this time.
*/

const createdAt = new Date();

createdDate.value = formatDateTime(createdAt);


/*
=========================================
5. CALCULATE SAHOD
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
        "₱" + total.toLocaleString("en-PH");

}


/*
=========================================
6. DEPOSIT INPUT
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
7. MEMBER COUNT INPUT
=========================================
*/

memberCount.addEventListener("input", function () {

    if (parseInt(memberCount.value) > 10) {
        memberCount.value = 10;
    }

    if (
        parseInt(memberCount.value) < 1 &&
        memberCount.value !== ""
    ) {
        memberCount.value = 1;
    }

    const newCount =
        parseInt(memberCount.value) || 0;


    /*
    Remove assignments beyond
    the current member count.
    */

    Object.keys(slotMembers).forEach(function (slot) {

        if (parseInt(slot) > newCount) {
            delete slotMembers[slot];
        }

    });

    calculateSahod();
    generateSchedule();

});


/*
=========================================
8. SCHEDULE TYPE
=========================================
*/

scheduleType.addEventListener("change", function () {

    customBox.style.display = "none";
    testingBox.style.display = "none";

    customDays.value = "";


    /*
    CUSTOM SCHEDULE
    */

    if (this.value === "custom") {
        customBox.style.display = "block";
    }


    /*
    TESTING SCHEDULE
    */

    if (this.value === "5_minutes") {
        testingBox.style.display = "block";
    }


    generateSchedule();

});


/*
=========================================
9. CUSTOM DAYS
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
10. GET CYCLE START
=========================================

Weekly  = Creation + 7 days
Monthly = Creation + 1 month
Custom  = Creation + 7 days
Testing = Creation + 5 minutes
*/

function getCycleStart() {

    const type = scheduleType.value;

    const start = new Date(createdAt);


    if (type === "weekly") {

        start.setDate(
            start.getDate() + 7
        );

    }

    else if (type === "monthly") {

        start.setMonth(
            start.getMonth() + 1
        );

    }

    else if (type === "custom") {

        start.setDate(
            start.getDate() + 7
        );

    }

    else if (type === "5_minutes") {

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
11. MONTHLY PAYOUT
=========================================

Keeps the same day each month.

Example:

January 31
February 28
March 31
*/

function getMonthlyPayout(cycleStartDate, monthOffset) {

    const originalDay =
        cycleStartDate.getDate();

    const payout =
        new Date(cycleStartDate);


    /*
    Move to the first day
    to prevent date overflow.
    */

    payout.setDate(1);

    payout.setMonth(
        payout.getMonth() + monthOffset
    );


    /*
    Get the last day of the month.
    */

    const lastDay =
        new Date(
            payout.getFullYear(),
            payout.getMonth() + 1,
            0
        ).getDate();


    /*
    Use the original day if possible.
    Otherwise use the month's last day.
    */

    payout.setDate(
        Math.min(originalDay, lastDay)
    );

    return payout;

}


/*
=========================================
12. GET ASSIGNED MEMBER
=========================================
*/

function getAssignedMember(slotNumber) {

    const memberId =
        slotMembers[slotNumber];

    if (!memberId) {
        return null;
    }

    return members.find(function (member) {

        return Number(member.id) === Number(memberId);

    }) || null;

}


/*
=========================================
13. GET NEXT AVAILABLE SLOT
=========================================
*/

function getNextAvailableSlot() {

    const count =
        parseInt(memberCount.value) || 0;

    for (let i = 1; i <= count; i++) {

        if (!slotMembers[i]) {
            return i;
        }

    }

    return null;

}


/*
=========================================
14. CHECK IF SLOT CAN BE EDITED
=========================================
*/

function canEditSlot(slotNumber) {

    if (slotNumber === 1) {
        return true;
    }

    return Boolean(
        slotMembers[slotNumber - 1]
    );

}


/*
=========================================
15. REMOVE SLOT
=========================================
*/

function removeSlotAndFollowing(slotNumber) {

    delete slotMembers[slotNumber];

    generateSchedule();

}


/*
=========================================
16. GENERATE SCHEDULE
=========================================
*/

function generateSchedule() {

    const count =
        parseInt(memberCount.value) || 0;

    const type =
        scheduleType.value;


    /*
    REQUIRE MEMBER COUNT
    AND SCHEDULE TYPE
    */

    if (!count || !type) {

        scheduleSection.style.display = "none";

        cycleStart.value = "";
        testingStart.value = "";

        startInfo.textContent =
            "Select a schedule type and enter the member count.";

        return;

    }


    /*
    MAXIMUM MEMBER COUNT
    */

    if (count > 10) {
        memberCount.value = 10;
    }


    /*
    CUSTOM VALIDATION
    */

    if (type === "custom") {

        const days =
            parseInt(customDays.value);

        if (!days || days < 7 || days > 30) {

            scheduleSection.style.display = "none";

            cycleStart.value = "";
            testingStart.value = "";

            startInfo.textContent =
                "Enter a custom payout interval between 7 and 30 days.";

            return;

        }

    }


    /*
    GET CYCLE START
    */

    const start = getCycleStart();

    if (!start) {

        scheduleSection.style.display = "none";

        return;

    }


    /*
    DISPLAY CYCLE START
    */

    cycleStart.value =
        formatDateTime(start);


    /*
    DISPLAY TESTING START
    */

    if (type === "5_minutes") {

        testingStart.value =
            formatDateTime(start);

    }

    else {

        testingStart.value = "";

    }


    /*
    =====================================
    SCHEDULE INFORMATION
    =====================================
    */

    if (type === "weekly") {

        startInfo.textContent =
            "The cycle starts 7 days after creation. Slot 1 is paid on the cycle start date, then every 7 days.";

        scheduleDescription.textContent =
            "Weekly payouts occur every 7 days.";

    }

    else if (type === "monthly") {

        startInfo.textContent =
            "The cycle starts one month after creation. Slot 1 is paid on the cycle start date, then on the same day each month.";

        scheduleDescription.textContent =
            "Monthly payouts occur on the same day each month.";

    }

    else if (type === "custom") {

        const days =
            parseInt(customDays.value);

        startInfo.textContent =
            "The cycle starts 7 days after creation. Slot 1 is paid " +
            days +
            " days after the cycle starts, then every " +
            days +
            " days.";

        scheduleDescription.textContent =
            "Payouts occur every " +
            days +
            " days after the cycle starts.";

    }

    else if (type === "5_minutes") {

        startInfo.textContent =
            "The testing cycle starts exactly 5 minutes after creation.";

        scheduleDescription.textContent =
            "Testing payouts occur every 5 minutes.";

    }


    /*
    =====================================
    CLEAR OLD TABLE
    =====================================
    */

    scheduleBody.innerHTML = "";


    /*
    =====================================
    CREATE SCHEDULE SLOTS
    =====================================
    */

    for (let i = 0; i < count; i++) {

        const slotNumber = i + 1;

        let payoutDate;


        /*
        WEEKLY
        */

        if (type === "weekly") {

            payoutDate = new Date(start);

            payoutDate.setDate(
                payoutDate.getDate() + (i * 7)
            );

        }


        /*
        MONTHLY
        */

        else if (type === "monthly") {

            payoutDate =
                getMonthlyPayout(start, i);

        }


        /*
        CUSTOM
        */

        else if (type === "custom") {

            const days =
                parseInt(customDays.value);

            payoutDate = new Date(start);

            payoutDate.setDate(
                payoutDate.getDate() + ((i + 1) * days)
            );

        }


        /*
        TESTING
        */

        else if (type === "5_minutes") {

            payoutDate = new Date(start);

            payoutDate.setMinutes(
                payoutDate.getMinutes() + (i * 5)
            );

        }


        /*
        FORMAT PAYOUT DATE
        */

        let displayDate;

        if (type === "5_minutes") {

            displayDate =
                formatDateTime(payoutDate);

        }

        else {

            displayDate =
                formatDateOnly(payoutDate);

        }


        /*
        FIND ASSIGNED MEMBER
        */

        const assignedMember =
            getAssignedMember(slotNumber);


        /*
        CREATE MEMBER COLUMN
        */

        let memberHTML;


        /*
        SLOT HAS MEMBER
        */

        if (assignedMember) {

            memberHTML = `
                <div class="assigned-member">

                    <span>
                        ${escapeHTML(assignedMember.name)}
                    </span>

                    <button
                        type="button"
                        class="change-member-btn"
                        onclick="openMemberModal(${slotNumber})"
                    >
                        Change
                    </button>

                    <button
                        type="button"
                        class="remove-member-btn"
                        onclick="removeSlotAndFollowing(${slotNumber})"
                    >
                        Remove
                    </button>

                </div>
            `;

        }


        /*
        SLOT IS EMPTY
        */

        else {

            const nextSlot =
                getNextAvailableSlot();

            if (slotNumber === nextSlot) {

                memberHTML = `
                    <button
                        type="button"
                        class="select-member-btn"
                        onclick="openMemberModal(${slotNumber})"
                    >
                        Select Member
                    </button>
                `;

            }

            else {

                memberHTML = `
                    <span class="slot-locked">
                        🔒 Locked
                    </span>
                `;

            }

        }


        /*
        CREATE TABLE ROW
        */

        const row =
            document.createElement("tr");

        row.innerHTML = `

            <td>
                Slot ${slotNumber}
            </td>

            <td>
                ${displayDate}
            </td>

            <td>
                ${memberHTML}
            </td>

        `;

        scheduleBody.appendChild(row);

    }


    /*
    SHOW SCHEDULE
    */

    scheduleSection.style.display = "block";

}


/*
=========================================
17. OPEN MEMBER MODAL
=========================================
*/

function openMemberModal(slotNumber) {

    /*
    PREVENT SKIPPING SLOTS
    */

    if (!canEditSlot(slotNumber)) {

        alert(
            "Please assign a member to Slot " +
            (slotNumber - 1) +
            " first."
        );

        return;

    }


    currentSlot = slotNumber;

    selectedSlotInfo.textContent =
        "Select a member for Slot " + slotNumber;

    memberList.innerHTML = "";


    /*
    GET MEMBERS ALREADY ASSIGNED
    */

    const assignedMemberIds =
        Object.entries(slotMembers)
            .filter(function ([slot]) {

                return parseInt(slot) !== slotNumber;

            })
            .map(function ([, memberId]) {

                return Number(memberId);

            });


    /*
    CREATE MEMBER OPTIONS
    */

    members.forEach(function (member) {

        /*
        PREVENT DUPLICATE ASSIGNMENTS
        */

        if (
            assignedMemberIds.includes(Number(member.id))
        ) {

            return;

        }


        const label =
            document.createElement("label");

        label.className = "member-option";


        const radio =
            document.createElement("input");

        radio.type = "radio";
        radio.name = "selectedMember";
        radio.value = member.id;


        /*
        KEEP EXISTING SELECTION
        */

        if (
            Number(slotMembers[slotNumber]) === Number(member.id)
        ) {

            radio.checked = true;

        }


        const name =
            document.createTextNode(member.name);


        label.appendChild(radio);
        label.appendChild(name);

        memberList.appendChild(label);

    });


    /*
    SHOW MODAL
    */

    memberModal.style.display = "flex";

}


/*
=========================================
18. CONFIRM MEMBER SELECTION
=========================================
*/

confirmMemberBtn.addEventListener("click", function () {

    const selected =
        document.querySelector(
            'input[name="selectedMember"]:checked'
        );


    if (!selected) {

        alert("Please select a member.");

        return;

    }


    /*
    SAVE MEMBER
    */

    slotMembers[currentSlot] =
        parseInt(selected.value);


    /*
    REFRESH SCHEDULE
    */

    generateSchedule();


    /*
    CLOSE MODAL
    */

    memberModal.style.display = "none";

    currentSlot = null;

});


/*
=========================================
19. CANCEL MEMBER SELECTION
=========================================
*/

cancelMemberBtn.addEventListener("click", function () {

    memberModal.style.display = "none";

    currentSlot = null;

});


/*
=========================================
20. CLOSE MODAL OUTSIDE CLICK
=========================================
*/

memberModal.addEventListener("click", function (event) {

    if (event.target === memberModal) {

        memberModal.style.display = "none";

        currentSlot = null;

    }

});


/*
=========================================
21. FORMAT DATE ONLY
=========================================
*/

function formatDateOnly(date) {

    return date.toLocaleDateString("en-US", {

        year: "numeric",
        month: "short",
        day: "numeric"

    });

}


/*
=========================================
22. FORMAT DATE AND TIME
=========================================
*/

function formatDateTime(date) {

    return date.toLocaleDateString("en-US", {

        year: "numeric",
        month: "short",
        day: "numeric"

    }) + " " + date.toLocaleTimeString("en-US", {

        hour: "numeric",
        minute: "2-digit"

    });

}


/*
=========================================
23. FORMAT MYSQL DATE AND TIME
=========================================

Example:

2026-11-04 09:28:35

This format is sent to PHP.
*/

function formatMySQLDateTime(date) {

    const year =
        date.getFullYear();

    const month =
        String(date.getMonth() + 1).padStart(2, "0");

    const day =
        String(date.getDate()).padStart(2, "0");

    const hours =
        String(date.getHours()).padStart(2, "0");

    const minutes =
        String(date.getMinutes()).padStart(2, "0");

    const seconds =
        String(date.getSeconds()).padStart(2, "0");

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
24. ESCAPE MEMBER NAME
=========================================

Prevents HTML characters in member names
from being interpreted as HTML.
*/

function escapeHTML(value) {

    return String(value).replace(/[&<>"']/g, function (character) {

        const characters = {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        };

        return characters[character];

    });

}


/*
=========================================
25. RAFFLE / ROLLETA
=========================================
*/

function raffleSlots() {

    alert(
        "Raffle / Rolleta feature will be added next."
    );

}


/*
=========================================
26. FORM VALIDATION AND SUBMISSION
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
    HULOG
    */

    if (!deposit.value) {

        alert("Deposit (Hulog) is empty.");

        deposit.focus();

        return;

    }


    const depositValue =
        parseInt(deposit.value);

    if (depositValue < 1 || depositValue > 5000) {

        alert(
            "Deposit (Hulog) must be between ₱1 and ₱5,000."
        );

        deposit.focus();

        return;

    }


    /*
    MEMBER COUNT
    */

    if (!memberCount.value) {

        alert("Member count is empty.");

        memberCount.focus();

        return;

    }


    const memberValue =
        parseInt(memberCount.value);

    if (memberValue < 2 || memberValue > 10) {

        alert(
            "Member count must be between 2 and 10."
        );

        memberCount.focus();

        return;

    }


    /*
    COUNT ASSIGNED MEMBERS
    */

    const assignedSlots =
        Object.keys(slotMembers).filter(function (slot) {

            return (
                slotMembers[slot] !== null &&
                slotMembers[slot] !== undefined
            );

        });

    const assignedCount =
        assignedSlots.length;


    /*
    MEMBER COUNT MUST MATCH
    ASSIGNED MEMBERS
    */

    if (memberValue !== assignedCount) {

        alert(
            "You selected " +
            memberValue +
            " members, but only " +
            assignedCount +
            " members have been assigned.\n\n" +
            "Please assign all members before creating the cycle."
        );

        memberCount.focus();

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

        const days =
            parseInt(customDays.value);

        if (!days || days < 7 || days > 30) {

            alert(
                "Custom payout interval must be between 7 and 30 days."
            );

            customDays.focus();

            return;

        }

    }


    /*
    CHECK MEMBER ASSIGNMENTS
    */

    for (let i = 1; i <= memberValue; i++) {

        if (!slotMembers[i]) {

            alert(
                "Please select a member for Slot " + i + "."
            );

            return;

        }

    }


    /*
    CHECK DUPLICATE MEMBERS
    */

    const assignedMemberIds =
        Object.values(slotMembers);

    const uniqueMemberIds =
        new Set(assignedMemberIds);

    if (assignedMemberIds.length !== uniqueMemberIds.size) {

        alert(
            "A member cannot be assigned to more than one slot."
        );

        return;

    }


    /*
    GET THE SAME CYCLE START
    USED BY THE SCHEDULE PREVIEW
    */

    const cycleStartDate =
        getCycleStart();

    if (!cycleStartDate) {

        alert("Please select a valid schedule type.");

        return;

    }


    /*
    FORMAT DATE FOR MYSQL
    */

    const formattedCycleStart =
        formatMySQLDateTime(cycleStartDate);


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

        cycle_start: formattedCycleStart,

        slot_members: slotMembers

    };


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

        }

        else {

            alert(
                "Failed to create cycle:\n\n" + data.message
            );

        }

    })

    .catch(function (error) {

        console.error(error);

        alert(
            "Something went wrong while saving the cycle."
        );

    });

});


/*
=========================================
27. INITIAL CALCULATIONS
=========================================
*/

calculateSahod();


/*
=========================================
28. INCREASE MEMBER COUNT
=========================================
*/

const decreaseMember =
    document.getElementById("decreaseMember");

const increaseMember =
    document.getElementById("increaseMember");


increaseMember.addEventListener("click", function () {

    let count =
        parseInt(memberCount.value) || 1;

    if (count < 10) {

        memberCount.value = count + 1;

        calculateSahod();
        generateSchedule();

    }

});


/*
=========================================
29. DECREASE MEMBER COUNT
=========================================
*/

decreaseMember.addEventListener("click", function () {

    let count =
        parseInt(memberCount.value) || 2;

    if (count > 2) {

        memberCount.value = count - 1;


        /*
        REMOVE ASSIGNMENTS BEYOND
        THE NEW MEMBER COUNT
        */

        Object.keys(slotMembers).forEach(function (slot) {

            if (
                parseInt(slot) >
                parseInt(memberCount.value)
            ) {

                delete slotMembers[slot];

            }

        });


        calculateSahod();
        generateSchedule();

    }

});