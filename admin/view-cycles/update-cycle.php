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
GET FORM DATA
=====================================
*/

$cycle_id =
    isset($_POST['cycle_id'])
        ? (int) $_POST['cycle_id']
        : 0;

$cycle_name =
    trim($_POST['cycle_name'] ?? '');

$deposit =
    isset($_POST['deposit'])
        ? (int) $_POST['deposit']
        : 0;


/*
=====================================
VALIDATE CYCLE ID
=====================================
*/

if ($cycle_id <= 0) {

    die("Invalid cycle ID.");
}


/*
=====================================
VALIDATE CYCLE NAME
=====================================
*/

if ($cycle_name === '') {

    die("Cycle name is required.");
}


/*
=====================================
GET EXISTING CYCLE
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

$result =
    $stmt->get_result();

$cycle =
    $result->fetch_assoc();

$stmt->close();


/*
=====================================
CHECK CYCLE EXISTS
=====================================
*/

if (!$cycle) {

    die(
        "Cycle not found or you do not have permission to edit it."
    );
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
IF CYCLE HAS STARTED
=====================================

Only the cycle name can be changed.

The deposit, schedule, members,
positions, and payout dates must
remain unchanged.
*/

if ($cycleStarted) {

    $updateName = $conn->prepare("
        UPDATE cycles

        SET
            name = ?

        WHERE id = ?
        AND group_id = ?
    ");

    if (!$updateName) {

        die(
            "Update prepare failed: " .
            $conn->error
        );
    }


    $updateName->bind_param(
        "sii",
        $cycle_name,
        $cycle_id,
        $group_id
    );


    if (!$updateName->execute()) {

        die(
            "Failed to update cycle name: " .
            $updateName->error
        );
    }


    $updateName->close();


    /*
    =====================================
    RETURN TO VIEW CYCLES
    =====================================
    */

    header(
        "Location: view-cycles.php"
    );

    exit;
}


/*
=====================================
CYCLE HAS NOT STARTED YET
=====================================

The cycle configuration can still
be edited.

Currently we allow:
- Cycle name
- Deposit
=====================================
*/


/*
=====================================
VALIDATE DEPOSIT
=====================================
*/

if ($deposit < 1 || $deposit > 5000) {

    die(
        "Deposit must be between ₱1 and ₱5,000."
    );
}


/*
=====================================
GET MEMBER COUNT
=====================================
*/

$memberCountStmt = $conn->prepare("
    SELECT
        COUNT(*) AS member_count
    FROM cycle_slots
    WHERE cycle_id = ?
");

$memberCountStmt->bind_param(
    "i",
    $cycle_id
);

$memberCountStmt->execute();

$memberCountResult =
    $memberCountStmt->get_result();

$memberCountRow =
    $memberCountResult->fetch_assoc();

$memberCountStmt->close();


$member_count =
    (int) $memberCountRow['member_count'];


/*
=====================================
CALCULATE NEW TOTAL PAYOUT
=====================================
*/

$total_payout =
    $deposit * $member_count;


/*
=====================================
START TRANSACTION
=====================================
*/

$conn->begin_transaction();


try {


    /*
    =====================================
    UPDATE CYCLE
    =====================================
    */

    $updateCycle = $conn->prepare("
        UPDATE cycles

        SET
            name = ?,
            contribution_amount = ?,
            total_payout = ?

        WHERE id = ?
        AND group_id = ?
    ");


    if (!$updateCycle) {

        throw new Exception(
            "Update prepare failed: " .
            $conn->error
        );
    }


    $updateCycle->bind_param(
        "sddii",
        $cycle_name,
        $deposit,
        $total_payout,
        $cycle_id,
        $group_id
    );


    if (!$updateCycle->execute()) {

        throw new Exception(
            "Failed to update cycle: " .
            $updateCycle->error
        );
    }


    $updateCycle->close();


    /*
    =====================================
    UPDATE PENDING CONTRIBUTIONS
    =====================================

    Since the cycle has NOT started,
    pending contribution amounts can
    still follow the new Hulog amount.
    */

    $updateContribution = $conn->prepare("
        UPDATE contribution

        SET
            amount = ?

        WHERE cycle_id = ?
        AND status = 'pending'
    ");


    if (!$updateContribution) {

        throw new Exception(
            "Contribution update prepare failed: " .
            $conn->error
        );
    }


    $updateContribution->bind_param(
        "di",
        $deposit,
        $cycle_id
    );


    if (!$updateContribution->execute()) {

        throw new Exception(
            "Failed to update contributions: " .
            $updateContribution->error
        );
    }


    $updateContribution->close();


    /*
    =====================================
    COMMIT
    =====================================
    */

    $conn->commit();


    /*
    =====================================
    RETURN TO VIEW CYCLES
    =====================================
    */

    header(
        "Location: view-cycles.php"
    );

    exit;


} catch (Exception $e) {

    $conn->rollback();

    die(
        "Failed to update cycle: " .
        htmlspecialchars(
            $e->getMessage()
        )
    );
}


$conn->close();

?>