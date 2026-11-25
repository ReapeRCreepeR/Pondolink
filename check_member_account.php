
<?php

header('Content-Type: application/json');

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    echo json_encode([
        "error" => "Database connection failed"
    ]);
    exit();
}

$conn->set_charset("utf8mb4");

$type = $_GET['type'] ?? '';
$value = trim($_GET['value'] ?? '');

if ($value === '') {
    echo json_encode([
        "exists" => false
    ]);
    exit();
}

if ($type === 'username') {

    $stmt = $conn->prepare(
        "SELECT 1 FROM member_log
         WHERE username = ?

         UNION ALL

         SELECT 1 FROM member_signup_pending
         WHERE username = ?

         UNION ALL

         SELECT 1 FROM admin_log
         WHERE adm_usern = ?

         UNION ALL

         SELECT 1 FROM admin_signup_pending
         WHERE adm_usern = ?

         UNION ALL

         SELECT 1 FROM admin_verifications
         WHERE adm_usern = ?
         AND verification_status IN ('pending', 'approved')

         UNION ALL

         SELECT 1 FROM super_admins
         WHERE username = ?

         LIMIT 1"
    );

    $stmt->bind_param(
        "ssssss",
        $value, $value, $value,
        $value, $value, $value
    );
}elseif ($type === 'email') {

    $stmt = $conn->prepare(
        "SELECT 1 FROM member_log
         WHERE email = ?

         UNION ALL

         SELECT 1 FROM member_signup_pending
         WHERE email = ?

         UNION ALL

         SELECT 1 FROM admin_log
         WHERE adm_email = ?

         UNION ALL

         SELECT 1 FROM admin_signup_pending
         WHERE adm_email = ?

         UNION ALL

         SELECT 1 FROM admin_verifications
         WHERE adm_email = ?
         AND verification_status <> 'rejected'

         UNION ALL

         SELECT 1 FROM super_admins
         WHERE email = ?

         LIMIT 1"
    );

    $stmt->bind_param(
        "ssssss",
        $value,
        $value,
        $value,
        $value,
        $value,
        $value
    );

} else {

    echo json_encode([
        "error" => "Invalid type"
    ]);
    exit();
}

if (!$stmt) {
    echo json_encode([
        "error" => "Query preparation failed"
    ]);
    exit();
}

$stmt->execute();

$result = $stmt->get_result();

echo json_encode([
    "exists" => $result->num_rows > 0
]);

$stmt->close();
$conn->close();
