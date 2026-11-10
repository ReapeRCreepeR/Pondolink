<?php

session_start();
if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}
require_once 'db_connect.php';

if (
    !isset($_SESSION['super_admin_logged_in']) ||
    $_SESSION['super_admin_logged_in'] !== true
) {
    header("Location: superadmin_login.php");
    exit();
}



$super_admin_name = $_SESSION['super_admin_name'] ?? 'Super Admin';



$sql_members = "SELECT COUNT(*) AS total_members FROM member_log";
$result_members = $conn->query($sql_members);

$total_members = 0;

if ($result_members) {
    $row = $result_members->fetch_assoc();
    $total_members = $row['total_members'];
}



$sql_organizers = "SELECT COUNT(*) AS total_organizers FROM admin_log";
$result_organizers = $conn->query($sql_organizers);

$total_organizers = 0;

if ($result_organizers) {
    $row = $result_organizers->fetch_assoc();
    $total_organizers = $row['total_organizers'];
}


?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_super.css">

    <script src="function.js"></script>

    <title>Super Admin Dashboard | Online Paluwagan</title>

</head>


<body>

<div class="dashboard-container">


    <nav class="navbar">

        <div class="navbar-left">

            <div class="logo">
                PondoLink
            </div>

        </div>


        <div class="admin-profile">

            <div class="navbar-right">

                <div class="nameDate">

                    <p>
                        Date:
                        <span class="date" id="currentDate1"></span>
                    </p>

                    <div class="desktop-info">

                        <span>
                            Name:
                            <?= htmlspecialchars($super_admin_name) ?>
                        </span>

                    </div>

                </div>

            </div>

        </div>


        <!-- LOGOUT -->

<form action="logout.php" method="POST">
    <input
        type="hidden"
        name="csrf_token"
        value="<?php echo htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
    >
    <button type="submit" class="logout-btn">Logout</button>
</form>

    </nav>




    <button
        class="menu-toggle-out"
        onclick="toggleSidebar()"
    >
        ☰
    </button>



    <div class="main-wrapper">



        <aside class="sidebar">

            <ul class="menu">

                <br>
                <br>
                <br>

                <button
                    class="menu-toggle-in"
                    onclick="toggleSidebar()"
                >
                    ☰
                </button>

                <?php include 'sidebar.php'; ?>

            </ul>

        </aside>



        <main class="content">



            <div class="nameDateMobile">
                <p>
                    Date:
                    <span class="date" id="currentDate2"></span>
                </p>

                <div class="desktop-info">

                    <span>
                        Name:
                        <?= htmlspecialchars($super_admin_name) ?>
                    </span>

                </div>

            </div>



            <section class="summary-cards">



                <div class="card">

                    <h3>Total Members</h3>

                    <p class="card-value">

                        <strong style="font-size:24px;">
                            <?= $total_members ?>
                        </strong>

                    </p>

                </div>

                <div class="card">

                    <h3>Total Organizers</h3>

                    <p class="card-value">

                        <strong style="font-size:24px;">
                            <?= $total_organizers ?>
                        </strong>

                    </p>

                    </div>
                                    <div class="card">

                    <h3>Pending Applications</h3>

                    <p class="card-value">
                        <?php $stmt = $conn->prepare("SELECT COUNT(*) AS total
                        FROM admin_verifications
                        WHERE verification_status = 'pending'");
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();
                        $total_organizers = (int)($row['total'] ?? 0);
                        $stmt->close();?>

                        <strong style="font-size:24px;">
                            <?= $total_organizers ?>
                        </strong>

                    </p>

                    </div>




        </main>

    </div>

</div>


</body>

</html>
<script>
            function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('active');
            }
        const currentDate = new Date().toDateString();

const date1 = document.getElementById('currentDate1');
const date2 = document.getElementById('currentDate2');

date1.textContent = currentDate;
date2.textContent = currentDate;
    </script>