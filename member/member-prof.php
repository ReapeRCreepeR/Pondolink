<?php
session_start();
include 'db.php';

?>
<?php
$updated = isset($_GET['updated']) && $_GET['updated'] === '1';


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


               .info {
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
    
        .success-popup {
    position: fixed;

    top: 50%;
    left: 50%;

    transform: translate(-50%, -50%);

    background: white;

    padding: 30px 40px;

    border-radius: 12px;

    box-shadow: 0 5px 25px rgba(0, 0, 0, 0.2);

    text-align: center;

    z-index: 9999;

    width: 350px;
}

.success-icon {
    width: 55px;
    height: 55px;

    margin: 0 auto 15px;

    border-radius: 50%;

    background: #28a745;

    color: white;

    font-size: 35px;
    line-height: 55px;
}

.success-popup h3 {
    margin: 0 0 8px;
}

.success-popup p {
    margin: 0;

    color: #666;
}

</style>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_mem.css">
    <script src="function.js"></script>
        <title>Document</title>
</head>

<style>

@media (min-width:426px) and (max-width:768px){
    .content{
        padding-left:30px;
    }
}
    @media (min-width:769px) and (max-width: 2560px){
    .content{
        padding-left:260px;
    }
}
</style>
<body>

<?php if ($updated): ?>

<div class="success-popup" id="successPopup">
    <div class="success-icon">✓</div>

    <h3>Changes Saved Successfully!</h3>

    <p>Your account information has been updated.</p>
</div>

<script>
    setTimeout(function() {
        const popup = document.getElementById("successPopup");

        if (popup) {
            popup.style.display = "none";
        }
    }, 2500);
</script>

<?php endif; ?>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php  ?>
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


            </h1>
 

<div class="container">
    
    <div class="group-box group-pending">

    <div class="info">
        <strong>Full Name:</strong> <?php echo htmlspecialchars($member['fullname']); ?>
    </div>

    <div class="info">
        <strong>Email:</strong> <?php echo htmlspecialchars($member['email']); ?>
    </div>

    <div class="info">
        <strong>Mobile:</strong> <?php echo htmlspecialchars($member['mobile']); ?>
    </div>

    <div class="info">
        <strong>Username:</strong> <?php echo htmlspecialchars($member['username']); ?>
    </div>

    <div class="info">
        <strong>Group ID:</strong>
            <?php 
                if (empty($member['group_id'])) {
                    echo "<span style='color: red;'>Not yet added</span>";
                } else {
                    echo htmlspecialchars($member['group_id']);
                }
            ?>
    </div>

    <div class="info">
        <strong>Member Since:</strong> <?php echo htmlspecialchars($member['created_at']); ?>
    </div>

    <div class="buttons">
    
        <a href="change-pass.php">Change Password</a>
        <a href="view-mem.php">View all members</a>
        <a href="change-cred/change-cred.php">Change Credentials</a>

    </div>
           
            <div class="controls">
            

                </div>


</div>


</body>
</html>