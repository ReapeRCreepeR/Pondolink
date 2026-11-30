<?php
require_once __DIR__ . "/db.php";
if (!isset($_SESSION['member_id'])) {
    header("Location: ../../homepage.php");
    exit;
}

$member_id = $_SESSION['member_id'];

// Get the member's group
$stmt = $conn->prepare("
    SELECT group_id
    FROM member_log
    WHERE id = ?
");


$stmt->bind_param("i", $member_id);
$stmt->execute();

$member = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$member) {
    die("Member account not found.");
}

$group_id = $member['group_id'];

// Check if member is suspended and has already received their payout
$stmt = $conn->prepare("
    SELECT
        cmp.status,
        EXISTS (
            SELECT 1
            FROM payout p
            INNER JOIN cycle_slots cs
                ON p.slot_id = cs.id
            WHERE cs.cycle_id = cmp.cycle_id
              AND cs.member_id = cmp.member_id
              AND p.status = 'released'
        ) AS has_released_payout
    FROM cycle_member_participation cmp
    INNER JOIN cycles c
        ON c.id = cmp.cycle_id
    WHERE cmp.member_id = ?
      AND c.group_id = ?
      AND c.archived_at IS NULL
    ORDER BY cmp.cycle_id DESC
    LIMIT 1
");

$stmt->bind_param("ii", $member_id, $group_id);
$stmt->execute();

$participation = $stmt->get_result()->fetch_assoc();
$stmt->close();

$isSuspended = (
    $participation &&
    $participation['status'] === 'suspended'
);
// Get the latest cycle belonging to the member's group
$stmt = $conn->prepare("
    SELECT c.*
    FROM cycles c
    INNER JOIN contribution con
        ON c.id = con.cycle_id
    WHERE c.group_id = ?
      AND con.member_id = ?
      AND c.archived_at IS NULL
    ORDER BY c.id DESC
    LIMIT 1
");

$stmt->bind_param("ii", $group_id, $member_id);
$stmt->execute();

$cycle = $stmt->get_result()->fetch_assoc();

$stmt->close();

$slots = [];

if ($cycle) {

    // Get all contribution slots for this member
    $stmt = $conn->prepare("
        SELECT
            con.id AS contribution_id,
            con.amount,
            con.status AS contribution_status,

            cs.id AS slot_id,
            cs.slot_number,
            cs.scheduled_date,
            cs.member_id AS recipient_id,

            recipient.fullname AS recipient_name,

            p.id AS payment_id,
            p.payment_method,
            p.status AS payment_status,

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

    $stmt->bind_param(
        "ii",
        $member_id,
        $cycle['id']
    );

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $slots[] = $row;
    }

    $stmt->close();
}

// Determine which payout slot is currently eligible
$previousReleased = true;

foreach ($slots as &$slot) {

    $payoutStatus = $slot['payout_status'] ?? 'pending';

    $slot['is_open'] = (
        $previousReleased &&
        $payoutStatus !== 'released'
    );

    if ($payoutStatus !== 'released') {
        $previousReleased = false;
    }
}

unset($slot);

$myPayoutSlot = "Not assigned";

if ($cycle) {

    $stmt = $conn->prepare("
        SELECT slot_number
        FROM cycle_slots
        WHERE cycle_id = ?
        AND member_id = ?
        LIMIT 1
    ");

    $stmt->bind_param(
        "ii",
        $cycle['id'],
        $member_id
    );

    $stmt->execute();

    $mySlot = $stmt->get_result()->fetch_assoc();

    if ($mySlot) {
        $myPayoutSlot = "Slot " . $mySlot['slot_number'];
    }

    $stmt->close();
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_mem.css">
    <link rel="stylesheet" href="my-contributions.css">
    <script src="my-contributions.js"></script>
    <script src="../function.js"></script>
    <title>Document</title>
</head>
<body>
    <div class="dashboard-container">
        <!-- TOP NAVBAR -->
    <?php include '../navbar.php'; ?>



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
<?php if ($isSuspended): ?>
    <div class="container">
          <div class="page-header">
        <h1>Access Restricted</h1>
        <p>
            Your participation in this cycle has been suspended
            by the organizer.
        </p>
        <p>
            You cannot access your contribution schedule or
            submit payments while your participation is suspended.
            Please contact your organizer for assistance.
        </p>
    </div>
    </div>

<?php else: ?>
              <div class="container">
                
    <div class="page-header">
        <h1>My Contributions</h1>
        <p>View your contribution requirements and payment schedules.</p>
    </div>

    
    <!-- Cycle Information -->

<?php if ($cycle): ?>

<div class="cycle-card">

    <h2>
        <?php echo htmlspecialchars($cycle['name']); ?>
    </h2>

    <div class="cycle-details">

        <div class="detail">
            <small>Contribution</small>
            <strong>
                ₱<?php echo number_format($cycle['contribution_amount'], 2); ?>
            </strong>
        </div>

        <div class="detail">
            <small>Frequency</small>
            <strong>
                <?php echo htmlspecialchars(ucfirst($cycle['frequency'])); ?>
            </strong>
        </div>

        <div class="detail">
            <small>Total Payout</small>
            <strong>
                ₱<?php echo number_format($cycle['total_payout'], 2); ?>
            </strong>
        </div>

        <div class="detail">
            <small>My Payout Slot</small>
            <strong>
                <?php echo htmlspecialchars($myPayoutSlot); ?>
            </strong>
        </div>

    </div>

</div>

<?php else: ?>

<div class="cycle-card">
    <h2>No Active Cycle</h2>
    <p>You are not currently participating in a contribution cycle. Contact your organizer if you wish to join one.</p>
</div>

<?php endif; ?>

    <!-- Contribution Schedule -->

    <h2 class="section-title">Contribution Schedule</h2>

<div class="contribution-list">

        <?php if (!empty($slots)): ?>

            <?php foreach ($slots as $slot): ?>

                <?php
                $paymentStatus = $slot['payment_status'] ?? null;

                if ($slot['contribution_status'] === 'paid') {
                    $statusText = 'Paid';
                    $buttonText = 'Payment Approved';
                    $canSubmit = false;

                } elseif ($paymentStatus === 'pending') {
                    $statusText = 'Under Review';
                    $buttonText = 'Waiting for Review';
                    $canSubmit = false;

                } elseif (!$slot['is_open']) {
                    $statusText = 'Locked';
                    $buttonText = 'Waiting for Previous Payout';
                    $canSubmit = false;

                } elseif ($paymentStatus === 'rejected') {
                    $statusText = 'Rejected';
                    $buttonText = 'Resubmit Payment';
                    $canSubmit = true;

                } else {
                    $statusText = 'Pending';
                    $buttonText = 'Submit Payment';
                    $canSubmit = true;
                }

                $dueDate = date(
                    "F d, Y - g:i A",
                    strtotime($slot['scheduled_date'])
                );
                ?>

            <div class="contribution-card">

                <div class="card-top">

                    <h3>
                        Slot <?php echo $slot['slot_number']; ?>
                    </h3>

                    <span class="status">
                        <?php echo htmlspecialchars($statusText); ?>
                    </span>

                </div>

                <div class="amount">
                    ₱<?php echo number_format($slot['amount'], 2); ?>
                </div>

                <div class="card-info">

                    <p>
                        Payout Recipient:
                        <strong>
                            <?php echo htmlspecialchars($slot['recipient_name']); ?>
                        </strong>
                    </p>

                    <p>
                        Due Date:
                        <strong>
                            <?php echo $dueDate; ?>
                        </strong>
                    </p>

                    <p>
                        Payout:
                        <strong>
                            <?php echo ucfirst($slot['payout_status'] ?? 'pending'); ?>
                        </strong>
                    </p>

                </div>

                <?php if ($canSubmit): ?>

                    <button
                        class="pay-btn"
                        onclick="openPayment(
                            <?php echo $slot['contribution_id']; ?>,
                            <?php echo $slot['slot_number']; ?>,
                            '<?php echo htmlspecialchars(addslashes($slot['recipient_name']), ENT_QUOTES); ?>',
                            '<?php echo $dueDate; ?>',
                            <?php echo $slot['amount']; ?>
                        )">

                        <?php echo $buttonText; ?>

                    </button>

                <?php else: ?>

                    <button class="pay-btn" disabled
                        style="background: #94a3b8; cursor: not-allowed;">

                        <?php echo $buttonText; ?>

                    </button>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>No contribution records found.</p>

    <?php endif; ?>

</div>
</div>


<!-- Payment Modal -->

<div class="modal" id="paymentModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2>Submit Payment</h2>
            <button class="close-btn" onclick="closePayment()">&times;</button>
        </div>

        <div class="payment-summary">

            <p id="selectedSlot">Slot 1</p>
            <p id="selectedRecipient">Recipient: Daniel Germano</p>
            <p id="selectedDate">Due: November 10, 2026</p>

            <h3>₱24.00</h3>

        </div>

        <div class="form-group">

            <label>Select Payment Method</label>

            <label class="payment-option">
                <input type="radio" name="payment_method"
                    value="gcash" checked onchange="changePaymentMethod()">
                GCash
            </label>

            <label class="payment-option">
                <input type="radio" name="payment_method"
                    value="cash" onchange="changePaymentMethod()">
                Cash
            </label>

        </div>

        <div class="form-group" id="receiptSection">

            <label>Upload Payment Receipt</label>

            <div class="upload-box">
                <p>Select your GCash transaction screenshot</p>
                <input type="file" id="receiptImage"
                    accept=".jpg,.jpeg,.png">
            </div>

        </div>

        <div class="cash-note" id="cashNote">
            Please give your contribution directly to the
            organizer. Your payment will remain pending until
            the organizer confirms receiving your cash.
        </div>

        <button class="submit-btn" onclick="submitPayment()">
            Submit Payment
        </button>

        <button class="cancel-btn" onclick="closePayment()">
            Cancel
        </button>

    </div>

</div>

              </div>
              <?php endif; ?>

            </main>
        </div>
    </div>


    
</body>
</html>