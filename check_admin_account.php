
<?php

require_once 'paluwagan.php';

header('Content-Type: application/json');

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    echo json_encode(["status" => "error"]);
    exit();
}

$conn->set_charset("utf8mb4");

$type = $_GET['type'] ?? '';
$value = trim($_GET['value'] ?? '');

if ($value === '') {
    echo json_encode(["status" => "empty"]);
    exit();
}

if ($type === 'username') {


    $sql = "
        SELECT 1 FROM admin_log
        WHERE adm_usern = ?

        UNION ALL

        SELECT 1 FROM admin_verifications
        WHERE adm_usern = ?
        AND verification_status IN ('pending', 'approved')

        UNION ALL

        SELECT 1 FROM admin_signup_pending
        WHERE adm_usern = ?
        AND verification_expires_at > NOW()

        UNION ALL

        SELECT 1 FROM member_log
        WHERE username = ?

        UNION ALL

        SELECT 1 FROM member_signup_pending
        WHERE username = ?

        UNION ALL

        SELECT 1 FROM super_admins
        WHERE username = ?

        LIMIT 1
    ";

} elseif ($type === 'email') {

    $sql = "
        SELECT 1 FROM admin_log
        WHERE adm_email = ?

        UNION ALL

        SELECT 1 FROM admin_verifications
        WHERE adm_email = ?
        AND verification_status IN ('pending', 'approved')

        UNION ALL

        SELECT 1 FROM admin_signup_pending
        WHERE adm_email = ?
        AND verification_expires_at > NOW()

        UNION ALL

        SELECT 1 FROM super_admins
        WHERE email = ?

        LIMIT 1
    ";

} else {

    echo json_encode(["status" => "error"]);
    exit();
}

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode(["status" => "error"]);
    exit();
}

if ($type === 'username') {
    $stmt->bind_param(
        "ssssss",
        $value, $value, $value,
        $value, $value, $value
    );
} else {
    $stmt->bind_param(
        "ssss",
        $value, $value, $value, $value
    );
}
$stmt->execute();

$result = $stmt->get_result();

echo json_encode([
    "status" => $result->num_rows > 0 ? "exists" : "available"
]);

$stmt->close();
$conn->close();

?>
