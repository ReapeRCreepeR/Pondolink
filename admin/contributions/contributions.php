<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_adm.css">
    <link rel="stylesheet" href="dashboard-con.css">
    <script src="../function.js"></script>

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
                            if (isset($_SESSION['admin_fullname'])) {
                                echo "<span> Name: " . $_SESSION['admin_fullname'] . "</span>";
                            } elseif (isset($_SESSION['member_fullname'])) {
                                echo "<span>Logged in as " . $_SESSION['member_fullname'] . "</span>";
                            } else {
                                echo "<span>Not logged in</span>";
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!--<button class="dropdown-btn">▼</button>-->

            <!-- Logout button -->
            <form action="logout.php" method="post" style="display:inline;">
                <button type="submit" class="logout-btn">Logout</button>
            </form>

        </nav>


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
                

            

          
<main class="container">
    <!-- Pending Members Box -->
    <div class="group-box group-pending">
       
    </div>

</main>
</div>

</body>
</html>