
<?php
require_once __DIR__ . '/admin-auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../includes/overdue-monitor.php';

date_default_timezone_set("Asia/Manila");

checkOverdueCycles($conn);

$admin_id = (int) $_SESSION['admin_id'];


// TOTAL MEMBERS
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM member_log
    WHERE group_id = ?
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$totalMembers = (int) $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();


// ACTIVE CYCLES
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM cycles
    WHERE group_id = ?
    AND status != 'finalized'
    AND archived_at IS NULL
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$activeCycles = (int) $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();


// TOTAL FUNDS
$stmt = $conn->prepare("
    SELECT COALESCE(SUM(cy.contribution_amount), 0) AS total
    FROM contribution con
    INNER JOIN cycles cy ON cy.id = con.cycle_id
    WHERE cy.group_id = ?
    AND con.status = 'paid'
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$totalFunds = (float) $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();


// UPCOMING PAYOUT
$stmt = $conn->prepare("
    SELECT MIN(cs.scheduled_date) AS next_payout
    FROM payout p
    INNER JOIN cycles cy ON cy.id = p.cycle_id
    INNER JOIN cycle_slots cs ON cs.id = p.slot_id
    WHERE cy.group_id = ?
    AND cy.archived_at IS NULL
    AND p.status = 'pending'
    AND cs.scheduled_date >= NOW()
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$nextPayout = $stmt->get_result()->fetch_assoc()['next_payout'];
$stmt->close();

$upcomingPayoutDate = $nextPayout
    ? date("M j, Y", strtotime($nextPayout))
    : "No upcoming payout";

$upcomingPayoutTime = $nextPayout
    ? date("h:i A", strtotime($nextPayout))
    : "";

// LATE PAYMENTS
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM contribution con
    INNER JOIN cycles cy ON cy.id = con.cycle_id
    WHERE cy.group_id = ?
    AND cy.archived_at IS NULL
    AND con.status = 'overdue'
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$latePayments = (int) $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();


// COMPLETED CYCLES
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM cycles
    WHERE group_id = ?
    AND (
        status = 'finalized'
        OR archived_at IS NOT NULL
    )
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$completedCycles = (int) $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_adm.css">

    <script src="function.js" defer></script>

    <title>PondoLink Dashboard</title>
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

                        <p>
                            Date:
                            <span class="date" id="currentDate1"></span>
                        </p>

                        <div class="desktop-info">
                            <span>
                                Name:
                                <?= htmlspecialchars($_SESSION['admin_fullname'] ?? 'Admin') ?>
                            </span>
                        </div>

                    </div>
                </div>

            </div>

            <!-- LOGOUT -->
            <form action="logout.php" method="post" style="display:inline;">
                <button type="submit" class="logout-btn">
                    Logout
                </button>
            </form>

        </nav>


        <button class="menu-toggle-out" onclick="toggleSidebar()">
            ☰
        </button>


        <div class="main-wrapper">

            <!-- SIDEBAR -->
            <aside class="sidebar">

                <ul class="menu">

                    <br><br><br>

                    <button class="menu-toggle-in" onclick="toggleSidebar()">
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
                            <?= htmlspecialchars($_SESSION['admin_fullname'] ?? 'Admin') ?>
                        </span>
                    </div>

                </div>


                <!-- SUMMARY CARDS -->
                <section class="summary-cards">

                    <!-- TOTAL MEMBERS -->
                    <div class="card">
                        <h3>Total Members</h3>

                        <p class="card-value">
                            <strong style="font-size: 24px;">
                                <?= $totalMembers ?>
                            </strong>
                        </p>
                    </div>


                    <!-- ACTIVE CYCLES -->
                    <div class="card">
                        <h3>Active Cycles</h3>

                        <p class="card-value">
                            <?= $activeCycles ?>
                        </p>
                    </div>


                    <!-- TOTAL FUNDS -->
                    <div class="card">
                        <h3>Total Funds</h3>

                        <p class="card-value">
                            ₱ <?= number_format($totalFunds, 2) ?>
                        </p>
                    </div>


                    <!-- UPCOMING PAYOUT -->
                    <div class="card">
                            <h3>Upcoming Payout</h3>

                            <p class="card-value">
                                <?= htmlspecialchars($upcomingPayoutDate) ?>
                            </p>

                            <?php if ($upcomingPayoutTime): ?>
                                <small class="payout-time">
                                    <?= htmlspecialchars($upcomingPayoutTime) ?>
                                </small>
                            <?php endif; ?>
                        </div>


                    <!-- LATE PAYMENTS -->
                    <div class="card">
                        <h3>Late Payments</h3>

                        <p class="card-value alert">
                            <?= $latePayments ?>
                        </p>
                    </div>


                    <!-- COMPLETED CYCLES -->
                    <div class="card">
                        <h3>Completed Cycles</h3>

                        <p class="card-value">
                            <?= $completedCycles ?>
                        </p>
                    </div>

                </section>


                <!-- PAYOUT NOTIFICATION -->
                <div id="payoutToast" class="payout-toast">

                    <div class="payout-toast-content">

                        <strong>Payout Ready!</strong>

                        <p id="payoutToastMessage"></p>

                        <button type="button" id="reviewPayoutBtn">
                            Review Payout
                        </button>

                    </div>

                    <button
                        type="button"
                        class="close-toast"
                        onclick="closePayoutToast()"
                    >
                        &times;
                    </button>

                </div>

            </main>

        </div>

    </div>

<script>

const payoutToast = document.getElementById("payoutToast");
const payoutMessage = document.getElementById("payoutToastMessage");
const reviewPayoutBtn = document.getElementById("reviewPayoutBtn");

let readyPayouts = [];
let currentPayoutId = null;

function showNextPayout() {

    if (!payoutToast || !payoutMessage) {
        return;
    }

    if (payoutToast.classList.contains("show")) {
        return;
    }

    if (readyPayouts.length === 0) {
        return;
    }

    const nextPayout = readyPayouts[0];

    currentPayoutId = nextPayout.payout_id;

    payoutMessage.textContent =
        "Slot " + nextPayout.slot_number +
        " of " + nextPayout.cycle_name +
        " is ready for payout. Please review and confirm.";

    payoutToast.classList.add("show");
}

async function checkReadyPayouts() {

    try {

        const response = await fetch(
            "/OnlinePaluwaganSystem/admin/payouts/check-ready-payouts.php",
            {
                cache: "no-store"
            }
        );

        if (!response.ok) {
            console.error("Payout check failed:", response.status);
            return;
        }

        const data = await response.json();

        if (!data.success) {
            return;
        }

        readyPayouts = data.payouts || [];

        showNextPayout();

    } catch (error) {

        console.error("Payout notification error:", error);

    }
}

if (reviewPayoutBtn) {

    reviewPayoutBtn.addEventListener("click", async function () {

        if (!currentPayoutId) {
            return;
        }

        reviewPayoutBtn.disabled = true;

        try {

            const formData = new FormData();
            formData.append("payout_id", currentPayoutId);

            const response = await fetch(
                "/OnlinePaluwaganSystem/admin/payouts/check-ready-payouts.php",
                {
                    method: "POST",
                    body: formData
                }
            );

            const data = await response.json();

            if (!response.ok || !data.success) {
                alert("Unable to dismiss payout notification. Please try again.");
                reviewPayoutBtn.disabled = false;
                return;
            }

            payoutToast.classList.remove("show");

            window.location.href =
                "/OnlinePaluwaganSystem/admin/payouts/payout-schedule.php";

        } catch (error) {

            console.error("Payout dismissal error:", error);

            alert("Something went wrong. Please try again.");

            reviewPayoutBtn.disabled = false;
        }

    });

}

checkReadyPayouts();

setInterval(checkReadyPayouts, 30000);
                            </script>

</body>

</html>
