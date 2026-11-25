
<?php
require_once __DIR__ . "/contributions/db.php";

if (!isset($_SESSION['member_id'])) {
    header("Location: ../homepage.php");
    exit;
}

$member_id = (int) $_SESSION['member_id'];

// Get all archived cycles where this member has contributions
$stmt = $conn->prepare("
    SELECT DISTINCT c.*
    FROM cycles c
    INNER JOIN contribution con
        ON c.id = con.cycle_id
    WHERE con.member_id = ?
      AND c.archived_at IS NOT NULL
    ORDER BY c.archived_at DESC, c.id DESC
");

$stmt->bind_param("i", $member_id);
$stmt->execute();

$result = $stmt->get_result();

$archivedCycles = [];

while ($row = $result->fetch_assoc()) {
    $archivedCycles[] = $row;
}

$stmt->close();


// Get contribution history for each archived cycle
$cycleHistory = [];

foreach ($archivedCycles as $cycle) {

    $cycle_id = (int) $cycle['id'];

    $stmt = $conn->prepare("
        SELECT
            con.id AS contribution_id,
            con.amount,
            con.status AS contribution_status,

            cs.slot_number,
            cs.scheduled_date,
            cs.member_id AS recipient_id,

            recipient.fullname AS recipient_name,

            p.status AS payment_status,
            p.payment_method,

            py.status AS payout_status

        FROM contribution con

        INNER JOIN cycle_slots cs
            ON con.slot_id = cs.id

        INNER JOIN member_log recipient
            ON cs.member_id = recipient.id

        LEFT JOIN payment p
            ON p.id = (
                SELECT MAX(p2.id)
                FROM payment p2
                WHERE p2.contribution_id = con.id
            )

        LEFT JOIN payout py
            ON cs.id = py.slot_id

        WHERE con.member_id = ?
          AND con.cycle_id = ?

        ORDER BY cs.slot_number ASC
    ");

    $stmt->bind_param("ii", $member_id, $cycle_id);
    $stmt->execute();

    $historyResult = $stmt->get_result();

    $slots = [];

    while ($row = $historyResult->fetch_assoc()) {
        $slots[] = $row;
    }

    $stmt->close();

    // Find this member's payout slot
    $stmt = $conn->prepare("
        SELECT slot_number
        FROM cycle_slots
        WHERE cycle_id = ?
          AND member_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("ii", $cycle_id, $member_id);
    $stmt->execute();

    $mySlot = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $cycleHistory[$cycle_id] = [
        'slots' => $slots,
        'my_slot' => $mySlot
            ? "Slot " . $mySlot['slot_number']
            : "Not assigned"
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="dashboard_mem.css">
    <link rel="stylesheet" href="contributions/my-contributions.css">

    <title>Archived Cycles | PondoLink</title>

    <style>
        .archive-label {
            display: inline-block;
            background: #e2e8f0;
            color: #334155;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .archive-date {
            color: #64748b;
            font-size: 13px;
            margin-top: 10px;
        }

        .history-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .history-card h2 {
            margin-bottom: 15px;
        }

        .history-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }

        .history-detail small {
            display: block;
            color: #64748b;
            margin-bottom: 7px;
            font-size: 13px;
        }

        .history-detail strong {
            font-size: 16px;
        }

        .history-slots {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .history-slot {
            background: #f8fafc;
            padding: 18px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .history-slot h3 {
            font-size: 16px;
            margin-bottom: 12px;
        }

        .history-slot p {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 9px;
        }

        .history-slot strong {
            color: #1e293b;
        }

        .history-status {
            display: inline-block;
            background: #e2e8f0;
            color: #334155;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 12px;
        }

        .empty-archive {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 12px;
            color: #64748b;
        }

        @media (-width: 768px) {
            .history-grid {
                grid-template-columns: repeat(2, 1fr);
            }
                    .content {
            margin-left: 250px;
            width: calc(100% - 250px);
            box-sizing: border-box;
            padding: 25px;
        }

            .history-slots {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .history-slots {
                grid-template-columns: 1fr;
            }

            .history-card {
                padding: 18px;
            }
            body{
                padding: 0px;
            }
            .history-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <?php include 'navbar.php'; ?>

    <div class="main-wrapper">

        <aside class="sidebar">
            <ul class="menu">
                <br><br><br>
                <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                <?php include 'sidebar.php'; ?>
            </ul>
        </aside>

        <main class="content">

            <div class="container">

                <div class="page-header">
                    <h1>Archived Cycles</h1>
                    <p>View your completed cycle records and contribution history.</p>
                </div>

                <?php if (!empty($archivedCycles)): ?>

                    <?php foreach ($archivedCycles as $cycle): ?>

                        <?php
                        $cycle_id = (int) $cycle['id'];
                        $history = $cycleHistory[$cycle_id];
                        ?>

                        <div class="history-card">

                            <span class="archive-label">
                                Archived Cycle
                            </span>

                            <h2>
                                <?php echo htmlspecialchars($cycle['name']); ?>
                            </h2>

                            <div class="history-grid">

                                <div class="history-detail">
                                    <small>Contribution</small>
                                    <strong>
                                        ₱<?php echo number_format($cycle['contribution_amount'], 2); ?>
                                    </strong>
                                </div>

                                <div class="history-detail">
                                    <small>Frequency</small>
                                    <strong>
                                        <?php echo htmlspecialchars(ucfirst($cycle['frequency'])); ?>
                                    </strong>
                                </div>

                                <div class="history-detail">
                                    <small>Total Payout</small>
                                    <strong>
                                        ₱<?php echo number_format($cycle['total_payout'], 2); ?>
                                    </strong>
                                </div>

                                <div class="history-detail">
                                    <small>My Payout Slot</small>
                                    <strong>
                                        <?php echo htmlspecialchars($history['my_slot']); ?>
                                    </strong>
                                </div>

                            </div>

                            <p class="archive-date">
                                Archived:
                                <?php
                                echo !empty($cycle['archived_at'])
                                    ? date("F d, Y - g:i A", strtotime($cycle['archived_at']))
                                    : "Date unavailable";
                                ?>
                            </p>

                            <hr style="margin: 20px 0; border: 0; border-top: 1px solid #e2e8f0;">

                            <h3 style="margin-bottom: 15px;">
                                Contribution History
                            </h3>

                            <div class="history-slots">

                                <?php foreach ($history['slots'] as $slot): ?>

                                    <?php
                                    if ($slot['contribution_status'] === 'paid') {
                                        $statusText = 'Paid';
                                    } elseif ($slot['payment_status'] === 'pending') {
                                        $statusText = 'Under Review';
                                    } elseif ($slot['payment_status'] === 'rejected') {
                                        $statusText = 'Rejected';
                                    } else {
                                        $statusText = ucfirst($slot['contribution_status']);
                                    }

                                    $dueDate = !empty($slot['scheduled_date'])
                                        ? date("F d, Y - g:i A", strtotime($slot['scheduled_date']))
                                        : "Not scheduled";
                                    ?>

                                    <div class="history-slot">

                                        <h3>
                                            Slot <?php echo (int) $slot['slot_number']; ?>
                                        </h3>

                                        <span class="history-status">
                                            <?php echo htmlspecialchars($statusText); ?>
                                        </span>

                                        <p>
                                            Amount:
                                            <strong>
                                                ₱<?php echo number_format($slot['amount'], 2); ?>
                                            </strong>
                                        </p>

                                        <p>
                                            Payout Recipient:
                                            <strong>
                                                <?php echo htmlspecialchars($slot['recipient_name']); ?>
                                            </strong>
                                        </p>

                                        <p>
                                            Due Date:
                                            <strong>
                                                <?php echo htmlspecialchars($dueDate); ?>
                                            </strong>
                                        </p>

                                        <p>
                                            Payout:
                                            <strong>
                                                <?php echo htmlspecialchars(ucfirst($slot['payout_status'] ?? 'pending')); ?>
                                            </strong>
                                        </p>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-archive">
                        <h2>No Archived Cycles Yet</h2>
                        <p>
                            Your completed and archived cycles will appear here.
                        </p>
                    </div>

                <?php endif; ?>

            </div>

        </main>

    </div>

</div>

<script src="function.js"></script>

</body>
</html>
