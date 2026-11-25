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
| GET PENDING JOIN REQUESTS
|--------------------------------------------------------------------------
|
| The admin only sees requests for THEIR organization.
|
| admin_log.id = organization ID
| join_requests.group_id = organization ID
|
*/

$sql = "
    SELECT
        jr.id AS request_id,
        jr.member_id,
        jr.group_id,
        jr.status,
        jr.requested_at,

        m.fullname,
        m.email,
        m.mobile

    FROM join_requests jr

    INNER JOIN member_log m
        ON jr.member_id = m.id

    WHERE jr.group_id = ?
    AND jr.status = 'pending'

    ORDER BY jr.requested_at ASC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Request query failed: " . $conn->error);
}

$stmt->bind_param("i", $admin_id);

$stmt->execute();

$result = $stmt->get_result();

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_adm.css">
    <link rel="stylesheet" href="join_request.css">

    <title>Document</title>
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
            
            <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


            <!-- MAIN CONTENT -->
            <main class="content">
                <br>


<div class="container">
             <a class="action-btn-back" href="../member-count.php" >⬅️Back</a>

    <div class="group-box group-pending">

    <div class="join-header">

        <h2>Join Requests</h2>

        <p>
            Review members who want to join your organization.
        </p>

    </div>
<?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>

    <div id="toastMessage"
         class="toast-message <?= isset($_SESSION['success']) ? 'toast-success' : 'toast-error' ?>">

        <span class="toast-icon">
            <?= isset($_SESSION['success']) ? '✓' : '!' ?>
        </span>

        <span>
            <?= htmlspecialchars($_SESSION['success'] ?? $_SESSION['error']) ?>
        </span>


    </div>

    <?php
    unset($_SESSION['success']);
    unset($_SESSION['error']);
    ?>

<?php endif; ?>

    <?php if ($result->num_rows > 0): ?>

        <?php while ($request = $result->fetch_assoc()): ?>

            <div class="request-card">

                <div class="member-name">

                    <?php
                    echo htmlspecialchars($request['fullname']);
                    ?>

                </div>


                <div class="member-info">

                    <strong>Member ID:</strong>

                    <?php
                    echo htmlspecialchars($request['member_id']);
                    ?>

                </div>


                <div class="member-info">

                    <strong>Email:</strong>

                    <?php
                    echo htmlspecialchars($request['email']);
                    ?>

                </div>


                <div class="member-info">

                    <strong>Mobile:</strong>

                    <?php
                    echo htmlspecialchars($request['mobile']);
                    ?>

                </div>


                <div class="member-info">

                    <strong>Organization ID:</strong>

                    <?php
                    echo htmlspecialchars($request['group_id']);
                    ?>

                </div>


                <div class="request-date">

                    Requested:

                    <?php
                    echo htmlspecialchars($request['requested_at']);
                    ?>

                </div>


                <div class="request-actions">

                    <!-- APPROVE -->

                    <form
                        method="POST"
                        action="process_join_request.php"
                    >

                        <input
                            type="hidden"
                            name="request_id"
                            value="<?php echo $request['request_id']; ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="approve"
                        >

                        <button
                            type="submit"
                            class="approve-btn"
                        >
                            Approve
                        </button>

                    </form>


                    <!-- REJECT -->

                    <form
                        method="POST"
                        action="process_join_request.php"
                    >

                        <input
                            type="hidden"
                            name="request_id"
                            value="<?php echo $request['request_id']; ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="reject"
                        >

                        <button
                            type="submit"
                            class="reject-btn"
                        >
                            Reject
                        </button>

                    </form>

                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty-message">

            No pending join requests.

        </div>

    <?php endif; ?>


</div>

</div>
            </main>


<script>
    document.addEventListener("DOMContentLoaded", function () {
        var toast = document.getElementById("toast");
        if (toast) {
            setTimeout(function () {
                toast.style.display = "none";
            }, 3000);
        }
    });
    
function closeToast() {
    const toast = document.getElementById("toastMessage");

    if (toast && !toast.classList.contains("toast-hide")) {
        toast.classList.add("toast-hide");

        setTimeout(() => {
            toast.remove();
        }, 400);
    }
}

document.addEventListener("DOMContentLoaded", function () {
    const toast = document.getElementById("toastMessage");

    if (toast) {
        setTimeout(() => {
            closeToast();
        }, 3000);
    }
});
</script>

     
</body>
</html>