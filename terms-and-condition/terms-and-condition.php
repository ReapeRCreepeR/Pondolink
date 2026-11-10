
<?php
$pageTitle = 'Terms and Conditions';
$isModalContent = isset($_GET['content']) && $_GET['content'] === '1';

if ($isModalContent) {
    header('Content-Type: text/html; charset=UTF-8');
}
?>

<?php if (!$isModalContent): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Conditions - PondoLink</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f4f6f9;
            color: #333;
            font-family: Arial, sans-serif;
            line-height: 1.7;
        }

        .policy-container {
            max-width: 850px;
            margin: auto;
            padding: 35px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.07);
        }

        h1 {
            color: #174c35;
            margin-top: 0;
        }

        h2 {
            margin-top: 28px;
            color: #174c35;
            font-size: 19px;
        }

        p, li {
            color: #555;
        }

        .version {
            color: #777;
            font-size: 13px;
        }

        .back-link {
            display: inline-block;
            margin-top: 25px;
            padding: 10px 18px;
            background: #174c35;
            color: white;
            text-decoration: none;
            border-radius: 6px;
        }

        @media (max-width: 600px) {
            .policy-container {
                padding: 22px;
            }
        }
    </style>
</head>
<body>
<div class="policy-container">
<?php endif; ?>

<article class="policy-content">
    <h1>Terms and Conditions</h1>

    <p class="version">PondoLink | Version 1.0</p>

    <p>
        Welcome to PondoLink, an Online Paluwagan Management System.
        These Terms and Conditions explain the rules and responsibilities
        for using the platform. By creating an account and agreeing to
        these terms, you acknowledge that you have read and accepted them.
    </p>

    <h2>1. Acceptance of Terms</h2>
    <p>
        By registering for a PondoLink account, you agree to follow these
        Terms and Conditions and the PondoLink Privacy Policy. If you do
        not agree, you should not proceed with registration or use the
        platform.
    </p>

    <h2>2. Description of PondoLink</h2>
    <p>
        PondoLink is an online system designed to help organize and monitor
        paluwagan activities. Its features include account management,
        cycle creation, contribution monitoring, payment receipt submission,
        payout scheduling, and payout status tracking.
    </p>
    <p>
        PondoLink serves as a management and record-keeping platform.
        It does not directly transfer money or process GCash transactions
        through an official GCash API.
    </p>

    <h2>3. Account Registration and Security</h2>
    <ul>
        <li>Users must provide accurate and truthful registration information.</li>
        <li>Users must keep their login credentials confidential.</li>
        <li>Users must not use another person's account without permission.</li>
        <li>Users should notify the platform administrator if they suspect unauthorized account access.</li>
        <li>Users are responsible for activities performed through their accounts, subject to applicable law and the circumstances of unauthorized access.</li>
    </ul>

    <h2>4. Admin and Organizer Responsibilities</h2>
    <p>Administrators and organizers are expected to:</p>
    <ul>
        <li>Provide accurate organization and account information.</li>
        <li>Manage members and paluwagan cycles responsibly.</li>
        <li>Set correct contribution amounts and payout schedules.</li>
        <li>Review submitted payment receipts before approving payments.</li>
        <li>Verify payout information before confirming a payout release.</li>
        <li>Maintain accurate and honest records of cycle activities.</li>
        <li>Use member information only for legitimate platform and paluwagan-related purposes.</li>
    </ul>

    <h2>5. Member Responsibilities</h2>
    <p>Members are expected to:</p>
    <ul>
        <li>Provide correct personal and account information.</li>
        <li>Understand the contribution amount, schedule, and payout arrangement of their cycle.</li>
        <li>Submit contributions according to the agreed schedule.</li>
        <li>Upload genuine and readable payment receipts when required.</li>
        <li>Review their contribution and payout information.</li>
        <li>Report incorrect records or suspicious activity to their organizer.</li>
    </ul>

    <h2>6. Contributions and Payment Receipts</h2>
    <p>
        Members may be required to submit payment information and receipt
        images through PondoLink. Submitted receipts are subject to review
        by the authorized administrator or organizer.
    </p>
    <p>
        A submitted receipt does not automatically mean that a contribution
        has been approved. The payment status displayed by the system depends
        on the review and confirmation process.
    </p>
    <p>
        Users must not submit falsified receipts, duplicate payment claims,
        or misleading payment information.
    </p>

    <h2>7. Payout Schedules and Releases</h2>
    <p>
        PondoLink provides payout scheduling and monitoring features.
        The administrator or organizer is responsible for verifying the
        recipient and relevant payout information before confirming a
        release in the system.
    </p>
    <p>
        A payout marked as released in PondoLink represents a recorded
        confirmation within the platform. It is not, by itself, independent
        proof that a bank, e-wallet, or other payment provider successfully
        transferred the money.
    </p>

    <h2>8. Late Contributions, Overdue Cycles, and Pauses</h2>
    <p>
        PondoLink may identify overdue contributions and pause a cycle
        according to its configured scheduling and monitoring rules.
        A pause may affect subsequent payout schedules.
    </p>
    <p>
        Users should coordinate with their organizer regarding late
        contributions, schedule adjustments, and other cycle concerns.
    </p>

    <h2>9. Prohibited Activities</h2>
    <p>Users must not:</p>
    <ul>
        <li>Submit false or misleading account or payment information.</li>
        <li>Attempt to access another user's account or private records without authorization.</li>
        <li>Manipulate contribution, payment, or payout records.</li>
        <li>Interfere with the normal operation or security of the platform.</li>
        <li>Use the platform for fraudulent, unlawful, or unauthorized activities.</li>
        <li>Upload malicious files or content.</li>
    </ul>

    <h2>10. System Availability and Limitations</h2>
    <p>
        PondoLink is an academic software project and may be subject to
        maintenance, technical errors, interruptions, or feature limitations.
        Access requires a working internet connection and an available
        hosting environment.
    </p>
    <p>
        The platform does not currently provide direct GCash API integration,
        SMS notifications, or push notifications. Some payment and payout
        activities require manual review and confirmation.
    </p>

    <h2>11. Account Suspension or Termination</h2>
    <p>
        Access to an account may be restricted or suspended when there is
        suspected misuse, unauthorized activity, violation of these terms,
        or a need to protect the platform and its users. Account-related
        concerns should be raised with the authorized platform administrator.
    </p>

    <h2>12. Changes to These Terms</h2>
    <p>
        These Terms and Conditions may be updated when platform features,
        procedures, or requirements change. When a new version is introduced,
        users may be asked to review and accept the updated terms before
        continuing to use relevant platform features.
    </p>

    <h2>13. Contact and Concerns</h2>
    <p>
        For questions, incorrect records, or concerns about the use of
        PondoLink, users should contact their authorized organizer or
        platform administrator through the available communication channels.
    </p>

    <p>
        By proceeding with registration, you acknowledge that you have
        reviewed these Terms and Conditions and agree to follow them.
    </p>
</article>

<?php if (!$isModalContent): ?>
    <a class="back-link" href="/OnlinePaluwaganSystem/homepage.php">Back to PondoLink</a>
</div>
</body>
</html>
<?php endif; ?>
