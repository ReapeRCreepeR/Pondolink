
<?php

session_start();
date_default_timezone_set("Asia/Manila");

header("Content-Type: application/json");

require_once "../db.php";

/*
=========================================
1. CHECK ADMIN SESSION
=========================================
*/

if (!isset($_SESSION['admin_id'])) {
    echo json_encode([
        "success" => false,
        "message" => "Admin session not found."
    ]);
    exit;
}

$group_id = (int) $_SESSION['admin_id'];

/*
=========================================
2. RECEIVE CYCLE DATA
=========================================
*/

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid data received."
    ]);
    exit;
}

$cycle_name = trim($data['cycle_name'] ?? '');

$deposit = filter_var(
    $data['deposit'] ?? null,
    FILTER_VALIDATE_INT
);

$member_count = filter_var(
    $data['member_count'] ?? null,
    FILTER_VALIDATE_INT
);

$schedule_type = $data['schedule_type'] ?? '';

$custom_days = isset($data['custom_days'])
    ? filter_var($data['custom_days'], FILTER_VALIDATE_INT)
    : null;

$cycle_start = $data['cycle_start'] ?? '';

$selected_members = $data['selected_members'] ?? [];

/*
=========================================
3. VALIDATE CYCLE NAME
=========================================
*/

if ($cycle_name === '') {
    echo json_encode([
        "success" => false,
        "message" => "Cycle name is required."
    ]);
    exit;
}

/*
=========================================
4. VALIDATE DEPOSIT
=========================================
*/

if (
    $deposit === false ||
    $deposit < 1 ||
    $deposit > 5000
) {
    echo json_encode([
        "success" => false,
        "message" => "Deposit must be between ₱1 and ₱5,000."
    ]);
    exit;
}

/*
=========================================
5. VALIDATE MEMBER COUNT
=========================================
*/

if (
    $member_count === false ||
    $member_count < 2 ||
    $member_count > 10
) {
    echo json_encode([
        "success" => false,
        "message" => "Member count must be between 2 and 10."
    ]);
    exit;
}

/*
=========================================
6. VALIDATE SCHEDULE TYPE
=========================================
*/

$allowed_schedules = [
    "weekly",
    "monthly",
    "custom",
    "5_minutes"
];

if (!in_array($schedule_type, $allowed_schedules, true)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid schedule type."
    ]);
    exit;
}

if ($schedule_type === "custom") {

    if (
        $custom_days === false ||
        $custom_days === null ||
        $custom_days < 7 ||
        $custom_days > 30
    ) {
        echo json_encode([
            "success" => false,
            "message" => "Custom interval must be between 7 and 30 days."
        ]);
        exit;
    }

} else {

    $custom_days = null;

}

/*
=========================================
7. VALIDATE CYCLE START DATE
=========================================
*/

$dateObject = DateTime::createFromFormat(
    "Y-m-d H:i:s",
    $cycle_start
);

if (
    !$dateObject ||
    $dateObject->format("Y-m-d H:i:s") !== $cycle_start
) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid cycle start date."
    ]);
    exit;
}

/*
=========================================
8. VALIDATE SELECTED MEMBERS
=========================================
*/

if (!is_array($selected_members)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid selected members."
    ]);
    exit;
}

if (count($selected_members) !== $member_count) {
    echo json_encode([
        "success" => false,
        "message" => "Selected members do not match the member count."
    ]);
    exit;
}

$member_ids = [];

foreach ($selected_members as $member_id) {

    $member_id = filter_var(
        $member_id,
        FILTER_VALIDATE_INT
    );

    if ($member_id === false || $member_id <= 0) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid member ID."
        ]);
        exit;
    }

    $member_ids[] = $member_id;
}

/*
=========================================
9. PREVENT DUPLICATE MEMBERS
=========================================
*/

if (count($member_ids) !== count(array_unique($member_ids))) {
    echo json_encode([
        "success" => false,
        "message" => "A member cannot participate more than once."
    ]);
    exit;
}

/*
=========================================
10. RANDOMIZE PAYOUT ORDER
=========================================

The admin selects participants.

PHP determines their payout positions.

The randomized order is saved permanently.
*/

shuffle($member_ids);

/*
=========================================
11. CALCULATE TOTAL PAYOUT
=========================================
*/

$total_payout = $deposit * $member_count;

$transactionStarted = false;

try {

    /*
    =========================================
    12. START DATABASE TRANSACTION
    =========================================
    */

    $conn->begin_transaction();

    $transactionStarted = true;

    /*
    =========================================
    13. VERIFY MEMBER OWNERSHIP
    =========================================
    */

    $checkMember = $conn->prepare(
        "SELECT id
         FROM member_log
         WHERE id = ?
         AND group_id = ?
         FOR UPDATE"
    );

    if (!$checkMember) {
        throw new Exception(
            "Member verification failed: " . $conn->error
        );
    }

    foreach ($member_ids as $member_id) {

        $checkMember->bind_param(
            "ii",
            $member_id,
            $group_id
        );

        if (!$checkMember->execute()) {
            throw new Exception(
                "Failed to verify selected members: " .
                $checkMember->error
            );
        }

        $result = $checkMember->get_result();

        if ($result->num_rows === 0) {
            throw new Exception(
                "One or more selected members do not belong to your organization."
            );
        }

    }

    $checkMember->close();

    /*
    =========================================
    14. CREATE CYCLE
    =========================================
    */

    $stmt = $conn->prepare(
        "INSERT INTO cycles
        (
            name,
            contribution_amount,
            frequency,
            custom_days,
            start_date,
            group_id,
            total_payout,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
    );

    if (!$stmt) {
        throw new Exception(
            "Cycle prepare failed: " . $conn->error
        );
    }

    $stmt->bind_param(
        "sdsisid",
        $cycle_name,
        $deposit,
        $schedule_type,
        $custom_days,
        $cycle_start,
        $group_id,
        $total_payout
    );

    if (!$stmt->execute()) {
        throw new Exception(
            "Failed to create cycle: " . $stmt->error
        );
    }

    $cycle_id = $conn->insert_id;

    $stmt->close();

    /*
    =========================================
    15. REGISTER CYCLE PARTICIPANTS
    =========================================
    */

    $participationStmt = $conn->prepare(
        "INSERT INTO cycle_member_participation
        (
            cycle_id,
            member_id,
            status
        )
        VALUES (?, ?, 'active')"
    );

    if (!$participationStmt) {
        throw new Exception(
            "Participation prepare failed: " . $conn->error
        );
    }

    foreach ($member_ids as $member_id) {

        $participationStmt->bind_param(
            "ii",
            $cycle_id,
            $member_id
        );

        if (!$participationStmt->execute()) {
            throw new Exception(
                "Failed to register participant: " .
                $participationStmt->error
            );
        }

    }

    $participationStmt->close();

    /*
    =========================================
    16. PREPARE SLOT INSERT
    =========================================
    */

    $slotStmt = $conn->prepare(
        "INSERT INTO cycle_slots
        (
            cycle_id,
            slot_number,
            member_id,
            scheduled_date
        )
        VALUES (?, ?, ?, ?)"
    );

    if (!$slotStmt) {
        throw new Exception(
            "Slot prepare failed: " . $conn->error
        );
    }

    /*
    =========================================
    17. PREPARE CONTRIBUTION INSERT
    =========================================
    */

    $contributionStmt = $conn->prepare(
        "INSERT INTO contribution
        (
            cycle_id,
            slot_id,
            member_id,
            amount,
            status
        )
        VALUES (?, ?, ?, ?, 'pending')"
    );

    if (!$contributionStmt) {
        throw new Exception(
            "Contribution prepare failed: " . $conn->error
        );
    }

    /*
    =========================================
    18. PREPARE PAYOUT INSERT
    =========================================
    */

    $payoutStmt = $conn->prepare(
        "INSERT INTO payout
        (
            cycle_id,
            slot_id,
            recipient_id,
            amount,
            status
        )
        VALUES (?, ?, ?, ?, 'pending')"
    );

    if (!$payoutStmt) {
        throw new Exception(
            "Payout prepare failed: " . $conn->error
        );
    }

    /*
    =========================================
    19. CREATE RANDOMIZED PAYOUT SLOTS
    =========================================
    */

    $startDate = new DateTimeImmutable($cycle_start);

    for ($index = 0; $index < $member_count; $index++) {

        $slot_number = $index + 1;

        // Randomized recipient for this slot
        $recipient_id = $member_ids[$index];

        /*
        CALCULATE PAYOUT DATE
        */

        if ($schedule_type === "weekly") {

            $days = ($slot_number - 1) * 7;

            $slotDate = $startDate->modify(
                "+$days days"
            );

        } elseif ($schedule_type === "monthly") {

            /*
            Clamp monthly dates to the last valid
            day of the target month.

            Example:
            January 31 -> February 28 -> March 31
            */

            $months = $slot_number - 1;

            $year = (int) $startDate->format("Y");
            $month = (int) $startDate->format("n");
            $day = (int) $startDate->format("j");

            $firstOfMonth = $startDate->setDate(
                $year,
                $month,
                1
            );

            $targetMonth = $firstOfMonth->modify(
                "+$months months"
            );

            $lastDay = (int) $targetMonth
                ->modify("last day of this month")
                ->format("j");

            $slotDate = $targetMonth->setDate(
                (int) $targetMonth->format("Y"),
                (int) $targetMonth->format("n"),
                min($day, $lastDay)
            );

        } elseif ($schedule_type === "custom") {

            $days = ($slot_number - 1) * $custom_days;

            $slotDate = $startDate->modify(
                "+$days days"
            );

        } elseif ($schedule_type === "5_minutes") {

            $minutes = ($slot_number - 1) * 5;

            $slotDate = $startDate->modify(
                "+$minutes minutes"
            );

        }

        $scheduled_date = $slotDate->format(
            "Y-m-d H:i:s"
        );

        /*
        INSERT SLOT
        */

        $slotStmt->bind_param(
            "iiis",
            $cycle_id,
            $slot_number,
            $recipient_id,
            $scheduled_date
        );

        if (!$slotStmt->execute()) {
            throw new Exception(
                "Failed to save Slot " .
                $slot_number . ": " . $slotStmt->error
            );
        }

        $slot_id = $conn->insert_id;

        /*
        INSERT CONTRIBUTION FOR EVERY PARTICIPANT
        */

        foreach ($member_ids as $contributor_id) {

            $contributionStmt->bind_param(
                "iiid",
                $cycle_id,
                $slot_id,
                $contributor_id,
                $deposit
            );

            if (!$contributionStmt->execute()) {
                throw new Exception(
                    "Failed to create contribution for Slot " .
                    $slot_number . ": " .
                    $contributionStmt->error
                );
            }

        }

        /*
        INSERT ONE PAYOUT FOR THIS SLOT
        */

        $payoutStmt->bind_param(
            "iiid",
            $cycle_id,
            $slot_id,
            $recipient_id,
            $total_payout
        );

        if (!$payoutStmt->execute()) {
            throw new Exception(
                "Failed to create payout for Slot " .
                $slot_number . ": " .
                $payoutStmt->error
            );
        }

    }

    /*
    =========================================
    20. CLOSE STATEMENTS
    =========================================
    */

    $slotStmt->close();
    $contributionStmt->close();
    $payoutStmt->close();

    /*
    =========================================
    21. COMMIT TRANSACTION
    =========================================
    */

    $conn->commit();

    $transactionStarted = false;

    echo json_encode([
        "success" => true,
        "message" => "Cycle created successfully.",
        "cycle_id" => $cycle_id,
        "redirect" => "/OnlinePaluwaganSystem/admin/view-cycles/view-cycles.php"
    ]);

    exit;

} catch (Throwable $e) {

    /*
    ROLLBACK ALL CHANGES IF ANY STEP FAILS
    */

    if ($transactionStarted) {
        $conn->rollback();
    }

    error_log(
        "PondoLink cycle creation error: " . $e->getMessage()
    );

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);

}

$conn->close();

?>
