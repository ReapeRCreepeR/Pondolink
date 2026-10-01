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
MEMBER MODAL ELEMENTS
=========================================
*/

const memberModal =
    document.getElementById("memberModal");

const selectedSlotInfo =
    document.getElementById("selectedSlotInfo");

const memberList =
    document.getElementById("memberList");

const cancelMemberBtn =
    document.getElementById("cancelMemberBtn");

const confirmMemberBtn =
    document.getElementById("confirmMemberBtn");




/*
=========================================
SELECTED MEMBERS
=========================================

Example:

slotMembers[1] = 3

Means:

Slot 1 = Member ID 3
*/

const slotMembers = {};


/*
=========================================
CURRENT SLOT
=========================================
*/

let currentSlot = null;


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


/*
=========================================
DEPOSIT
=========================================
*/

deposit.addEventListener(
    "input",
    function () {

        /*
        Maximum = ₱5,000
        */

        if (
            parseInt(deposit.value) > 5000
        ) {

            deposit.value = 5000;

        }


        /*
        Minimum = ₱1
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
        Maximum = 10 members
        */

        if (
            parseInt(memberCount.value) > 10
        ) {

            memberCount.value = 10;

        }


        /*
        Minimum = 1 member
        */

        if (
            parseInt(memberCount.value) < 1 &&
            memberCount.value !== ""
        ) {

            memberCount.value = 1;

        }


        /*
        =========================================
        REMOVE SLOTS THAT NO LONGER EXIST
        =========================================

        Example:

        Old count = 10
        New count = 5

        Automatically remove:

        Slot 6
        Slot 7
        Slot 8
        Slot 9
        Slot 10
        */

        const newCount =
            parseInt(memberCount.value) || 0;

        Object.keys(slotMembers).forEach(
            function (slot) {

                if (
                    parseInt(slot) > newCount
                ) {

                    delete slotMembers[slot];

                }

            }
        );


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
        CUSTOM
        */

        if (
            this.value === "custom"
        ) {

            customBox.style.display =
                "block";

        }


        /*
        TESTING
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


/*
=========================================
CUSTOM DAYS
=========================================
*/

customDays.addEventListener(
    "input",
    function () {

        /*
        Maximum = 30 days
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

Keeps the same day each month.

Example:

January 31
February → February 28
March → March 31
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
    Move to first day first
    to prevent date overflow.
    */

    payout.setDate(1);


    payout.setMonth(
        payout.getMonth() + monthOffset
    );


    /*
    Get last day of target month.
    */

    const lastDay =
        new Date(
            payout.getFullYear(),
            payout.getMonth() + 1,
            0
        ).getDate();


    /*
    Use original day if possible.
    Otherwise use last day.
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
GET ASSIGNED MEMBER
=========================================
*/

function getAssignedMember(slotNumber) {

    const memberId =
        slotMembers[slotNumber];

    if (!memberId) {
        return null;
    }

    return members.find(
        function (member) {

            return member.id === memberId;

        }
    ) || null;

}


/*
=========================================
GET NEXT AVAILABLE SLOT
=========================================

The admin must assign slots in order.

Example:

Slot 1 filled
Slot 2 empty

Next slot = 2
*/

function getNextAvailableSlot() {

    const count =
        parseInt(memberCount.value) || 0;

    for (
        let i = 1;
        i <= count;
        i++
    ) {

        if (
            !slotMembers[i]
        ) {

            return i;

        }

    }

    return null;

}


/*
=========================================
CHECK IF SLOT CAN BE EDITED
=========================================

Rules:

Slot 1 can always be edited.

Slot 2 can only be edited if Slot 1
already has a member.

Slot 3 can only be edited if Slot 2
already has a member.

And so on.
*/

function canEditSlot(slotNumber) {

    if (
        slotNumber === 1
    ) {

        return true;

    }


    return Boolean(
        slotMembers[slotNumber - 1]
    );

}


/*
=========================================
REMOVE SLOT AND EVERYTHING AFTER IT
=========================================

This keeps the payout order continuous.

Example:

Slot 1 → David
Slot 2 → Maria
Slot 3 → Juan
Slot 4 → Ana

Remove Slot 2

Result:

Slot 1 → David
Slot 2 → Empty
Slot 3 → Empty
Slot 4 → Empty

The admin must assign Slot 2 again
before continuing.
*/
function removeSlotAndFollowing(slotNumber) {

    /*
    Remove ONLY this slot.
    Keep all other assigned members.
    */

    delete slotMembers[slotNumber];

    generateSchedule();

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
    CUSTOM VALIDATION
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
    GET CYCLE START
    */

    const start =
        getCycleStart();


    if (!start) {

        scheduleSection.style.display =
            "none";

        return;

    }


    /*
    DISPLAY CYCLE START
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
    =====================================
    CLEAR OLD TABLE
    =====================================
    */

    scheduleBody.innerHTML = "";


    /*
    =====================================
    CREATE SLOTS
    =====================================
    */

    for (
        let i = 0;
        i < parseInt(memberCount.value);
        i++
    ) {

        const slotNumber =
            i + 1;


        let payoutDate;


        /*
        =================================
        WEEKLY
        =================================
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
        5 MINUTES
        =================================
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
        FORMAT DATE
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

        }

        else {

            displayDate =
                formatDateOnly(
                    payoutDate
                );

        }


        /*
        =================================
        FIND ASSIGNED MEMBER
        =================================
        */

        const assignedMember =
            getAssignedMember(
                slotNumber
            );


        /*
        =================================
        MEMBER COLUMN
        =================================
        */

        let memberHTML;


        /*
        =================================
        SLOT HAS MEMBER
        =================================
        */

        if (
            assignedMember
        ) {

            memberHTML = `
                <div class="assigned-member">

                    <span>
                        ${assignedMember.name}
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
        =================================
        SLOT IS EMPTY
        =================================
        */

        else {

            /*
            Only the NEXT slot can be selected.
            */

            const nextSlot =
                getNextAvailableSlot();


            if (
                slotNumber === nextSlot
            ) {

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


            /*
            FUTURE SLOT
            */

            else {

                memberHTML = `
                    <span class="slot-locked">
                        🔒 Locked
                    </span>
                `;

            }

        }


        /*
        =================================
        CREATE TABLE ROW
        =================================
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
    =====================================
    SHOW SCHEDULE
    =====================================
    */

    scheduleSection.style.display =
        "block";

}


/*
=========================================
OPEN MEMBER MODAL
=========================================
*/


function openMemberModal(
    slotNumber
) {

    /*
    =====================================
    PREVENT SKIPPING SLOTS
    =====================================
    */

    if (
        !canEditSlot(slotNumber)
    ) {

        alert(
            "Please assign a member to Slot " +
            (slotNumber - 1) +
            " first."
        );

        return;

    }


    currentSlot =
        slotNumber;


    selectedSlotInfo.textContent =
        "Select a member for Slot " +
        slotNumber;


    memberList.innerHTML = "";


    /*
    =====================================
    GET MEMBERS ALREADY ASSIGNED
    =====================================
    */

    const assignedMemberIds =
        Object.entries(slotMembers)
            .filter(
                function ([slot]) {

                    return (
                        parseInt(slot) !==
                        slotNumber
                    );

                }
            )
            .map(
                function ([, memberId]) {

                    return memberId;

                }
            );


    /*
    =====================================
    CREATE MEMBER OPTIONS
    =====================================
    */

    members.forEach(
        function(member) {

            /*
            Don't allow the same member
            in another slot.
            */

            if (
                assignedMemberIds.includes(
                    member.id
                )
            ) {

                return;

            }


            const label =
                document.createElement(
                    "label"
                );


            label.className =
                "member-option";


            const radio =
                document.createElement(
                    "input"
                );


            radio.type =
                "radio";


            radio.name =
                "selectedMember";


            radio.value =
                member.id;


            /*
            Keep existing selection checked
            when changing a member.
            */

            if (
                slotMembers[slotNumber] ===
                member.id
            ) {

                radio.checked =
                    true;

            }


            const name =
                document.createTextNode(
                    member.name
                );


            label.appendChild(
                radio
            );


            label.appendChild(
                name
            );


            memberList.appendChild(
                label
            );

        }
    );


    /*
    =====================================
    SHOW MODAL
    =====================================
    */

    memberModal.style.display =
        "flex";

}


/*
=========================================
CONFIRM MEMBER
=========================================
*/

confirmMemberBtn.addEventListener(
    "click",
    function() {

        const selected =
            document.querySelector(
                'input[name="selectedMember"]:checked'
            );


        /*
        No member selected
        */

        if (
            !selected
        ) {

            alert(
                "Please select a member."
            );

            return;

        }


        /*
        =====================================
        SAVE MEMBER TO CURRENT SLOT
        =====================================
        */

        slotMembers[currentSlot] =
            parseInt(
                selected.value
            );


        /*
        =====================================
        REGENERATE TABLE
        =====================================
        */

        generateSchedule();


        /*
        =====================================
        CLOSE MODAL
        =====================================
        */

        memberModal.style.display =
            "none";


        currentSlot =
            null;

    }
);


/*
=========================================
CANCEL MEMBER SELECTION
=========================================
*/

cancelMemberBtn.addEventListener(
    "click",
    function() {

        memberModal.style.display =
            "none";

        currentSlot =
            null;

    }
);


/*
=========================================
CLOSE MODAL WHEN CLICKING OUTSIDE
=========================================
*/

memberModal.addEventListener(
    "click",
    function(event) {

        if (
            event.target ===
            memberModal
        ) {

            memberModal.style.display =
                "none";

            currentSlot =
                null;

        }

    }
);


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
        =====================================
        CYCLE NAME
        =====================================
        */

        const cycleName =
            document
                .getElementById("cycle_name")
                .value
                .trim();


        if (
            !cycleName
        ) {

            alert(
                "Cycle name is empty."
            );

            document
                .getElementById("cycle_name")
                .focus();

            return;

        }


        /*
        =====================================
        HULOG
        =====================================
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
            parseInt(
                deposit.value
            );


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
        =====================================
        MEMBER COUNT
        =====================================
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
            parseInt(
                memberCount.value
            );


        if (
            memberValue < 2 ||
            memberValue > 10
        ) {

            alert(
                "Member count must be between 2 and 10."
            );

            memberCount.focus();

            return;

        }


        /*
        =====================================
        COUNT ASSIGNED MEMBERS
        =====================================
        */

        const assignedSlots =
            Object.keys(slotMembers)
                .filter(
                    function(slot) {

                        return (
                            slotMembers[slot] !== null &&
                            slotMembers[slot] !== undefined
                        );

                    }
                );


        const assignedCount =
            assignedSlots.length;


        /*
        =====================================
        MEMBER COUNT MUST MATCH
        ASSIGNED MEMBERS
        =====================================
        */

        if (
            memberValue !== assignedCount
        ) {

            alert(
                "You selected " +
                memberValue +
                " members, but only " +
                assignedCount +
                " member" +
                (assignedCount === 1 ? "" : "s") +
                " have been assigned.\n\n" +
                "Please change the member count to exactly " +
                assignedCount +
                " before creating the cycle."
            );

            memberCount.focus();

            return;

        }


        /*
        =====================================
        SCHEDULE TYPE
        =====================================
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
        =====================================
        CUSTOM
        =====================================
        */

        if (
            scheduleType.value ===
            "custom"
        ) {

            const days =
                parseInt(
                    customDays.value
                );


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
        =====================================
        CHECK MEMBER ASSIGNMENTS
        =====================================
        */

        for (
            let i = 1;
            i <= memberValue;
            i++
        ) {

            if (
                !slotMembers[i]
            ) {

                alert(
                    "Please select a member for Slot " +
                    i +
                    "."
                );

                return;

            }

        }


        /*
        =====================================
        CHECK FOR DUPLICATE MEMBERS
        =====================================
        */

        const assignedMemberIds =
            Object.values(slotMembers);


        const uniqueMemberIds =
            new Set(
                assignedMemberIds
            );


        if (
            assignedMemberIds.length !==
            uniqueMemberIds.size
        ) {

            alert(
                "A member cannot be assigned to more than one slot."
            );

            return;

        }


        /*
        =====================================
        EVERYTHING IS VALID
        =====================================
        */

    const cycleStartDate = new Date(cycleStart.value);
    const formattedCycleStart =
    cycleStartDate.getFullYear() +
    "-" +
    String(cycleStartDate.getMonth() + 1).padStart(2, "0") +
    "-" +
    String(cycleStartDate.getDate()).padStart(2, "0") +
    " " +
    String(cycleStartDate.getHours()).padStart(2, "0") +
    ":" +
    String(cycleStartDate.getMinutes()).padStart(2, "0") +
    ":00";

    const cycleData = {
    cycle_name: cycleName,
    deposit: depositValue,
    member_count: memberValue,
    schedule_type: scheduleType.value,
    custom_days: scheduleType.value === "custom"
        ? parseInt(customDays.value)
        : null,
        cycle_start: formattedCycleStart,
    slot_members: slotMembers
};

fetch("save_cycle.php", {
    method: "POST",
    headers: {
        "Content-Type": "application/json"
    },
    body: JSON.stringify(cycleData)
})
.then(function(response) {
    return response.json();
})
.then(function(data) {

    if (data.success) {
        alert("Cycle created successfully!");
        console.log("New Cycle ID:", data.cycle_id);
    } else {
        alert("Failed to create cycle:\n\n" + data.message);
    }

})
.catch(function(error) {

    console.error(error);

    alert("Something went wrong while saving the cycle.");

});

    }
);


/*
=========================================
INITIAL SAHOD
=========================================
*/

calculateSahod();


/*
=========================================
INITIAL SAHOD
=========================================
*/

calculateSahod();

const decreaseMember =
    document.getElementById("decreaseMember");

const increaseMember =
    document.getElementById("increaseMember");


increaseMember.addEventListener("click", function () {

    let count =
        parseInt(memberCount.value) || 1;

    if (count < 10) {

        memberCount.value =
            count + 1;

        generateSchedule();

    }

});


decreaseMember.addEventListener(
    "click",
    function () {

        let count =
            parseInt(memberCount.value) || 2;


        if (count > 2) {

            memberCount.value =
                count - 1;


            /*
            Remove only slots beyond
            the new member count.
            */

            Object.keys(slotMembers).forEach(
                function (slot) {

                    if (
                        parseInt(slot) >
                        parseInt(memberCount.value)
                    ) {

                        delete slotMembers[slot];

                    }

                }
            );


            generateSchedule();

        }

    }
);
