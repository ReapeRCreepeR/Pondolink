
<?php
session_start();

require_once __DIR__ . '/../db.php';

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

    // 1. Verify ownership and lock the cycle
    $cycleStmt = $conn->prepare(
        "SELECT id, status, archived_at
         FROM cycles
         WHERE id = ? AND group_id = ?
         FOR UPDATE"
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

    // 2. Do not delete finalized or archived cycles
    if ($cycle['status'] === 'finalized' || $cycle['archived_at'] !== null) {
        throw new RuntimeException(
            'Finalized or archived cycles cannot be deleted. View them in Archive History.'
        );
    }

    // 3. Block deletion if ANY payment record exists
    // This includes pending, approved, and rejected payments.
    $paymentStmt = $conn->prepare(
        "SELECT p.id
         FROM payment p
         INNER JOIN contribution c ON c.id = p.contribution_id
         WHERE c.cycle_id = ?
         LIMIT 1"
    );

    $paymentStmt->bind_param('i', $cycleId);
    $paymentStmt->execute();
    $hasPayment = $paymentStmt->get_result()->num_rows > 0;
    $paymentStmt->close();

    if ($hasPayment) {
        throw new RuntimeException(
            'This cycle cannot be deleted because a member has submitted a payment. Keep the cycle for payment history and accountability.'
        );
    }

    // 4. Also protect against paid contributions without a payment record
    $paidStmt = $conn->prepare(
        "SELECT id
         FROM contribution
         WHERE cycle_id = ? AND status = 'paid'
         LIMIT 1"
    );

    $paidStmt->bind_param('i', $cycleId);
    $paidStmt->execute();
    $hasPaidContribution = $paidStmt->get_result()->num_rows > 0;
    $paidStmt->close();

    if ($hasPaidContribution) {
        throw new RuntimeException(
            'This cycle cannot be deleted because it contains paid contributions.'
        );
    }

    // 5. Block deletion if a payout has already been released
    $payoutCheck = $conn->prepare(
        "SELECT id
         FROM payout
         WHERE cycle_id = ? AND status = 'released'
         LIMIT 1"
    );

    $payoutCheck->bind_param('i', $cycleId);
    $payoutCheck->execute();
    $hasReleasedPayout = $payoutCheck->get_result()->num_rows > 0;
    $payoutCheck->close();

    if ($hasReleasedPayout) {
        throw new RuntimeException(
            'This cycle cannot be deleted because a payout has already been released.'
        );
    }

    // 6. Remove generated payout schedule rows
    $delPayout = $conn->prepare(
        "DELETE FROM payout WHERE cycle_id = ?"
    );

    $delPayout->bind_param('i', $cycleId);
    $delPayout->execute();
    $delPayout->close();

    // 7. Remove pause history
    $delHistory = $conn->prepare(
        "DELETE FROM cycle_pause_history WHERE cycle_id = ?"
    );

    $delHistory->bind_param('i', $cycleId);
    $delHistory->execute();
    $delHistory->close();

    // 8. Remove unpaid contribution rows
    $delContribution = $conn->prepare(
        "DELETE FROM contribution WHERE cycle_id = ?"
    );

    $delContribution->bind_param('i', $cycleId);
    $delContribution->execute();
    $delContribution->close();

    // 9. Remove cycle slots
    $delSlots = $conn->prepare(
        "DELETE FROM cycle_slots WHERE cycle_id = ?"
    );

    $delSlots->bind_param('i', $cycleId);
    $delSlots->execute();
    $delSlots->close();

    // 10. Delete the cycle
    $deleteStmt = $conn->prepare(
        "DELETE FROM cycles WHERE id = ? AND group_id = ?"
    );

    $deleteStmt->bind_param('ii', $cycleId, $adminId);
    $deleteStmt->execute();

    if ($deleteStmt->affected_rows !== 1) {
        throw new RuntimeException('The cycle could not be deleted.');
    }

    $deleteStmt->close();

    $conn->commit();

    $_SESSION['cycle_message'] = 'Cycle deleted successfully.';
    $_SESSION['cycle_message_type'] = 'success';

} catch (Throwable $e) {
    $conn->rollback();

    $_SESSION['cycle_message'] = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Unable to delete the cycle. Please check the database relationships.';

    $_SESSION['cycle_message_type'] = 'error';

    error_log($e->getMessage());
}

header('Location: view-cycles.php');
exit;
