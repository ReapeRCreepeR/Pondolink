<?php

require_once __DIR__ . '/paluwagan.php';
require_once __DIR__ . '/includes/rate_limit.php';
require_once __DIR__ . '/includes/redirect_helper.php';
require_once __DIR__ . '/includes/mail-config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = '';
$admin_login_error = '';
$member_login_error = '';
$admin_login_wait = 0;
$member_login_wait = 0;

$terms_version = '1.0';
$privacy_version = '1.0';

function connectDatabase(): mysqli|false
{
    try {
        $conn = new mysqli('localhost', 'root', '', 'paluwagan');
        $conn->set_charset('utf8mb4');
        return $conn;
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection error: ' . $e->getMessage());
        return false;
    }
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function validCsrfToken(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function saveTermsAcceptance(
    mysqli $conn,
    string $userType,
    ?int $memberId,
    ?int $adminId,
    ?int $verificationId,
    string $termsVersion,
    string $privacyVersion
): void {
    $stmt = $conn->prepare(
        "INSERT INTO terms_acceptance
            (user_type, member_id, admin_id, verification_id,
             terms_version, privacy_version, accepted)
         VALUES (?, ?, ?, ?, ?, ?, 1)"
    );

    $stmt->bind_param(
        'siiiss',
        $userType,
        $memberId,
        $adminId,
        $verificationId,
        $termsVersion,
        $privacyVersion
    );

    $stmt->execute();
    $stmt->close();
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| FORM PROCESSING
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? '';

    if (!validCsrfToken()) {
        $error = 'Your session expired or the form was invalid. Please refresh and try again.';

} elseif ($formType === 'admin_signup') {

    $org_name = trim($_POST['org_name'] ?? '');
    $org_type = trim($_POST['org_type'] ?? '');
    $date_est = trim($_POST['date_est'] ?? '');
    $adm_fname = trim($_POST['adm_fname'] ?? '');
    $adm_bday = trim($_POST['adm_bday'] ?? '');
    $adm_role = trim($_POST['adm_role'] ?? '');
    $adm_email = trim($_POST['adm_email'] ?? '');
    $adm_num = trim($_POST['adm_num'] ?? '');
    $adm_alt = trim($_POST['adm_alt'] ?? '');
    $adm_country = trim($_POST['adm_country'] ?? '');
    $adm_province = trim($_POST['adm_province'] ?? '');
    $adm_city = trim($_POST['adm_city'] ?? '');
    $adm_brgy = trim($_POST['adm_brgy'] ?? '');
    $adm_usern = trim($_POST['adm_usern'] ?? '');
    $adm_pass = $_POST['adm_pass'] ?? '';
    $confirm_pass = $_POST['confirm_pass'] ?? '';
    $id_type = trim($_POST['id_type'] ?? '');

    $acceptedTerms = ($_POST['accept_terms'] ?? '') === '1';
    $termsRead = ($_POST['terms_read'] ?? '') === '1';
    $privacyRead = ($_POST['privacy_read'] ?? '') === '1';

    $id_document = $_FILES['id_document'] ?? null;

    if (
        $org_name === '' || $org_type === '' || $adm_fname === '' ||
        $adm_email === '' || $adm_usern === '' || $adm_pass === '' ||
        $confirm_pass === '' || $id_type === ''
    ) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($adm_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!$acceptedTerms || !$termsRead || !$privacyRead) {
        $error = 'Please read both policies and accept the agreement before registering.';
    } elseif ($adm_pass !== $confirm_pass) {
        $error = 'Passwords do not match.';
    } elseif (strlen($adm_pass) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif (!$id_document || $id_document['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please upload a valid government-issued ID.';
    } elseif ($id_document['size'] > 5 * 1024 * 1024) {
        $error = 'The ID image must not exceed 5 MB.';
    } elseif (!is_uploaded_file($id_document['tmp_name'])) {
        $error = 'The uploaded ID file is invalid.';
    } else {

        $conn = connectDatabase();

        if (!$conn) {
            $error = 'Database connection failed. Please try again.';
        } else {

            $uploadedPath = null;
            $pendingId = null;

            try {

                // Remove expired pending registrations.
                $expired = $conn->query(
                    "SELECT id_document
                     FROM admin_signup_pending
                     WHERE verification_expires_at < NOW()"
                );

                $expiredFiles = [];

                while ($row = $expired->fetch_assoc()) {
                    $expiredFiles[] = $row['id_document'];
                }

                $expired->free();

                $conn->query(
                    "DELETE FROM admin_signup_pending
                     WHERE verification_expires_at < NOW()"
                );

                // Remove expired ID uploads.
                foreach ($expiredFiles as $oldFile) {
                    if (
                        strpos($oldFile, 'uploads/admin_ids/') === 0 &&
                        basename($oldFile) === substr($oldFile, strlen('uploads/admin_ids/'))
                    ) {
                        $oldPath = __DIR__ . '/' . $oldFile;

                        if (is_file($oldPath)) {
                            unlink($oldPath);
                        }
                    }
                }

                // Check usernames and emails across both account types.
                $check = $conn->prepare(
                    "SELECT 1 FROM admin_log
                     WHERE adm_usern = ? OR adm_email = ?

                     UNION ALL

                     SELECT 1 FROM admin_verifications
                     WHERE (adm_usern = ? OR adm_email = ?)
                       AND verification_status <> 'rejected'

                     UNION ALL

                     SELECT 1 FROM admin_signup_pending
                     WHERE adm_usern = ? OR adm_email = ?

                     UNION ALL

                     SELECT 1 FROM member_log
                     WHERE username = ? OR email = ?

                     UNION ALL

                     SELECT 1 FROM member_signup_pending
                     WHERE username = ? OR email = ?

                     LIMIT 1"
                );

                $check->bind_param(
                    'ssssssssss',
                    $adm_usern,
                    $adm_email,
                    $adm_usern,
                    $adm_email,
                    $adm_usern,
                    $adm_email,
                    $adm_usern,
                    $adm_email,
                    $adm_usern,
                    $adm_email
                );

                $check->execute();

                $exists = $check->get_result()->num_rows > 0;

                $check->close();

                if ($exists) {

                    $error = 'That username or email is already registered or awaiting verification or approval.';

                } else {

                    // Validate the actual uploaded file type.
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($id_document['tmp_name']);

                    $allowedMime = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png'
                    ];

                    if (!isset($allowedMime[$mime])) {

                        $error = 'Only genuine JPG, JPEG, and PNG image files are allowed.';

                    } else {

                        $uploadDir = __DIR__ . '/uploads/admin_ids/';

                        if (
                            !is_dir($uploadDir) &&
                            !mkdir($uploadDir, 0755, true)
                        ) {
                            throw new RuntimeException(
                                'Could not create the ID upload folder.'
                            );
                        }

                        $fileName = 'pending_' .
                            bin2hex(random_bytes(16)) .
                            '.' . $allowedMime[$mime];

                        $uploadedPath = 'uploads/admin_ids/' . $fileName;

                        $fullPath = __DIR__ . '/' . $uploadedPath;

                        if (!move_uploaded_file(
                            $id_document['tmp_name'],
                            $fullPath
                        )) {
                            throw new RuntimeException(
                                'The ID image could not be uploaded.'
                            );
                        }

                        $hashedPass = password_hash(
                            $adm_pass,
                            PASSWORD_DEFAULT
                        );

                        // Generate secure email verification token.
                        $verificationToken = bin2hex(random_bytes(32));

                        $verificationTokenHash = hash(
                            'sha256',
                            $verificationToken
                        );

                        $verificationExpires = date(
                            'Y-m-d H:i:s',
                            time() + 1800
                        );

                        // Store admin information temporarily.
                        $conn->begin_transaction();

                        $insert = $conn->prepare(
                            "INSERT INTO admin_signup_pending
                            (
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
                                adm_pass,
                                id_type,
                                id_document,
                                verification_token_hash,
                                verification_expires_at,
                                terms_version,
                                privacy_version
                            )
                            VALUES (
                                ?, ?,
                                NULLIF(?, ''),
                                ?,
                                NULLIF(?, ''),
                                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                            )"
                        );

                        $insert->bind_param(
                            'sssssssssssssssssssss',
                            $org_name,
                            $org_type,
                            $date_est,
                            $adm_fname,
                            $adm_bday,
                            $adm_role,
                            $adm_email,
                            $adm_num,
                            $adm_alt,
                            $adm_country,
                            $adm_province,
                            $adm_city,
                            $adm_brgy,
                            $adm_usern,
                            $hashedPass,
                            $id_type,
                            $uploadedPath,
                            $verificationTokenHash,
                            $verificationExpires,
                            $terms_version,
                            $privacy_version
                        );

                        $insert->execute();

                        $pendingId = (int)$conn->insert_id;

                        $insert->close();

                        $conn->commit();

                        // Build admin activation URL.
                        $protocol = (
                            !empty($_SERVER['HTTPS']) &&
                            $_SERVER['HTTPS'] !== 'off'
                        ) ? 'https://' : 'http://';

                        $baseUrl = $protocol .
                            $_SERVER['HTTP_HOST'] .
                            rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

                        $activationLink = $baseUrl .
                            '/verify-admin/verify-admin-email.php?token=' .
                            urlencode($verificationToken);

                        // Send activation email.
                        try {

                            $mail = createPondoLinkMailer();

                            $safeName = htmlspecialchars(
                                $adm_fname,
                                ENT_QUOTES,
                                'UTF-8'
                            );

                            $safeLink = htmlspecialchars(
                                $activationLink,
                                ENT_QUOTES,
                                'UTF-8'
                            );

                            $mail->addAddress($adm_email, $adm_fname);
                            $mail->isHTML(true);

                            $mail->Subject =
                                'Activate Your PondoLink Admin Application';

                            $mail->Body = "
                                <h2>Welcome to PondoLink!</h2>

                                <p>Hello {$safeName},</p>

                                <p>
                                    Thank you for registering as a
                                    PondoLink administrator.
                                </p>

                                <p>
                                    Before your application can be reviewed
                                    by our Super Admin, please verify your
                                    email address.
                                </p>

                                    <p>
                                        <a href='{$safeLink}'
                                        style='display:inline-block;
                                        padding:12px 20px;
                                        background-color:#2563eb;
                                        color:#ffffff;
                                        text-decoration:none;
                                        border-radius:6px;'>
                                        Activate My Email
                                        </a>
                                    </p>

                                <p>
                                    This activation link expires in 30 minutes.
                                </p>

                                <p>
                                    Email activation does not mean your
                                    administrator application has been approved.
                                </p>

                                <p>
                                    Thank you,<br>
                                    PondoLink Team
                                </p>
                            ";

                            $mail->AltBody =
                                "Hello {$adm_fname},\n\n" .
                                "Verify your PondoLink admin application using:\n" .
                                $activationLink .
                                "\n\nThis link expires in 30 minutes.\n\n" .
                                "Your application will be reviewed after email verification.";

                            $mail->send();

                            $conn->close();

                            header(
                                'Location: homepage.php?signup=activation_sent'
                            );
                            exit;

                        } catch (Throwable $mailError) {

                            error_log(
                                'Admin activation email error: ' .
                                $mailError->getMessage()
                            );

                            // Delete temporary registration if email fails.
                            $delete = $conn->prepare(
                                "DELETE FROM admin_signup_pending
                                 WHERE id = ?"
                            );

                            $delete->bind_param('i', $pendingId);
                            $delete->execute();
                            $delete->close();

                            if ($uploadedPath !== null) {
                                $failedPath = __DIR__ . '/' . $uploadedPath;

                                if (is_file($failedPath)) {
                                    unlink($failedPath);
                                }
                            }

                            $uploadedPath = null;

                            $error = 'We could not send your activation email. Please try registering again.';
                        }
                    }
                }

            } catch (Throwable $e) {

                try {
                    $conn->rollback();
                } catch (Throwable $ignored) {
                }

                if ($uploadedPath !== null) {
                    $failedPath = __DIR__ . '/' . $uploadedPath;

                    if (is_file($failedPath)) {
                        unlink($failedPath);
                    }
                }

                error_log(
                    'Admin signup error: ' . $e->getMessage()
                );

                if ($error === '') {
                    $error = 'Admin registration could not be completed. Please try again.';
                }
            }

            $conn->close();
        }
    }
} elseif ($formType === 'member_signup') {

    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $acceptedTerms = ($_POST['accept_terms'] ?? '') === '1';
    $termsRead = ($_POST['terms_read'] ?? '') === '1';
    $privacyRead = ($_POST['privacy_read'] ?? '') === '1';

 if (
    $fullname === '' || $email === '' || $username === '' ||
    $mobile === '' || $password === '' || $confirm === ''
) {
    $error = 'Please fill in all required fields.';

} elseif (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !preg_match('/^[a-z0-9._%+-]+@gmail\.com$/i', $email)
) {
    $error = 'Please enter a valid Gmail address (@gmail.com only).';

} elseif (!$acceptedTerms || !$termsRead || !$privacyRead) {
    $error = 'Please read both policies and accept the agreement before registering.';

} elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';

} elseif (strlen($password) < 6) {
    $error = 'Password must be at least 6 characters long.';

} else {

        $conn = connectDatabase();

        if (!$conn) {
            $error = 'Database connection failed. Please try again.';
        } else {

            try {

                // Remove expired pending registrations.
                $cleanup = $conn->prepare(
                    "DELETE FROM member_signup_pending
                     WHERE verification_expires_at < NOW()"
                );
                $cleanup->execute();
                $cleanup->close();

                // Check existing permanent accounts.
                $check = $conn->prepare(
                    "SELECT username, email
                     FROM member_log
                     WHERE username = ? OR email = ?"
                );

                $check->bind_param('ss', $username, $email);
                $check->execute();
                $result = $check->get_result();

                $usernameExists = false;
                $emailExists = false;

                while ($row = $result->fetch_assoc()) {
                    if (strcasecmp($row['username'], $username) === 0) {
                        $usernameExists = true;
                    }

                    if (strcasecmp($row['email'], $email) === 0) {
                        $emailExists = true;
                    }
                }

                $check->close();

                // Check pending registrations.
                $pendingCheck = $conn->prepare(
                    "SELECT username, email
                     FROM member_signup_pending
                     WHERE username = ? OR email = ?"
                );

                $pendingCheck->bind_param('ss', $username, $email);
                $pendingCheck->execute();
                $pendingResult = $pendingCheck->get_result();

                $pendingExists = false;

                while ($row = $pendingResult->fetch_assoc()) {
                    if (
                        strcasecmp($row['username'], $username) === 0 ||
                        strcasecmp($row['email'], $email) === 0
                    ) {
                        $pendingExists = true;
                    }
                }

                $pendingCheck->close();

                if ($usernameExists && $emailExists) {
                    $error = 'Both username and email are already registered.';
                } elseif ($usernameExists) {
                    $error = 'Username already exists. Please choose another.';
                } elseif ($emailExists) {
                    $error = 'Email already exists. Please use another email.';
                } elseif ($pendingExists) {
                    $error = 'A registration using this username or email is already awaiting activation. Please check your email.';
                } else {

                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    // Generate a secure email verification token.
                    $verificationToken = bin2hex(random_bytes(32));
                    $verificationTokenHash = hash('sha256', $verificationToken);
                    $verificationExpires = date(
                        'Y-m-d H:i:s',
                        time() + 1800
                    );

                    // Store registration temporarily.
                    $insert = $conn->prepare(
                        "INSERT INTO member_signup_pending
                        (
                            fullname,
                            email,
                            mobile,
                            username,
                            password,
                            verification_token_hash,
                            verification_expires_at,
                            terms_version,
                            privacy_version
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );

                    $insert->bind_param(
                        'sssssssss',
                        $fullname,
                        $email,
                        $mobile,
                        $username,
                        $hashedPassword,
                        $verificationTokenHash,
                        $verificationExpires,
                        $terms_version,
                        $privacy_version
                    );

                    $insert->execute();
                    $pendingId = (int)$conn->insert_id;
                    $insert->close();

                    // Commit the pending registration.
                    $conn->commit();

                    // Build the activation link.
                    $protocol = (
                        !empty($_SERVER['HTTPS']) &&
                        $_SERVER['HTTPS'] !== 'off'
                    ) ? 'https://' : 'http://';

                    $baseUrl = $protocol .
                        $_SERVER['HTTP_HOST'] .
                        rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

                    $activationLink = $baseUrl .
                        '/verify-member/verify-member-email.php?token=' .
                        urlencode($verificationToken);

                    // Send activation email.
                    try {

                        $mail = createPondoLinkMailer();

                        $safeName = htmlspecialchars(
                            $fullname,
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $safeLink = htmlspecialchars(
                            $activationLink,
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $mail->addAddress($email, $fullname);
                        $mail->isHTML(true);
                        $mail->Subject = 'Activate Your PondoLink Account';

                        $mail->Body = "
                            <h2>Welcome to PondoLink!</h2>
                            <p>Hello {$safeName},</p>
                            <p>Thank you for registering.</p>
                            <p>Please activate your account by clicking the button below:</p>
                            <p>
                                <a href='{$safeLink}'
                                   style='display:inline-block;padding:12px 20px;
                                   background-color:#2563eb;color:#ffffff;
                                   text-decoration:none;border-radius:6px;'>
                                   Activate My Account
                                </a>
                            </p>
                            <p>This activation link expires in 30 minutes.</p>
                            <p>If you did not register, you can ignore this email.</p>
                            <p>Thank you,<br>PondoLink Team</p>
                        ";

                        $mail->AltBody =
                            "Hello {$fullname},\n\n" .
                            "Activate your PondoLink account using this link:\n" .
                            $activationLink .
                            "\n\nThis link expires in 30 minutes.";

                        $mail->send();

                        $conn->close();

                        header('Location: homepage.php?signup=activation_sent');
                        exit;

                    } catch (Throwable $mailError) {

                        error_log(
                            'Member activation email error: ' .
                            $mailError->getMessage()
                        );

                        // Remove pending registration if email fails.
                        $delete = $conn->prepare(
                            "DELETE FROM member_signup_pending WHERE id = ?"
                        );

                        $delete->bind_param('i', $pendingId);
                        $delete->execute();
                        $delete->close();

                        $error = 'We could not send your activation email. Please try registering again.';
                    }
                }

            } catch (Throwable $e) {

                try {
                    $conn->rollback();
                } catch (Throwable $ignored) {
                }

                error_log('Member signup error: ' . $e->getMessage());

                if ($error === '') {
                    $error = 'Registration failed. Please try again.';
                }
            }

            $conn->close();
        }
    }
} elseif ($formType === 'admin_login') {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $admin_login_error = 'Please enter username and password.';
        } else {
            $conn = connectDatabase();

            if (!$conn) {
                $admin_login_error = 'Database connection failed.';
            } else {
                try {
                    $remaining = getLoginBlockRemainingSeconds($conn, 'admin', $username);

                    if ($remaining > 0) {
                        $admin_login_error = 'Too many failed attempts.';
                        $admin_login_wait = $remaining;
                    } else {
                        $stmt = $conn->prepare(
                            "SELECT id, adm_pass, adm_fname, adm_usern
                             FROM admin_log WHERE adm_usern = ?"
                        );

                        $stmt->bind_param('s', $username);
                        $stmt->execute();
                        $result = $stmt->get_result();

                        if ($result->num_rows === 1) {
                            $admin = $result->fetch_assoc();

                            if (password_verify($password, $admin['adm_pass'])) {
                                clearFailedLogins($conn, 'admin', $username);
                                session_regenerate_id(true);

                                $_SESSION['admin_id'] = $admin['id'];
                                $_SESSION['admin_username'] = $admin['adm_usern'];
                                $_SESSION['admin_fullname'] = $admin['adm_fname'];

                                $stmt->close();
                                $conn->close();

                                header('Location: admin/dashboard_adm.php');
                                exit;
                            }
                        }

                        recordFailedLogin($conn, 'admin', $username);
                        $admin_login_error = 'Invalid username or password.';
                        $stmt->close();
                    }
                } catch (Throwable $e) {
                    error_log('Admin login error: ' . $e->getMessage());
                    $admin_login_error = 'Login temporarily unavailable.';
                }

                $conn->close();
            }
        }
    }  elseif ($formType === 'member_login') {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $member_login_error = 'Please enter username and password.';
        } else {
            $conn = connectDatabase();

            if (!$conn) {
                $member_login_error = 'Database connection failed.';
            } else {
                try {
                    $remaining = getLoginBlockRemainingSeconds($conn, 'member', $username);

                    if ($remaining > 0) {
                        $member_login_error = 'Too many failed attempts.';
                        $member_login_wait = $remaining;
                    } else {
                        $stmt = $conn->prepare(
                            "SELECT id, password, username
                             FROM member_log WHERE username = ?"
                        );

                        $stmt->bind_param('s', $username);
                        $stmt->execute();
                        $result = $stmt->get_result();

                        if ($result->num_rows === 1) {
                            $member = $result->fetch_assoc();

                            if (password_verify($password, $member['password'])) {
                                clearFailedLogins($conn, 'member', $username);
                                session_regenerate_id(true);

                                $_SESSION['member_id'] = $member['id'];
                                $_SESSION['member_username'] = $member['username'];

                                $stmt->close();
                                $conn->close();

                                header('Location: member/dashboard_mem.php');
                                exit;
                            }
                        }

                        recordFailedLogin($conn, 'member', $username);
                        $member_login_error = 'Invalid username or password.';
                        $stmt->close();
                    }
                } catch (Throwable $e) {
                    error_log('Member login error: ' . $e->getMessage());
                    $member_login_error = 'Login temporarily unavailable.';
                }

                $conn->close();
            }
        }
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['form_type'] ?? '') === 'admin_signup') {

    $email = strtolower(trim($_POST['adm_email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !preg_match('/^[a-z0-9._%+\-]+@gmail\.com$/', $email)) {
        $error = 'Only valid @gmail.com addresses are allowed.';
    } else {
        // email OK: continue with your signup logic
    }
}

// your other logic (login errors etc.) goes here, inside PHP tags
$loginError = $admin_login_error ?: $member_login_error;
$loginWait  = $admin_login_error ? $admin_login_wait : $member_login_wait;

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="homepage.css">
<title>PondoLink Login</title>

<style>
/* POLICY CONSENT */

.terms-consent {
    margin: 15px 0;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.terms-consent p {
    margin: 0 0 8px;
}

.policy-link {
    display: block;
    border: none;
    background: none;
    color: #176b45;
    padding: 7px 0;
    cursor: pointer;
    font-size: 14px;
    text-decoration: underline;
}

.policy-link:hover {
    color: #0d442b;
}

.policy-status {
    display: block;
    font-size: 12px;
    color: #b45609;
    margin-bottom: 8px;
}

.policy-status.completed {
    color: #16803c;
    font-weight: bold;
}

.terms-consent .agreement-label {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: 12px;
}

.terms-consent input[type="checkbox"]:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

/* POLICY MODAL */

.policy-modal {
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: rgba(0, 0, 0, 0.65);
    display: none;
    justify-content: center;
    align-items: center;
    padding: 15px;
}

.policy-modal-content {
    width: 100%;
    max-width: 750px;
    max-height: 85vh;
    background: #fff;
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    color: #333;
}

.policy-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 15px 20px;
    border-bottom: 1px solid #ddd;
}

.policy-modal-header h2 {
    margin: 0;
    color: #174c35;
}

.policy-modal-header button {
    background: none;
    border: none;
    font-size: 28px;
    color: #555;
    cursor: pointer;
    display: contents;
}


.policy-scroll-area {
    padding: 20px;
    overflow-y: auto;
    flex: 1;
    min-height: 150px;
    overscroll-behavior: contain;
}

.policy-scroll-area h1,
.policy-scroll-area h2 {
    color: #174c35;
}

.policy-modal-footer {
    padding: 15px 20px;
    border-top: 1px solid #ddd;
    text-align: center;
}

.policy-modal-footer p {
    font-size: 13px;
    color: #777;
    margin: 0 0 10px;
}

.policy-modal-footer button {
    padding: 10px 22px;
    border: none;
    border-radius: 6px;
    background: #174c35;
    color: white;
    cursor: pointer;
}

.policy-modal-footer button:disabled {
    background: #999;
    cursor: not-allowed;
}

@media (max-width: 600px) {
    .policy-modal-content {
        max-height: 90vh;
    }

    .policy-scroll-area {
        padding: 15px;
    }
}
</style>
</head>

<body>

<div id="errorBox" class="error-box" role="alert">
</div>

<div id="policyMessageBox" class="policy-message-box" role="status"></div>
<div class="container">
<div class="card" id="card">

    <section class="side" id="welcomeSide">
        <div class="pondo"></div>
        <div class="welcome"><h1>Welcome to PondoLink</h1></div>

        <?php if ($error !== ''): ?>
            <div class="error-message"><?= e($error) ?></div>
        <?php endif; ?>
        <button type="button" onclick="showAdmin()">Admin</button>
        <button type="button" onclick="showMember()">Member</button>
        <h5>New to PondoLink? <span class="new_account" onclick="showCreate()">Create an Account</span></h5>
    </section>

    <section class="side back" id="loginSideAdmin" style="display:none;">
        <div class="text">
            <h2>Admin Login</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="form_type" value="admin_login">
                <input type="text" name="username" placeholder="Username" autocomplete="username" required>
                <input type="password" name="password" placeholder="Password" autocomplete="current-password" required>
                <div class="login-btn">
                <button type="submit" >Login</button>
                </div>
                <a href="forgot-password.php?type=admin" class="forgot-password">Forgot Password?</a>
            </form>
            <div class="link" onclick="goBack()">← Back</div>
        </div>
    </section>

    <section class="side back" id="loginSideMember" style="display:none;">
        <div class="text">
            <h2>Member Login</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="form_type" value="member_login">
                <input type="text" name="username" placeholder="Username" autocomplete="username" required>
                <input type="password" name="password" placeholder="Password" autocomplete="current-password" required>
                                <div class="login-btn">

                <button type="submit">Login</button>
                                </div>
                <a href="forgot-password.php?type=member" class="forgot-password">Forgot Password?</a>
            </form>
            <div class="link" onclick="goBack()">← Back</div>
        </div>
    </section>

    <section class="side back" id="loginSideCreate" style="display:none;">
        <div class="link" onclick="goBack()">← Back</div>
        <h2>Create Account</h2>

        <div class="options">
            <label><input type="radio" name="mode" value="admin" onchange="showForm('admin')"> Admin</label>
            <label><input type="radio" name="mode" value="member" onchange="showForm('member')"> Member</label>
        </div>

        <div class="form-scroll">

            <form id="adminForm" class="adminForm" method="POST"
                enctype="multipart/form-data"
                onsubmit="return validateAdminForm()"
                style="display:none;">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="form_type" value="admin_signup">
                <input type="hidden" name="terms_read" id="admin_terms_read" value="0">
                <input type="hidden" name="privacy_read" id="admin_privacy_read" value="0">

                <?php if ($error): ?>
    <p style="color:red;"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
                <h2>Admin Signup</h2>

                <div class="section-title">Organization Information</div>
                <input placeholder="Organization Name *" id="org_name" name="org_name" required>

                <div class="form-row">
                    <div class="form-group">
                        <label for="org_type">Organization Type *</label>
                        <select id="org_type" name="org_type" required>
                            <option value="">Select Type</option>
                            <option value="NGO">NGO</option>
                            <option value="Cooperative">Cooperative</option>
                            <option value="Government">Government</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="date_est">Date Established</label>
                        <input type="date" id="date_est" name="date_est">
                    </div>
                </div>

                <label for="id_type">Government-Issued ID Type *</label>
                <select name="id_type" id="id_type" required>
                    <option value="">-- Select ID Type --</option>
                    <option value="Philippine Passport">Philippine Passport</option>
                    <option value="Driver's License">Driver's License</option>
                    <option value="National ID">National ID</option>
                    <option value="UMID">UMID</option>
                    <option value="Postal ID">Postal ID</option>
                    <option value="PRC ID">PRC ID</option>
                    <option value="PhilHealth ID">PhilHealth ID</option>
                </select>

                <label for="id_document">Upload your ID (JPG/PNG, maximum 5 MB) *</label>
                <input type="file" name="id_document" id="id_document"
                    accept=".jpg,.jpeg,.png,image/jpeg,image/png" required>

                <div class="section-title">Administrator Information</div>
                <input placeholder="Full Name *" id="adm_fname" name="adm_fname" required>

                <label for="adm_bday">Birthdate</label>
                <input type="date" id="adm_bday" name="adm_bday">

                <label for="adm_role">Role</label>
                <input type="text" id="adm_role" name="adm_role" value="Founder / Admin" readonly>

                <div class="section-title">Contact Information</div>
   <input
    placeholder="Email (@gmail.com only) *"
    type="email"
    id="adm_email"
    name="adm_email"
    required
    pattern="[A-Za-z0-9._%+\-]+@gmail\.com"
    title="Please use a valid @gmail.com address"
    autocomplete="email"
>
<span class="status" id="email-status"></span>

                <div class="section-title">Address</div>
                <input placeholder="Country" type="text" id="adm_country" name="adm_country" value="Philippines">
                <input placeholder="Province" type="text" id="adm_province" name="adm_province">
                <input placeholder="City" type="text" id="adm_city" name="adm_city">
                <input placeholder="Barangay" type="text" id="adm_brgy" name="adm_brgy">

                <div class="section-title">Account Credentials</div>
                <input placeholder="Username *" type="text" id="adm_usern" name="adm_usern" required>
                <span class="status" id="username-status"></span>
                <input placeholder="Password *" type="password" id="adm_pass" name="adm_pass" required minlength="6">
                <input placeholder="Confirm Password *" type="password" id="confirm_pass" name="confirm_pass" required minlength="6">
                <span class="password-match-indicator" id="password-indicator"></span>

                <div class="terms-consent">
                    <p>Please read both documents before agreeing:</p>

                    <button type="button" class="policy-link" onclick="openPolicy('terms')">
                        Read Terms and Conditions
                    </button>
                    <span id="admin_terms_status" class="policy-status">Not completed</span>

                    <button type="button" class="policy-link" onclick="openPolicy('privacy')">
                        Read Privacy Policy
                    </button>
                    <span id="admin_privacy_status" class="policy-status">Not completed</span>

                    <label class="agreement-label" for="admin_accept_terms">
                        <input type="checkbox" id="admin_accept_terms"
                            name="accept_terms" value="1" disabled required>
                        <span>I have read and agree to the Terms and Conditions and Privacy Policy.</span>
                    </label>
                </div>

                <button type="submit">Create Account</button>
            </form>

            <form id="memberForm" class="memberForm" method="POST"
                onsubmit="return validateMemberForm()"
                style="display:none;">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="form_type" value="member_signup">
                <input type="hidden" name="terms_read" id="member_terms_read" value="0">
                <input type="hidden" name="privacy_read" id="member_privacy_read" value="0">

                <h2>Member Signup</h2>

                <input type="text" name="fullname" placeholder="Full Name *" required>
                <input type="email" id="mem_email" name="email" placeholder="Email *" required>
                <span class="status" id="mem_email_status"></span>
                <input type="text" name="mobile" placeholder="Mobile Number *" required>
                <input type="text" id="mem_username" name="username" placeholder="Username *" required>
                <span class="status" id="mem_username_status"></span>
                <input id="mem_pass" type="password" name="password" placeholder="Password *" required minlength="6">
                <input id="mem_confirm_pass" type="password" name="confirm_password" placeholder="Confirm Password *" required minlength="6">
                <span id="mem_password-indicator" class="password-match-indicator"></span>

                <div class="terms-consent">
                    <p>Please read both documents before agreeing:</p>

                    <button type="button" class="policy-link" onclick="openPolicy('terms')">
                        Read Terms and Conditions
                    </button>
                    <span id="member_terms_status" class="policy-status">Not completed</span>

                    <button type="button" class="policy-link" onclick="openPolicy('privacy')">
                        Read Privacy Policy
                    </button>
                    <span id="member_privacy_status" class="policy-status">Not completed</span>

                    <label class="agreement-label" for="member_accept_terms">
                        <input type="checkbox" id="member_accept_terms"
                            name="accept_terms" value="1" disabled required>
                        <span>I have read and agree to the Terms and Conditions and Privacy Policy.</span>
                    </label>
                </div>

                <button type="submit">Create Account</button>
            </form>

        </div>
    </section>

</div>
</div>

<!-- SHARED POLICY MODAL -->
<div id="policyModal" class="policy-modal" style="display:none;">
    <div class="policy-modal-content" role="dialog" aria-modal="true" aria-labelledby="policyModalTitle">

        <div class="policy-modal-header">
            <h2 id="policyModalTitle">Policy Document</h2>
            <button type="button" aria-label="Close policy" onclick="closePolicy()">×</button>
        </div>

        <div id="policyScrollArea" class="policy-scroll-area">
            <div id="policyContent">Loading document...</div>
        </div>

        <div class="policy-modal-footer">
            <p id="policyScrollMessage">Please scroll to the bottom to continue.</p>
            <button type="button" id="completePolicyButton" disabled onclick="completePolicy()">
                Complete Reading
            </button>
        </div>

    </div>
</div>

<script>
/*
|--------------------------------------------------------------------------
| GENERAL UI FUNCTIONS
|--------------------------------------------------------------------------
*/

function showError(message) {
    const box = document.getElementById('errorBox');
    if (!box) return;

    box.textContent = message;
    box.style.display = 'block';

    window.setTimeout(() => {
        box.style.display = 'none';
    }, 4000);
}
function showPolicyMessage(message) {
    const box = document.getElementById('policyMessageBox');
    if (!box) return;

    box.textContent = message;
    box.style.display = 'block';

    window.setTimeout(() => {
        box.style.display = 'none';
    }, 4000);
}
function showErrorWithCountdown(message, seconds) {
    const endTime = Date.now() + seconds * 1000;

    function update() {
        const remaining = Math.max(0, Math.ceil((endTime - Date.now()) / 1000));
        const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
        const secs = String(remaining % 60).padStart(2, '0');

        if (remaining > 0) {
            showError(message + ' Please try again in ' + minutes + ':' + secs + '.');
            window.setTimeout(update, 1000);
        } else {
            showError('You may try logging in again.');
        }
    }

    update();
}

function showAdmin() {
    showLoginSide('loginSideAdmin');
}

function showMember() {
    showLoginSide('loginSideMember');
}

function showCreate() {
    showLoginSide('loginSideCreate');
}

function showLoginSide(id) {
    document.getElementById('card').classList.add('flip');

    ['loginSideAdmin', 'loginSideMember', 'loginSideCreate'].forEach(sideId => {
        document.getElementById(sideId).style.display =
            sideId === id ? 'flex' : 'none';
    });
}

function goBack() {
    const card = document.getElementById('card');

    card.classList.remove('flip');

    window.setTimeout(() => {
        ['loginSideAdmin', 'loginSideMember', 'loginSideCreate'].forEach(id => {
            document.getElementById(id).style.display = 'none';
        });
    }, 700);
}

function showForm(type) {
    document.getElementById('adminForm').style.display =
        type === 'admin' ? 'flex' : 'none';

    document.getElementById('memberForm').style.display =
        type === 'member' ? 'flex' : 'none';
}

/*
|--------------------------------------------------------------------------
| PASSWORD MATCH
|--------------------------------------------------------------------------
*/

const passwordInput = document.getElementById('adm_pass');
const confirmPasswordInput = document.getElementById('confirm_pass');
const passwordIndicator = document.getElementById('password-indicator');

function checkAdminPasswordMatch() {
    if (!confirmPasswordInput.value) {
        passwordIndicator.textContent = '';
        passwordIndicator.className = 'password-match-indicator';
    } else if (passwordInput.value === confirmPasswordInput.value) {
        passwordIndicator.textContent = '✓ Passwords match';
        passwordIndicator.className = 'password-match-indicator match';
    } else {
        passwordIndicator.textContent = '✗ Passwords do not match';
        passwordIndicator.className = 'password-match-indicator mismatch';
    }
}

passwordInput.addEventListener('input', checkAdminPasswordMatch);
confirmPasswordInput.addEventListener('input', checkAdminPasswordMatch);

const memPass = document.getElementById('mem_pass');
const memConfirmPass = document.getElementById('mem_confirm_pass');
const memPasswordIndicator = document.getElementById('mem_password-indicator');

function checkMemberPasswordMatch() {
    if (!memConfirmPass.value) {
        memPasswordIndicator.textContent = '';
        memPasswordIndicator.className = 'password-match-indicator';
    } else if (memPass.value === memConfirmPass.value) {
        memPasswordIndicator.textContent = '✓ Passwords match';
        memPasswordIndicator.className = 'password-match-indicator match';
    } else {
        memPasswordIndicator.textContent = '✗ Passwords do not match';
        memPasswordIndicator.className = 'password-match-indicator mismatch';
    }
}

memPass.addEventListener('input', checkMemberPasswordMatch);
memConfirmPass.addEventListener('input', checkMemberPasswordMatch);

/*
|--------------------------------------------------------------------------
| POLICY READING SYSTEM
|--------------------------------------------------------------------------
*/

const policyUrls = {
    terms: 'terms-and-condition/terms-and-condition.php?content=1',
    privacy: 'terms-and-condition/privacy-policy.php?content=1'
};

const policyTitles = {
    terms: 'Terms and Conditions',
    privacy: 'Privacy Policy'
};

let completedPolicies = {
    terms: false,
    privacy: false
};

let currentPolicy = '';
let policyIsLoaded = false;

const policyModal = document.getElementById('policyModal');
const policyContent = document.getElementById('policyContent');
const policyScrollArea = document.getElementById('policyScrollArea');
const policyModalTitle = document.getElementById('policyModalTitle');
const completePolicyButton = document.getElementById('completePolicyButton');
const policyScrollMessage = document.getElementById('policyScrollMessage');

async function openPolicy(type) {
    if (!policyUrls[type]) return;

    currentPolicy = type;
    policyIsLoaded = false;

    policyModalTitle.textContent = policyTitles[type];
    policyContent.textContent = 'Loading document...';
    policyScrollMessage.textContent = 'Please wait while the document loads.';
    completePolicyButton.disabled = true;
    completePolicyButton.textContent = 'Complete Reading';

    policyModal.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    try {
        const response = await fetch(policyUrls[type], {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            cache: 'no-store'
        });

        if (!response.ok) {
            throw new Error('The policy page could not be loaded.');
        }

        const html = await response.text();

        const parser = new DOMParser();
        const parsedDocument = parser.parseFromString(html, 'text/html');
        const article = parsedDocument.querySelector('.policy-content');

        if (!article) {
            throw new Error('The policy content was not found.');
        }

        policyContent.innerHTML = article.innerHTML;
        policyScrollArea.scrollTop = 0;
        policyIsLoaded = true;

        checkPolicyScroll();

    } catch (error) {
        policyContent.textContent =
            'Unable to load this document. Please close this window and try again.';

        policyScrollMessage.textContent = error.message;
        completePolicyButton.disabled = true;
    }
}

function checkPolicyScroll() {
    if (!policyIsLoaded || !currentPolicy) return;

    const reachedBottom =
        policyScrollArea.scrollTop + policyScrollArea.clientHeight >=
        policyScrollArea.scrollHeight - 5;

    if (reachedBottom) {
        completePolicyButton.disabled = false;
        policyScrollMessage.textContent =
            'You reached the bottom. Click Complete Reading to continue.';
    } else {
        completePolicyButton.disabled = true;
        policyScrollMessage.textContent =
            'Please scroll all the way to the bottom of this document.';
    }
}

policyScrollArea.addEventListener('scroll', checkPolicyScroll);

function completePolicy() {
    if (!currentPolicy || !policyIsLoaded) return;

    const reachedBottom =
        policyScrollArea.scrollTop + policyScrollArea.clientHeight >=
        policyScrollArea.scrollHeight - 5;

    if (!reachedBottom) {
        completePolicyButton.disabled = true;
        policyScrollMessage.textContent =
            'Please scroll all the way to the bottom first.';
        return;
    }

    const completedType = currentPolicy;
    completedPolicies[completedType] = true;

    updatePolicyConsentUI();
    closePolicy();

showPolicyMessage(policyTitles[completedType] + ' reading completed.');
}

function closePolicy() {
    policyModal.style.display = 'none';
    document.body.style.overflow = '';
    currentPolicy = '';
    policyIsLoaded = false;
}

function updatePolicyConsentUI() {
    const bothCompleted =
        completedPolicies.terms && completedPolicies.privacy;

    const forms = [
        {
            prefix: 'admin',
            checkbox: document.getElementById('admin_accept_terms')
        },
        {
            prefix: 'member',
            checkbox: document.getElementById('member_accept_terms')
        }
    ];

    forms.forEach(form => {
        const termsStatus = document.getElementById(form.prefix + '_terms_status');
        const privacyStatus = document.getElementById(form.prefix + '_privacy_status');

        const termsReadInput = document.getElementById(form.prefix + '_terms_read');
        const privacyReadInput = document.getElementById(form.prefix + '_privacy_read');

        termsStatus.textContent = completedPolicies.terms
            ? '✓ Reading completed'
            : 'Not completed';

        privacyStatus.textContent = completedPolicies.privacy
            ? '✓ Reading completed'
            : 'Not completed';

        termsStatus.classList.toggle('completed', completedPolicies.terms);
        privacyStatus.classList.toggle('completed', completedPolicies.privacy);

        form.checkbox.disabled = !bothCompleted;

        termsReadInput.value = completedPolicies.terms ? '1' : '0';
        privacyReadInput.value = completedPolicies.privacy ? '1' : '0';
    });
}

policyModal.addEventListener('click', function(event) {
    if (event.target === policyModal) {
        closePolicy();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && policyModal.style.display === 'flex') {
        closePolicy();
    }
});

/*
|--------------------------------------------------------------------------
| LIVE DUPLICATE ACCOUNT CHECKING
|--------------------------------------------------------------------------
*/

let adminEmailExists = false;
let adminUsernameExists = false;
let memberEmailExists = false;
let memberUsernameExists = false;

const gmailRegex = /^[a-z0-9._%+-]+@gmail\.com$/i;

function checkAdminField(type, input, statusElement) {
    const value = input.value.trim();

    if (!value) {
        statusElement.textContent = '';

        if (type === 'email') {
            adminEmailExists = false;
        } else {
            adminUsernameExists = false;
        }

        input.setCustomValidity('');
        return;
    }

    // Check Gmail format before checking the database
    if (type === 'email' && !gmailRegex.test(value)) {
        adminEmailExists = true;

        statusElement.textContent = '✖ Only @gmail.com addresses are allowed';
        statusElement.style.color = 'red';

        input.setCustomValidity('Only @gmail.com addresses are allowed');
        return;
    }

    input.setCustomValidity('');

    fetch(
        'check_admin_account.php?type=' +
        encodeURIComponent(type) +
        '&value=' +
        encodeURIComponent(value)
    )
    .then(response => response.json())
    .then(data => {
        if (type === 'email') {
            adminEmailExists = data.status === 'exists';
        } else {
            adminUsernameExists = data.status === 'exists';
        }

        statusElement.textContent = data.status === 'exists'
            ? '⚠ Already registered'
            : data.status === 'available'
                ? '✓ Available'
                : 'Could not verify';

        statusElement.style.color =
            data.status === 'exists' ? 'red' :
            data.status === 'available' ? 'green' : 'gray';
    })
    .catch(() => {
        statusElement.textContent = 'Could not verify right now';
        statusElement.style.color = 'gray';
    });
}

const adminEmail = document.getElementById('adm_email');
const adminUsername = document.getElementById('adm_usern');
const adminEmailStatus = document.getElementById('email-status');
const adminUsernameStatus = document.getElementById('username-status');

adminEmail.addEventListener('input', () => {
    checkAdminField('email', adminEmail, adminEmailStatus);
});

adminUsername.addEventListener('input', () => {
    checkAdminField('username', adminUsername, adminUsernameStatus);
});

function checkMemberField(type, input, statusElement) {
    const value = input.value.trim();
    if (type === 'email') {
    const gmailRegex = /^[a-z0-9._%+-]+@gmail\.com$/i;

    if (!gmailRegex.test(value)) {
        memberEmailExists = true;
        statusElement.textContent = 'Please enter a valid Gmail address';
        statusElement.style.color = 'red';
        return;
    }
}

    if (!value) {
        statusElement.textContent = '';

        if (type === 'email') {
            memberEmailExists = false;
        } else {
            memberUsernameExists = false;
        }

        return;
    }

    fetch(
        'check_member_account.php?type=' +
        encodeURIComponent(type) +
        '&value=' +
        encodeURIComponent(value)
    )
    .then(response => response.json())
    .then(data => {
        const exists = data.exists === true;

        if (type === 'email') {
            memberEmailExists = exists;
        } else {
            memberUsernameExists = exists;
        }

        statusElement.textContent = exists
            ? 'Already exists'
            : 'Available';

        statusElement.style.color = exists ? 'red' : 'green';
    })
    .catch(() => {
        statusElement.textContent = 'Could not verify right now';
        statusElement.style.color = 'gray';
    });
}

const memberUsername = document.getElementById('mem_username');
const memberEmail = document.getElementById('mem_email');

memberUsername.addEventListener('input', () => {
    checkMemberField(
        'username',
        memberUsername,
        document.getElementById('mem_username_status')
    );
});

memberEmail.addEventListener('input', () => {
    checkMemberField(
        'email',
        memberEmail,
        document.getElementById('mem_email_status')
    );
});

/*
|--------------------------------------------------------------------------
| FORM VALIDATION
|--------------------------------------------------------------------------
*/

function validateAdminForm() {
    if (!completedPolicies.terms || !completedPolicies.privacy) {
        alert('Please read both the Terms and Conditions and Privacy Policy first.');
        return false;
    }

    if (!document.getElementById('admin_accept_terms').checked) {
        alert('Please check the agreement box before registering.');
        return false;
    }

    if (adminEmailExists) {
        alert('This email is already registered.');
        adminEmail.focus();
        return false;
    }

    if (adminUsernameExists) {
        alert('This username is already taken.');
        adminUsername.focus();
        return false;
    }

    if (passwordInput.value.length < 6) {
        alert('Password must be at least 6 characters.');
        passwordInput.focus();
        return false;
    }

    if (passwordInput.value !== confirmPasswordInput.value) {
        alert('Passwords do not match.');
        confirmPasswordInput.focus();
        return false;
    }

    return true;
}

function validateMemberForm() {
    if (!completedPolicies.terms || !completedPolicies.privacy) {
        alert('Please read both the Terms and Conditions and Privacy Policy first.');
        return false;
    }

    if (!document.getElementById('member_accept_terms').checked) {
        alert('Please check the agreement box before registering.');
        return false;
    }

    if (memberEmailExists) {
        alert('This email is already registered.');
        memberEmail.focus();
        return false;
    }

    if (memberUsernameExists) {
        alert('This username is already taken.');
        memberUsername.focus();
        return false;
    }

    if (memPass.value.length < 6) {
        alert('Password must be at least 6 characters.');
        memPass.focus();
        return false;
    }

    if (memPass.value !== memConfirmPass.value) {
        alert('Passwords do not match.');
        memConfirmPass.focus();
        return false;
    }

    return true;
}

/*
|--------------------------------------------------------------------------
| PHP-GENERATED MESSAGES
|--------------------------------------------------------------------------
*/

<?php if ($loginError !== ''): ?>
window.addEventListener('load', function () {
    const message = <?= json_encode($loginError) ?>;
    const waitSeconds = <?= (int)$loginWait ?>;

    if (waitSeconds > 0) {
        showErrorWithCountdown(message, waitSeconds);
    } else {
        showError(message);
    }
});
<?php endif; ?>

<?php if (isset($_GET['signup']) && $_GET['signup'] === 'pending'): ?>
window.addEventListener('load', () => {
    alert('Your admin application has been submitted and is pending verification.');

    const url = new URL(window.location.href);
    url.searchParams.delete('signup');
    window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
});

<?php elseif (isset($_GET['signup']) && $_GET['signup'] === 'activation_sent'): ?>
window.addEventListener('load', () => {
    alert('Registration submitted successfully! Please check your email and activate your account before logging in.');

    const url = new URL(window.location.href);
    url.searchParams.delete('signup');
    window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
});

<?php elseif (isset($_GET['signup_error']) && $_GET['signup_error'] === 'exists'): ?>
window.addEventListener('load', () => {
    alert('Username or email already exists.');

    const url = new URL(window.location.href);
    url.searchParams.delete('signup_error');
    window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
});
<?php endif; ?>
</script>

</body>
</html>