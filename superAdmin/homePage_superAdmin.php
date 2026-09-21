
<?php

session_start();

$login_error = $_SESSION['login_error'] ?? null;

unset($_SESSION['login_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Login | Online Paluwagan</title>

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

        .login-container {
            width: 400px;
            background: #ffffff;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            height: 485px;
        }

        .logo {
            text-align: center;
            margin-bottom: 10px;
        }

        .logo h1 {
            color: #1677ff;
            font-size: 28px;
            margin-bottom: 5px;
        }

        .logo p {
            color: #777;
            font-size: 14px;
        }

        .login-title {
            text-align: center;
            margin: 30px 0 25px;
        }

        .login-title h2 {
            color: #222;
            font-size: 23px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #333;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #d5d5d5;
            border-radius: 8px;
            outline: none;
            font-size: 15px;
            transition: 0.2s;
        }

        .form-group input:focus {
            border-color: #1677ff;
            box-shadow: 0 0 0 3px rgba(22, 119, 255, 0.1);
        }

        .login-btn {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: #1677ff;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .login-btn:hover {
            background: #095dcc;
        }

        .forgot-password {
            text-align: center;
            margin-top: 18px;
        }

        .forgot-password a {
            color: #1677ff;
            text-decoration: none;
            font-size: 14px;
        }

        .forgot-password a:hover {
            text-decoration: underline;
        }

        .security-note {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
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
<?php if ($login_error): ?>

    <div class="error-popup" id="errorPopup">

        <div class="error-icon">!</div>

        <div>
            <strong>Login Failed</strong>
            <p><?= htmlspecialchars($login_error) ?></p>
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
    <div class="login-container">

        <div class="logo">
            <h1>Online Paluwagan</h1>
            <p>Platform Management System</p>
        </div>

        <div class="login-title">
            <h2>Super Admin Login</h2>
        </div>

        <form action="superadmin_auth.php" method="POST">

            <div class="form-group">
                <label for="username">Username or Email</label>
                <input 
                    type="text" 
                    id="username" 
                    name="username" 
                    placeholder="Enter your username or email"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    placeholder="Enter your password"
                    required
                >
            </div>

            <button type="submit" class="login-btn">
                Login
            </button>

        </form>

        <div class="forgot-password">
            <a href="#">Forgot Password?</a>
        </div>

        <div class="security-note">
            Authorized personnel only.
        </div>

    </div>

</body>
</html>