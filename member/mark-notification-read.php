
<?php

require_once __DIR__ . "/db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../homepage.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard_mem.php");
    exit;
}

if (
    !isset($_SESSION['notification_csrf_token'], $_POST['csrf_token']) ||
    !hash_equals($_SESSION['notification_csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['notification_message'] = "Invalid request. Please refresh the page.";
    header("Location: dashboard_mem.php");
    exit;
}

$notification_id = filter_var(
    $_POST['notification_id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$notification_id || $notification_id <= 0) {
    header("Location: dashboard_mem.php");
    exit;
}

$member_id = (int) $_SESSION['member_id'];

try {

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE id = ?
        AND member_id = ?
        AND is_read = 0
    ");

    $stmt->bind_param("ii", $notification_id, $member_id);
    $stmt->execute();
    $stmt->close();

} catch (Throwable $error) {

    error_log("Notification read error: " . $error->getMessage());
}

header("Location: dashboard_mem.php");
exit;

?>
