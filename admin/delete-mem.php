
<?php

session_start();
date_default_timezone_set("Asia/Manila");

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    $conn = new mysqli("localhost", "root", "", "paluwagan");
    $conn->set_charset("utf8mb4");
    $conn->query("SET time_zone = '+08:00'");

} catch (Throwable $e) {

    error_log("Member management database error: " . $e->getMessage());
    die("Unable to connect to the database. Please try again later.");
}

// ADMIN AUTHENTICATION

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../homepage.php");
    exit();
}

$admin_id = (int) $_SESSION['admin_id'];

$adminStmt = $conn->prepare("
    SELECT id
    FROM admin_log
    WHERE id = ?
");

$adminStmt->bind_param("i", $admin_id);
$adminStmt->execute();

$admin = $adminStmt->get_result()->fetch_assoc();
$adminStmt->close();

if (!$admin) {
    session_destroy();
    header("Location: ../homepage.php");
    exit();
}

$group_id = (int) $admin['id'];

// CSRF TOKEN

if (empty($_SESSION['member_removal_csrf'])) {
    $_SESSION['member_removal_csrf'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['member_removal_csrf'];

// TOAST

$msg = "";
$msg_type = "";

if (isset($_SESSION['toast'])) {

    $msg = $_SESSION['toast'];
    $msg_type = $_SESSION['toast_type'] ?? "success";

    unset($_SESSION['toast']);
    unset($_SESSION['toast_type']);
}

// BULK MEMBER REMOVAL

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete'])) {

    $failureMessage = "Unable to remove selected members. Please try again.";
    $transactionStarted = false;

    try {

        // VERIFY CSRF TOKEN

        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals(
                $_SESSION['member_removal_csrf'],
                $_POST['csrf_token']
            )
        ) {
            $failureMessage = "Invalid request. Please refresh the page.";
            throw new Exception("CSRF validation failed.");
        }

        // VALIDATE SELECTED MEMBER IDS

        if (
            !isset($_POST['member_ids']) ||
            !is_array($_POST['member_ids']) ||
            empty($_POST['member_ids'])
        ) {
            $failureMessage = "Please select at least one member.";
            throw new Exception("No members selected.");
        }

        $ids_to_delete = [];

        foreach ($_POST['member_ids'] as $id) {

            $validatedId = filter_var($id, FILTER_VALIDATE_INT);

            if ($validatedId === false || $validatedId <= 0) {
                $failureMessage = "Invalid member selection.";
                throw new Exception("Invalid member ID.");
            }

            $ids_to_delete[] = (int) $validatedId;
        }

        // REMOVE DUPLICATE IDS

        $ids_to_delete = array_values(
            array_unique($ids_to_delete)
        );

        $placeholders = implode(
            ',',
            array_fill(0, count($ids_to_delete), '?')
        );

        $types = 'i' . str_repeat('i', count($ids_to_delete));

        $params = array_merge(
            [$group_id],
            $ids_to_delete
        );

        // START TRANSACTION

        $conn->begin_transaction();
        $transactionStarted = true;

        // LOCK AND VERIFY SELECTED MEMBERS

        $memberCheckStmt = $conn->prepare("
            SELECT id, username
            FROM member_log
            WHERE group_id = ?
            AND id IN ($placeholders)
            FOR UPDATE
        ");

        $memberCheckStmt->bind_param(
            $types,
            ...$params
        );

        $memberCheckStmt->execute();

        $selectedMembers = $memberCheckStmt
            ->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $memberCheckStmt->close();

        // ALL SELECTED MEMBERS MUST BELONG TO THIS ADMIN

        if (count($selectedMembers) !== count($ids_to_delete)) {

            $failureMessage = "Some selected members are invalid or no longer belong to your organization.";

            throw new Exception("Member ownership validation failed.");
        }

        // CHECK ACTIVE OR UNFINISHED CYCLE PARTICIPATION

        $cycleCheckSql = "
            SELECT DISTINCT
                m.id,
                m.username,
                c.name AS cycle_name

            FROM member_log m

            INNER JOIN cycles c
                ON c.group_id = m.group_id

            WHERE m.group_id = ?

            AND m.id IN ($placeholders)

            AND (
                EXISTS (
                    SELECT 1
                    FROM contribution co
                    WHERE co.cycle_id = c.id
                    AND co.member_id = m.id
                )

                OR EXISTS (
                    SELECT 1
                    FROM cycle_slots cs
                    WHERE cs.cycle_id = c.id
                    AND cs.member_id = m.id
                )
            )

            AND (
                NOT EXISTS (
                    SELECT 1
                    FROM cycle_slots cs
                    WHERE cs.cycle_id = c.id
                )

                OR EXISTS (
                    SELECT 1

                    FROM cycle_slots cs

                    LEFT JOIN payout p
                        ON p.slot_id = cs.id
                        AND p.cycle_id = cs.cycle_id

                    WHERE cs.cycle_id = c.id

                    AND (
                        p.id IS NULL
                        OR COALESCE(p.status, '') <> 'released'
                    )
                )
            )

            FOR UPDATE
        ";

        $cycleCheckStmt = $conn->prepare($cycleCheckSql);

        $cycleCheckStmt->bind_param(
            $types,
            ...$params
        );

        $cycleCheckStmt->execute();

        $blockedMembers = $cycleCheckStmt
            ->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $cycleCheckStmt->close();

        // BLOCK THE ENTIRE BULK REMOVAL IF ANY MEMBER IS PARTICIPATING

        if (!empty($blockedMembers)) {

            $blockedNames = [];

            foreach ($blockedMembers as $member) {

                $blockedNames[] =
                    $member['username'] .
                    " (Cycle: " .
                    $member['cycle_name'] .
                    ")";
            }

            $failureMessage =
                "Removal blocked. These members are participating in unfinished cycles: " .
                implode(', ', $blockedNames) .
                ". Complete all payouts first.";

            throw new Exception("Unfinished cycle participation detected.");
        }

        // REMOVE OLD JOIN REQUESTS

        $deleteRequestsStmt = $conn->prepare("
            DELETE FROM join_requests
            WHERE group_id = ?
            AND member_id IN ($placeholders)
        ");

        $deleteRequestsStmt->bind_param(
            $types,
            ...$params
        );

        $deleteRequestsStmt->execute();
        $deleteRequestsStmt->close();

        // REMOVE MEMBERS FROM ORGANIZATION
        // MEMBER ACCOUNTS ARE PRESERVED

        $removeMembersStmt = $conn->prepare("
            UPDATE member_log

            SET group_id = NULL

            WHERE group_id = ?
            AND id IN ($placeholders)
        ");

        $removeMembersStmt->bind_param(
            $types,
            ...$params
        );

        $removeMembersStmt->execute();

        $removedCount = $removeMembersStmt->affected_rows;

        $removeMembersStmt->close();

        // COMMIT TRANSACTION

        $conn->commit();
        $transactionStarted = false;

        $_SESSION['toast'] =
            $removedCount . " member(s) removed successfully!";

        $_SESSION['toast_type'] = "success";

    } catch (Throwable $e) {

        if ($transactionStarted) {
            $conn->rollback();
        }

        error_log(
            "Member removal error: " . $e->getMessage()
        );

        $_SESSION['toast'] = $failureMessage;
        $_SESSION['toast_type'] = "error";
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// SEARCH MEMBERS

$search = trim($_GET['search'] ?? '');

$search_param = "%" . $search . "%";

$query = $conn->prepare("
    SELECT id, username, fullname

    FROM member_log

    WHERE group_id = ?
    AND username LIKE ?

    ORDER BY username ASC
");

$query->bind_param(
    "is",
    $group_id,
    $search_param
);

$query->execute();

$group_result = $query->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_adm.css">
    <link rel="stylesheet" href="delete-mem.css">

    <script src="function.js"></script>

    <title>Delete Member</title>

</head>

<body>

<div class="dashboard-container">

    <?php include 'navbar.php'; ?>

    <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>

                <?php include 'sidebar.php'; ?>

            </ul>

        </aside>

        <main class="content">

            <?php if ($msg): ?>

                <div
                    class="toast-msg toast <?php echo htmlspecialchars($msg_type); ?>"
                    id="toast"
                >
                    <?php echo htmlspecialchars($msg); ?>
                </div>

            <?php endif; ?>

            <div class="container">

                <a class="action-btn-back" href="member-count.php">
                    ⬅️ Back
                </a>

                <div class="group-box group-pending">

                    <h2>Delete Member Page</h2>

                    <div class="controls">

                        <form method="GET" class="search-box">

                            <input
                                type="text"
                                name="search"
                                placeholder="Search by username..."
                                value="<?php echo htmlspecialchars($search); ?>"
                            >

                            <button type="submit" class="nav-btn">
                                🔍
                            </button>

                        </form>

                    </div>

                    <form id="deleteForm" method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($csrf_token); ?>"
                        >

                        <button
                            type="submit"
                            name="bulk_delete"
                            class="btn-bulk-delete"
                            onclick="return confirm('Are you sure you want to remove the selected members?');"
                        >
                            🗑️ Remove Selected
                        </button>

                        <table>

                            <thead>

                                <tr>

                                    <th width="40">
                                        <input type="checkbox" id="selectAll">
                                    </th>

                                    <th>Username</th>

                                    <th>Full Name</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php if ($group_result->num_rows > 0): ?>

                                    <?php while ($row = $group_result->fetch_assoc()): ?>

                                        <tr>

                                            <td>

                                                <input
                                                    type="checkbox"
                                                    name="member_ids[]"
                                                    value="<?php echo (int) $row['id']; ?>"
                                                    class="member-checkbox"
                                                >

                                            </td>

                                            <td>
                                                <?php echo htmlspecialchars($row['username']); ?>
                                            </td>

                                            <td>
                                                <?php echo htmlspecialchars($row['fullname'] ?? 'N/A'); ?>
                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="3" align="center">
                                            No members found in your group.
                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </form>

                </div>

            </div>

        </main>

    </div>

</div>

<script>

document.addEventListener("DOMContentLoaded", function () {

    const selectAll = document.getElementById("selectAll");

    const checkboxes = document.querySelectorAll(".member-checkbox");

    if (selectAll) {

        selectAll.addEventListener("change", function () {

            checkboxes.forEach(function (checkbox) {
                checkbox.checked = selectAll.checked;
            });

        });

        checkboxes.forEach(function (checkbox) {

            checkbox.addEventListener("change", function () {

                selectAll.checked =
                    checkboxes.length > 0 &&
                    Array.from(checkboxes).every(cb => cb.checked);

            });

        });

    }

    const toast = document.getElementById("toast");

    if (toast) {

        toast.classList.add("show");

        setTimeout(function () {

            toast.classList.remove("show");
            toast.classList.add("hide");

        }, 3000);

    }

});

</script>

</body>
</html>
