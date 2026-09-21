<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_adm.css">
    <link rel="stylesheet" href="member-count.css">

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
            if(isset($_SESSION['admin_fullname'])){
    echo "<span> Name: " .$_SESSION['admin_fullname']."</span>  ";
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
            if(isset($_SESSION['admin_fullname'])){
    echo "<span> Name: " .$_SESSION['admin_fullname']."</span>  ";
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
    <?php
        $conn = new mysqli("localhost", "root", "", "paluwagan");

        if (!isset($_SESSION['admin_id'])) {
        die("Admin not logged in.");
    }

            $admin_id = $_SESSION['admin_id']; 
            $sql = "SELECT COUNT(*) AS total_members FROM member_log WHERE group_id = $admin_id";
            $res = $conn->query($sql);
            $row = $res->fetch_assoc();

            echo '<strong style="font-size: 24px;">' . $row['total_members'] . '</strong>';            
    ?>
                    </div>
                    
                </section>
                

<div class="container">
   
                <!-- QUICK ACTION BUTTONS -->
                <section class="quick-actions">
                    <button class="action-btn"><a href="join_request/join_requests.php" style="text-decoration: none; color: inherit;">➕ Add Member</a></button>

                    <button class="action-btn"><a href="delete-mem.php" style="text-decoration: none; color: inherit;">➖ Remove Member</a></button>
                    <button class="action-btn"><a href="view-mem.php" style="text-decoration: none; color: inherit;">👁️ View Member</a></button>
        
                    
                    
                </section>
                <!-- My Group Members Box -->
   
            </main>
            
        </div>
        
    </div>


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