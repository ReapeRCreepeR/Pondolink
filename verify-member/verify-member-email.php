
<?php

require_once __DIR__ . '/../paluwagan.php';

date_default_timezone_set('Asia/Manila');

$conn = get_db_connection();

if (!$conn) {
    exit('Database connection failed.');
}

$conn->set_charset('utf8mb4');

$token = $_GET['token'] ?? '';


function showMessage(string $message): void
{
    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Email Verification - PondoLink</title>

        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: Arial, sans-serif;
                min-height: 100vh;
                display: flex;
                justify-content: center;
                align-items: center;
                padding: 20px;
                background: linear-gradient(
                    135deg,
                    #3a5fc8,
                    #6a7bff
                );
            }

            .verification-card {
                background: #ffffff;
                width: 100%;
                max-width: 450px;
                padding: 40px 30px;
                border-radius: 16px;
                text-align: center;
                box-shadow: 0 10px 35px rgba(0, 0, 0, 0.15);
                animation: fadeIn 0.5s ease;
            }

            .email-icon {
                width: 75px;
                height: 75px;
                background: #e8edff;
                border-radius: 50%;
                display: flex;
                justify-content: center;
                align-items: center;
                margin: 0 auto 25px;
                font-size: 32px;
            }

            h2 {
                color: #263b70;
                font-size: 25px;
                margin-bottom: 15px;
            }

            .message {
                color: #666666;
                font-size: 15px;
                line-height: 1.7;
                margin-bottom: 30px;
            }

            .return-btn {
                display: inline-block;
                width: 100%;
                padding: 14px 20px;
                border-radius: 8px;
                text-decoration: none;
                color: #ffffff;
                font-size: 15px;
                font-weight: bold;
                background: linear-gradient(
                    135deg,
                    #3a5fc8,
                    #6a7bff
                );
                transition: 0.3s ease;
            }

            .return-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 5px 15px rgba(58, 95, 200, 0.3);
            }

            .brand {
                margin-top: 25px;
                color: #999999;
                font-size: 13px;
                font-weight: bold;
                letter-spacing: 1px;
            }

            @keyframes fadeIn {
                from {
                    opacity: 0;
                    transform: translateY(15px);
                }

                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }

            @media (max-width: 480px) {
                .verification-card {
                    padding: 35px 22px;
                }

                h2 {
                    font-size: 22px;
                }
            }
        </style>
    </head>

    <body>

        <div class="verification-card">

            <div class="email-icon">
                &#9993;
            </div>

            <h2>Email Verification</h2>

            <p class="message">'
                . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') .
            '</p>

            <a href="../homepage.php" class="return-btn">
                Return to PondoLink
            </a>

            <div class="brand">
                PONDOLINK
            </div>

        </div>

    </body>
    </html>';
}

if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    showMessage('Invalid verification link.');
    $conn->close();
    exit;
}

$tokenHash = hash('sha256', $token);

try {

    $conn->begin_transaction();

    // Find and lock the pending registration.
    $stmt = $conn->prepare("
        SELECT
            id,
            fullname,
            email,
            mobile,
            username,
            password,
            terms_version,
            privacy_version
        FROM member_signup_pending
        WHERE verification_token_hash = ?
          AND verification_expires_at > NOW()
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();

    $result = $stmt->get_result();
    $pending = $result->fetch_assoc();

    $stmt->close();

    if (!$pending) {
        $conn->rollback();

        showMessage(
            'This verification link is invalid, expired, or has already been used.'
        );

        $conn->close();
        exit;
    }

    $pendingId = (int)$pending['id'];

    // Check again for an existing permanent account.
    $check = $conn->prepare("
        SELECT id
        FROM member_log
        WHERE username = ? OR email = ?
        LIMIT 1
    ");

    $check->bind_param(
        'ss',
        $pending['username'],
        $pending['email']
    );

    $check->execute();

    $existingAccount = $check->get_result()->fetch_assoc();

    $check->close();

    if ($existingAccount) {

        // Remove the pending registration because it can no longer be used.
        $delete = $conn->prepare("
            DELETE FROM member_signup_pending
            WHERE id = ?
        ");

        $delete->bind_param('i', $pendingId);
        $delete->execute();
        $delete->close();

        $conn->commit();

        showMessage(
            'This username or email is already registered. Please contact support if you need assistance.'
        );

        $conn->close();
        exit;
    }

    // Create the permanent member account after successful activation.
    $insert = $conn->prepare("
        INSERT INTO member_log
        (
            fullname,
            email,
            mobile,
            username,
            password,
            email_verified_at
        )
        VALUES (?, ?, ?, ?, ?, NOW())
    ");

    $insert->bind_param(
        'sssss',
        $pending['fullname'],
        $pending['email'],
        $pending['mobile'],
        $pending['username'],
        $pending['password']
    );

    $insert->execute();

    $memberId = (int)$conn->insert_id;

    $insert->close();

    // Record the member's original terms acceptance.
    $terms = $conn->prepare("
        INSERT INTO terms_acceptance
        (
            user_type,
            member_id,
            admin_id,
            verification_id,
            terms_version,
            privacy_version,
            accepted
        )
        VALUES ('member', ?, NULL, NULL, ?, ?, 1)
    ");

    $terms->bind_param(
        'iss',
        $memberId,
        $pending['terms_version'],
        $pending['privacy_version']
    );

    $terms->execute();
    $terms->close();

    // Remove the temporary registration.
    $delete = $conn->prepare("
        DELETE FROM member_signup_pending
        WHERE id = ?
    ");

    $delete->bind_param('i', $pendingId);
    $delete->execute();
    $delete->close();

    // Save all changes together.
    $conn->commit();

    showMessage(
        'Your email has been successfully verified! Your PondoLink member account is now active. You can log in.'
    );

} catch (Throwable $e) {

    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }

    error_log('Member email verification error: ' . $e->getMessage());

    showMessage(
        'Something went wrong while activating your account. Please try again later.'
    );
}

$conn->close();
