<?php
include 'db.php';

?>




<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_mem.css">
    <script src="function.js"></script>
    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR -->
                             <?php include 'navbar.php'; ?>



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
                    <?php
    echo "<span>Name: " . htmlspecialchars($fullname) . "</span>";
    ?>
                <!-- SUMMARY CARDS -->
                <section class="summary-cards">
                    <div class="card">
                        <h3>Total Members</h3>
                        <p class="card-value">
        <?php


            if (!isset($_SESSION['member_id'])) {
                die("Member not logged in.");
            }

            $conn = new mysqli("localhost", "root", "", "paluwagan");
            if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

            $sql = "SELECT COUNT(*) AS total_members 
                FROM member_log 
                WHERE group_id = (SELECT group_id FROM member_log WHERE id = ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $_SESSION['member_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();

            echo '<strong style="font-size: 24px;">' . $row['total_members'] . '</strong>';

            $stmt->close();
            $conn->close();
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

                <!-- QUICK ACTION BUTTONS -->

            </main>
        </div>
    </div>


    
</body>
</html>