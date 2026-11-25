
<?php
session_start();

if (empty($_SESSION['super_admin_forgot_csrf'])) {
    $_SESSION['super_admin_forgot_csrf'] = bin2hex(random_bytes(32));
}

$error = $_SESSION['reset_error'] ?? null;
$success = $_SESSION['reset_success'] ?? null;

unset($_SESSION['reset_error']);
unset($_SESSION['reset_success']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | Super Admin</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            background: #1677ff;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .forgot-container {
            width: 100%;
            max-width: 400px;
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }

        .logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo h1 {
            color: #1677ff;
            font-size: 27px;
        }

        .logo p {
            color: #777;
            font-size: 14px;
            margin-top: 5px;
        }

        h2 {
            text-align: center;
            color: #222;
            font-size: 23px;
            margin-bottom: 12px;
        }

        .description {
            text-align: center;
            color: #777;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #d5d5d5;
            border-radius: 8px;
            outline: none;
            font-size: 15px;
            margin-bottom: 20px;
        }

        input:focus {
            border-color: #1677ff;
            box-shadow: 0 0 0 3px rgba(22,119,255,0.1);
        }

        button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: #1677ff;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #095dcc;
        }

        .back-login {
            text-align: center;
            margin-top: 20px;
        }

        .back-login a {
            color: #1677ff;
            text-decoration: none;
            font-size: 14px;
        }

        .back-login a:hover {
            text-decoration: underline;
        }

        .alert {
            padding: 12px;
            border-radius: 7px;
            font-size: 13px;
            margin-bottom: 18px;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }
    </style>
</head>

<body>

    <div class="forgot-container">

        <div class="logo">
            <h1>Online Paluwagan</h1>
            <p>Platform Management System</p>
        </div>

        <h2>Forgot Password?</h2>

        <p class="description">
            Enter your registered Super Admin email address.
            We will send you instructions to reset your password.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="process-forgot-password.php" method="POST">

            <label for="email">Registered Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email address"
                required
            >
            <input
    type="hidden"
    name="csrf_token"
    value="<?php echo htmlspecialchars($_SESSION['super_admin_forgot_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
>
            <button type="submit">
                Send Reset Link
            </button>

        </form>

        <div class="back-login">
            <a href="../homepage_superAdmin.php">
                ← Back to Login
            </a>
        </div>

    </div>

</body>
</html>
