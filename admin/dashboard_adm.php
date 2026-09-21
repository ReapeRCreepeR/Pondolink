<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_adm.css">
    <script src="function.js"></script>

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


        <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>

        
        
        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include 'sidebar.php'; ?>

                </ul>
            </aside>

            <main class="content">

                <div class="nameDateMobile">
                    <p>Date: <span class="date" id="currentDate2"></span></p>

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

                <!------------- SUMMARY CARDS ---------------------->
                <section class="summary-cards">

                    <div class="card">
                        <h3>Total Members</h3>
                        <p class="card-value">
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
                        </p>
                    </div>

                    <div class="card">
                        <h3>Active Cycles</h3>
                        <p class="card-value">5</p>
                    </div>

                    <div class="card">
                        <h3>Total Funds</h3>
                        <p class="card-value">₱ 250,000</p>
                    </div>

                    <div class="card">
                        <h3>Upcoming Payout</h3>
                        <p class="card-value">Feb 20</p>
                    </div>

                    <div class="card">
                        <h3>Late Payments</h3>
                        <p class="card-value alert">3</p>
                    </div>

                    <div class="card">
                        <h3>Completed Cycles</h3>
                        <p class="card-value">12</p>
                    </div>

                </section>

            </main>

        </div>
    </div>

</body>



</html>