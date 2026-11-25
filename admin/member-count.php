
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../homepage.php");
    exit;
}

$admin_id = $_SESSION['admin_id'];
$fullname = $_SESSION['admin_fullname'] ?? '';

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

// GET TOTAL MEMBERS
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total_members
     FROM member_log
     WHERE group_id = ?"
);

$stmt->bind_param("i", $admin_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$total_members = $row['total_members'] ?? 0;

$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_adm.css">
    <script src="function.js"></script>
    <link rel="stylesheet" href="member-count.css">

    <title>PondoLink Dashboard</title>
</head>

<body>

    <div class="dashboard-container">

        <!-- TOP NAVBAR -->
        <?php include __DIR__ . '/navbar.php'; ?>

        <button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>

        <!-- MAIN WRAPPER -->
        <div class="main-wrapper">

            <!-- SIDEBAR -->
            <aside class="sidebar">

                <ul class="menu">

                    <br><br><br>

                    <button class="menu-toggle-in" onclick="toggleSidebar()">
                        ☰
                    </button>

                    <?php include __DIR__ . '/sidebar.php'; ?>

                </ul>

            </aside>

            <!-- MAIN CONTENT -->
            <main class="content">

                <!-- MOBILE USER INFORMATION -->
                <div class="nameDateMobile">

                    <p>
                        Date:
                        <span class="date" id="currentDate2"></span>
                    </p>

                    <div class="desktop-info">

                        <span>
                            Name:
                            <?= htmlspecialchars($fullname) ?>
                        </span>

                        <span>
                            Admin ID:
                            <?= htmlspecialchars((string)$admin_id) ?>
                        </span>

                    </div>

                </div>

                <!-- SUMMARY CARDS -->
                <section class="summary-cards">

                    <div class="card">

                        <h3 style="font-size: large;">
                            Total Members
                        </h3>

                        <strong style="font-size: 24px;">
                            <?= htmlspecialchars((string)$total_members) ?>
                        </strong>

                    </div>

                </section>

                <!-- CONTAINER -->
                <div class="container">

                    <!-- QUICK ACTION BUTTONS -->
                    <section class="quick-actions">

                        <button class="action-btn">
                            <a href="join_request/join_requests.php"
                               style="text-decoration: none; color: inherit;">
                                ➕ Add Member
                            </a>
                        </button>

                        <button class="action-btn">
                            <a href="delete-mem.php"
                               style="text-decoration: none; color: inherit;">
                                ➖ Remove Member
                            </a>
                        </button>

                        <button class="action-btn">
                            <a href="view-mem.php"
                               style="text-decoration: none; color: inherit;">
                                👁️ View Member
                            </a>
                        </button>

                    </section>

                </div>

            </main>

        </div>

    </div>

    <?php $conn->close(); ?>

</body>
</html>
