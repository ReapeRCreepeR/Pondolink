
<?php
session_start();
if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}
require_once '../../paluwagan.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once '../../vendor/autoload.php';

$super_admin_name = $_SESSION['super_admin_name'] ?? 'Super Admin';

/*
|--------------------------------------------------------------------------
| SUPER ADMIN SECURITY CHECK
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['super_admin_logged_in']) || $_SESSION['super_admin_logged_in'] !== true) {
    header("Location: ../superadmin_login.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "paluwagan");

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$message = "";
$message_type = "";

/*
|--------------------------------------------------------------------------
| APPROVE / REJECT APPLICATION
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $verification_id = intval($_POST['verification_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    $reviewed_by = intval($_SESSION['super_admin_id'] ?? 0);

    if ($verification_id <= 0) {
        $message = "Invalid verification request.";
        $message_type = "error";
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVE
    |--------------------------------------------------------------------------
    */
    elseif ($action === "approve") {

        $conn->begin_transaction();

        try {

            // Get the pending application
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
                throw new Exception("Application not found or already reviewed.");
            }

            /*
            |--------------------------------------------------------------------------
            | INSERT APPROVED ORGANIZER INTO admin_log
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
                throw new Exception("Failed to create organizer account.");
            }

            // MySQL automatically generates the admin ID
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
            ");

            $stmt->bind_param(
                "iii",
                $new_admin_id,
                $reviewed_by,
                $verification_id
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to update verification record.");
            }

            $stmt->close();

            
$conn->commit();

/*
|--------------------------------------------------------------------------
| SEND APPROVAL EMAIL THROUGH BREVO
|--------------------------------------------------------------------------
*/

$emailSent = false;

try {

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = 'smtp-relay.brevo.com';
    $mail->SMTPAuth   = true;
                    $mail->Username   = 'b8d659001@smtp-brevo.com';
                        $mail->Password   = 'xsmtpsib-37195a9b8b0f79632ca3febc269a18842871eada36fa810139ba8003e18b89a3-Hoiw3EUqo4cgjmHM';

    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    $mail->setFrom(
        'pondolink0101@gmail.com',
        'PondoLink'
    );

    $mail->addAddress(
        $application['adm_email'],
        $application['adm_fname']
    );

    $mail->isHTML(true);

    $mail->Subject = 'Congratulations! Your PondoLink Organizer Application Has Been Approved';

    $adminName = htmlspecialchars(
        $application['adm_fname'],
        ENT_QUOTES,
        'UTF-8'
    );

    $organizationName = htmlspecialchars(
        $application['org_name'],
        ENT_QUOTES,
        'UTF-8'
    );

    $mail->Body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #ddd; border-radius: 10px;'>

            <h2 style='color: #174c35;'>
                Congratulations, Your Application Has Been Approved!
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
                You may now log in using the username and password
                you provided during registration.
            </p>

            <p>
                Thank you for choosing PondoLink!
            </p>

            <p>
                Best regards,<br>
                <strong>PondoLink Team</strong>
            </p>

        </div>
    ";

    $mail->AltBody =
        "Hello {$application['adm_fname']},\n\n" .
        "Congratulations! Your organizer application for " .
        "{$application['org_name']} has been approved.\n\n" .
        "Your PondoLink organizer account is now active.\n" .
        "You may now log in using your registered username and password.\n\n" .
        "PondoLink Team";

    $mail->send();

    $emailSent = true;

} catch (Throwable $mailError) {

    error_log(
        'PondoLink approval email failed: ' .
        $mailError->getMessage()
    );
}

if ($emailSent) {

    $message = "Organizer approved successfully! Admin ID: " .
               $new_admin_id .
               ". Acceptance email sent.";

} else {

    $message = "Organizer approved successfully! Admin ID: " .
               $new_admin_id .
               ". However, the acceptance email could not be sent.";

}

$message_type = "success";


        } catch (Throwable $e) {

            $conn->rollback();

            $message = "Approval failed: " . $e->getMessage();
            $message_type = "error";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | REJECT
    |--------------------------------------------------------------------------
    */
elseif ($action === "reject") {

    $rejection_reason = trim($_POST['rejection_reason'] ?? '');

    if ($rejection_reason === '') {

        $message = "Please provide a rejection reason.";
        $message_type = "error";

    } else {

        // Get organizer information first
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

            $message = "Application not found or already reviewed.";
            $message_type = "error";

        } else {

            $application_email = $application['adm_email'];
            $application_name = $application['adm_fname'];
            $organization_name = $application['org_name'];

            // Update application as rejected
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

            if ($stmt->execute() && $stmt->affected_rows > 0) {

                $stmt->close();

                // Send rejection email
                $mail = new PHPMailer(true);

                try {

                    $mail->isSMTP();
                    $mail->Host       = 'smtp-relay.brevo.com';
                    $mail->SMTPAuth   = true;

                    // PUT YOUR BREVO LOGIN HERE
                    $mail->Username   = 'b8d659001@smtp-brevo.com';

                    // PUT YOUR BREVO SMTP KEY HERE
                    $mail->Password   = 'xsmtpsib-37195a9b8b0f79632ca3febc269a18842871eada36fa810139ba8003e18b89a3-Hoiw3EUqo4cgjmHM';

                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    // Your verified PondoLink sender
                    $mail->setFrom(
                        'pondolink0101@gmail.com',
                        'PondoLink'
                    );

                    $mail->addAddress(
                        $application_email,
                        $application_name
                    );

                    $mail->isHTML(true);
                    $mail->Subject = 'PondoLink Organizer Verification Update';

                    $mail->Body = "
                        <h2>Organizer Verification Update</h2>

                        <p>Hello <strong>{$application_name}</strong>,</p>

                        <p>
                            We regret to inform you that your organizer
                            verification application for
                            <strong>{$organization_name}</strong>
                            has been rejected.
                        </p>

                        <p><strong>Reason for rejection:</strong></p>

                        <p>{$rejection_reason}</p>

                        <p>
                            Please review the reason above and correct the
                            necessary information before submitting your
                            application again.
                        </p>

                        <p>
                            Thank you,<br>
                            <strong>PondoLink Team</strong>
                        </p>
                    ";

                    $mail->AltBody =
                        "Hello {$application_name},\n\n" .
                        "Your organizer verification application for " .
                        "{$organization_name} has been rejected.\n\n" .
                        "Reason: {$rejection_reason}\n\n" .
                        "Please correct the necessary information and submit again.\n\n" .
                        "PondoLink Team";

                    $mail->send();

                    $message = "Organizer application rejected and email notification sent.";
                    $message_type = "success";

                    } catch (Exception $e) {

                        $message = "Application rejected, but the email could not be sent.";
                        $message_type = "error";
                    }

            } else {

                $stmt->close();

                $message = "Application not found or already reviewed.";
                $message_type = "error";
            }
        }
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
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="../dashboard_super.css">

    <script src="../function.js"></script>

    <title>Super Admin Dashboard | Online Paluwagan</title>

</head>
   <style>
        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 20px;
        }
        .card {
            overflow: scroll; 
            height: 420px;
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

            button {
                width: 100%;
            }

        }

    </style>

<body>

<div class="dashboard-container">




    <nav class="navbar">

        <div class="navbar-left">

            <div class="logo">
                PondoLink
            </div>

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
                            <?php echo htmlspecialchars($super_admin_name); ?>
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
        value="<?php echo htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
    >
    <button type="submit" class="logout-btn">Logout</button>
</form>

        </form>

    </nav>




    <button
        class="menu-toggle-out"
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
                    onclick="toggleSidebar()"
                >
                    ☰
                </button>

                <?php include 'sidebar.php'; ?>

            </ul>

        </aside>



        <main class="content">

        <section class = "summary-cards">
<div class="card">

<h1>Organizer Verification</h1>

    <p class="subtitle">
        Review pending organizer registration applications.
    </p>

    <?php if ($message !== ''): ?>

        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <?php if ($result && $result->num_rows > 0): ?>

        <?php while ($application = $result->fetch_assoc()): ?>

            <div class="application">

                <div class="application-header">

                    <h2>
                        <?php echo htmlspecialchars($application['org_name']); ?>
                    </h2>

                    <span class="pending">
                        PENDING
                    </span>

                </div>


                <!-- ORGANIZATION INFORMATION -->

                <div class="section">

                    <h3>Organization Information</h3>

                    <div class="info-grid">

                        <div class="info">
                            <strong>Organization Name</strong>
                            <?php echo htmlspecialchars($application['org_name']); ?>
                        </div>

                        <div class="info">
                            <strong>Organization Type</strong>
                            <?php echo htmlspecialchars($application['org_type']); ?>
                        </div>

                        <div class="info">
                            <strong>Date Established</strong>
                            <?php echo htmlspecialchars($application['date_est']); ?>
                        </div>

                    </div>

                </div>


                <!-- ADMINISTRATOR INFORMATION -->

                <div class="section">

                    <h3>Administrator Information</h3>

                    <div class="info-grid">

                        <div class="info">
                            <strong>Full Name</strong>
                            <?php echo htmlspecialchars($application['adm_fname']); ?>
                        </div>

                        <div class="info">
                            <strong>Birthdate</strong>
                            <?php echo htmlspecialchars($application['adm_bday']); ?>
                        </div>

                        <div class="info">
                            <strong>Role</strong>
                            <?php echo htmlspecialchars($application['adm_role']); ?>
                        </div>

                        <div class="info">
                            <strong>Username</strong>
                            <?php echo htmlspecialchars($application['adm_usern']); ?>
                        </div>

                    </div>

                </div>


                <!-- CONTACT INFORMATION -->

                <div class="section">

                    <h3>Contact Information</h3>

                    <div class="info-grid">

                        <div class="info">
                            <strong>Email</strong>
                            <?php echo htmlspecialchars($application['adm_email']); ?>
                        </div>

                        <div class="info">
                            <strong>Mobile Number</strong>
                            <?php echo htmlspecialchars($application['adm_num']); ?>
                        </div>

                        <div class="info">
                            <strong>Alternate Contact</strong>
                            <?php echo htmlspecialchars($application['adm_alt']); ?>
                        </div>

                    </div>

                </div>


                <!-- ADDRESS -->

                <div class="section">

                    <h3>Address</h3>

                    <div class="info-grid">

                        <div class="info">
                            <strong>Country</strong>
                            <?php echo htmlspecialchars($application['adm_country']); ?>
                        </div>

                        <div class="info">
                            <strong>Province</strong>
                            <?php echo htmlspecialchars($application['adm_province']); ?>
                        </div>

                        <div class="info">
                            <strong>City</strong>
                            <?php echo htmlspecialchars($application['adm_city']); ?>
                        </div>

                        <div class="info">
                            <strong>Barangay</strong>
                            <?php echo htmlspecialchars($application['adm_brgy']); ?>
                        </div>

                    </div>

                </div>


                <!-- GOVERNMENT ID -->

                <div class="section id-section">

                    <h3>Government-Issued ID</h3>

                    <div class="info">
                        <strong>ID Type</strong>
                        <?php echo htmlspecialchars($application['id_type']); ?>
                    </div>

                    <br>

                    <?php if (!empty($application['id_document'])): ?>

                        <img
                            src="../../<?php echo htmlspecialchars($application['id_document']); ?>"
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
                        <?php echo htmlspecialchars($application['submitted_at']); ?>
                    </div>

                </div>


                <!-- ACTIONS -->

                <div class="actions">

                    <!-- APPROVE -->

                    <form method="POST"
                          onsubmit="return confirm('Are you sure you want to approve this organizer?');">

                        <input
                            type="hidden"
                            name="verification_id"
                            value="<?php echo $application['id']; ?>"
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
                        onclick="showRejectBox(<?php echo $application['id']; ?>)"
                    >
                        ✕ Reject
                    </button>

                </div>


                <!-- REJECTION FORM -->

                <div
                    class="reject-box"
                    id="reject-box-<?php echo $application['id']; ?>"
                >

                    <form method="POST">

                        <input
                            type="hidden"
                            name="verification_id"
                            value="<?php echo $application['id']; ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="reject"
                        >

                        <textarea
                            name="rejection_reason"
                            placeholder="Enter reason for rejection..."
                            required
                        ></textarea>

                        <button
                            type="submit"
                            class="reject-submit"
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
                There are currently no organizer applications waiting for verification.
            </p>

        </div>

    <?php endif; ?>

</div>

</div>
      </section>




        </main>

    </div>

</div>


</body>

</html>
<script>
            function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('active');
            }
        const currentDate = new Date().toDateString();

const date1 = document.getElementById('currentDate1');
const date2 = document.getElementById('currentDate2');

date1.textContent = currentDate;
date2.textContent = currentDate;
function showRejectBox(id) {

    const box = document.getElementById("reject-box-" + id);

    if (box.style.display === "block") {
        box.style.display = "none";
    } else {
        box.style.display = "block";
    }

}

    </script>