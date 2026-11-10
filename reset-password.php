
<?php
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Manila');

$conn = new mysqli("localhost", "root", "", "paluwagan");
$conn->set_charset("utf8mb4");

// CSRF TOKEN
if (empty($_SESSION['reset_password_csrf'])) {
    $_SESSION['reset_password_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$token = $_GET['token'] ?? $_POST['token'] ?? '';

$valid_token = false;
$reset = null;

// CHECK TOKEN FORMAT
if (
    is_string($token) &&
    preg_match('/^[a-f0-9]{64}$/', $token)
) {

    $token_hash = hash('sha256', $token);

    // CHECK TOKEN IN DATABASE
    $stmt = $conn->prepare("
        SELECT id, user_type, user_id
        FROM password_resets
        WHERE token_hash = ?
        AND used_at IS NULL
        AND expires_at > NOW()
        LIMIT 1
    ");

    $stmt->bind_param("s", $token_hash);
    $stmt->execute();

    $reset = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if ($reset) {
        $valid_token = true;
    }
}

// PROCESS PASSWORD RESET
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION['reset_password_csrf'], $csrf_token)
    ) {

        $message = "Invalid request. Please refresh the page.";

    } elseif (!$valid_token) {

        $message = "This password reset link is invalid, expired, or already used.";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";

    } elseif (strlen($password) > 4096) {

        $message = "Password is too long.";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";

    } else {

        try {

            $conn->begin_transaction();

            // LOCK TOKEN TO PREVENT SIMULTANEOUS REUSE
            $stmt = $conn->prepare("
                SELECT id, user_type, user_id
                FROM password_resets
                WHERE id = ?
                AND token_hash = ?
                AND used_at IS NULL
                AND expires_at > NOW()
                FOR UPDATE
            ");

            $stmt->bind_param(
                "is",
                $reset['id'],
                $token_hash
            );

            $stmt->execute();

            $locked_reset = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$locked_reset) {
                throw new Exception("This reset link is no longer valid.");
            }

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // UPDATE ADMIN PASSWORD
            if ($locked_reset['user_type'] === 'admin') {

                $stmt = $conn->prepare("
                    UPDATE admin_log
                    SET adm_pass = ?
                    WHERE id = ?
                ");

            } elseif ($locked_reset['user_type'] === 'member') {

                // UPDATE MEMBER PASSWORD
                $stmt = $conn->prepare("
                    UPDATE member_log
                    SET password = ?
                    WHERE id = ?
                ");

            } else {

                throw new Exception("Invalid account type.");
            }

            $stmt->bind_param(
                "si",
                $hashed_password,
                $locked_reset['user_id']
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new Exception("Unable to update account password.");
            }

            $stmt->close();

            // MARK CURRENT TOKEN AS USED
            $stmt = $conn->prepare("
                UPDATE password_resets
                SET used_at = NOW()
                WHERE id = ?
                AND used_at IS NULL
            ");

            $stmt->bind_param("i", $locked_reset['id']);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new Exception("Unable to complete password reset.");
            }

            $stmt->close();

            // INVALIDATE ALL OTHER RESET TOKENS
            $stmt = $conn->prepare("
                UPDATE password_resets
                SET used_at = NOW()
                WHERE user_type = ?
                AND user_id = ?
                AND used_at IS NULL
            ");

            $stmt->bind_param(
                "si",
                $locked_reset['user_type'],
                $locked_reset['user_id']
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            // Clear reset form session data.
            unset($_SESSION['reset_password_csrf']);

            $message = "Your password has been changed successfully. You can now log in.";

            $valid_token = false;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log(
                "PondoLink reset password error: " .
                $e->getMessage()
            );

            $message = "Unable to reset your password. Please request a new reset link.";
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

    <title>Reset Password | PondoLink</title>


</head>

<body>

    <div class="reset-container">

        <h2>Reset Password</h2>

        <?php if ($message !== ''): ?>

            <div class="message">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <?php if ($valid_token): ?>

            <p>Enter your new password below.</p>

            <form method="POST">

                <input
                    type="hidden"
                    name="token"
                    value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['reset_password_csrf'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <input
                    type="password"
                    name="password"
                    placeholder="New password"
                    minlength="8"
                    maxlength="4096"
                    required
                    autocomplete="new-password"
                >

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm new password"
                    minlength="8"
                    maxlength="4096"
                    required
                    autocomplete="new-password"
                >

                <button type="submit">
                    Change Password
                </button>

            </form>

        <?php elseif ($message === ''): ?>

            <p>
                This password reset link is invalid, expired, or already used.
                Please request a new one.
            </p>

        <?php endif; ?>

        <a class="back-link" href="homepage.php">
            Back to Login
        </a>

    </div>

</body>
</html>
