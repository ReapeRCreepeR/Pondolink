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
        "SELECT id FROM member_log WHERE username = ? LIMIT 1"
    );

} elseif ($type === 'email') {

    $stmt = $conn->prepare(
        "SELECT id FROM member_log WHERE email = ? LIMIT 1"
    );

} else {

    echo json_encode([
        "error" => "Invalid type"
    ]);
    exit();
}

$stmt->bind_param("s", $value);
$stmt->execute();

$result = $stmt->get_result();

echo json_encode([
    "exists" => $result->num_rows > 0
]);

$stmt->close();
$conn->close();
?>