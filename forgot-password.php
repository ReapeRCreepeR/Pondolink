
<?php
session_start();

require_once __DIR__ . '/includes/mail-config.php';

date_default_timezone_set('Asia/Manila');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli("localhost", "root", "", "paluwagan");
    $conn->set_charset("utf8mb4");
} catch (Throwable $e) {
    error_log("PondoLink database connection error: " . $e->getMessage());
    die("Unable to process your request right now.");
}

// CSRF TOKEN
if (empty($_SESSION['forgot_password_csrf'])) {
    $_SESSION['forgot_password_csrf'] = bin2hex(random_bytes(32));
}

// ACCOUNT TYPE
$type = $_GET['type'] ?? $_POST['type'] ?? 'member';

if (!in_array($type, ['admin', 'member'], true)) {
    $type = 'member';
}


$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim($_POST['email'] ?? ''));
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION['forgot_password_csrf'], $csrf_token)
    ) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = 'error';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = 'error';

    } elseif (
        !empty($_SESSION['forgot_password_last_request']) &&
        time() - $_SESSION['forgot_password_last_request'] < 60
    ) {

        $message = "Please wait before requesting another reset link.";
        $message_type = 'error';

    } else {

        $_SESSION['forgot_password_last_request'] = time();

        try {

            $account = null;

            /*
            |--------------------------------------------------------------------------
            | CHECK ACCOUNT EMAIL
            |--------------------------------------------------------------------------
            */

            if ($type === 'admin') {

                $stmt = $conn->prepare("
                    SELECT id, adm_fname
                    FROM admin_log
                    WHERE adm_email = ?
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();

                $result = $stmt->get_result();

                if ($result->num_rows === 1) {
                    $account = $result->fetch_assoc();
                } elseif ($result->num_rows > 1) {
                    $message = "We couldn't verify this admin account. Please contact support.";
                    $message_type = 'error';
                }

                $stmt->close();

            } else {

                $stmt = $conn->prepare("
                    SELECT id, fullname
                    FROM member_log
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();

                $account = $stmt->get_result()->fetch_assoc();

                $stmt->close();
            }

            /*
            |--------------------------------------------------------------------------
            | EMAIL DOES NOT EXIST
            |--------------------------------------------------------------------------
            */

            if (!$account && $message === '') {

                $message = "Email address does not exist.";
                $message_type = 'error';

            }

            /*
            |--------------------------------------------------------------------------
            | GENERATE RESET TOKEN
            |--------------------------------------------------------------------------
            */

            if ($account) {

                $user_id = (int) $account['id'];

                $recipient_name = $type === 'admin'
                    ? $account['adm_fname']
                    : $account['fullname'];

                // Check request limit.
                $stmt = $conn->prepare("
                    SELECT COUNT(*) AS total
                    FROM password_resets
                    WHERE user_type = ?
                    AND user_id = ?
                    AND created_at >= NOW() - INTERVAL 15 MINUTE
                ");

                $stmt->bind_param("si", $type, $user_id);
                $stmt->execute();

                $request_count = (int) $stmt
                    ->get_result()
                    ->fetch_assoc()['total'];

                $stmt->close();

                if ($request_count >= 3) {

                    $message = "You have reached the password reset request limit. Please try again later.";
                    $message_type = 'error';

                } else {

                    $plain_token = bin2hex(random_bytes(32));
                    $token_hash = hash('sha256', $plain_token);

                    // Insert new token.
                    $stmt = $conn->prepare("
                        INSERT INTO password_resets (
                            user_type,
                            user_id,
                            token_hash,
                            expires_at
                        )
                        VALUES (
                            ?,
                            ?,
                            ?,
                            DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                        )
                    ");

                    $stmt->bind_param(
                        "sis",
                        $type,
                        $user_id,
                        $token_hash
                    );

                    $stmt->execute();

                    $reset_id = $conn->insert_id;

                    $stmt->close();

                    /*
                    |--------------------------------------------------------------------------
                    | SEND RESET EMAIL
                    |--------------------------------------------------------------------------
                    */

                    try {

                        $base_url = getenv('PONDOLINK_BASE_URL');

                        if (!$base_url) {
                            $base_url = 'http://localhost/OnlinePaluwaganSystem';
                        }

                        $base_url = rtrim($base_url, '/');

                        $reset_link = $base_url .
                            '/reset-password.php?token=' .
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

                        $mail = createPondoLinkMailer();

                        $mail->addAddress($email, $recipient_name);

                        $mail->Subject = 'PondoLink Password Reset';

                        $mail->Body = "
                            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #ddd; border-radius: 10px;'>

                                <h2 style='color: #3a5fc8;'>
                                    Password Reset Request
                                </h2>

                                <p>Hello <strong>{$safe_name}</strong>,</p>

                                <p>
                                    We received a request to reset your PondoLink password.
                                </p>

                                <p>
                                    Click the button below to create a new password.
                                </p>

                                <p style='text-align: center; margin: 30px 0;'>
                                    <a href='{$safe_link}'
                                       style='background: #3a5fc8; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px;'>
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
                            "Use this link to reset your PondoLink password:\n" .
                            $reset_link . "\n\n" .
                            "This link expires in 30 minutes and can only be used once.\n\n" .
                            "PondoLink Team";

                        $mail->send();

                        // Invalidate previous unused tokens only after successful sending.
                        $stmt = $conn->prepare("
                            UPDATE password_resets
                            SET used_at = NOW()
                            WHERE user_type = ?
                            AND user_id = ?
                            AND id <> ?
                            AND used_at IS NULL
                        ");

                        $stmt->bind_param(
                            "sii",
                            $type,
                            $user_id,
                            $reset_id
                        );

                        $stmt->execute();
                        $stmt->close();

                        $message = "Password reset link has been sent to your email.";
                        $message_type = 'success';

                    } catch (Throwable $mailError) {

                        // Delete the newly generated token if sending fails.
                        $delete = $conn->prepare("
                            DELETE FROM password_resets
                            WHERE id = ?
                        ");

                        $delete->bind_param("i", $reset_id);
                        $delete->execute();
                        $delete->close();

                        error_log(
                            "PondoLink reset email error: " .
                            $mailError->getMessage()
                        );

                        $message = "Unable to send reset email. Please try again later.";
                        $message_type = 'error';
                    }
                }
            }

        } catch (Throwable $e) {

            error_log(
                "PondoLink forgot password error: " .
                $e->getMessage()
            );

            $message = "Something went wrong. Please try again later.";
            $message_type = 'error';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="password.css">
    <title>Forgot Password | PondoLink</title>

  

</head>

<body>

    <div class="forgot-container">

        <h2>Forgot Password?</h2>

        <p>
            Enter your registered email address.
            If an eligible account matches, we will send you a password reset link.
        </p>

        <?php if ($message !== ''): ?>

           <div class="message <?= htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8') ?>">
    <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
</div>

        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['forgot_password_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <input
                type="hidden"
                name="type"
                value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
            >

            <input
                type="email"
                name="email"
                placeholder="Enter your registered email"
                maxlength="255"
                required
            >

            <button type="submit">
                Send Reset Link
            </button>

        </form>

        <a class="back-link" href="homepage.php">
            Back to Login
        </a>

    </div>

</body>
</html>
