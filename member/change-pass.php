<?php
session_start();
include 'db.php';
?>

<?php
    
// 1️⃣ Check if member logged in
if (!isset($_SESSION['member_id'])) {
    header("Location: homepage.php");
    exit();
}

// 2️⃣ Database connection
$connection = mysqli_connect("localhost", "root", "", "paluwagan");
if (!$connection) {
    die("Connection failed: " . mysqli_connect_error());
}

$member_id = $_SESSION['member_id'];

// 3️⃣ Fetch logged in member data
$query = "SELECT * FROM member_log WHERE id=?";
$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, "i", $member_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$member = mysqli_fetch_assoc($result);

if (!$member) {
    die("Member not found.");
}

// 4️⃣ Handle Password Update
if (isset($_POST['update_password'])) {

    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($new_password) || empty($confirm_password)) {
        echo "<script>alert('Please fill all fields.');</script>";
    } 
    elseif ($new_password !== $confirm_password) {
        echo "<script>alert('Passwords do not match.');</script>";
    } 
    else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        $update_query = "UPDATE member_log SET password=? WHERE id=?";
        $update_stmt = mysqli_prepare($connection, $update_query);
        mysqli_stmt_bind_param($update_stmt, "si", $hashed_password, $member_id);

        if (mysqli_stmt_execute($update_stmt)) {
            echo "<script>alert('Password updated successfully!'); window.location.href='member-prof.php';</script>";
            exit();
        } else {
            echo "Error updating password.";
        }
    }
}
?>
<style>
     
        .container {
            display: flex;
            gap: 20px; 
            padding: 10px;
        }



/* Primary button */
.buttons .btn {
    background: #007bff;
}
.buttons .btn:hover {
    background: #0056b3;
}

/* Cancel button */
.buttons .cancel-btn {
    background: #c92626;
}
.buttons .cancel-btn:hover {
    background: #8b1a1a;
}

/* Remove default button border and align both */
.buttons button {
    border: none;
    vertical-align: middle;
    padding: 10px 15px;
    margin: 5px;
    border-radius: 5px;
    color: white;
    cursor: pointer;
}
        
@media(min-width:769px) and (max-width:2560px){
    .content {
    margin-left: 260px;
    width: calc(100% - 260px);
    padding: 10px;
}
.container {
    width: 100%;
    padding: 30px 30px 20px 10px;
    box-sizing: border-box;
}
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

                            <span>
                                Name: <?php echo htmlspecialchars($member['fullname']); ?>
                            </span>
        
                        </div>
                    </div>
                </div>
            </div>
            <div class="desktop-info">

</div>

            <!--<button class="dropdown-btn">▼</button>
            -->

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
                    <?php include 'sidebar.php'; ?>
                </ul>
            </aside>
            <!-- MAIN CONTENT -->
            <main class="content">

             

            </h1>
             <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


<div class="container">

    <div class="group-box group-pending">
<h2>Change Password</h2>

<form method="POST" onsubmit="return confirm('Confirm password change?');">
    <table>
        <tr>
            <td><strong>New Password</strong></td>
            <td>
                <input type="password" name="new_password" required>
            </td>
        </tr>

        <tr>
            <td><strong>Confirm Password</strong></td>
            <td>
                <input type="password" name="confirm_password" required>
            </td>
        </tr>

        
    </table>
    <div class="buttons">
        <button type="submit" name="update_password" class="btn">Update Password</button>
        <button type="button" onclick="window.location.href='member-prof.php'" class="cancel-btn">Cancel</button>
</div>
    </div>
</form>
    </div>
           
           

</div>


     <script>
        
        document.getElementById('currentDate').textContent = new Date().toLocaleDateString();

        
    </script>
</body>
</html>