<?php

require_once 'db_connect.php';

$search = $_GET['search'] ?? '';
$search = trim($search);


// SEARCH ADMINS
if ($search !== '') {

    $sql_admin_list = "
        SELECT
            id,
            org_name,
            org_type,
            date_est,
            adm_fname,
            adm_bday,
            adm_role,
            adm_email,
            adm_num,
            adm_alt,
            adm_country,
            adm_province,
            adm_city,
            adm_brgy,
            adm_usern
        FROM admin_log
        WHERE org_name LIKE ?
           OR org_type LIKE ?
              OR date_est LIKE ?
           OR adm_fname LIKE ?
           OR adm_bday LIKE ?
           OR adm_role LIKE ?
           OR adm_email LIKE ?
           OR adm_num LIKE ?
           OR adm_alt LIKE ?
           OR adm_country LIKE ?
           OR adm_province LIKE ?
           OR adm_city LIKE ?
           OR adm_brgy LIKE ?
           OR adm_usern LIKE ?
           OR id LIKE ?
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql_admin_list);

    $searchTerm = "%" . $search . "%";

    $stmt->bind_param(
        "sssssssssssssss",
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    );

    $stmt->execute();

    $result_admin_list = $stmt->get_result();

} else {

    // SHOW ALL ADMINS
    $sql_admin_list = "
        SELECT
            id,
            org_name,
            org_type,
            date_est,
            adm_fname,
            adm_bday,
            adm_role,
            adm_email,
            adm_num,
            adm_alt,
            adm_country,
            adm_province,
            adm_city,
            adm_brgy,
            adm_usern
        FROM admin_log
        ORDER BY id ASC
    ";

    $result_admin_list = $conn->query($sql_admin_list);
}

?>

<style>
    .table-container {
        height: 260px !important;
    }
</style>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_super.css">
    <link rel="stylesheet" href="../admin/member-count.css">

    <title>Document</title>
</head>
<body>

    <div class="dashboard-container">
        <!-- TOP NAVBAR -->
<?php session_start(); ?>
    <nav class="navbar">
    <div class="navbar-left">
        <div class="logo">PondoLink</div>
    </div>
            <!--<button class="nav-btn">🔔</button>-->

    <div class="admin-profile">

    <div class="navbar-right"><!--FOR PC-->
        <div class="nameDate">
        <p>Date: <span class="date" id="currentDate1"></span></p>


    <div class="desktop-info">

        <?php
            if(isset($_SESSION['super_admin_name'])){
    echo "<span> Name: " .$_SESSION['super_admin_name']."</span>  ";
            } elseif(isset($_SESSION['member_fullname'])){
    echo "<span>Logged in as ".$_SESSION['member_fullname']."</span>";
            } else {    echo "<span>Not logged in</span>";
}
?>
                </div>
            </div>
        </div>  
    </div>
   <form action="logout.php" method="post" style="display:inline;">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
</nav>
</div>
<button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


        <!-- Logout button -->

        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include 'sidebar.php'; ?>
                </ul>
            </aside>

            <!-- MAIN CONTENT -->
            <main class="content">
                <div class="nameDateMobile">
        <p>Date: <span class="date" id="currentDate2"></span></p>


    <div class="desktop-info">

        <?php
            if(isset($_SESSION['super_admin_name'])){
    echo "<span> Name: " .$_SESSION['super_admin_name']."</span>  ";
            } elseif(isset($_SESSION['member_fullname'])){
    echo "<span>Logged in as ".$_SESSION['member_fullname']."</span>";
            } else {    echo "<span>Not logged in</span>";
}
?>
                </div>
            </div>

                <!-- SUMMARY CARDS -->
                <section class="summary-cards">
                    <div class="card">
                    <h3 style="font-size: large">Total Admins</h3>
                    <br><br>
                     <section class="data-section">

                <h2>Registered Admins</h2>
                <form method="GET" action="">
    <input
        type="text"
        name="search"
        placeholder="Search admin..."
        value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
    >
        
        <button type="submit">Search</button>


</form>


                <div class="table-container">

                    <table>

                        <thead>

                            <tr>

                                <th>ID</th>

                                <th>Organization Name</th>

                                <th>Organization Type</th>

                                <th>Date Established</th>

                                <th>First Name</th>

                                <th>Birthday</th>

                                <th>Role</th>
                                <th>Email</th>
                                <th>Mobile</th>
                                <th>Alternate Number</th>
                                <th>Country</th>
                                <th>Province</th>
                                <th>City</th>
                                <th>Barangay</th>
                                <th>Username</th>

                            </tr>

                        </thead>


                        <tbody>

 <?php if ($result_admin_list && $result_admin_list->num_rows > 0): ?>

    <?php while ($admin = $result_admin_list->fetch_assoc()): ?>

        <tr>

            <td>
                <?= htmlspecialchars($admin['id']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['org_name']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['org_type']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['date_est']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['adm_fname']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['adm_bday']) ?>
            </td>

            <td>
                <?= htmlspecialchars($admin['adm_role']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_email']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_num']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_alt']) ?>    
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_country']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_province']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_city']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_brgy']) ?>
            </td>
            <td>
                <?= htmlspecialchars($admin['adm_usern']) ?>
            </td>

        </tr>

    <?php endwhile; ?>

<?php else: ?>

    <tr>
        <td colspan="7">
            No admins found.
        </td>
    </tr>

<?php endif; ?>
                        </tbody>

                    </table>

                </div>

            </section>                   
        </div>                
    </section>
                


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
    
</body>
</html>