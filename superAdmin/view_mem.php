<?php

require_once 'db_connect.php';

if (
    !isset($_SESSION['super_admin_logged_in']) ||
    $_SESSION['super_admin_logged_in'] !== true
) {
    header("Location: homepage_superAdmin.php");
    exit();
}

if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $sql = "
        SELECT
            id,
            fullname,
            email,
            mobile,
            username,
            created_at,
            group_id
        FROM member_log
        WHERE fullname LIKE ?
           OR email LIKE ?
           OR mobile LIKE ?
           OR username LIKE ?
           OR group_id LIKE ?
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql);

    $searchTerm = "%" . $search . "%";

    $stmt->bind_param(
        "sssss",
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    );

    $stmt->execute();

    $result_member_list = $stmt->get_result();

} else {

    $sql = "
        SELECT
            id,
            fullname,
            email,
            mobile,
            username,
            created_at,
            group_id
        FROM member_log
        ORDER BY id ASC
    ";

    $result_member_list = $conn->query($sql);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_super.css">
    <link rel="stylesheet" href="../admin/member-count.css">

    <title>PondoLink | View Members</title>

    <style>

        .table-container {
            height: 260px !important;
            overflow: auto;
        }

        .navbar-right {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .logout-form {
            margin: 0;
        }

        .logout-btn {
            cursor: pointer;
        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <!-- NAVBAR -->

    <nav class="navbar">

        <div class="navbar-left">
            <div class="logo">PondoLink</div>
        </div>

        <div class="admin-profile">

            <div class="navbar-right">

                <div class="nameDate">

                    <p>
                        Date:
                        <span class="date" id="currentDate1"></span>
                    </p>

                    <div class="desktop-info">

                        <span>
                            Name:
                            <?= htmlspecialchars(
                                $_SESSION['super_admin_name'] ?? 'Super Admin',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>

                    </div>

                </div>

                <!-- LOGOUT -->

                <form action="logout.php" method="POST" class="logout-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                            $_SESSION['logout_csrf_token'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <button type="submit" class="logout-btn">
                        Logout
                    </button>

                </form>

            </div>

        </div>

    </nav>

</div>

<!-- MOBILE SIDEBAR BUTTON -->

<button class="menu-toggle-out" onclick="toggleSidebar()">
    ☰
</button>

<div class="main-wrapper">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <ul class="menu">

            <br><br><br>

            <button
                class="menu-toggle-in"
                onclick="toggleSidebar()"
            >
                ☰
            </button>

            <?php include 'sidebar.php'; ?>

        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="content">

        <div class="nameDateMobile">

            <p>
                Date:
                <span class="date" id="currentDate2"></span>
            </p>

            <div class="desktop-info">

                <span>
                    Name:
                    <?= htmlspecialchars(
                        $_SESSION['super_admin_name'] ?? 'Super Admin',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </span>

            </div>

        </div>

        <!-- MEMBER LIST -->

        <section class="summary-cards">

            <div class="card">

                <h3 style="font-size: large;">
                    Total Members
                </h3>

                <br><br>

                <section class="data-section">

                    <h2>Registered Members</h2>

                    <!-- SEARCH -->

                    <form method="GET" action="">

                        <input
                            type="text"
                            name="search"
                            placeholder="Search member..."
                            value="<?= htmlspecialchars(
                                $search,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                        <button type="submit">
                            Search
                        </button>

                    </form>

                    <!-- TABLE -->

                    <div class="table-container">

                        <table>

                            <thead>

                                <tr>

                                    <th>ID</th>
                                    <th>Full Name</th>
                                    <th>Email</th>
                                    <th>Mobile</th>
                                    <th>Username</th>
                                    <th>Group ID</th>
                                    <th>Registered</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php if (
                                    $result_member_list &&
                                    $result_member_list->num_rows > 0
                                ): ?>

                                    <?php while (
                                        $member = $result_member_list->fetch_assoc()
                                    ): ?>

                                        <tr>

                                            <td>
                                                <?= htmlspecialchars(
                                                    (string)$member['id'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $member['fullname'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $member['email'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $member['mobile'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $member['username'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    (string)$member['group_id'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    (string)$member['created_at'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="7">
                                            No members found.
                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            </div>

        </section>

    </main>

</div>

<script>

    function toggleSidebar() {

        document.querySelector('.sidebar').classList.toggle('active');

    }

    const currentDate = new Date().toDateString();

    const date1 = document.getElementById('currentDate1');
    const date2 = document.getElementById('currentDate2');

    if (date1) {
        date1.textContent = currentDate;
    }

    if (date2) {
        date2.textContent = currentDate;
    }

</script>

</body>
</html>

<?php

if (isset($stmt)) {
    $stmt->close();
}

$conn->close();

?>