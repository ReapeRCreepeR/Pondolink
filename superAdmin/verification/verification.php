
<?php

if (session_status() === PHP_SESSION_NONE) {
}

require_once '../../paluwagan.php';
require_once '../../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

$super_admin_name = $_SESSION['super_admin_name'] ?? 'Super Admin';

/*
|--------------------------------------------------------------------------
| SECURITY CHECK
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['super_admin_logged_in']) ||
    $_SESSION['super_admin_logged_in'] !== true
) {
    header("Location: ../superadmin_login.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Database connection failed. Please try again later.");
}

$conn->set_charset("utf8mb4");

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['verification_csrf_token'])) {
    $_SESSION['verification_csrf_token'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['verification_csrf_token'];
$logoutToken = $_SESSION['logout_csrf_token'];

/*
|--------------------------------------------------------------------------
| BASE URL
|--------------------------------------------------------------------------
*/

$baseUrl = rtrim(
    getenv('PONDOLINK_BASE_URL') ?: 'http://localhost/OnlinePaluwaganSystem',
    '/'
);

$homeLink = htmlspecialchars(
    $baseUrl . '/homepage.php',
    ENT_QUOTES,
    'UTF-8'
);

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

$escape = static function ($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
};

/*
|--------------------------------------------------------------------------
| EMAIL CONFIGURATION
|--------------------------------------------------------------------------
*/

$createMailer = static function () {

    $smtpUsername = getenv('PONDOLINK_BREVO_USER');
    $smtpPassword = getenv('PONDOLINK_BREVO_KEY');

    if (!$smtpUsername || !$smtpPassword) {
        throw new RuntimeException(
            "Email configuration is missing."
        );
    }

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = 'smtp-relay.brevo.com';
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUsername;
    $mail->Password = $smtpPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = 587;

    $mail->setFrom(
        'pondolink0101@gmail.com',
        'PondoLink'
    );

    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';

    return $mail;
};

/*
|--------------------------------------------------------------------------
| MESSAGE
|--------------------------------------------------------------------------
*/

$message = "";
$message_type = "";

/*
|--------------------------------------------------------------------------
| APPROVE / REJECT APPLICATION
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $message = "Invalid or expired request. Please refresh the page.";
        $message_type = "error";

    } else {

        $verification_id = filter_var(
            $_POST['verification_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $action = $_POST['action'] ?? '';

        $reviewed_by = (int) ($_SESSION['super_admin_id'] ?? 0);

        if (!$verification_id || $verification_id <= 0) {

            $message = "Invalid verification request.";
            $message_type = "error";

        } elseif ($reviewed_by <= 0) {

            $message = "Unable to identify the reviewing administrator.";
            $message_type = "error";

        } elseif ($action === "approve") {

            /*
            |--------------------------------------------------------------------------
            | APPROVE APPLICATION
            |--------------------------------------------------------------------------
            */

            $transactionStarted = false;

            try {

                $conn->begin_transaction();
                $transactionStarted = true;

                // Retrieve the pending application and lock its record.
                $stmt = $conn->prepare("
                    SELECT *
                    FROM admin_verifications
                    WHERE id = ?
                    AND verification_status = 'pending'
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $verification_id);
                $stmt->execute();

                $result = $stmt->get_result();
                $application = $result->fetch_assoc();

                $stmt->close();

                if (!$application) {
                    throw new RuntimeException(
                        "Application not found or already reviewed."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | CREATE ORGANIZER ACCOUNT
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    INSERT INTO admin_log (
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
                        adm_usern,
                        adm_pass
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "sssssssssssssss",
                    $application['org_name'],
                    $application['org_type'],
                    $application['date_est'],
                    $application['adm_fname'],
                    $application['adm_bday'],
                    $application['adm_role'],
                    $application['adm_email'],
                    $application['adm_num'],
                    $application['adm_alt'],
                    $application['adm_country'],
                    $application['adm_province'],
                    $application['adm_city'],
                    $application['adm_brgy'],
                    $application['adm_usern'],
                    $application['adm_pass']
                );

                if (!$stmt->execute()) {
                    throw new RuntimeException(
                        "Failed to create organizer account."
                    );
                }

                $new_admin_id = $conn->insert_id;

                $stmt->close();

                /*
                |--------------------------------------------------------------------------
                | UPDATE VERIFICATION RECORD
                |--------------------------------------------------------------------------
                */

                $stmt = $conn->prepare("
                    UPDATE admin_verifications
                    SET
                        admin_id = ?,
                        verification_status = 'approved',
                        reviewed_at = NOW(),
                        reviewed_by = ?
                    WHERE id = ?
                    AND verification_status = 'pending'
                ");

                $stmt->bind_param(
                    "iii",
                    $new_admin_id,
                    $reviewed_by,
                    $verification_id
                );

                if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                    throw new RuntimeException(
                        "Failed to update verification record."
                    );
                }

                $stmt->close();

                // Save the database changes first.
                $conn->commit();
                $transactionStarted = false;

                /*
                |--------------------------------------------------------------------------
                | SEND APPROVAL EMAIL
                |--------------------------------------------------------------------------
                */

                $emailSent = false;

                try {

                    $mail = $createMailer();

                    $adminName = $escape($application['adm_fname']);
                    $organizationName = $escape($application['org_name']);

                    $mail->addAddress(
                        $application['adm_email'],
                        $application['adm_fname']
                    );

                    $mail->Subject =
                        'Congratulations! Your PondoLink Organizer Application Has Been Approved';

                    $mail->Body = "
                        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #ddd; border-radius: 10px;'>

                            <h2 style='color: #174c35;'>
                                Congratulations! Your Application Has Been Approved!
                            </h2>

                            <p>Hello <strong>{$adminName}</strong>,</p>

                            <p>
                                We are pleased to inform you that your organizer
                                application for <strong>{$organizationName}</strong>
                                has been successfully approved.
                            </p>

                            <div style='background: #d4edda; padding: 15px; border-radius: 8px; color: #155724;'>
                                <strong>Application Status: APPROVED</strong>
                            </div>

                            <p>
                                Your PondoLink organizer account is now active.
                                You may now log in using your registered username
                                and password.
                            </p>

                            

                            <p>Thank you for choosing PondoLink!</p>

                            <p>
                                Best regards,<br>
                                <strong>PondoLink Team</strong>
                            </p>

                        </div>
                    ";

                    $mail->AltBody =
                        "Hello {$application['adm_fname']},\n\n" .
                        "Your organizer application for " .
                        "{$application['org_name']} has been approved.\n\n" .
                        "Your PondoLink organizer account is now active.\n\n" .
                        "Visit PondoLink: {$baseUrl}/homepage.php\n\n" .
                        "PondoLink Team";

                    $mail->send();

                    $emailSent = true;

                } catch (Throwable $mailError) {

                    error_log(
                        "Approval email failed: " .
                        $mailError->getMessage()
                    );
                }

                if ($emailSent) {

                    $message =
                        "Organizer approved successfully! Admin ID: " .
                        $new_admin_id .
                        ". Approval email sent.";

                } else {

                    $message =
                        "Organizer approved successfully! Admin ID: " .
                        $new_admin_id .
                        ". However, the approval email could not be sent.";

                }

                $message_type = "success";

            } catch (Throwable $e) {

                if ($transactionStarted) {
                    $conn->rollback();
                }

                error_log(
                    "Organizer approval failed: " .
                    $e->getMessage()
                );

                $message =
                    "Approval failed. Please check the application and try again.";

                $message_type = "error";
            }

        } elseif ($action === "reject") {

            /*
            |--------------------------------------------------------------------------
            | REJECT APPLICATION
            |--------------------------------------------------------------------------
            */

            $rejection_reason = trim(
                $_POST['rejection_reason'] ?? ''
            );

            if ($rejection_reason === '') {

                $message = "Please provide a rejection reason.";
                $message_type = "error";

            } elseif (mb_strlen($rejection_reason) > 2000) {

                $message = "The rejection reason is too long.";
                $message_type = "error";

            } else {

                try {

                    // Retrieve the pending application.
                    $stmt = $conn->prepare("
                        SELECT adm_email, adm_fname, org_name
                        FROM admin_verifications
                        WHERE id = ?
                        AND verification_status = 'pending'
                    ");

                    $stmt->bind_param("i", $verification_id);
                    $stmt->execute();

                    $result = $stmt->get_result();
                    $application = $result->fetch_assoc();

                    $stmt->close();

                    if (!$application) {

                        $message =
                            "Application not found or already reviewed.";

                        $message_type = "error";

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | UPDATE APPLICATION STATUS
                        |--------------------------------------------------------------------------
                        */

                        $stmt = $conn->prepare("
                            UPDATE admin_verifications
                            SET
                                verification_status = 'rejected',
                                reviewed_at = NOW(),
                                reviewed_by = ?,
                                rejection_reason = ?
                            WHERE id = ?
                            AND verification_status = 'pending'
                        ");

                        $stmt->bind_param(
                            "isi",
                            $reviewed_by,
                            $rejection_reason,
                            $verification_id
                        );

                        $stmt->execute();

                        $rejectedSuccessfully =
                            $stmt->affected_rows === 1;

                        $stmt->close();

                        if (!$rejectedSuccessfully) {

                            $message =
                                "Application not found or already reviewed.";

                            $message_type = "error";

                        } else {

                            /*
                            |--------------------------------------------------------------------------
                            | SEND REJECTION EMAIL
                            |--------------------------------------------------------------------------
                            */

                            try {

                                $mail = $createMailer();

                                $safeApplicationName = $escape(
                                    $application['adm_fname']
                                );

                                $safeOrganizationName = $escape(
                                    $application['org_name']
                                );

                                $safeRejectionReason = nl2br(
                                    $escape($rejection_reason)
                                );

                                $mail->addAddress(
                                    $application['adm_email'],
                                    $application['adm_fname']
                                );

                                $mail->Subject =
                                    'PondoLink Organizer Verification Update';

                                $mail->Body = "
                                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #ddd; border-radius: 10px;'>

                                        <h2 style='color: #dc3545;'>
                                            Organizer Verification Update
                                        </h2>

                                        <p>
                                            Hello <strong>{$safeApplicationName}</strong>,
                                        </p>

                                        <p>
                                            We regret to inform you that your organizer
                                            verification application for
                                            <strong>{$safeOrganizationName}</strong>
                                            has been rejected.
                                        </p>

                                        <div style='background: #f8d7da; padding: 18px; border-radius: 8px; margin: 20px 0;'>

                                            <p style='color: #721c24; font-size: 18px; font-weight: bold; margin-top: 0;'>
                                                Reason for Rejection:
                                            </p>

                                            <p style='color: #dc3545; font-size: 17px; font-weight: bold; line-height: 1.6; margin-bottom: 0;'>
                                                {$safeRejectionReason}
                                            </p>

                                        </div>

                                        <p>
                                            Please review the reason above and correct
                                            the necessary information before submitting
                                            your application again.
                                        </p>

                                        <p>
                                            Thank you,<br>
                                            <strong>PondoLink Team</strong>
                                        </p>

                                    </div>
                                ";

                                $mail->AltBody =
                                    "Hello {$application['adm_fname']},\n\n" .
                                    "Your organizer verification application for " .
                                    "{$application['org_name']} has been rejected.\n\n" .
                                    "Reason for rejection:\n" .
                                    "{$rejection_reason}\n\n" .
                                    "Please correct the necessary information before submitting again.\n\n" .
                                    "PondoLink Team";

                                $mail->send();

                                $message =
                                    "Organizer application rejected and email notification sent.";

                                $message_type = "success";

                            } catch (Throwable $mailError) {

                                error_log(
                                    "Rejection email failed: " .
                                    $mailError->getMessage()
                                );

                                $message =
                                    "Application rejected successfully, but the email could not be sent.";

                                $message_type = "error";
                            }
                        }
                    }

                } catch (Throwable $e) {

                    error_log(
                        "Organizer rejection failed: " .
                        $e->getMessage()
                    );

                    $message =
                        "Unable to reject the application. Please try again.";

                    $message_type = "error";
                }
            }

        } else {

            $message = "Invalid action.";
            $message_type = "error";
        }
    }
}

/*
|--------------------------------------------------------------------------
| GET PENDING APPLICATIONS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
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
        adm_usern,
        id_type,
        id_document,
        verification_status,
        submitted_at
    FROM admin_verifications
    WHERE verification_status = 'pending'
    ORDER BY submitted_at DESC
";

$result = $conn->query($sql);

if (!$result) {
    error_log("Pending applications query failed: " . $conn->error);
    die("Unable to load pending applications. Please try again later.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="../dashboard_super.css">

    <title>Super Admin Dashboard | PondoLink</title>

    <style>

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 20px;
        }

        .card {
            overflow-y: auto;
            height: 550px;
        }

        h1 {
            margin-bottom: 10px;
        }

        .subtitle {
            color: #666;
            margin-bottom: 30px;
        }

        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: bold;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
        }

        .application {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
        }

        .application-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 1px solid #ddd;
            padding-bottom: 15px;
        }

        .application-header h2 {
            margin: 0;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .section {
            margin-top: 25px;
        }

        .section h3 {
            margin-bottom: 15px;
            color: #333;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .info {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 7px;
            overflow-wrap: anywhere;
        }

        .info strong {
            display: block;
            font-size: 12px;
            color: #777;
            margin-bottom: 5px;
        }

        .id-section {
            margin-top: 20px;
        }

        .id-section img {
            max-width: 500px;
            width: 100%;
            max-height: 500px;
            object-fit: contain;
            border: 1px solid #ddd;
            border-radius: 8px;
            background: #eee;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }

        button {
            border: none;
            padding: 12px 20px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        .approve-btn {
            background: #28a745;
            color: white;
        }

        .approve-btn:hover {
            background: #218838;
        }

        .reject-btn {
            background: #dc3545;
            color: white;
        }

        .reject-btn:hover {
            background: #c82333;
        }

        .reject-box {
            display: none;
            margin-top: 15px;
        }

        .reject-box textarea {
            width: 100%;
            min-height: 100px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            resize: vertical;
            box-sizing: border-box;
        }

        .reject-submit {
            margin-top: 10px;
            background: #dc3545;
            color: white;
        }

        .no-pending {
            background: white;
            padding: 40px;
            text-align: center;
            border-radius: 12px;
            color: #777;
        }

        @media (max-width: 700px) {

            .info-grid {
                grid-template-columns: 1fr;
            }

            .application-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .actions {
                flex-direction: column;
            }

            .actions form,
            .actions button {
                width: 100%;
            }

        }

    </style>

    <script src="../function.js" defer></script>

</head>

<body>

<div class="dashboard-container">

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
                            <?php echo $escape($super_admin_name); ?>
                        </span>
                    </div>

                </div>

            </div>

        </div>

        <!-- LOGOUT -->

        <form action="../logout.php" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo $escape($logoutToken); ?>"
            >

            <button type="submit" class="logout-btn">
                Logout
            </button>

        </form>

    </nav>

    <button
        class="menu-toggle-out"
        type="button"
        onclick="toggleSidebar()"
    >
        ☰
    </button>

    <div class="main-wrapper">

        <aside class="sidebar">

            <ul class="menu">

                <br>
                <br>
                <br>

                <button
                    class="menu-toggle-in"
                    type="button"
                    onclick="toggleSidebar()"
                >
                    ☰
                </button>

                <?php include '../sidebar.php'; ?>

            </ul>

        </aside>

        <main class="content">

            <section class="summary-cards">

                <div class="card">

                    <h1>Organizer Verification</h1>

                    <p class="subtitle">
                        Review pending organizer registration applications.
                    </p>

                    <?php if ($message !== ''): ?>

                        <div class="message <?php echo $escape($message_type); ?>">
                            <?php echo $escape($message); ?>
                        </div>

                    <?php endif; ?>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($application = $result->fetch_assoc()): ?>

                            <div class="application">

                                <div class="application-header">

                                    <h2>
                                        <?php echo $escape($application['org_name']); ?>
                                    </h2>

                                    <span class="pending">PENDING</span>

                                </div>

                                <!-- ORGANIZATION INFORMATION -->

                                <div class="section">

                                    <h3>Organization Information</h3>

                                    <div class="info-grid">

                                        <div class="info">
                                            <strong>Organization Name</strong>
                                            <?php echo $escape($application['org_name']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Organization Type</strong>
                                            <?php echo $escape($application['org_type']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Date Established</strong>
                                            <?php echo $escape($application['date_est']); ?>
                                        </div>

                                    </div>

                                </div>

                                <!-- ADMINISTRATOR INFORMATION -->

                                <div class="section">

                                    <h3>Administrator Information</h3>

                                    <div class="info-grid">

                                        <div class="info">
                                            <strong>Full Name</strong>
                                            <?php echo $escape($application['adm_fname']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Birthdate</strong>
                                            <?php echo $escape($application['adm_bday']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Role</strong>
                                            <?php echo $escape($application['adm_role']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Username</strong>
                                            <?php echo $escape($application['adm_usern']); ?>
                                        </div>

                                    </div>

                                </div>

                                <!-- CONTACT INFORMATION -->

                                <div class="section">

                                    <h3>Contact Information</h3>

                                    <div class="info-grid">

                                        <div class="info">
                                            <strong>Email</strong>
                                            <?php echo $escape($application['adm_email']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Mobile Number</strong>
                                            <?php echo $escape($application['adm_num']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Alternate Contact</strong>
                                            <?php echo $escape($application['adm_alt']); ?>
                                        </div>

                                    </div>

                                </div>

                                <!-- ADDRESS -->

                                <div class="section">

                                    <h3>Address</h3>

                                    <div class="info-grid">

                                        <div class="info">
                                            <strong>Country</strong>
                                            <?php echo $escape($application['adm_country']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Province</strong>
                                            <?php echo $escape($application['adm_province']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>City</strong>
                                            <?php echo $escape($application['adm_city']); ?>
                                        </div>

                                        <div class="info">
                                            <strong>Barangay</strong>
                                            <?php echo $escape($application['adm_brgy']); ?>
                                        </div>

                                    </div>

                                </div>

                                <!-- GOVERNMENT ID -->

                                <div class="section id-section">

                                    <h3>Government-Issued ID</h3>

                                    <div class="info">
                                        <strong>ID Type</strong>
                                        <?php echo $escape($application['id_type']); ?>
                                    </div>

                                    <br>

                                    <?php if (!empty($application['id_document'])): ?>

                                        <img
                                            src="../../<?php echo $escape($application['id_document']); ?>"
                                            alt="Uploaded Government ID"
                                        >

                                    <?php else: ?>

                                        <p>No ID document uploaded.</p>

                                    <?php endif; ?>

                                </div>

                                <!-- SUBMISSION -->

                                <div class="section">

                                    <div class="info">
                                        <strong>Submitted At</strong>
                                        <?php echo $escape($application['submitted_at']); ?>
                                    </div>

                                </div>

                                <!-- ACTIONS -->

                                <div class="actions">

                                    <!-- APPROVE -->

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Are you sure you want to approve this organizer?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo $escape($csrfToken); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="verification_id"
                                            value="<?php echo (int) $application['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="approve"
                                        >

                                        <button
                                            type="submit"
                                            class="approve-btn"
                                        >
                                            ✓ Approve
                                        </button>

                                    </form>

                                    <!-- REJECT -->

                                    <button
                                        type="button"
                                        class="reject-btn"
                                        onclick="showRejectBox(<?php echo (int) $application['id']; ?>)"
                                    >
                                        ✕ Reject
                                    </button>

                                </div>

                                <!-- REJECTION FORM -->

                                <div
                                    class="reject-box"
                                    id="reject-box-<?php echo (int) $application['id']; ?>"
                                >

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo $escape($csrfToken); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="verification_id"
                                            value="<?php echo (int) $application['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject"
                                        >

                                        <textarea
                                            name="rejection_reason"
                                            placeholder="Enter reason for rejection..."
                                            maxlength="2000"
                                            required
                                        ></textarea>

                                        <button
                                            type="submit"
                                            class="reject-submit"
                                            onclick="return confirm('Are you sure you want to reject this application?');"
                                        >
                                            Confirm Rejection
                                        </button>

                                    </form>

                                </div>

                            </div>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <div class="no-pending">

                            <h2>No Pending Applications</h2>

                            <p>
                                There are currently no organizer applications
                                waiting for verification.
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </section>

        </main>

    </div>

</div>

<script>

    function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('active');
    }

    function showRejectBox(id) {

        const box = document.getElementById("reject-box-" + id);

        if (box.style.display === "block") {
            box.style.display = "none";
        } else {
            box.style.display = "block";
        }

    }

    document.addEventListener("DOMContentLoaded", function () {

        const currentDate = new Date().toDateString();

        const date1 = document.getElementById('currentDate1');

        if (date1) {
            date1.textContent = currentDate;
        }

    });

</script>

</body>
</html>
