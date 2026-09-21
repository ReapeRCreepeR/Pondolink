<?php
session_start();

require_once "db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../../homepage.php");
    exit();
}

if (!$conn) {
    die("Database connection failed.");
}

$member_id = $_SESSION['member_id'];


// Get search value
$search = trim($_GET['search'] ?? '');

$result = null;

$member_id = $_SESSION['member_id'];




$current_group_id = null;
$pending_group_id = null;

/* Check if member is already a member of an organization */
$member_sql = "
    SELECT group_id
    FROM member_log
    WHERE id = ?
    LIMIT 1
";

$member_stmt = $conn->prepare($member_sql);
$member_stmt->bind_param("i", $member_id);
$member_stmt->execute();

$member_result = $member_stmt->get_result();
$member_data = $member_result->fetch_assoc();

$member_stmt->close();

if ($member_data) {
    $current_group_id = $member_data['group_id'];
}


/* Check if member has a pending organization request */
$pending_sql = "
    SELECT id, group_id
    FROM join_requests
    WHERE member_id = ?
    AND status = 'pending'
    LIMIT 1
";

$pending_stmt = $conn->prepare($pending_sql);
$pending_stmt->bind_param("i", $member_id);
$pending_stmt->execute();

$pending_result = $pending_stmt->get_result();
$pending_data = $pending_result->fetch_assoc();

$pending_stmt->close();

$pending_request_id = null;

if ($pending_data) {
    $pending_request_id = $pending_data['id'];
    $pending_group_id = $pending_data['group_id'];
}
/*
|--------------------------------------------------------------------------
| Search organizations only when the member actually searches
|--------------------------------------------------------------------------
*/
if ($search !== '') {

    $sql = "
        SELECT 
            a.id,
            a.org_name,
            a.org_type,
            a.adm_fname
        FROM admin_log a
        WHERE a.id = ?
        ORDER BY a.id ASC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        die("Search preparation failed: " . $conn->error);
    }

    // Search organization name

    // Search organization ID
    // If the search is not a number, use 0 so it will not
    // accidentally match an organization ID.
    $id_search = is_numeric($search) ? (int)$search : 0;

$stmt->bind_param("i", $id_search);
    $stmt->execute();

    $result = $stmt->get_result();

    $stmt->close();
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="find_org.css">
<link rel="stylesheet" href="../dashboard_mem.css">
<script src="../function.js"></script>
<title>Find Organization</title>
</head>

<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR -->

        <?php include '../navbar.php'; ?>


        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include '../sidebar.php'; ?>
                </ul>
            </aside>

            <!-- MAIN CONTENT -->
    <main class="content">
        
    <div class="container">
<div class="find-org-container">

<div class="find-org-header">
    <h2>Search Organizations</h2>

    <p>
        Find an organization you want to join.
    </p>

    <form method="GET" class="organization-search">

        <input
            type="text"
            name="search"
            placeholder="Enter Organization ID..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit">
            Search
        </button>

        
    </form>
    <section class="summary-cards">

    <div class="cards">

        <div class="organization-list">

            <?php if ($search === ''): ?>

                <!-- NOTHING SHOWN BEFORE SEARCHING -->
                <p class="search-message">
                    Search for an organization to see available groups.
                </p>


            <?php elseif ($result && $result->num_rows > 0): ?>

                <!-- SEARCH RESULTS -->

                <?php while ($org = $result->fetch_assoc()): ?>

                    <?php

                    $group_id = $org['id'];

                    /*
                    | Check whether this member already has a request
                    */

                    $request_sql = "
                        SELECT status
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

                    $request = $request_result->fetch_assoc();

                    $request_stmt->close();

                    ?>
                    
                    <div class="organization-card">

                        <div class="organization-info">

                            <h3>
                                <?php
                                echo htmlspecialchars($org['org_name']);
                                ?>
                            </h3>


                            <p>
                                <strong>Organization ID:</strong>

                                <?php
                                echo htmlspecialchars($org['id']);
                                ?>
                            </p>


                            <p>
                                <strong>Type:</strong>

                                <?php
                                echo htmlspecialchars($org['org_type']);
                                ?>
                            </p>


                            <p>
                                <strong>Organizer:</strong>

                                <?php
                                echo htmlspecialchars($org['adm_fname']);
                                ?>
                            </p>

                        </div>
                        <!-- JOIN ACTION -->

<div class="organization-action">

    <?php if ($current_group_id !== null): ?>

        <?php if ((int)$current_group_id === (int)$group_id): ?>

            <!-- THIS IS THE MEMBER'S CURRENT ORGANIZATION -->

            <button
                class="join-btn approved-btn"
                disabled
            >
                Already Joined
            </button>

        <?php else: ?>

            <!-- MEMBER ALREADY BELONGS TO ANOTHER ORGANIZATION -->

            <button
                class="join-btn approved-btn"
                disabled
            >
                Already in Another Organization
            </button>

        <?php endif; ?>


    <?php elseif ($pending_group_id !== null): ?>

        <?php if ((int)$pending_group_id === (int)$group_id): ?>

            <!-- THIS IS THE ORGANIZATION THEY REQUESTED -->

            <button
                class="join-btn pending-btn"
                disabled
            >
                Request Pending
            </button>

            <form
                method="POST"
                action="cancel_join_request.php"
                style="margin-top: 8px;"
            >

                <input
                    type="hidden"
                    name="request_id"
                    value="<?php echo $pending_request_id; ?>"
                >

                <button
                    type="submit"
                    class="join-btn"
                >
                    Cancel Request
                </button>

            </form>

        <?php else: ?>

            <!-- ANOTHER ORGANIZATION HAS A PENDING REQUEST -->

            <button
                class="join-btn pending-btn"
                disabled
            >
                Pending Another Organization
            </button>

        <?php endif; ?>


    <?php elseif ($request && $request['status'] === 'rejected'): ?>

        <!-- PREVIOUS REQUEST WAS REJECTED -->

        <button
            type="button"
            class="join-btn"
            onclick="openJoinModal(
                <?php echo $group_id; ?>,
                '<?php echo htmlspecialchars($org['org_name'], ENT_QUOTES); ?>'
            )"
        >
            Request Again
        </button>


    <?php else: ?>

        <!-- MEMBER HAS NO ORGANIZATION AND NO PENDING REQUEST -->

        <button
            type="button"
            class="join-btn"
            onclick="openJoinModal(
                <?php echo $group_id; ?>,
                '<?php echo htmlspecialchars($org['org_name'], ENT_QUOTES); ?>'
            )"
        >
            Request to Join
        </button>

    <?php endif; ?>

</div>
       


                <?php endwhile; ?>


            <?php else: ?>

                <!-- NO SEARCH RESULTS -->

                <p class="no-organizations">
                    No organization found for
                    "<strong><?php echo htmlspecialchars($search); ?> </strong>".
                    <br>Organization ID only
                </p>

            <?php endif; ?>


    </div>

</section>
</div>
                 
                </div>
            </div>
    </main>
</div>

<!-- JOIN CONFIRMATION MODAL -->

<div id="joinModal" class="join-modal">

    <div class="join-modal-content">

        <h3>Request to Join?</h3>

        <p>
            Are you sure you want to request to join
            <strong id="modalOrgName"></strong>?
        </p>

        <div class="join-modal-actions">

            <button
                type="button"
                class="cancel-btn"
                onclick="closeJoinModal()"
            >
                Cancel
            </button>

            <form
                method="POST"
                action="request_join.php"
            >

                <input
                    type="hidden"
                    name="group_id"
                    id="modalGroupId"
                >

                <button
                    type="submit"
                    class="confirm-join-btn"
                >
                    Yes, Request to Join
                </button>

            </form>

        </div>

    </div>

</div>
</body>
<script>
    document.getElementById('currentDate').textContent = new Date().toLocaleDateString();
        

function openJoinModal(groupId, orgName) {

    document.getElementById("modalGroupId").value = groupId;

    document.getElementById("modalOrgName").textContent = orgName;

    document.getElementById("joinModal").style.display = "flex";
}


function closeJoinModal() {

    document.getElementById("joinModal").style.display = "none";
}



</script>
</html>