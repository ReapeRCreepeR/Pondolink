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

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Renders the "Name: ..." badge shown in the navbar and the mobile header. */
function render_viewer_badge(): string
{
    if (isset($_SESSION['super_admin_name'])) {
        return '<span>Name: ' . e($_SESSION['super_admin_name']) . '</span>';
    }

    if (isset($_SESSION['member_fullname'])) {
        return '<span>Logged in as ' . e($_SESSION['member_fullname']) . '</span>';
    }

    return '<span>Not logged in</span>';
}

$search = trim($_GET['search'] ?? '');

$columns = "
    id,
    org_name,
    org_type,
    date_est,
    adm_fname,
    adm_bday,
    adm_role,
    adm_email,
    adm_num,
    adm_alt,
    adm_country,
    adm_province,
    adm_city,
    adm_brgy,
    adm_usern
";

if ($search !== '') {

    $sql_admin_list = "
        SELECT $columns
        FROM admin_log
        WHERE org_name LIKE ?
           OR org_type LIKE ?
           OR date_est LIKE ?
           OR adm_fname LIKE ?
           OR adm_bday LIKE ?
           OR adm_role LIKE ?
           OR adm_email LIKE ?
           OR adm_num LIKE ?
           OR adm_alt LIKE ?
           OR adm_country LIKE ?
           OR adm_province LIKE ?
           OR adm_city LIKE ?
           OR adm_brgy LIKE ?
           OR adm_usern LIKE ?
           OR id LIKE ?
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql_admin_list);

    $searchTerm = "%" . $search . "%";
    $params = array_fill(0, 15, $searchTerm);

    $stmt->bind_param(str_repeat("s", 15), ...$params);
    $stmt->execute();

    $result_admin_list = $stmt->get_result();

} else {

    $sql_admin_list = "
        SELECT $columns
        FROM admin_log
        ORDER BY id ASC
    ";

    $result_admin_list = $conn->query($sql_admin_list);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_super.css">
    <link rel="stylesheet" href="../admin/member-count.css">

    <title>PondoLink | View Admins</title>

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
            display: inline;
        }

        .logout-btn {
            cursor: pointer;
        }
    </style>
</head>
<body>

<div class="dashboard-container">

    <!-- TOP NAVBAR -->
    <nav class="navbar">

        <div class="navbar-left">
            <div class="logo">PondoLink</div>
        </div>

        <div class="admin-profile">

            <div class="navbar-right">

                <div class="nameDate">
                    <p>Date: <span class="date" id="currentDate1"></span></p>

                    <div class="desktop-info">
                        <?= render_viewer_badge() ?>
                    </div>
                </div>

                <!-- LOGOUT -->
                <form action="logout.php" method="POST" class="logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['logout_csrf_token']) ?>">
                    <button type="submit" class="logout-btn">Logout</button>
                </form>

            </div>

        </div>

    </nav>

</div>

<!-- MOBILE SIDEBAR BUTTON -->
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

        <div class="nameDateMobile">
            <p>Date: <span class="date" id="currentDate2"></span></p>

            <div class="desktop-info">
                <?= render_viewer_badge() ?>
            </div>
        </div>

        <!-- SUMMARY CARDS -->
        <section class="summary-cards">
            <div class="card">

                <h3 style="font-size: large;">Total Admins</h3>

                <br><br>

                <section class="data-section">

                    <h2>Registered Admins</h2>

                    <form method="GET" action="">
                        <input
                            type="text"
                            name="search"
                            placeholder="Search admin..."
                            value="<?= e($search) ?>"
                        >
                        <button type="submit">Search</button>
                    </form>

                    <div class="table-container">

                        <table>

                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Organization Name</th>
                                    <th>Organization Type</th>
                                    <th>Date Established</th>
                                    <th>First Name</th>
                                    <th>Birthday</th>
                                    <th>Role</th>
                                    <th>Email</th>
                                    <th>Mobile</th>
                                    <th>Alternate Number</th>
                                    <th>Country</th>
                                    <th>Province</th>
                                    <th>City</th>
                                    <th>Barangay</th>
                                    <th>Username</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if ($result_admin_list && $result_admin_list->num_rows > 0): ?>

                                    <?php while ($admin = $result_admin_list->fetch_assoc()): ?>

                                        <tr>
                                            <td><?= e($admin['id']) ?></td>
                                            <td><?= e($admin['org_name']) ?></td>
                                            <td><?= e($admin['org_type']) ?></td>
                                            <td><?= e($admin['date_est']) ?></td>
                                            <td><?= e($admin['adm_fname']) ?></td>
                                            <td><?= e($admin['adm_bday']) ?></td>
                                            <td><?= e($admin['adm_role']) ?></td>
                                            <td><?= e($admin['adm_email']) ?></td>
                                            <td><?= e($admin['adm_num']) ?></td>
                                            <td><?= e($admin['adm_alt']) ?></td>
                                            <td><?= e($admin['adm_country']) ?></td>
                                            <td><?= e($admin['adm_province']) ?></td>
                                            <td><?= e($admin['adm_city']) ?></td>
                                            <td><?= e($admin['adm_brgy']) ?></td>
                                            <td><?= e($admin['adm_usern']) ?></td>
                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="15">No admins found.</td>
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