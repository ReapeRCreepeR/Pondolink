
<?php

session_start();

require_once "../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);


/*
|--------------------------------------------------------------------------
| ADMIN LOGIN CHECK
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit();
}

$admin_id = (int) $_SESSION['admin_id'];


/*
|--------------------------------------------------------------------------
| ONLY POST REQUESTS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: join_requests.php");
    exit();
}


/*
|--------------------------------------------------------------------------
| GET FORM DATA
|--------------------------------------------------------------------------
*/

$request_id = (int) ($_POST['request_id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($request_id <= 0) {
    $_SESSION['error'] = "Invalid join request. Please refresh the page.";
    header("Location: join_requests.php");
    exit();
}

if (!in_array($action, ['approve', 'reject'], true)) {
    $_SESSION['error'] = "Invalid request action.";
    header("Location: join_requests.php");
    exit();
}


/*
|--------------------------------------------------------------------------
| START TRANSACTION
|--------------------------------------------------------------------------
*/

try {

    $conn->begin_transaction();


    /*
    |--------------------------------------------------------------------------
    | FIND JOIN REQUEST
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT id, member_id, group_id, status
        FROM join_requests
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $request = $result->fetch_assoc();

    $stmt->close();


    /*
    |--------------------------------------------------------------------------
    | CHECK IF REQUEST EXISTS
    |--------------------------------------------------------------------------
    */

    if (!$request) {
        throw new Exception(
            "This join request no longer exists. Please refresh the page."
        );
    }


    /*
    |--------------------------------------------------------------------------
    | VERIFY ADMIN OWNERSHIP
    |--------------------------------------------------------------------------
    */

    if ((int) $request['group_id'] !== $admin_id) {
        throw new Exception("You are not authorized to process this request.");
    }


    /*
    |--------------------------------------------------------------------------
    | CHECK REQUEST STATUS
    |--------------------------------------------------------------------------
    */

    if ($request['status'] !== 'pending') {
        throw new Exception(
            "This join request has already been processed. Please refresh the page."
        );
    }


    /*
    |--------------------------------------------------------------------------
    | APPROVE REQUEST
    |--------------------------------------------------------------------------
    */

    if ($action === 'approve') {

        /*
        | Lock and check member account
        */

        $memberSql = "
            SELECT id, group_id
            FROM member_log
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ";

        $memberStmt = $conn->prepare($memberSql);
        $memberStmt->bind_param("i", $request['member_id']);
        $memberStmt->execute();

        $memberResult = $memberStmt->get_result();
        $member = $memberResult->fetch_assoc();

        $memberStmt->close();

        if (!$member) {
            throw new Exception("Member account does not exist.");
        }

        if (
            $member['group_id'] !== null &&
            (int) $member['group_id'] !== 0 &&
            (int) $member['group_id'] !== $admin_id
        ) {
            throw new Exception(
                "This member already belongs to another organization."
            );
        }


        /*
        | Add member to organization
        */

        $updateMemberSql = "
            UPDATE member_log
            SET group_id = ?
            WHERE id = ?
        ";

        $updateMemberStmt = $conn->prepare($updateMemberSql);

        $updateMemberStmt->bind_param(
            "ii",
            $request['group_id'],
            $request['member_id']
        );

        $updateMemberStmt->execute();
        $updateMemberStmt->close();


        /*
        | Update join request status
        */

        $updateRequestSql = "
            UPDATE join_requests
            SET status = 'approved',
                reviewed_at = CURRENT_TIMESTAMP
            WHERE id = ?
            AND status = 'pending'
        ";

        $updateRequestStmt = $conn->prepare($updateRequestSql);
        $updateRequestStmt->bind_param("i", $request_id);
        $updateRequestStmt->execute();

        if ($updateRequestStmt->affected_rows !== 1) {
            $updateRequestStmt->close();

            throw new Exception(
                "This request could not be approved. Please refresh the page."
            );
        }

        $updateRequestStmt->close();


        /*
        | Notification details
        */

        $notificationTitle = "Successfully Added to Group!";

        $notificationMessage =
            "Your request has been approved. You are now officially a member of this paluwagan group!";

        $notificationType = "membership_approved";
    }


    /*
    |--------------------------------------------------------------------------
    | REJECT REQUEST
    |--------------------------------------------------------------------------
    */

    elseif ($action === 'reject') {

        $updateRequestSql = "
            UPDATE join_requests
            SET status = 'rejected',
                reviewed_at = CURRENT_TIMESTAMP
            WHERE id = ?
            AND status = 'pending'
        ";

        $updateRequestStmt = $conn->prepare($updateRequestSql);
        $updateRequestStmt->bind_param("i", $request_id);
        $updateRequestStmt->execute();

        if ($updateRequestStmt->affected_rows !== 1) {
            $updateRequestStmt->close();

            throw new Exception(
                "This request could not be rejected. Please refresh the page."
            );
        }

        $updateRequestStmt->close();


        /*
        | Notification details
        */

        $notificationTitle = "Join Request Rejected";

        $notificationMessage =
            "Unfortunately, your request to join this group has been rejected by the administrator.";

        $notificationType = "membership_rejected";
    }


    /*
    |--------------------------------------------------------------------------
    | CREATE MEMBER NOTIFICATION
    |--------------------------------------------------------------------------
    */

    $notificationSql = "
        INSERT INTO notifications
            (member_id, payout_id, title, message, type, is_read)
        VALUES (?, NULL, ?, ?, ?, 0)
    ";

    $notificationStmt = $conn->prepare($notificationSql);

    $notificationStmt->bind_param(
        "isss",
        $request['member_id'],
        $notificationTitle,
        $notificationMessage,
        $notificationType
    );

    $notificationStmt->execute();
    $notificationStmt->close();


    /*
    |--------------------------------------------------------------------------
    | COMMIT TRANSACTION
    |--------------------------------------------------------------------------
    */

    $conn->commit();

    $_SESSION['success'] = (
        $action === 'approve'
    )
        ? "Member successfully approved."
        : "Join request successfully rejected.";

    header("Location: join_requests.php");
    exit();


} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | ROLLBACK ON FAILURE
    |--------------------------------------------------------------------------
    */

    if ($conn->errno === 0) {
        // No action needed here.
    }

    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        // Preserve the original error.
    }

    $_SESSION['error'] = $e->getMessage();

    header("Location: join_requests.php");
    exit();
}

?>
