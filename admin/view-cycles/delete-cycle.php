<?php
session_start();

require_once __DIR__ . '/../db.php'; // provides $conn

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../../admin_login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: view-cycles.php');
    exit;
}

$cycleId = filter_input(INPUT_POST, 'cycle_id', FILTER_VALIDATE_INT);
$adminId = (int) $_SESSION['admin_id'];

if (!$cycleId || $cycleId <= 0) {
    $_SESSION['cycle_message'] = 'Invalid cycle ID.';
    $_SESSION['cycle_message_type'] = 'error';
    header('Location: view-cycles.php');
    exit;
}

try {
    $conn->begin_transaction();

    // 1. Verify ownership and lock the row
    $cycleStmt = $conn->prepare(
        "SELECT id FROM cycles WHERE id = ? AND group_id = ? FOR UPDATE"
    );
    $cycleStmt->bind_param('ii', $cycleId, $adminId);
    $cycleStmt->execute();
    $cycle = $cycleStmt->get_result()->fetch_assoc();
    $cycleStmt->close();

    if (!$cycle) {
        throw new RuntimeException(
            'Cycle not found or you do not have permission to delete it.'
        );
    }

    // 2. Block deletion if any payment has been made
    $paymentStmt = $conn->prepare(
        "SELECT COUNT(*) AS paid_count
         FROM contribution
         WHERE cycle_id = ? AND status = 'paid'"
    );
    $paymentStmt->bind_param('i', $cycleId);
    $paymentStmt->execute();
    $paid = (int) $paymentStmt->get_result()->fetch_assoc()['paid_count'];
    $paymentStmt->close();

    if ($paid > 0) {
        throw new RuntimeException(
            'This cycle cannot be deleted because a contribution has been paid.'
        );
    }

    // 3. Remove unpaid/pending contribution rows (they would block the delete via foreign key)
    $delContrib = $conn->prepare("DELETE FROM contribution WHERE cycle_id = ?");
    $delContrib->bind_param('i', $cycleId);
    $delContrib->execute();
    $delContrib->close();

    // 4. Remove slots
    $slotStmt = $conn->prepare("DELETE FROM cycle_slots WHERE cycle_id = ?");
    $slotStmt->bind_param('i', $cycleId);
    $slotStmt->execute();
    $slotStmt->close();

    // 5. Remove the cycle
    $deleteStmt = $conn->prepare(
        "DELETE FROM cycles WHERE id = ? AND group_id = ?"
    );
    $deleteStmt->bind_param('ii', $cycleId, $adminId);
    $deleteStmt->execute();
    $affected = $deleteStmt->affected_rows;
    $deleteStmt->close();

    if ($affected !== 1) {
        throw new RuntimeException('The cycle could not be deleted.');
    }

    $conn->commit();

        $_SESSION['cycle_message'] = 'Cycle deleted successfully.';
    $_SESSION['cycle_message_type'] = 'success';

} catch (Throwable $e) {
    $conn->rollback();

    $_SESSION['cycle_message'] = ($e instanceof RuntimeException)
        ? $e->getMessage()
        : 'Unable to delete the cycle. Please check the database relationships.';
    $_SESSION['cycle_message_type'] = 'error';

    // Uncomment while debugging to see the real error:
    // error_log($e->getMessage());
}

header('Location: view-cycles.php');
exit;