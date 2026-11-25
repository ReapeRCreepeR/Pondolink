<?php
declare(strict_types=1);

require_once __DIR__ . '/../paluwagan.php';

date_default_timezone_set('Asia/Manila');

// Make mysqli throw exceptions so failures reach the catch block
// instead of silently returning false.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);


/* ------------------------------------------------------------------ */
/* Page output                                                         */
/* ------------------------------------------------------------------ */

function render_page(string $status, string $message): void
{
    $isSuccess = ($status === 'success');

    $icon  = $isSuccess ? '&#10004;' : '&#9993;';
    $title = $isSuccess ? 'Email Verified' : 'Admin Email Verification';
    $color = $isSuccess ? '#1e8e4f' : '#c0392b';
    $bg    = $isSuccess ? '#e6f6ec' : '#e8edff';
    $iconC = $isSuccess ? '#1e8e4f' : '#3a5fc8';

    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Email Verification - PondoLink</title>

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
            background: linear-gradient(135deg, #3a5fc8, #6a7bff);
            padding: 20px;
        }

        .verification-card {
            background: #ffffff;
            width: 100%;
            max-width: 450px;
            padding: 40px 30px;
            border-radius: 16px;
            text-align: center;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.18);
        }

        .icon {
            width: 75px;
            height: 75px;
            background: {$bg};
            color: {$iconC};
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 35px;
            margin: 0 auto 20px;
        }

        h2 {
            color: #263b70;
            font-size: 24px;
            margin-bottom: 15px;
        }

        #admin-message {
            color: {$color};
            font-size: 15px;
            line-height: 1.7;
            margin-bottom: 25px;
        }

        .return-btn {
            display: inline-block;
            background: linear-gradient(135deg, #3a5fc8, #6a7bff);
            color: #ffffff;
            text-decoration: none;
            padding: 13px 28px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            transition: 0.3s;
        }

        .return-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(58, 95, 200, 0.3);
        }

        .brand {
            margin-top: 25px;
            color: #9aa4bd;
            font-size: 12px;
        }

        @media (max-width: 480px) {
            .verification-card { padding: 30px 22px; }
            h2 { font-size: 21px; }
        }
    </style>
</head>

<body>
    <div class="verification-card">
        <div class="icon">{$icon}</div>
        <h2>{$title}</h2>
        <p id="admin-message">{$safeMessage}</p>
        <a href="../homepage.php" class="return-btn">Return to PondoLink</a>
        <div class="brand">PondoLink</div>
    </div>
</body>
</html>
HTML;
}


/* ------------------------------------------------------------------ */
/* Main logic                                                          */
/* ------------------------------------------------------------------ */

$status = 'error';
$message = 'Something went wrong while verifying your email. Please try again later.';
$conn = null;

try {
    $conn = get_db_connection();

    if (!$conn) {
        throw new RuntimeException('Database connection failed.');
    }

    $conn->set_charset('utf8mb4');

    // 1. Validate the token format (64 hex characters).
    $token = $_GET['token'] ?? '';

    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        $message = 'Invalid verification link.';
        goto finish;
    }

    $tokenHash = hash('sha256', $token);

    $conn->begin_transaction();

    // 2. Find and lock the pending registration.
    $stmt = $conn->prepare(
        'SELECT *
         FROM admin_signup_pending
         WHERE verification_token_hash = ?
           AND verification_expires_at > NOW()
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $pending = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pending) {
        $conn->rollback();
        $message = 'This verification link is invalid, expired, or has already been used.';
        goto finish;
    }

    $pendingId = (int) $pending['id'];

    // 3. Make sure the username/email isn't already registered.
    $check = $conn->prepare(
        "SELECT 1 FROM admin_log
          WHERE adm_usern = ? OR adm_email = ?
         UNION ALL
         SELECT 1 FROM admin_verifications
          WHERE (adm_usern = ? OR adm_email = ?)
            AND verification_status <> 'rejected'
         UNION ALL
         SELECT 1 FROM member_log
          WHERE username = ? OR email = ?
         UNION ALL
         SELECT 1 FROM member_signup_pending
          WHERE username = ? OR email = ?
         LIMIT 1"
    );

    $user  = (string) $pending['adm_usern'];
    $email = (string) $pending['adm_email'];

    $check->bind_param('ssssssss', $user, $email, $user, $email, $user, $email, $user, $email);
    $check->execute();
    $alreadyExists = $check->get_result()->num_rows > 0;
    $check->close();

    if ($alreadyExists) {
        $del = $conn->prepare('DELETE FROM admin_signup_pending WHERE id = ?');
        $del->bind_param('i', $pendingId);
        $del->execute();
        $del->close();

        $conn->commit();

        $message = 'This username or email is already registered. Please contact support if you need assistance.';
        goto finish;
    }

    // 4. Create the admin application for Super Admin review.
    $insert = $conn->prepare(
        "INSERT INTO admin_verifications
            (org_name, org_type, date_est, adm_fname, adm_bday, adm_role,
             adm_email, adm_num, adm_alt, adm_country, adm_province, adm_city,
             adm_brgy, adm_usern, adm_pass, id_type, id_document,
             verification_status)
         VALUES
            (?, ?, NULLIF(?, ''), ?, NULLIF(?, ''), ?,
             ?, ?, ?, ?, ?, ?,
             ?, ?, ?, ?, ?,
             'pending')"
    );

    $insert->bind_param(
        'sssssssssssssssss',
        $pending['org_name'],
        $pending['org_type'],
        $pending['date_est'],
        $pending['adm_fname'],
        $pending['adm_bday'],
        $pending['adm_role'],
        $pending['adm_email'],
        $pending['adm_num'],
        $pending['adm_alt'],
        $pending['adm_country'],
        $pending['adm_province'],
        $pending['adm_city'],
        $pending['adm_brgy'],
        $pending['adm_usern'],
        $pending['adm_pass'],
        $pending['id_type'],
        $pending['id_document']
    );
    $insert->execute();

    $verificationId = (int) $conn->insert_id;
    $insert->close();

    // 5. Save the original terms acceptance against the application ID.
    $terms = $conn->prepare(
        "INSERT INTO terms_acceptance
            (user_type, member_id, admin_id, verification_id,
             terms_version, privacy_version, accepted)
         VALUES ('admin', NULL, NULL, ?, ?, ?, 1)"
    );
    $terms->bind_param(
        'iss',
        $verificationId,
        $pending['terms_version'],
        $pending['privacy_version']
    );
    $terms->execute();
    $terms->close();

    // 6. Remove the temporary registration.
    $del = $conn->prepare('DELETE FROM admin_signup_pending WHERE id = ?');
    $del->bind_param('i', $pendingId);
    $del->execute();
    $del->close();

    // 7. Save everything together.
    $conn->commit();

    $status  = 'success';
    $message = 'Your email has been successfully verified! Your administrator application '
             . 'has been submitted to the Super Admin for review. You can log in once your '
             . 'application is approved.';

} catch (Throwable $e) {
    if ($conn instanceof mysqli) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }
    }

    error_log('Admin email verification error: ' . $e->getMessage());
    // $status / $message already hold the generic error text.
}

finish:

if ($conn instanceof mysqli) {
    $conn->close();
}

render_page($status, $message);