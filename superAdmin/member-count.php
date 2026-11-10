<?php 
session_start();
if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}
?>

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
  <form action="logout.php" method="POST">
    <input
        type="hidden"
        name="csrf_token"
        value="<?php echo htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
    >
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

                    <section class="quick-actions">

                    <button class="action-btn"><a href="view_mem.php" style="text-decoration: none; color: inherit;">🙍‍♂️ All Members</a></button>
                    <button class="action-btn"><a href="view_adm.php" style="text-decoration: none; color: inherit;">🙎‍♂️ All Admins</a></button>
        
                    
                    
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