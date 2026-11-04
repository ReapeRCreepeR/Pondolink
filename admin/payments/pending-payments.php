<?php
session_start();

require_once __DIR__ . "/../db.php";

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

    <title>Pending Payments | PondoLink</title>

    <link rel="stylesheet" href="payments.css">
</head>

<body>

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

                                        <a
                                            href="../../<?= htmlspecialchars($row['receipt_image']) ?>"
                                            target="_blank"
                                        >
                                            View Receipt
                                        </a>

                                    <?php else: ?>

                                        No receipt

                                    <?php endif; ?>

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

    </div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>