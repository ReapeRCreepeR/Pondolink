<?php

session_start();

header("Content-Type: application/json");

require_once "../db.php";


/*
=====================================
CHECK ADMIN LOGIN
=====================================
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
=====================================
GET JSON DATA
=====================================
*/

$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (!$data) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid data received."
    ]);

    exit;
}


/*
=====================================
GET VALUES
=====================================
*/

$cycle_name =
    trim($data['cycle_name'] ?? '');

$deposit =
    (int) ($data['deposit'] ?? 0);

$member_count =
    (int) ($data['member_count'] ?? 0);

$schedule_type =
    $data['schedule_type'] ?? '';

$custom_days =
    isset($data['custom_days'])
        ? (int) $data['custom_days']
        : null;

$cycle_start =
    $data['cycle_start'] ?? '';

$slot_members =
    $data['slot_members'] ?? [];


/*
=====================================
VALIDATE BASIC DATA
=====================================
*/

if ($cycle_name === '') {

    echo json_encode([
        "success" => false,
        "message" => "Cycle name is required."
    ]);

    exit;
}


if ($deposit < 1 || $deposit > 5000) {

    echo json_encode([
        "success" => false,
        "message" => "Deposit must be between ₱1 and ₱5,000."
    ]);

    exit;
}


if ($member_count < 2 || $member_count > 10) {

    echo json_encode([
        "success" => false,
        "message" => "Member count must be between 2 and 10."
    ]);

    exit;
}


/*
=====================================
VALIDATE SCHEDULE TYPE
=====================================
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


/*
=====================================
VALIDATE CUSTOM DAYS
=====================================
*/

if ($schedule_type === "custom") {

    if (
        $custom_days < 7 ||
        $custom_days > 30
    ) {

        echo json_encode([
            "success" => false,
            "message" => "Custom interval must be between 7 and 30 days."
        ]);

        exit;
    }
}


/*
=====================================
VALIDATE CYCLE START DATE
=====================================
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
=====================================
VALIDATE SLOT COUNT
=====================================
*/

if (!is_array($slot_members)) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid member assignments."
    ]);

    exit;
}


if (count($slot_members) !== $member_count) {

    echo json_encode([
        "success" => false,
        "message" => "Assigned members do not match the member count."
    ]);

    exit;
}


/*
=====================================
CHECK DUPLICATE MEMBERS
=====================================
*/

$member_ids = [];

foreach ($slot_members as $slot => $member_id) {

    $member_id = (int) $member_id;

    if ($member_id <= 0) {

        echo json_encode([
            "success" => false,
            "message" => "Invalid member ID."
        ]);

        exit;
    }

    $member_ids[] = $member_id;
}


if (
    count($member_ids) !==
    count(array_unique($member_ids))
) {

    echo json_encode([
        "success" => false,
        "message" => "A member cannot be assigned to multiple slots."
    ]);

    exit;
}


/*
=====================================
CHECK MEMBERS BELONG TO ADMIN GROUP
=====================================
*/

$checkMember = $conn->prepare(
    "SELECT id
     FROM member_log
     WHERE id = ?
     AND group_id = ?"
);

if (!$checkMember) {

    echo json_encode([
        "success" => false,
        "message" => "Member check failed: " . $conn->error
    ]);

    exit;
}


foreach ($member_ids as $member_id) {

    $checkMember->bind_param(
        "ii",
        $member_id,
        $group_id
    );

    if (!$checkMember->execute()) {

        $checkMember->close();

        echo json_encode([
            "success" => false,
            "message" => "Failed to verify member."
        ]);

        exit;
    }


    $result =
        $checkMember->get_result();


    if ($result->num_rows === 0) {

        $checkMember->close();

        echo json_encode([
            "success" => false,
            "message" => "One or more selected members do not belong to your organization."
        ]);

        exit;
    }
}


$checkMember->close();


/*
=====================================
CALCULATE TOTAL PAYOUT
=====================================
*/

$total_payout =
    $deposit * $member_count;


/*
=====================================
START DATABASE TRANSACTION
=====================================
*/

$conn->begin_transaction();


try {


    /*
    =====================================
    INSERT CYCLE
    =====================================
    */

    $stmt = $conn->prepare(
        "INSERT INTO cycles
        (
            name,
            contribution_amount,
            frequency,
            start_date,
            group_id,
            total_payout,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?, 'pending')"
    );


    if (!$stmt) {

        throw new Exception(
            "Cycle prepare failed: " . $conn->error
        );
    }


    $stmt->bind_param(
        "sdssid",
        $cycle_name,
        $deposit,
        $schedule_type,
        $cycle_start,
        $group_id,
        $total_payout
    );


    if (!$stmt->execute()) {

        throw new Exception(
            "Failed to create cycle: " .
            $stmt->error
        );
    }


    /*
    =====================================
    GET NEW CYCLE ID
    =====================================
    */

    $cycle_id =
        $conn->insert_id;


    $stmt->close();


    /*
    =====================================
    PREPARE SLOT INSERT
    =====================================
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
    =====================================
    PREPARE CONTRIBUTION INSERT
    =====================================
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
            "Contribution prepare failed: " .
            $conn->error
        );
    }


    /*
    =====================================
    INSERT SLOTS + CONTRIBUTIONS
    =====================================
    */

    foreach ($slot_members as $slot => $member_id) {

        $slot_number =
            (int) $slot;

        $member_id =
            (int) $member_id;


        /*
        ---------------------------------
        Calculate payout date
        ---------------------------------
        */

        $slotDate =
            new DateTime($cycle_start);


        if ($schedule_type === "weekly") {

            $days =
                ($slot_number - 1) * 7;

            $slotDate->modify(
                "+$days days"
            );

        } elseif ($schedule_type === "monthly") {

            $months =
                $slot_number - 1;

            $slotDate->modify(
                "+$months month"
            );

        } elseif ($schedule_type === "custom") {

            $days =
                ($slot_number - 1) * $custom_days;

            $slotDate->modify(
                "+$days days"
            );

        } elseif ($schedule_type === "5_minutes") {

            $minutes =
                ($slot_number - 1) * 5;

            $slotDate->modify(
                "+$minutes minutes"
            );
        }


        $scheduled_date =
            $slotDate->format("Y-m-d H:i:s");


        /*
        ---------------------------------
        INSERT SLOT
        ---------------------------------
        */

        $slotStmt->bind_param(
            "iiis",
            $cycle_id,
            $slot_number,
            $member_id,
            $scheduled_date
        );


        if (!$slotStmt->execute()) {

            throw new Exception(
                "Failed to save Slot " .
                $slot_number .
                ": " .
                $slotStmt->error
            );
        }


        /*
        ---------------------------------
        GET NEW SLOT ID
        ---------------------------------
        */

        $slot_id =
            $conn->insert_id;


        /*
        ---------------------------------
        INSERT CONTRIBUTION
        ---------------------------------
        */

        $contributionStmt->bind_param(
            "iiid",
            $cycle_id,
            $slot_id,
            $member_id,
            $deposit
        );


        if (!$contributionStmt->execute()) {

            throw new Exception(
                "Failed to create contribution for Slot " .
                $slot_number .
                ": " .
                $contributionStmt->error
            );
        }
    }


    /*
    =====================================
    CLOSE STATEMENTS
    =====================================
    */

    $slotStmt->close();

    $contributionStmt->close();


    /*
    =====================================
    EVERYTHING SUCCESSFUL
    =====================================
    */

    $conn->commit();


    echo json_encode([
        "success" => true,
        "message" => "Cycle created successfully.",
        "cycle_id" => $cycle_id
    ]);


} catch (Exception $e) {

    /*
    =====================================
    SOMETHING FAILED
    =====================================
    */

    $conn->rollback();


    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}


$conn->close();

?>