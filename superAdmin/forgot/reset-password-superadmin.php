
<?php

session_start();

require_once __DIR__ . '/../db_connect.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Manila');

$error = '';
$success = '';
$token = $_POST['token'] ?? $_GET['token'] ?? '';

if (empty($_SESSION['super_admin_reset_csrf'])) {
    $_SESSION['super_admin_reset_csrf'] = bin2hex(random_bytes(32));
}

$tokenValid = false;

if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);

    $stmt = $conn->prepare(
        "SELECT id
         FROM password_resets
         WHERE user_type = 'super_admin'
         AND token_hash = ?
         AND expires_at > NOW()
         AND used_at IS NULL
         LIMIT 1"
    );

    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();

    $result = $stmt->get_result();
    $tokenValid = $result->num_rows === 1;

    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['super_admin_reset_csrf'], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page.";

    } elseif (!$tokenValid) {
        $error = "This password reset link is invalid, expired, or already used.";

    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";

    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";

    } else {

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT id, user_id
                 FROM password_resets
                 WHERE user_type = 'super_admin'
                 AND token_hash = ?
                 AND expires_at > NOW()
                 AND used_at IS NULL
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param("s", $tokenHash);
            $stmt->execute();

            $reset = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$reset) {
                throw new Exception("This password reset link is invalid or expired.");
            }

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare(
                "UPDATE super_admins
                 SET password = ?
                 WHERE id = ?"
            );

            $stmt->bind_param("si", $hashedPassword, $reset['user_id']);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new Exception("Unable to update the password.");
            }

            $stmt->close();

            $stmt = $conn->prepare(
                "UPDATE password_resets
                 SET used_at = NOW()
                 WHERE id = ?"
            );

            $stmt->bind_param("i", $reset['id']);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $success = "Your password has been changed successfully. You can now log in.";

            $tokenValid = false;
            $token = '';

            unset($_SESSION['super_admin_reset_csrf']);

        } catch (Throwable $e) {

            $conn->rollback();

            $error = $e->getMessage();
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | Super Admin</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #f4f6f9;
            padding: 20px;
        }

        .reset-container {
            width: 100%;
            max-width: 420px;
            background: white;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        }

        h2 {
            text-align: center;
            margin-bottom: 10px;
            color: #222;
        }

        .description {
            text-align: center;
            color: #777;
            font-size: 14px;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        button {
            width: 100%;
            padding: 13px;
            background: #176b45;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
            font-weight: bold;
        }

        button:hover {
            background: #125536;
        }

        .message {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 14px;
            text-align: center;
        }

        .error {
            background: #ffe5e5;
            color: #b42318;
        }

        .success {
            background: #e2f5e9;
            color: #176b45;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #176b45;
            text-decoration: none;
            font-size: 14px;
        }
    </style>
</head>
<body>

<div class="reset-container">

    <h2>Reset Password</h2>

    <p class="description">
        Create a new password for your Super Admin account.
    </p>

    <?php if ($error): ?>
        <div class="message error">
            <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>

        <div class="message success">
            <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
        </div>

        <a class="back-link" href="../homepage_superAdmin.php">
            Return to Super Admin Login
        </a>

    <?php elseif ($tokenValid): ?>

        <form method="POST">

            <input
                type="hidden"
                name="token"
                value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['super_admin_reset_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
            >

            <label for="password">New Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter new password"
                minlength="8"
                required
            >

            <label for="confirm_password">Confirm New Password</label>
            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                placeholder="Confirm new password"
                minlength="8"
                required
            >

            <button type="submit">Reset Password</button>

        </form>

    <?php else: ?>

        <div class="message error">
            This password reset link is invalid, expired, or already used.
        </div>

        <a class="back-link" href="forgot-password.php">
            Request Another Reset Link
        </a>

    <?php endif; ?>

</div>

</body>
</html>
