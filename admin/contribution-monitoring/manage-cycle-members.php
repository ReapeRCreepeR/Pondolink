
<?php
session_start();
date_default_timezone_set("Asia/Manila");

require_once "../db.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../admin_login.php");
    exit;
}

$group_id = (int) $_SESSION['admin_id'];

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['csrf_token'];

// HTML ESCAPE
function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// PAGE VARIABLES
$cycle = null;
$members = [];
$errorMessage = '';
$successMessage = '';
$messageType = '';

$cycle_id = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;


// ==================================================
// 1. FIND THE CORRECT CYCLE
// ==================================================

if ($cycle_id > 0) {

    // A SPECIFIC CYCLE WAS REQUESTED.
    // VERIFY OWNERSHIP AND ACTIVE STATUS.

    $cycleStmt = $conn->prepare("
        SELECT
            id,
            name,
            status,
            frequency
        FROM cycles
        WHERE id = ?
          AND group_id = ?
          AND status = 'pending'
          AND archived_at IS NULL
        LIMIT 1
    ");

    $cycleStmt->bind_param(
        "ii",
        $cycle_id,
        $group_id
    );

} else {

    // NO CYCLE ID WAS PROVIDED.
    // AUTOMATICALLY FIND THE ADMIN'S ACTIVE CYCLE.

    $cycleStmt = $conn->prepare("
        SELECT
            id,
            name,
            status,
            frequency
        FROM cycles
        WHERE group_id = ?
          AND status = 'pending'
          AND archived_at IS NULL
        ORDER BY id DESC
        LIMIT 1
    ");

    $cycleStmt->bind_param(
        "i",
        $group_id
    );
}

$cycleStmt->execute();

$cycle = $cycleStmt
    ->get_result()
    ->fetch_assoc();

$cycleStmt->close();


// DO NOT SILENTLY SELECT ANOTHER CYCLE
if (!$cycle) {

    if ($cycle_id > 0) {
        $errorMessage =
            "The selected cycle does not exist, is no longer active, or does not belong to your organization.";
    } else {
        $errorMessage =
            "No active cycle was found. Create or activate a cycle before managing its members.";
    }

} else {

    $cycle_id = (int) $cycle['id'];


    // ==================================================
    // 2. GET MEMBERS PARTICIPATING IN THIS CYCLE
    // ==================================================

    $memberStmt = $conn->prepare("
        SELECT
            cmp.member_id,
            ml.fullname,
            cmp.status,
            cmp.suspension_reason,
            cmp.suspended_at,
            cmp.reactivated_at,

            (
                SELECT MIN(cs.slot_number)
                FROM cycle_slots cs
                WHERE cs.cycle_id = cmp.cycle_id
                  AND cs.member_id = cmp.member_id
            ) AS assigned_slot,

            (
                SELECT COUNT(*)
                FROM payout p
                WHERE p.cycle_id = cmp.cycle_id
                  AND p.recipient_id = cmp.member_id
                  AND p.status = 'released'
            ) AS released_payouts,

            (
                SELECT COUNT(*)
                FROM contribution c
                WHERE c.cycle_id = cmp.cycle_id
                  AND c.member_id = cmp.member_id
                  AND c.status = 'paid'
            ) AS paid_contributions

        FROM cycle_member_participation cmp

        INNER JOIN member_log ml
            ON ml.id = cmp.member_id
           AND ml.group_id = ?

        WHERE cmp.cycle_id = ?

        ORDER BY
            CASE
                WHEN cmp.status = 'active' THEN 0
                ELSE 1
            END,
            ml.fullname ASC
    ");

    $memberStmt->bind_param(
        "ii",
        $group_id,
        $cycle_id
    );

    $memberStmt->execute();

    $memberResult = $memberStmt->get_result();

    while ($row = $memberResult->fetch_assoc()) {
        $members[] = $row;
    }

    $memberStmt->close();
}


// ==================================================
// 3. SUCCESS AND ERROR MESSAGES
// ==================================================

$messages = [
    'suspended' => [
        'type' => 'success',
        'text' => 'Member successfully suspended.'
    ],

    'reactivated' => [
        'type' => 'success',
        'text' => 'Member successfully reactivated.'
    ],

   'suspend_failed' => [
    'type' => 'error',
    'text' => $_SESSION['suspend_error'] ?? 'Unable to suspend member. Please try again.'
],
'reactivate_failed' => [
    'type' => 'error',
    'text' => 'Unable to reactivate member. Please try again.'
],

'reactivate_after_payout' => [
    'type' => 'error',
    'text' => 'This member already received a payout and cannot be reactivated.'
]
    
];

$statusMessage = $_GET['success'] ?? $_GET['error'] ?? '';

if (isset($messages[$statusMessage])) {
    $successMessage = $messages[$statusMessage]['text'];
    $messageType = $messages[$statusMessage]['type'];
}


// ==================================================
// 4. MEMBER COUNTS
// ==================================================

$activeCount = 0;
$suspendedCount = 0;

foreach ($members as $member) {

    if ($member['status'] === 'active') {
        $activeCount++;
    } elseif ($member['status'] === 'suspended') {
        $suspendedCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="../dashboard_adm.css">
        <link rel="stylesheet" href="contribution-monitoring.css">


    <title>Manage Cycle Members | PondoLink</title>

    <style>

        .management-container {
            padding: 25px;
            background: white;
            border-radius: 12px;
            margin: 20px 0;
        }

        .page-heading {
            margin-bottom: 20px;
        }

        .page-heading h1 {
            margin-bottom: 8px;
        }

        .cycle-details {
            background: #f1f5f9;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.8;
        }

        .statistics {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: #f8fafc;
            padding: 17px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        .stat-card span {
            display: block;
            color: #64748b;
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            font-size: 23px;
            margin-top: 6px;
        }

        .member-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .member-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        .member-table th,
        .member-table td {
            padding: 13px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }

        .member-table th {
            background: #f8fafc;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .active-status {
            background: #dcfce7;
            color: #166534;
        }

        .suspended-status {
            background: #fee2e2;
            color: #991b1b;
        }

        .payout-received {
            color: #15803d;
            font-weight: bold;
        }

        .payout-not-received {
            color: #64748b;
        }

        .back-button {
            display: inline-block;
            padding: 10px 15px;
            background: #475569;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin-bottom: 15px;
        }

        .notice {
            background: #eff6ff;
            border-left: 4px solid #2563eb;
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 5px;
            color: #1e40af;
        }

        .message {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-weight: 600;
        }

        .success-message {
            background: #dcfce7;
            color: #166534;
        }

        .error-message {
            background: #fee2e2;
            color: #991b1b;
        }

        .action-button {
            border: none;
            padding: 9px 13px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
        }

        .suspend-button {
            background: #fee2e2;
            color: #991b1b;
        }

        .reactivate-button {
            background: #dcfce7;
            color: #166534;
        }

        .action-button:hover {
            opacity: 0.8;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            justify-content: center;
            align-items: center;
            padding: 15px;
        }

        .modal-content {
            background: white;
            width: 100%;
            max-width: 450px;
            padding: 25px;
            border-radius: 12px;
        }

        .modal-content h2 {
            margin-top: 0;
            margin-bottom: 10px;
        }

        .modal-content p {
            color: #64748b;
            margin-bottom: 18px;
        }

        .modal-content label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .modal-content textarea {
            width: 100%;
            min-height: 110px;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            resize: vertical;
            font-family: inherit;
            box-sizing: border-box;
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 18px;
        }

        .cancel-button {
            background: #e2e8f0;
            color: #334155;
            border: none;
            padding: 10px 15px;
            border-radius: 6px;
            cursor: pointer;
        }

        .confirm-button {
            background: #dc2626;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 6px;
            cursor: pointer;
        }

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            background: #f8fafc;
            border-radius: 8px;
            color: #64748b;
        }

        .empty-state h2 {
            color: #334155;
        }

        @media (max-width: 700px) {

            .management-container {
                padding: 15px;
            }

            .statistics {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <?php include '../navbar.php'; ?>

    <button
        class="menu-toggle-out"
        type="button"
        onclick="toggleSidebar()">
        ☰
    </button>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br><br><br>

                <button
                    class="menu-toggle-in"
                    type="button"
                    onclick="toggleSidebar()">
                    ☰
                </button>

                <?php include '../sidebar.php'; ?>

            </ul>

        </aside>

        <main class="content">

            <a href="/OnlinePaluwaganSystem/admin/view-cycles/view-cycles.php" class="back-button">
                ← Back to Cycles
            </a>

            <div class="management-container">

                <div class="page-heading">

                    <h1>Manage Cycle Members</h1>

                    <p>
                        Manage member participation and suspension status.
                    </p>

                </div>


                <?php if ($errorMessage): ?>

                    <div class="message error-message">
                        <?= e($errorMessage) ?>
                    </div>

                    <div class="empty-state">

                        <h2>No Cycle Available</h2>

                        <p>
                            Return to My Cycles to check your organization's cycles.
                        </p>

                    </div>

                <?php else: ?>


                    <!-- CYCLE DETAILS -->

                    <div class="cycle-details">

                        <strong>Cycle:</strong>
                        <?= e($cycle['name']) ?>

                        <br>

                        <strong>Frequency:</strong>
                        <?= e(ucfirst($cycle['frequency'])) ?>

                        <br>

                        <strong>Cycle Status:</strong>
                        <?= e(ucfirst($cycle['status'])) ?>

                        <br>

                        <strong>Cycle ID:</strong>
                        <?= $cycle_id ?>

                    </div>


                    <!-- FLASH MESSAGE -->

                    <?php if ($successMessage): ?>

                        <div class="message <?= $messageType === 'success'
                            ? 'success-message'
                            : 'error-message' ?>">

                            <?= e($successMessage) ?>

                        </div>

                    <?php endif; ?>


                    <div class="notice">

                        <strong>Important:</strong>

                        Suspending or reactivating a member currently updates
                        their participation status and history.

                        Contribution and payout recalculation must be handled
                        separately. Existing released payouts and paid
                        contributions must remain protected.

                    </div>


                    <!-- MEMBER STATISTICS -->

                    <div class="statistics">

                        <div class="stat-card">

                            <span>Total Participants</span>

                            <strong><?= count($members) ?></strong>

                        </div>

                        <div class="stat-card">

                            <span>Active Members</span>

                            <strong><?= $activeCount ?></strong>

                        </div>

                        <div class="stat-card">

                            <span>Suspended Members</span>

                            <strong><?= $suspendedCount ?></strong>

                        </div>

                    </div>


                    <!-- PARTICIPATING MEMBERS -->

                    <h2>Cycle Participants</h2>

                    <p>
                        Only members enrolled in this cycle are displayed.
                    </p>

                    <div class="member-table-wrapper">

                        <table class="member-table">

                            <thead>

                                <tr>
                                    <th>Member</th>
                                    <th>Original Slot</th>
                                    <th>Participation</th>
                                    <th>Payout Status</th>
                                    <th>Paid Contributions</th>
                                    <th>Suspension Reason</th>
                                    <th>Action</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (!empty($members)): ?>

                                    <?php foreach ($members as $member): ?>

                                        <tr>

                                            <td>
                                                <?= e($member['fullname']) ?>
                                            </td>

                                            <td>

                                                <?= $member['assigned_slot'] !== null
                                                    ? (int) $member['assigned_slot']
                                                    : 'Not assigned' ?>

                                            </td>

                                            <td>

                                                <?php if ($member['status'] === 'active'): ?>

                                                    <span class="status-badge active-status">
                                                        Active
                                                    </span>

                                                <?php else: ?>

                                                    <span class="status-badge suspended-status">
                                                        Suspended
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                            <td>

                                                <?php if ((int) $member['released_payouts'] > 0): ?>

                                                    <span class="payout-received">
                                                        Already Received
                                                    </span>

                                                <?php else: ?>

                                                    <span class="payout-not-received">
                                                        Not Yet Received
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                            <td>
                                                <?= (int) $member['paid_contributions'] ?>
                                            </td>

                                            <td>

                                                <?= !empty($member['suspension_reason'])
                                                    ? e($member['suspension_reason'])
                                                    : '—' ?>

                                            </td>

                                            <td>

                                                <?php if ($member['status'] === 'active'): ?>

                                                    <button
                                                        type="button"
                                                        class="action-button suspend-button suspend-member-btn"
                                                        data-member-id="<?= (int) $member['member_id'] ?>"
                                                        data-member-name="<?= e($member['fullname']) ?>">

                                                        Suspend

                                                    </button>

                                                <?php elseif ($member['status'] === 'suspended'): ?>

                                                    <form
                                                        method="POST"
                                                        action="reactivate-member.php"
                                                        onsubmit="return confirm('Are you sure you want to reactivate this member?');">

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= e($csrf_token) ?>">

                                                        <input
                                                            type="hidden"
                                                            name="cycle_id"
                                                            value="<?= $cycle_id ?>">

                                                        <input
                                                            type="hidden"
                                                            name="member_id"
                                                            value="<?= (int) $member['member_id'] ?>">

                                                        <button
                                                            type="submit"
                                                            class="action-button reactivate-button">

                                                            Reactivate

                                                        </button>

                                                    </form>

                                                <?php else: ?>

                                                    <span>Invalid status</span>

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="7">

                                            <div class="empty-state">

                                                <h2>No Participating Members</h2>

                                                <p>
                                                    No members are currently enrolled
                                                    in this cycle.
                                                </p>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

        </main>

    </div>

</div>



<!-- SUSPENSION MODAL -->

<div class="modal" id="suspendModal">

    <div class="modal-content">

        <h2>Suspend Member</h2>

        <p>

            You are about to suspend

            <strong id="selectedMemberName"></strong>.

            Please provide a reason.

        </p>

        <form method="POST" action="suspend-member.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrf_token) ?>">

            <input
                type="hidden"
                name="cycle_id"
                value="<?= $cycle_id ?>">

            <input
                type="hidden"
                name="member_id"
                id="selectedMemberId">

            <label for="suspensionReason">
                Suspension Reason
            </label>

            <textarea
                name="reason"
                id="suspensionReason"
                maxlength="255"
                required
                placeholder="Enter the reason for suspension..."></textarea>

            <div class="modal-actions">

                <button
                    type="button"
                    class="cancel-button"
                    onclick="closeSuspendModal()">

                    Cancel

                </button>

                <button
                    type="submit"
                    class="confirm-button">

                    Confirm Suspension

                </button>

            </div>

        </form>

    </div>

</div>


<script src="../function.js"></script>

<script>

// OPEN SUSPENSION MODAL

const suspendModal = document.getElementById('suspendModal');

const selectedMemberId = document.getElementById('selectedMemberId');

const selectedMemberName = document.getElementById('selectedMemberName');

const suspensionReason = document.getElementById('suspensionReason');


document.querySelectorAll('.suspend-member-btn').forEach(function(button) {

    button.addEventListener('click', function() {

        selectedMemberId.value = this.dataset.memberId;

        selectedMemberName.textContent = this.dataset.memberName;

        suspensionReason.value = '';

        suspendModal.style.display = 'flex';

    });

});


// CLOSE MODAL

function closeSuspendModal() {

    suspendModal.style.display = 'none';

}


// CLOSE WHEN CLICKING OUTSIDE

window.addEventListener('click', function(event) {

    if (event.target === suspendModal) {
        closeSuspendModal();
    }

});


// CLOSE WITH ESCAPE

window.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {
        closeSuspendModal();
    }

});


</script>

</body>
</html>

<?php
$conn->close();
?>
