<?php
session_start();

require_once __DIR__ . "/../db.php";

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

$admin_id = $_SESSION['admin_id'];

$sql = "
    SELECT
        p.id AS payment_id,
        p.receipt_image,
        p.payment_method,
        p.payment_date,
        con.id AS contribution_id,
        con.slot_id,
        con.amount,
        m.fullname,
        c.name AS cycle_name

    FROM payment p

    INNER JOIN contribution con
        ON p.contribution_id = con.id

    INNER JOIN cycles c
        ON con.cycle_id = c.id

    INNER JOIN member_log m
        ON con.member_id = m.id

    WHERE c.group_id = ?
    AND p.status = 'pending'

    ORDER BY p.payment_date ASC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $admin_id);
$stmt->execute();

$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="dashboard_adm.css">
    <link rel="stylesheet" href="../dashboard_adm.css">
    <link rel="stylesheet" href="payments.css">
    <script src="payments.js"></script>

    <title>Document</title>
</head>
<body>

    <div class="dashboard-container">
        <!-- TOP NAVBAR -->
<?php ?>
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

        <?php
            if(isset($_SESSION['admin_fullname'])){
    echo "<span> Name: " .$_SESSION['admin_fullname']."</span>  ";
            } elseif(isset($_SESSION['member_fullname'])){
    echo "<span>Logged in as ".$_SESSION['member_fullname']."</span>";
            } else {    echo "<span>Not logged in</span>";
}
?>
                </div>
            </div>
        </div>  
    </div>
   <form action="../logout.php" method="post" style="display:inline;">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
</nav>
</div>
<button class="menu-toggle-out" onclick="toggleSidebar()">☰</button>


        <!-- Logout button -->

        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include '../sidebar.php'; ?>
                </ul>
            </aside>

            <!-- MAIN CONTENT -->
            <main class="content">
 
<div class="container">


        <h1>Pending Payments</h1>

        <p>Review payment submissions from your group members.</p>

        <?php if ($result->num_rows > 0): ?>

            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Cycle</th>
                            <th>Slot</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Payment Date</th>
                            <th>Receipt</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($row['fullname']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['cycle_name']) ?>
                                </td>

                                <td>
                                    Slot <?= htmlspecialchars($row['slot_id']) ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float)$row['amount'], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(ucfirst($row['payment_method'])) ?>
                                </td>

                                <td>
                                    <?= $row['payment_date']
                                        ? date("M d, Y - g:i A", strtotime($row['payment_date']))
                                        : "Not available" ?>
                                </td>

                                <td>

                                    <?php if (
                                        $row['payment_method'] === 'gcash' &&
                                        !empty($row['receipt_image'])
                                    ): ?>

                                       <button
                                            type="button"
                                            onclick="viewReceipt('../../<?= htmlspecialchars($row['receipt_image'], ENT_QUOTES) ?>')"
                                        >
                                            View Receipt
                                        </button>

                                    <?php else: ?>

                                        No receipt

                                    <?php endif; ?>

                                </td>
    <td>
    <form action="payment-actions.php" method="POST" class="payment-form">

        <input type="hidden" name="payment_id"
            value="<?= (int)$row['payment_id'] ?>">

        <input type="hidden" name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <button type="button" class="approve-btn"
            onclick="openConfirmation(this, 'approve')">
            Approve
        </button>

        <button type="button" class="reject-btn"
            onclick="openConfirmation(this, 'reject')">
            Reject
        </button>

        <input type="hidden" name="action" value="">

    </form>
    </td>
                            </tr>

                        <?php endwhile; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p class="no-payments">
                No pending payments found.
            </p>

        <?php endif; ?>
    <div id="receiptModal" class="receipt-modal">

    <div class="receipt-content">

        <button class="close-receipt" onclick="closeReceipt()">
            &times;
        </button>

        <h2>Payment Receipt</h2>

        <img id="receiptPreview" src="" alt="Payment Receipt">

    </div>

    </div>
</div>


<div class="confirmation-overlay" id="confirmationModal">

    <div class="confirmation-box">

        <h2 id="confirmationTitle">Confirm Action</h2>

        <p id="confirmationMessage"></p>

        <p class="warning-message">
            This action cannot be undone. Please verify the payment details before continuing.
        </p>

        <div class="confirmation-buttons">

            <button type="button" onclick="closeConfirmation()">
                Cancel
            </button>

            <button type="button" id="confirmActionBtn">
                Confirm
            </button>

        </div>

    </div>

</div>
</div>

    <script>
            function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('active');
            }
        const currentDate = new Date().toDateString();

const date1 = document.getElementById('currentDate1');
const date2 = document.getElementById('currentDate2');

date1.textContent = currentDate;
date2.textContent = currentDate;
    </script>
    
</body>
</html>