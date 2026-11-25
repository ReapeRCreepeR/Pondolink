
<?php

date_default_timezone_set('Asia/Manila');

session_start();

require_once "../db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];

$cycle_id = (int) ($_POST['cycle_id'] ?? 0);
$cycle_name = trim($_POST['cycle_name'] ?? '');

if ($cycle_id <= 0 || $cycle_name === '') {
    die("Invalid cycle information.");
}

try {

    // START TRANSACTION

    $conn->begin_transaction();


    // GET AND LOCK EXISTING CYCLE

    $stmt = $conn->prepare("
        SELECT id
        FROM cycles
        WHERE id = ?
        AND group_id = ?
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new Exception($conn->error);
    }

    $stmt->bind_param("ii", $cycle_id, $group_id);

    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }

    $cycle = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$cycle) {
        throw new Exception("Cycle not found or access denied.");
    }


    // CHECK IF ANY MEMBER HAS SUBMITTED A PAYMENT

    $paymentCheck = $conn->prepare("
        SELECT p.id
        FROM payment p
        INNER JOIN contribution c
            ON p.contribution_id = c.id
        WHERE c.cycle_id = ?
        LIMIT 1
    ");

    if (!$paymentCheck) {
        throw new Exception($conn->error);
    }

    $paymentCheck->bind_param("i", $cycle_id);

    if (!$paymentCheck->execute()) {
        throw new Exception($paymentCheck->error);
    }

    $hasPayments = $paymentCheck->get_result()->num_rows > 0;

    $paymentCheck->close();

    if ($hasPayments) {
        throw new Exception(
            "This cycle can no longer be edited because a member has already submitted a payment."
        );
    }


    // GET FORM DATA

    $deposit = (int) ($_POST['deposit'] ?? 0);

    $schedule_type = $_POST['schedule_type'] ?? '';

    $custom_days = isset($_POST['custom_days'])
        ? (int) $_POST['custom_days']
        : null;


    // VALIDATE CYCLE NAME

    if ($cycle_name === '') {
        throw new Exception("Cycle name is required.");
    }


    // VALIDATE DEPOSIT

    if ($deposit < 1 || $deposit > 5000) {
        throw new Exception(
            "Deposit must be between ₱1 and ₱5,000."
        );
    }


    // VALIDATE SCHEDULE TYPE

    $allowed_schedules = [
        "weekly",
        "monthly",
        "custom",
        "5_minutes"
    ];

    if (!in_array($schedule_type, $allowed_schedules, true)) {
        throw new Exception("Invalid schedule type.");
    }


    // VALIDATE CUSTOM DAYS

    if ($schedule_type === "custom") {

        if (
            $custom_days === null ||
            $custom_days < 7 ||
            $custom_days > 30
        ) {
            throw new Exception(
                "Custom interval must be between 7 and 30 days."
            );
        }

    } else {

        $custom_days = null;
    }


    // GET EXISTING CYCLE SLOTS

    $slotStmt = $conn->prepare("
        SELECT id, slot_number
        FROM cycle_slots
        WHERE cycle_id = ?
        ORDER BY slot_number ASC
    ");

    if (!$slotStmt) {
        throw new Exception($conn->error);
    }

    $slotStmt->bind_param("i", $cycle_id);

    if (!$slotStmt->execute()) {
        throw new Exception($slotStmt->error);
    }

    $slots = $slotStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $slotStmt->close();

    if (count($slots) < 2 || count($slots) > 10) {
        throw new Exception("Invalid cycle member count.");
    }


    // CALCULATE TOTAL PAYOUT

    $member_count = count($slots);

    $total_payout = $deposit * $member_count;


    // GET CURRENT DATE AND TIME
    // THIS BECOMES THE NEW SCHEDULE REFERENCE

    $startDate = new DateTime('now', new DateTimeZone('Asia/Manila'));


    // UPDATE CYCLE INFORMATION

    $updateCycle = $conn->prepare("
        UPDATE cycles
        SET
            name = ?,
            contribution_amount = ?,
            frequency = ?,
            custom_days = ?,
            start_date = ?,
            total_payout = ?
        WHERE id = ?
        AND group_id = ?
    ");

    if (!$updateCycle) {
        throw new Exception($conn->error);
    }

    $newStartDate = $startDate->format("Y-m-d H:i:s");

    $updateCycle->bind_param(
        "sdsisdii",
        $cycle_name,
        $deposit,
        $schedule_type,
        $custom_days,
        $newStartDate,
        $total_payout,
        $cycle_id,
        $group_id
    );

    if (!$updateCycle->execute()) {
        throw new Exception($updateCycle->error);
    }

    $updateCycle->close();


    // PREPARE SLOT DATE UPDATE

    $updateSlot = $conn->prepare("
        UPDATE cycle_slots
        SET
            scheduled_date = ?,
            original_scheduled_date = ?
        WHERE id = ?
        AND cycle_id = ?
    ");

    if (!$updateSlot) {
        throw new Exception($conn->error);
    }


    // RECALCULATE EVERY SLOT DATE

    foreach ($slots as $slot) {

        $slot_number = (int) $slot['slot_number'];

        // Start from the current save date and time

        $slotDate = clone $startDate;


        if ($schedule_type === "weekly") {

            $days = $slot_number * 7;

            $slotDate->modify("+$days days");

        } elseif ($schedule_type === "monthly") {

            $months = $slot_number;

            $slotDate->modify("+$months month");

        } elseif ($schedule_type === "custom") {

            $days = $slot_number * $custom_days;

            $slotDate->modify("+$days days");

        } elseif ($schedule_type === "5_minutes") {

            $minutes = $slot_number * 5;

            $slotDate->modify("+$minutes minutes");
        }


        $scheduled_date = $slotDate->format("Y-m-d H:i:s");

        $slot_id = (int) $slot['id'];


        $updateSlot->bind_param(
            "ssii",
            $scheduled_date,
            $scheduled_date,
            $slot_id,
            $cycle_id
        );

        if (!$updateSlot->execute()) {
            throw new Exception($updateSlot->error);
        }
    }

    $updateSlot->close();


    // UPDATE PENDING CONTRIBUTIONS

    $updateContribution = $conn->prepare("
        UPDATE contribution
        SET amount = ?
        WHERE cycle_id = ?
        AND status = 'pending'
    ");

    if (!$updateContribution) {
        throw new Exception($conn->error);
    }

    $updateContribution->bind_param(
        "di",
        $deposit,
        $cycle_id
    );

    if (!$updateContribution->execute()) {
        throw new Exception($updateContribution->error);
    }

    $updateContribution->close();


    // UPDATE PENDING PAYOUTS

    $updatePayout = $conn->prepare("
        UPDATE payout
        SET amount = ?
        WHERE cycle_id = ?
        AND status = 'pending'
    ");

    if (!$updatePayout) {
        throw new Exception($conn->error);
    }

    $updatePayout->bind_param(
        "di",
        $total_payout,
        $cycle_id
    );

    if (!$updatePayout->execute()) {
        throw new Exception($updatePayout->error);
    }

    $updatePayout->close();


    // SAVE ALL CHANGES

    $conn->commit();

    $conn->close();

    header("Location: view-cycles.php");
    exit;


} catch (Exception $e) {

    $conn->rollback();

    $_SESSION['cycle_message'] = $e->getMessage();
    $_SESSION['cycle_message_type'] = 'error';

    header("Location: view-cycles.php");
    exit;
}
?>
