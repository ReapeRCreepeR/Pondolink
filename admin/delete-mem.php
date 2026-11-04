<?php
session_start();
$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../homepage.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];

$res = $conn->query("SELECT id FROM admin_log WHERE id = $admin_id");
if ($res && $row = $res->fetch_assoc()) {
    $group_id = $row['id'];
} else {
    die("Admin not found.");
}

if (isset($_POST['bulk_delete']) && !empty($_POST['member_ids'])) {

    $ids_to_delete = array_map('intval', $_POST['member_ids']);

    $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));

    /*
    |--------------------------------------------------------------------------
    | START TRANSACTION
    |--------------------------------------------------------------------------
    */

    $conn->begin_transaction();

    try {

        /*
        |--------------------------------------------------------------------------
        | 1. REMOVE OLD JOIN REQUESTS
        |--------------------------------------------------------------------------
        |
        | This allows the member to request to join this organization again.
        |
        */

        $delete_requests_sql = "
            DELETE FROM join_requests
            WHERE group_id = ?
            AND member_id IN ($placeholders)
        ";

        $request_stmt = $conn->prepare($delete_requests_sql);

        if (!$request_stmt) {
            throw new Exception("Join request deletion failed: " . $conn->error);
        }

        $types = 'i' . str_repeat('i', count($ids_to_delete));

        $params = array_merge(
            [$group_id],
            $ids_to_delete
        );

        $request_stmt->bind_param(
            $types,
            ...$params
        );

        $request_stmt->execute();

        $request_stmt->close();


        /*
        |--------------------------------------------------------------------------
        | 2. REMOVE MEMBERS FROM THE ORGANIZATION
        |--------------------------------------------------------------------------
        |
        | We keep the member account.
        | We only remove their organization/group assignment.
        |
        */

        $member_sql = "
            UPDATE member_log
            SET group_id = NULL
            WHERE group_id = ?
            AND id IN ($placeholders)
        ";

        $member_stmt = $conn->prepare($member_sql);

        if (!$member_stmt) {
            throw new Exception("Member removal failed: " . $conn->error);
        }

        $member_stmt->bind_param(
            $types,
            ...$params
        );

        $member_stmt->execute();

        $removed_count = $member_stmt->affected_rows;

        $member_stmt->close();


        /*
        |--------------------------------------------------------------------------
        | 3. SAVE CHANGES
        |--------------------------------------------------------------------------
        */

        $conn->commit();


        if ($removed_count > 0) {

            $_SESSION['toast'] =
                $removed_count . " member(s) removed successfully!";

        }


        header("Location: " . $_SERVER['PHP_SELF']);
        exit();


    } catch (Exception $e) {

        /*
        |--------------------------------------------------------------------------
        | SOMETHING FAILED
        |--------------------------------------------------------------------------
        */

        $conn->rollback();

        die("Member removal failed: " . $e->getMessage());
    }
}


$search = isset($_GET['search']) ? $_GET['search'] : "";
$search_param = "%" . $search . "%";

$query = $conn->prepare("SELECT id, username, fullname FROM member_log WHERE group_id = ? AND username LIKE ?");
$query->bind_param("is", $group_id, $search_param);
$query->execute();
$group_result = $query->get_result();

$msg = "";
$msg_type = "";

if (isset($_SESSION['toast'])) {
    $msg = $_SESSION['toast'];
    $msg_type = "success";
    unset($_SESSION['toast']);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_adm.css">
    <link rel="stylesheet" href="delete-mem.css">
    <script src="function.js"></script>
    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php  ?>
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
                


<?php if ($msg): ?>
    <div class="toast-msg toast <?php echo $msg_type; ?>" id="toast">
        <?php echo htmlspecialchars($msg); ?>
    </div>
<?php endif; ?>

<div class="container">
    <a class="action-btn-back" href="member-count.php" >⬅️Back</a>
    <!-- Pending Members Box -->
    <div class="group-box group-pending">
               <h2>Delete Member Page</h2>
        
            <div class="controls">
                <form method="GET" class="search-box">
                    <input type="text" name="search" placeholder="Search by username..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="nav-btn">🔍</button>
                    
                </form>


            </div>

            <form id="deleteForm" method="POST">
            
                <button type="submit" form="deleteForm" name="bulk_delete" class="btn-bulk-delete" onclick="return confirm('Remove selected members?')">
                    🗑️ Remove Selected
                </button>
                
            
                <table>
                    
                    <thead>
                        
                        <tr>
                            <th width="40"><input type="checkbox" id="selectAll"></th>
                            <th>Username</th>
                            <th>Full Name</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($group_result->num_rows > 0): ?>
                            <?php while($row = $group_result->fetch_assoc()): ?>
                            <tr>
                                <td><input type="checkbox" name="member_ids[]" value="<?php echo $row['id']; ?>" class="member-checkbox"></td>
                                <td><?php echo htmlspecialchars($row['username']); ?></td>
                                <td><?php echo htmlspecialchars($row['fullname'] ?? 'N/A'); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="3" align="center">No members found in your group.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>
  
        </table>
    </div>


</div>
    


    <script>
        document.addEventListener("DOMContentLoaded", function () {

    // Select all checkbox
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.member-checkbox');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(cb => cb.checked = selectAll.checked);
        });
    }

    // Toast auto-hide
    const toast = document.getElementById('toast');

    if (toast) {
        setTimeout(() => {
            toast.style.opacity = "0";
            setTimeout(() => toast.remove(), 500);
        }, 3000);
    }
});
const toast = document.getElementById("toast");

if (toast) {
    toast.classList.add("show");

    setTimeout(function() {
        toast.classList.remove("show");
        toast.classList.add("hide");
    }, 3000);
}
    </script>

</body>
</html>