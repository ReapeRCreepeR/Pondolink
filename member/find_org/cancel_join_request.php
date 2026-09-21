<?php

session_start();

require_once "db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../../homepage.php");
    exit();
}

$member_id = $_SESSION['member_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: find_organization.php");
    exit();
}

$request_id = $_POST['request_id'] ?? '';

if (!is_numeric($request_id)) {
    header("Location: find_organization.php");
    exit();
}

$request_id = (int)$request_id;


/*
|--------------------------------------------------------------------------
| Cancel only the member's own pending request
|--------------------------------------------------------------------------
*/

$sql = "
    DELETE FROM join_requests
    WHERE id = ?
    AND member_id = ?
    AND status = 'pending'
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Cancel request failed: " . $conn->error);
}

$stmt->bind_param("ii", $request_id, $member_id);
$stmt->execute();

$stmt->close();

header("Location: find_organization.php");
exit();

?>