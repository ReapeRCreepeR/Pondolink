
<?php
require_once __DIR__ . "/db.php";

header("Content-Type: application/json");

function sendResponse($success, $message, $statusCode = 200) {
    http_response_code($statusCode);

    echo json_encode([
        "success" => $success,
        "message" => $message
    ]);

    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendResponse(false, "Invalid request.", 405);
}

if (!isset($_SESSION["member_id"])) {
    sendResponse(false, "Please log in again.", 401);
}

$member_id = (int) $_SESSION["member_id"];
$contribution_id = filter_input(INPUT_POST, "contribution_id", FILTER_VALIDATE_INT);
$payment_method = $_POST["payment_method"] ?? "";

if (!$contribution_id || !in_array($payment_method, ["gcash", "cash"], true)) {
    sendResponse(false, "Invalid payment information.", 400);
}

$receiptPath = null;
$uploadedFile = null;

$conn->begin_transaction();

try {

    $stmt = $conn->prepare("
        SELECT id, status
        FROM contribution
        WHERE id = ?
        AND member_id = ?
        FOR UPDATE
    ");

    $stmt->bind_param("ii", $contribution_id, $member_id);
    $stmt->execute();

    $contribution = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$contribution) {
        throw new Exception("Contribution not found.");
    }

    if ($contribution["status"] === "paid") {
        throw new Exception("This contribution has already been paid.");
    }

    if (!in_array($contribution["status"], ["pending", "overdue"], true)) {
        throw new Exception("This contribution cannot accept payment.");
    }

    $stmt = $conn->prepare("
        SELECT id
        FROM payment
        WHERE contribution_id = ?
        AND status IN ('pending', 'approved')
        LIMIT 1
    ");

    $stmt->bind_param("i", $contribution_id);
    $stmt->execute();

    $existingPayment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existingPayment) {
        throw new Exception("A payment is already pending review or has already been approved.");
    }

    if ($payment_method === "gcash") {

        if (
            !isset($_FILES["receipt_image"]) ||
            $_FILES["receipt_image"]["error"] !== UPLOAD_ERR_OK
        ) {
            throw new Exception("Please upload your GCash receipt.");
        }

        $file = $_FILES["receipt_image"];

        if ($file["size"] > 5 * 1024 * 1024) {
            throw new Exception("Receipt image must not exceed 5 MB.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file["tmp_name"]);

        $allowedTypes = [
            "image/jpeg" => "jpg",
            "image/png" => "png"
        ];

        if (!isset($allowedTypes[$mimeType])) {
            throw new Exception("Only JPG, JPEG, and PNG images are allowed.");
        }

        $uploadDir = __DIR__ . "/../../uploads-con/";
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            throw new Exception("The receipt upload folder is unavailable.");
        }

        $fileName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mimeType];

        $uploadedFile = $uploadDir . $fileName;

        if (!move_uploaded_file($file["tmp_name"], $uploadedFile)) {
            throw new Exception("Failed to upload the receipt.");
        }

        $receiptPath = "uploads-con/" . $fileName;
    }

    $stmt = $conn->prepare("
        INSERT INTO payment (
            contribution_id,
            receipt_image,
            payment_method,
            status
        )
        VALUES (?, ?, ?, 'pending')
    ");

    $stmt->bind_param(
        "iss",
        $contribution_id,
        $receiptPath,
        $payment_method
    );

    if (!$stmt->execute()) {
        throw new Exception("Failed to save payment.");
    }

    $stmt->close();

    $conn->commit();

    sendResponse(true, "Payment submitted successfully. Waiting for organizer review.");

} catch (Exception $e) {

    $conn->rollback();

    if ($uploadedFile && file_exists($uploadedFile)) {
        unlink($uploadedFile);
    }

    sendResponse(false, $e->getMessage(), 400);
}
?>
