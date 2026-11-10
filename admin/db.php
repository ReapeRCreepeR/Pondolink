
<?php
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_start();
}
$host = "localhost";
$username = "root";
$password = "";
$database = "paluwagan";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
?>

<?php


$fullname = "Not logged in"; 

if (isset($_SESSION['admin_fullname'])) {
    $fullname = $_SESSION['admin_fullname'];

} elseif (isset($_SESSION['member_id'])) {
    $member_id = $_SESSION['member_id'];

    $stmt = $conn->prepare("SELECT fullname FROM member_log WHERE id = ?");
    $stmt->bind_param("i", $member_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $fullname = $row['fullname'];
    } else {
        $fullname = "Member not found";
    }

    $stmt->close();
}
?>