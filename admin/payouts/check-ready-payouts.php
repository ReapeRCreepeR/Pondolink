
<?php
session_start();
date_default_timezone_set("Asia/Manila");

header("Content-Type: application/json");

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false]);
    exit;
}

require_once __DIR__ . "/../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$group_id = (int) $_SESSION['admin_id'];

try {

    // ADMIN CLICKED REVIEW PAYOUT: SAVE DISMISSAL
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $payout_id = filter_input(INPUT_POST, 'payout_id', FILTER_VALIDATE_INT);

        if (!$payout_id || $payout_id <= 0) {
            http_response_code(400);
            echo json_encode(["success" => false]);
            exit;
        }

        // Confirm this payout belongs to this admin's group
        $check = $conn->prepare("
            SELECT p.id
            FROM payout p
            INNER JOIN cycles c ON c.id = p.cycle_id
            WHERE p.id = ?
            AND c.group_id = ?
            AND p.status = 'pending'
        ");

        $check->bind_param("ii", $payout_id, $group_id);
        $check->execute();

        $result = $check->get_result();

        if ($result->num_rows === 0) {
            http_response_code(404);
            echo json_encode(["success" => false]);
            exit;
        }

        $check->close();

        $insert = $conn->prepare("
            INSERT IGNORE INTO payout_notification_dismissals
            (group_id, payout_id)
            VALUES (?, ?)
        ");

        $insert->bind_param("ii", $group_id, $payout_id);
        $insert->execute();
        $insert->close();

        echo json_encode(["success" => true]);
        exit;
    }

    // CHECK READY PAYOUTS
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(["success" => false]);
        exit;
    }

    $now = date("Y-m-d H:i:s");

    $sql = "
        SELECT
            p.id AS payout_id,
            p.cycle_id,
            p.slot_id,
            s.slot_number,
            c.name AS cycle_name,
            m.fullname AS recipient_name,
            p.amount AS payout_amount

        FROM payout p

        INNER JOIN cycles c
            ON p.cycle_id = c.id

        INNER JOIN cycle_slots s
            ON p.slot_id = s.id
            AND p.cycle_id = s.cycle_id

        INNER JOIN member_log m
            ON p.recipient_id = m.id

        INNER JOIN (
            SELECT
                cycle_id,
                slot_id,
                COUNT(*) AS total_contributions,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END)
                    AS paid_contributions,
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END)
                    AS collected_amount
            FROM contribution
            GROUP BY cycle_id, slot_id
        ) cs
            ON cs.cycle_id = p.cycle_id
            AND cs.slot_id = p.slot_id

        LEFT JOIN payout_notification_dismissals d
            ON d.payout_id = p.id
            AND d.group_id = c.group_id

        WHERE c.group_id = ?
        AND p.status = 'pending'
        AND s.scheduled_date <= ?
        AND cs.total_contributions > 0
        AND cs.paid_contributions = cs.total_contributions
        AND cs.collected_amount = p.amount
        AND d.id IS NULL

        ORDER BY s.scheduled_date ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $group_id, $now);
    $stmt->execute();

    $result = $stmt->get_result();
    $payouts = $result->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    echo json_encode([
        "success" => true,
        "payouts" => $payouts
    ]);

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false
    ]);
}
