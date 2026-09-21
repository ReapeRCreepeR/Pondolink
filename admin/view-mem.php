
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_adm.css">
    <link rel="stylesheet" href="view-mem.css">
    <script src="function.js"></script>
    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php session_start(); ?>
<?php include 'navbar.php'; ?>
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

            <!-- MAIN CONTENT -->
            <main class="content">
                <a class="action-btn-back" href="member-count.php" >⬅️Back</a>
                <br>

               

<div class="container">

    <div class="group-box group-pending">
   
        <form method="GET" class="search-box">
            <?php $search = "";?> 
            <input type="text" name="search" placeholder="Search name, email, username, group..." value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="nav-btn">🔍</button>

        </form>

  
<br>
    <table>
        <tr>
            <th>ID</th>
            <th>Fullname</th>
            <th>Email</th>
            <th>Mobile</th>
            <th>Username</th>
            <th>Created At</th>
            <th>Group ID</th>
        </tr>
    </div>
</div>


</div>


    
</body>

<?php
if (!isset($_SESSION['admin_id'])) {
    die("Access denied. Please login.");
}

$admin_group = $_SESSION['admin_id'];

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}




if (isset($_GET['search'])) {

    $search = $conn->real_escape_string($_GET['search']);

    $sql = "SELECT * FROM member_log 
            WHERE group_id = '$admin_group'
            AND (
                fullname LIKE '%$search%' 
                OR email LIKE '%$search%' 
                OR username LIKE '%$search%'
            )";
} else {
    $sql = "SELECT * FROM member_log 
            WHERE group_id = '$admin_group'";
}

$result = $conn->query($sql);
?>

<?php
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        echo "<tr>
            <td>{$row['id']}</td>
            <td>{$row['fullname']}</td>
            <td>{$row['email']}</td>
            <td>{$row['mobile']}</td>
            <td>{$row['username']}</td>
            <td>{$row['created_at']}</td>
            <td>{$row['group_id']}</td>
        </tr>";
    }
} else {
    echo "<tr><td colspan='8'>No members found</td></tr>";
}
?>

</html>