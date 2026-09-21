<?php
require_once 'db_connect.php';

$search = $_GET['search'] ?? '';
$search = trim($search);

if ($search !== '') {

    $sql_member_list = "
        SELECT 
            id,
            fullname,
            email,
            mobile,
            username,
            created_at,
            group_id
        FROM member_log
        WHERE fullname LIKE ?
           OR email LIKE ?
           OR mobile LIKE ?
           OR username LIKE ?
           OR group_id LIKE ?
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql_member_list);

    $searchTerm = "%" . $search . "%";

    $stmt->bind_param(
        "sssss",
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    );

    $stmt->execute();

    $result_member_list = $stmt->get_result();

} else {

    $sql_member_list = "
        SELECT 
            id,
            fullname,
            email,
            mobile,
            username,
            created_at,
            group_id
        FROM member_log
        ORDER BY id ASC
    ";

    $result_member_list = $conn->query($sql_member_list);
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
                    <h3 style="font-size: large">Total Members</h3>
                    <br><br>
                     <section class="data-section">

                <h2>Registered Members</h2>
                <form method="GET" action="">
    <input
        type="text"
        name="search"
        placeholder="Search member..."
        value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
    >
        
        <button type="submit">Search</button>


</form>


                <div class="table-container">

                    <table>

                        <thead>

                            <tr>

                                <th>ID</th>

                                <th>Full Name</th>

                                <th>Email</th>

                                <th>Mobile</th>

                                <th>Username</th>

                                <th>Group ID</th>

                                <th>Registered</th>

                            </tr>

                        </thead>


                        <tbody>

                        <?php if ($result_member_list && $result_member_list->num_rows > 0): ?>

                            <?php while ($member = $result_member_list->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars($member['id']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['fullname']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['email']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['mobile']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['username']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['group_id']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($member['created_at']) ?>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7">
                                    No members found.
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