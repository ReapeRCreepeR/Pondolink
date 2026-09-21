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
<title>Find Organization</title>
</head>

<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR -->

    <nav class="navbar">
    <div class="navbar-left">
        <div class="logo">PondoLink</div>
        
    </div>
    <div class="navbar-right">
        <span class="date" id="currentDate"></span>
        <button class="nav-btn">🔔</button>
        <p style="font-size: 15px;"><?php echo htmlspecialchars($fullname); ?></p>

        <div class="admin-profile">
        
    </div>

        <!-- Logout button -->
        <form action="logout.php" method="post" style="display:inline;">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
    </div>
</nav>

        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <li><a href="../dashboard_mem.php">📊 Dashboard</a></li>
                    <li><a href="../member-prof.php">👥 Members</a></li>
                    <li><a href="find_organization.php">🔎 Find Organization</a></li>
                    <li><a href="#payout">🏆 Payout Schedule</a></li>
                    <li><a href="#cycles">📦 Cycles / Groups</a></li>
                    <li><a href="#transactions">📅 Transactions</a></li>
                    <li><a href="#reports">📈 Reports</a></li>
                    <li><a href="#reminders">🔔 Reminders</a></li>
                    <li><a href="#settings">⚙️ Settings</a></li>
                    <li><a href="#admin">🛡 Admin Management</a></li>
                    <li><a href="#logs">📝 Activity Logs</a></li>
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


                            <?php if ($request): ?>


                                <?php if ($request['status'] === 'pending'): ?>

                                    <button
                                        class="join-btn pending-btn"
                                        disabled
                                    >
                                        Request Pending
                                    </button>


                                <?php elseif ($request['status'] === 'approved'): ?>

                                    <button
                                        class="join-btn approved-btn"
                                        disabled
                                    >
                                        Already Joined
                                    </button>


                                <?php elseif ($request['status'] === 'rejected'): ?>

                                    <form
                                        method="POST"
                                        action="request_join.php"
                                    >

                                        <input
                                            type="hidden"
                                            name="group_id"
                                            value="<?php echo $group_id; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="join-btn"
                                        >
                                            Request Again
                                        </button>

                                    </form>

                                <?php endif; ?>


                            <?php else: ?>


                                <!-- FIRST JOIN REQUEST -->

                                <form
                                    method="POST"
                                    action="request_join.php"
                                >

                                    <input
                                        type="hidden"
                                        name="group_id"
                                        value="<?php echo $group_id; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="join-btn"
                                    >
                                        Request to Join
                                    </button>

                                </form>


                            <?php endif; ?>


                        </div>

                    </div>


                <?php endwhile; ?>


            <?php else: ?>

                <!-- NO SEARCH RESULTS -->

                <p class="no-organizations">
                    No organization found for
                    "<strong><?php echo htmlspecialchars($search); ?></strong>".
                </p>

            <?php endif; ?>


    </div>

</section>
</div>
<?php if ($search !== ''): ?>


<?php endif; ?>
                 
                </div>
            </div>
    </main>
</div>

</body>
    <script>
        document.getElementById('currentDate').textContent = new Date().toLocaleDateString();
    </script>
</html>