
<?php
$pageTitle = 'Privacy Policy';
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
    <title>Privacy Policy - PondoLink</title>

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

    <h1>Privacy Policy</h1>

    <p class="version">PondoLink | Version 1.0</p>

    <p>
        PondoLink values the privacy of its users. This Privacy Policy
        explains what personal information may be collected, how it is used,
        and how it is handled when users access the Online Paluwagan
        Management System.
    </p>

    <h2>1. Information We Collect</h2>

    <p>Depending on how users interact with PondoLink, the system may collect:</p>

    <ul>
        <li>Full name and username.</li>
        <li>Email address and mobile number.</li>
        <li>Organization and address information.</li>
        <li>Birth date and role information when provided.</li>
        <li>Government-issued identification documents submitted by admin applicants.</li>
        <li>Payment receipt images submitted by members.</li>
        <li>Contribution, payment, payout, and cycle records.</li>
        <li>Account creation dates and other system activity records.</li>
    </ul>

    <h2>2. Account Credentials</h2>

    <p>
        PondoLink collects usernames and passwords for account authentication.
        Passwords are stored using password hashing rather than being stored
        as readable plain text.
    </p>

    <p>
        Users should keep their passwords confidential and avoid sharing
        their accounts with other individuals.
    </p>

    <h2>3. Government Identification Documents</h2>

    <p>
        Admin applicants may be required to submit an identification document
        as part of the organizer verification process.
    </p>

    <p>
        These documents are used for account verification and should only
        be accessed by authorized personnel responsible for reviewing
        admin applications.
    </p>

    <h2>4. Payment Receipts and Financial Records</h2>

    <p>
        Members may upload receipt images as supporting proof of their
        contributions. PondoLink also records contribution statuses,
        payment review results, payout schedules, and payout confirmations.
    </p>

    <p>
        This information helps administrators and members monitor
        paluwagan activities and maintain transaction records.
    </p>

    <h2>5. How We Use Your Information</h2>

    <p>Collected information may be used to:</p>

    <ul>
        <li>Create and manage user accounts.</li>
        <li>Verify administrator applications.</li>
        <li>Organize members and paluwagan groups.</li>
        <li>Manage contribution schedules and payment monitoring.</li>
        <li>Review payment receipt submissions.</li>
        <li>Manage payout schedules and records.</li>
        <li>Send account-related email notifications where implemented.</li>
        <li>Maintain system security and investigate reported problems.</li>
    </ul>

    <h2>6. Access to Personal Information</h2>

    <p>
        Personal information should only be accessed by authorized users
        for legitimate platform-related purposes.
    </p>

    <p>
        Administrators may access information necessary to manage their
        respective groups and cycles. Members should only have access to
        information permitted by their account permissions.
    </p>

    <h2>7. Information Sharing</h2>

    <p>
        PondoLink does not intend to sell users' personal information.
        Information may be accessed or disclosed when necessary for
        legitimate system operations, with authorized service providers
        involved in delivering platform functionality, or when required
        by applicable law.
    </p>

    <p>
        PondoLink may use an external email service provider, such as
        Brevo SMTP, to deliver system-related emails when that service
        is configured.
    </p>

    <h2>8. Data Storage and Security</h2>

    <p>
        PondoLink stores account and paluwagan records in its database
        and stores uploaded documents and receipt images in its configured
        file storage.
    </p>

    <p>
        Security measures may include password hashing, account
        authentication, access restrictions, and input validation.
        However, no online system can guarantee absolute security.
        Users should report suspected unauthorized access or exposure
        of their information.
    </p>

    <h2>9. Data Retention and Deletion</h2>

    <p>
        Personal information and transaction records may be retained
        for as long as necessary for account management, verification,
        record keeping, dispute handling, and legitimate operational
        requirements, subject to applicable legal obligations.
    </p>

    <p>
        Requests concerning correction, access, or deletion of personal
        information may be submitted to the authorized platform
        administrator for appropriate review.
    </p>

    <h2>10. User Privacy Rights</h2>

    <p>
        Under the Philippine Data Privacy Act of 2012 (Republic Act
        No. 10173), individuals have rights concerning their personal
        information, subject to applicable conditions and limitations.
    </p>

    <p>These rights may include:</p>

    <ul>
        <li>The right to be informed about the processing of personal information.</li>
        <li>The right to access personal information.</li>
        <li>The right to request correction of inaccurate information.</li>
        <li>The right to object to certain processing activities.</li>
        <li>The right to request deletion or blocking when legally applicable.</li>
        <li>The right to file a complaint with the appropriate authority.</li>
    </ul>

    <h2>11. Cookies and Technical Information</h2>

    <p>
        PondoLink may use session-related browser storage or other
        technical mechanisms necessary for authentication and normal
        system operation. The actual use of cookies and technical
        information depends on the system configuration.
    </p>

    <h2>12. Children's Privacy</h2>

    <p>
        PondoLink is not specifically designed for children. Individuals
        should not submit another person's personal information without
        proper authority or consent.
    </p>

    <h2>13. Changes to This Privacy Policy</h2>

    <p>
        This Privacy Policy may be updated when system features,
        information practices, or applicable requirements change.
        Users may be asked to review and accept a new version when
        significant changes are introduced.
    </p>

    <h2>14. Privacy Concerns and Contact</h2>

    <p>
        Users who have questions, concerns, or requests regarding
        their personal information should contact the authorized
        PondoLink platform administrator through the available
        communication channels.
    </p>

    <p>
        By proceeding with registration, you acknowledge that you
        have reviewed this Privacy Policy.
    </p>

</article>

<?php if (!$isModalContent): ?>
    <a class="back-link" href="../homepage.php">Back to PondoLink</a>
</div>
</body>
</html>
<?php endif; ?>
