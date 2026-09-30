
<?php
session_start();

// Make sure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit();
}

require_once "../db.php";

$adminId = $_SESSION['admin_id'];

// Get members belonging to this admin's group
$stmt = $conn->prepare("
    SELECT id, fullname
    FROM member_log
    WHERE group_id = ?
    ORDER BY id ASC
");

$stmt->bind_param("i", $adminId);
$stmt->execute();

$result = $stmt->get_result();

$members = [];

while ($row = $result->fetch_assoc()) {
    $members[] = [
        "id" => (int)$row["id"],
        "name" => $row["fullname"]
    ];
}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <link rel="stylesheet" href="create-cycle.css">

    <link rel="stylesheet" href="../dashboard_adm.css">

    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php include '../navbar.php'; ?>

        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include '../sidebar.php'; ?>
    
                </ul>
            </aside>
            
            <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


            <!-- MAIN CONTENT -->
            <main class="content">
                <br>


<div class="container">

    <div class="group-box group-pending">

</div>



</div>

</div>
            </main>


<script>
    document.addEventListener("DOMContentLoaded", function () {
        var toast = document.getElementById("toast");
        if (toast) {
            setTimeout(function () {
                toast.style.display = "none";
            }, 3000);
        }
    });
</script>


     
</body>
</html>