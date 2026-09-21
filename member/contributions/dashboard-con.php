<?php
session_start();
include 'db.php';
?>
<?php


if (!isset($_SESSION['member_id'])) {
    die("Member not logged in.");
}

$member_id = $_SESSION['member_id'];

$sql = "SELECT * FROM member_log WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Member not found.");
}

$member = $result->fetch_assoc();
?>
<style>
     
        .container {
            display: flex;
            gap: 20px; 
        }

info {
            margin-bottom: 15px;
        }
        .info strong {
            display: inline-block;
            width: 120px;
        }
        .buttons {
            text-align: center;
            margin-top: 20px;
        }
        .buttons a {
            display: inline-block;
            padding: 10px 15px;
            margin: 5px;
            background: #007bff;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }
        .buttons a:hover {
            background: #0056b3;
        }
    
        

</style>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_mem.css">
    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php  ?>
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
                    <li><a href="dashboard-con.php">💰 Contributions</a></li>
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



            </h1>
 

<div class="container">
    
    <div class="group-box group-pending">


</div>  
</div>


     <script>
        
        document.getElementById('currentDate').textContent = new Date().toLocaleDateString();

        
    </script>
</body>
</html>