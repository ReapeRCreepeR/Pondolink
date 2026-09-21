
<?php

require_once 'paluwagan.php';

header('Content-Type: application/json');

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {

    echo json_encode([
        "status" => "error",
        "message" => "Database connection failed."
    ]);

    exit();
}

$conn->set_charset("utf8mb4");


$type = $_GET['type'] ?? '';
$value = trim($_GET['value'] ?? '');


if ($value === '') {

    echo json_encode([
        "status" => "empty"
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| CHECK EMAIL
|--------------------------------------------------------------------------
*/

if ($type === 'email') {

    $stmt = $conn->prepare("
        SELECT id
        FROM admin_log
        WHERE adm_email = ?

        UNION

        SELECT id
        FROM admin_verifications
        WHERE adm_email = ?
        AND verification_status IN ('pending', 'approved')

        LIMIT 1
    ");

    if (!$stmt) {

        echo json_encode([
            "status" => "error",
            "message" => $conn->error
        ]);

        exit();
    }

    $stmt->bind_param(
        "ss",
        $value,
        $value
    );
}


/*
|--------------------------------------------------------------------------
| CHECK USERNAME
|--------------------------------------------------------------------------
*/

elseif ($type === 'username') {

    $stmt = $conn->prepare("
        SELECT id
        FROM admin_log
        WHERE adm_usern = ?

        UNION

        SELECT id
        FROM admin_verifications
        WHERE adm_usern = ?
        AND verification_status IN ('pending', 'approved')

        LIMIT 1
    ");

    if (!$stmt) {

        echo json_encode([
            "status" => "error",
            "message" => $conn->error
        ]);

        exit();
    }

    $stmt->bind_param(
        "ss",
        $value,
        $value
    );
}


/*
|--------------------------------------------------------------------------
| INVALID CHECK TYPE
|--------------------------------------------------------------------------
*/

else {

    echo json_encode([
        "status" => "error",
        "message" => "Invalid check type."
    ]);

    exit();
}


$stmt->execute();

$result = $stmt->get_result();


if ($result->num_rows > 0) {

    echo json_encode([
        "status" => "exists"
    ]);

} else {

    echo json_encode([
        "status" => "available"
    ]);
}


$stmt->close();
$conn->close();

?>
