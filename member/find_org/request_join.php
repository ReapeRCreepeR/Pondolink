<?php

session_start();

require_once "db.php";


/*
|--------------------------------------------------------------------------
| Check member login
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['member_id'])) {

    header("Location: ../../homepage.php");
    exit();

}


$member_id = $_SESSION['member_id'];


/*
|--------------------------------------------------------------------------
| Make sure request came through POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header("Location: find_organization.php");
    exit();

}


/*
|--------------------------------------------------------------------------
| Get organization ID
|--------------------------------------------------------------------------
*/

$group_id = $_POST['group_id'] ?? '';


if (!is_numeric($group_id)) {

    header("Location: find_organization.php");
    exit();

}


$group_id = (int)$group_id;
/*
|--------------------------------------------------------------------------
| Check if member is already in an organization
|--------------------------------------------------------------------------
*/

$member_sql = "
    SELECT group_id
    FROM member_log
    WHERE id = ?
    LIMIT 1
";


$member_stmt = $conn->prepare($member_sql);

if (!$member_stmt) {
    die("Member check failed: " . $conn->error);
}

$member_stmt->bind_param("i", $member_id);
$member_stmt->execute();

$member_result = $member_stmt->get_result();
$member_data = $member_result->fetch_assoc();

$member_stmt->close();


/*
|--------------------------------------------------------------------------
| Stop member from joining another organization
|--------------------------------------------------------------------------
*/

if ($member_data && !empty($member_data['group_id'])) {

    header("Location: find_organization.php?search=" . $group_id);
    exit();

}

/*
|--------------------------------------------------------------------------
| Check if member already has a pending request
|--------------------------------------------------------------------------
*/

$pending_sql = "
    SELECT id, group_id
    FROM join_requests
    WHERE member_id = ?
    AND status = 'pending'
    LIMIT 1
";

$pending_stmt = $conn->prepare($pending_sql);

if (!$pending_stmt) {
    die("Pending request check failed: " . $conn->error);
}

$pending_stmt->bind_param("i", $member_id);
$pending_stmt->execute();

$pending_result = $pending_stmt->get_result();
$pending_request = $pending_result->fetch_assoc();

$pending_stmt->close();


/*
|--------------------------------------------------------------------------
| Stop member from requesting another organization
|--------------------------------------------------------------------------
*/

if ($pending_request) {

    header("Location: find_organization.php?search=" . $group_id);
    exit();

}
/*
|--------------------------------------------------------------------------
| Check if organization exists
|--------------------------------------------------------------------------
*/

$org_sql = "
    SELECT id
    FROM admin_log
    WHERE id = ?
    LIMIT 1
";

$org_stmt = $conn->prepare($org_sql);

if (!$org_stmt) {
    die("Organization check failed: " . $conn->error);
}

$org_stmt->bind_param("i", $group_id);

$org_stmt->execute();

$org_result = $org_stmt->get_result();

$organization = $org_result->fetch_assoc();

$org_stmt->close();


if (!$organization) {

    die("Organization does not exist.");

}


/*
|--------------------------------------------------------------------------
| Check existing request
|--------------------------------------------------------------------------
*/

$request_sql = "
    SELECT id, status
    FROM join_requests
    WHERE member_id = ?
    AND group_id = ?
    LIMIT 1
";

$request_stmt = $conn->prepare($request_sql);

if (!$request_stmt) {
    die("Request check failed: " . $conn->error);
}

$request_stmt->bind_param(
    "ii",
    $member_id,
    $group_id
);

$request_stmt->execute();

$request_result = $request_stmt->get_result();

$existing_request = $request_result->fetch_assoc();

$request_stmt->close();


/*
|--------------------------------------------------------------------------
| Handle existing request
|--------------------------------------------------------------------------
*/

if ($existing_request) {

    /*
    |--------------------------------------------------------------
    | Pending request already exists
    |--------------------------------------------------------------
    */

    if ($existing_request['status'] === 'pending') {

        header("Location: find_organization.php?search=" . $group_id);
        exit();

    }


    /*
    |--------------------------------------------------------------
    | Already approved
    |--------------------------------------------------------------
    */

    if ($existing_request['status'] === 'approved') {

        header("Location: find_organization.php?search=" . $group_id);
        exit();

    }


    /*
    |--------------------------------------------------------------
    | Previously rejected
    |--------------------------------------------------------------
    | Allow the member to request again.
    */

    if ($existing_request['status'] === 'rejected') {

        $update_sql = "
            UPDATE join_requests
            SET status = 'pending',
                requested_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ";

        $update_stmt = $conn->prepare($update_sql);

        if (!$update_stmt) {
            die("Request update failed: " . $conn->error);
        }

        $update_stmt->bind_param(
            "i",
            $existing_request['id']
        );

        $update_stmt->execute();

        $update_stmt->close();

        header("Location: find_organization.php?search=" . $group_id);
        exit();

    }

}


/*
|--------------------------------------------------------------------------
| Create new join request
|--------------------------------------------------------------------------
*/

$insert_sql = "
    INSERT INTO join_requests
    (
        member_id,
        group_id,
        status,
        requested_at
    )
    VALUES
    (
        ?,
        ?,
        'pending',
        CURRENT_TIMESTAMP
    )
";

$insert_stmt = $conn->prepare($insert_sql);

if (!$insert_stmt) {
    die("Request creation failed: " . $conn->error);
}

$insert_stmt->bind_param(
    "ii",
    $member_id,
    $group_id
);

$insert_stmt->execute();

$insert_stmt->close();


/*
|--------------------------------------------------------------------------
| Return member to organization search
|--------------------------------------------------------------------------
*/

header("Location: find_organization.php?search=" . $group_id);
exit();

?>
