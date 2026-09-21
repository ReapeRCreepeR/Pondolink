<?php

session_start();

require_once "../db.php";

/*
|--------------------------------------------------------------------------
| ADMIN LOGIN CHECK
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];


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
| GET DATA
|--------------------------------------------------------------------------
*/

$request_id = $_POST['request_id'] ?? '';
$action = $_POST['action'] ?? '';


if (!is_numeric($request_id)) {
    header("Location: join_requests.php");
    exit();
}

$request_id = (int)$request_id;


/*
|--------------------------------------------------------------------------
| ONLY ALLOW APPROVE OR REJECT
|--------------------------------------------------------------------------
*/

if ($action !== 'approve' && $action !== 'reject') {
    header("Location: join_requests.php");
    exit();
}


/*
|--------------------------------------------------------------------------
| START TRANSACTION
|--------------------------------------------------------------------------
*/

$conn->begin_transaction();

try {

    /*
    |--------------------------------------------------------------------------
    | GET REQUEST
    |--------------------------------------------------------------------------
    |
    | FOR UPDATE prevents another process from changing
    | this request at the same time.
    |
    */

    $sql = "
        SELECT
            id,
            member_id,
            group_id,
            status
        FROM join_requests
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Request lookup failed.");
    }

    $stmt->bind_param("i", $request_id);

    $stmt->execute();

    $result = $stmt->get_result();

    $request = $result->fetch_assoc();

    $stmt->close();


    /*
    |--------------------------------------------------------------------------
    | REQUEST EXISTS?
    |--------------------------------------------------------------------------
    */

    if (!$request) {
        throw new Exception("Join request does not exist.");
    }


    /*
    |--------------------------------------------------------------------------
    | MAKE SURE REQUEST BELONGS TO THIS ADMIN
    |--------------------------------------------------------------------------
    */

    if ((int)$request['group_id'] !== (int)$admin_id) {
        throw new Exception("Unauthorized request.");
    }


    /*
    |--------------------------------------------------------------------------
    | ONLY PENDING REQUESTS CAN BE PROCESSED
    |--------------------------------------------------------------------------
    */

    if ($request['status'] !== 'pending') {
        throw new Exception("This request has already been processed.");
    }


    /*
    |--------------------------------------------------------------------------
    | APPROVE
    |--------------------------------------------------------------------------
    */

    if ($action === 'approve') {

        /*
        | Add member to the organization
        */

        $member_sql = "
            UPDATE member_log
            SET group_id = ?
            WHERE id = ?
        ";

        $member_stmt = $conn->prepare($member_sql);

        if (!$member_stmt) {
            throw new Exception("Member update failed.");
        }

        $member_stmt->bind_param(
            "ii",
            $request['group_id'],
            $request['member_id']
        );

        $member_stmt->execute();

        $member_stmt->close();


        /*
        | Change request status
        */

        $request_sql = "
            UPDATE join_requests
            SET status = 'approved'
            WHERE id = ?
        ";

        $request_stmt = $conn->prepare($request_sql);

        if (!$request_stmt) {
            throw new Exception("Request approval failed.");
        }

        $request_stmt->bind_param(
            "i",
            $request_id
        );

        $request_stmt->execute();

        $request_stmt->close();
    }


    /*
    |--------------------------------------------------------------------------
    | REJECT
    |--------------------------------------------------------------------------
    */

    elseif ($action === 'reject') {

        $request_sql = "
            UPDATE join_requests
            SET status = 'rejected'
            WHERE id = ?
        ";

        $request_stmt = $conn->prepare($request_sql);

        if (!$request_stmt) {
            throw new Exception("Request rejection failed.");
        }

        $request_stmt->bind_param(
            "i",
            $request_id
        );

        $request_stmt->execute();

        $request_stmt->close();
    }


    /*
    |--------------------------------------------------------------------------
    | EVERYTHING SUCCESSFUL
    |--------------------------------------------------------------------------
    */

    $conn->commit();


    header("Location: join_requests.php");
    exit();

} catch (Exception $e) {

    /*
    |--------------------------------------------------------------------------
    | SOMETHING FAILED
    |--------------------------------------------------------------------------
    */

    $conn->rollback();

    die("Join request processing failed: " . $e->getMessage());
}

?>