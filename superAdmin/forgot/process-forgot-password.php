
<?php

session_start();

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../../includes/mail-config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: forgot-password.php");
    exit();
}

// Verify CSRF token
$csrf_token = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrf_token) ||
    empty($_SESSION['super_admin_forgot_csrf']) ||
    !hash_equals($_SESSION['super_admin_forgot_csrf'], $csrf_token)
) {
    $_SESSION['reset_error'] = "Invalid request. Please refresh the page.";
    header("Location: forgot-password.php");
    exit();
}

// Validate email
$email = strtolower(trim($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['reset_error'] = "Please enter a valid email address.";
    header("Location: forgot-password.php");
    exit();
}

// Session cooldown
if (
    !empty($_SESSION['super_admin_forgot_last_request']) &&
    time() - $_SESSION['super_admin_forgot_last_request'] < 30
) {
    $_SESSION['reset_error'] = "Please wait before requesting another reset link.";
    header("Location: forgot-password.php");
    exit();
}

$_SESSION['super_admin_forgot_last_request'] = time();

$generic_message = "If an account matches the provided email, a password reset link will be sent.";

try {

    // Find Super Admin account
    $stmt = $conn->prepare("
        SELECT id, fullname, email
        FROM super_admins
        WHERE email = ?
        LIMIT 2
    ");

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows !== 1) {

        $stmt->close();

        $_SESSION['reset_success'] = $generic_message;
        header("Location: forgot-password.php");
        exit();
    }

    $account = $result->fetch_assoc();
    $stmt->close();

    $user_id = (int) $account['id'];
    $recipient_name = $account['fullname'];

    // Check database request limit: 3 requests per 15 minutes
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM password_resets
        WHERE user_type = 'super_admin'
        AND user_id = ?
        AND created_at >= NOW() - INTERVAL 15 MINUTE
    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $request_count = (int) $stmt->get_result()->fetch_assoc()['total'];

    $stmt->close();

    if ($request_count >= 3) {

        $_SESSION['reset_success'] = $generic_message;
        header("Location: forgot-password.php");
        exit();
    }

    // Generate secure reset token
    $plain_token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $plain_token);

    // Store token hash
    $stmt = $conn->prepare("
        INSERT INTO password_resets (
            user_type,
            user_id,
            token_hash,
            expires_at
        )
        VALUES (
            'super_admin',
            ?,
            ?,
            DATE_ADD(NOW(), INTERVAL 30 MINUTE)
        )
    ");

    $stmt->bind_param("is", $user_id, $token_hash);
    $stmt->execute();

    $reset_id = $conn->insert_id;

    $stmt->close();

    try {

        // Get website base URL
        $base_url = getenv('PONDOLINK_BASE_URL');

        if (!$base_url) {
            $base_url = 'http://localhost/OnlinePaluwaganSystem';
        }

        $base_url = rtrim($base_url, '/');

        // Build reset link
       $reset_link = $base_url .
    '/superAdmin/forgot/reset-password-superadmin.php?token=' .
    urlencode($plain_token);

        $safe_name = htmlspecialchars(
            $recipient_name,
            ENT_QUOTES,
            'UTF-8'
        );

        $safe_link = htmlspecialchars(
            $reset_link,
            ENT_QUOTES,
            'UTF-8'
        );

        // Send email using existing Brevo mailer
        $mail = createPondoLinkMailer();

        $mail->addAddress($email, $recipient_name);

        $mail->isHTML(true);

        $mail->Subject = 'PondoLink Super Admin Password Reset';

        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #ddd; border-radius: 10px;'>

                <h2 style='color: #1677ff;'>
                    Super Admin Password Reset
                </h2>

                <p>Hello <strong>{$safe_name}</strong>,</p>

                <p>
                    We received a request to reset your PondoLink
                    Super Admin password.
                </p>

                <p style='text-align: center; margin: 30px 0;'>
                    <a href='{$safe_link}'
                       style='background: #1677ff; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px;'>
                        Reset Password
                    </a>
                </p>

                <p>
                    This link expires in <strong>30 minutes</strong>
                    and can only be used once.
                </p>

                <p>
                    If you did not request this, ignore this email.
                </p>

                <p>
                    Best regards,<br>
                    <strong>PondoLink Team</strong>
                </p>

            </div>
        ";

        $mail->AltBody =
            "Hello {$recipient_name},\n\n" .
            "Use this link to reset your Super Admin password:\n" .
            $reset_link . "\n\n" .
            "This link expires in 30 minutes and can only be used once.\n\n" .
            "PondoLink Team";

        $mail->send();

        // Invalidate previous unused Super Admin tokens
        $stmt = $conn->prepare("
            UPDATE password_resets
            SET used_at = NOW()
            WHERE user_type = 'super_admin'
            AND user_id = ?
            AND id <> ?
            AND used_at IS NULL
        ");

        $stmt->bind_param("ii", $user_id, $reset_id);
        $stmt->execute();
        $stmt->close();

        $_SESSION['reset_success'] = $generic_message;

    } catch (Throwable $mailError) {

        // Remove token if email sending fails
        $stmt = $conn->prepare("
            DELETE FROM password_resets
            WHERE id = ?
        ");

        $stmt->bind_param("i", $reset_id);
        $stmt->execute();
        $stmt->close();

        error_log(
            "Super Admin reset email error: " .
            $mailError->getMessage()
        );

        $_SESSION['reset_error'] =
            "Unable to send the reset email right now. Please try again later.";
    }

} catch (Throwable $e) {

    error_log(
        "Super Admin forgot password error: " .
        $e->getMessage()
    );

    $_SESSION['reset_error'] =
        "Something went wrong. Please try again later.";
}

header("Location: forgot-password.php");
exit();

?>
