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
<?php


// 1️⃣ Ensure member is logged in
if (!isset($_SESSION['member_id'])) {
    header("Location: homepage.php");
    exit();
}

$member_id = $_SESSION['member_id'];

// 2️⃣ Database connection
$conn = new mysqli("localhost", "root", "", "paluwagan");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// 3️⃣ Get logged-in member info
$stmt = $conn->prepare("SELECT * FROM member_log WHERE id = ?");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();
$member = $result->fetch_assoc();

if (!$member) {
    die("Member info not found.");
}

// 4️⃣ Search term
$search = $_GET['search'] ?? '';

// 5️⃣ Fetch members in the same group
$group_id = $member['group_id'];
if (!empty($search)) {
    $search_term = "%{$search}%";
    $stmt2 = $conn->prepare("
        SELECT * FROM member_log
        WHERE group_id = ? AND (
            fullname LIKE ? OR email LIKE ? OR username LIKE ?
        )
    ");
    $stmt2->bind_param("isss", $group_id, $search_term, $search_term, $search_term);
} else {
    $stmt2 = $conn->prepare("SELECT * FROM member_log WHERE group_id = ?");
    $stmt2->bind_param("i", $group_id);
}
$stmt2->execute();
$members_result = $stmt2->get_result();
?>
<style>
        .container {
            display: flex;
            gap: 20px; 
        }   
        table {
            border-collapse: collapse;
            width: 100%;
        }



        a.button {
            background: #28a745;
            color: white;
            padding: 5px 10px;
            text-decoration: none;
            border-radius: 4px;
            font-size: 14px;
        }

        a.button:hover {
            background: #218838;
        }

        ul {
            list-style: none;
            padding-left: 0;
            margin: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }
        .btn {
            background: #007bff;
            color: white;
            padding: 5px 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

@media(min-width:320px) and (max-width:426px){
    .content{
        padding:30px 30px 20px 30px !important;
    }
}
@media (min-width: 769px) and (max-width: 1441px) {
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
<?php  ?>
        <?php include 'navbar.php'; ?>


        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <br><br><br>
                <?php include 'sidebar.php'; ?>
            </aside>

            <!-- MAIN CONTENT -->
            <main class="content">

                    <button type="button" onclick="window.location.href='member-prof.php'" class="btn">⬅️ Back</button>
                


            </h1>
 

<div class="container">
    
    <div class="group-box group-pending">

    <h2>Group Members</h2>

    <div class="search-box">
        <form method="GET">
            <input type="text" name="search" placeholder="Search name, email, username..." value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="nav-btn">🔍</button>
            
        </form>
    </div>
    <br>

    <table>
        <tr>
            <th>ID</th>
            <th>Fullname</th>
            <th>Email</th>
            <th>Mobile</th>
            <th>Username</th>
            <th>Joined At</th>
            <th>Group ID</th>
        </tr>

        <?php
        if ($members_result->num_rows > 0) {
            while ($row = $members_result->fetch_assoc()) {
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
            echo "<tr><td colspan='7' style='text-align:center;'>No members found in your group</td></tr>";
        }
        ?>
    </table>
</div>
</div>


     <script>
        
        document.getElementById('currentDate').textContent = new Date().toLocaleDateString();

        
    </script>
</body>
</html>