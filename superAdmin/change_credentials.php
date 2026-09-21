<?php

session_start();

$credential_error = $_SESSION['credential_error'] ?? null;
unset($_SESSION['credential_error']);

if (!isset($_SESSION['super_admin_logged_in']) || $_SESSION['super_admin_logged_in'] !== true) {
    header("Location: homePage_superAdmin.php");
    exit();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Change Credentials | Online Paluwagan</title>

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
        }

        .container {
            width: 400px;
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }

        .title {
            text-align: center;
            margin-bottom: 10px;
        }

        .title h1 {
            color: #1677ff;
            font-size: 25px;
        }

        .description {
            text-align: center;
            color: #777;
            font-size: 14px;
            margin-bottom: 25px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-size: 14px;
            font-weight: bold;
            color: #333;
        }

        input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #d5d5d5;
            border-radius: 8px;
            font-size: 15px;
            outline: none;
        }

        input:focus {
            border-color: #1677ff;
            box-shadow: 0 0 0 3px rgba(22,119,255,0.1);
        }

        .save-btn {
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

        .save-btn:hover {
            background: #095dcc;
        }

        .security-note {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            color: #888;
            font-size: 12px;
        }
        .error-popup {
    position: fixed;
    top: 25px;
    right: 25px;
    background: #dc3545;
    color: white;
    padding: 15px 20px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 300px;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.2);
    z-index: 9999;
    transition: opacity 0.3s ease;
}

.error-icon {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: white;
    color: #dc3545;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: bold;
    font-size: 18px;
}

.error-popup strong {
    display: block;
    font-size: 15px;
    margin-bottom: 3px;
}

.error-popup p {
    margin: 0;
    font-size: 13px;
}

    </style>

</head>

<body>
<?php if ($credential_error): ?>

    <div class="error-popup" id="errorPopup">
        <div class="error-icon">!</div>

        <div>
            <strong>Update Failed</strong>
            <p><?= htmlspecialchars($credential_error) ?></p>
        </div>
    </div>

    <script>
        setTimeout(function() {
            const popup = document.getElementById("errorPopup");

            if (popup) {
                popup.style.opacity = "0";

                setTimeout(function() {
                    popup.remove();
                }, 300);
            }
        }, 3000);
    </script>

<?php endif; ?>
<div class="container">

    <div class="title">
        <h1>Change Your Credentials</h1>
    </div>

    <div class="description">
        For security, please change the default account credentials before continuing.
    </div>

    <form action="update_credentials.php" method="POST">

        <div class="form-group">

            <label>New Username</label>

            <input
                type="text"
                name="username"
                placeholder="Enter your new username"
                required
            >

        </div>

        <div class="form-group">

            <label>New Password</label>

            <input
                type="password"
                name="password"
                placeholder="Enter your new password"
                minlength="8"
                required
            >

        </div>

        <div class="form-group">

            <label>Confirm New Password</label>

            <input
                type="password"
                name="confirm_password"
                placeholder="Confirm your new password"
                minlength="8"
                required
            >

        </div>

        <button type="submit" class="save-btn">
            Save New Credentials
        </button>

    </form>

    <div class="security-note">
        Your default credentials will no longer be usable after this change.
    </div>

</div>

</body>
</html>