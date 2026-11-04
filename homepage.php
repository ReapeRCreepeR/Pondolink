<!-- ADMIN / MEMBER DATABASE PROCESSING -->

<?php

session_start();
require_once 'paluwagan.php';
require_once __DIR__ . '/includes/rate_limit.php';
$error = '';
$success = '';

$admin_login_error = '';
$member_login_error = '';

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

function connectDatabase() {
    $conn = new mysqli("localhost", "root", "", "paluwagan");

    if ($conn->connect_error) {
        return false;
    }

    $conn->set_charset("utf8mb4");

    return $conn;
}


/*
|--------------------------------------------------------------------------
| POST PROCESSING
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $form_type = $_POST['form_type'] ?? '';


    /*
    |--------------------------------------------------------------------------
    | ADMIN SIGNUP
    |--------------------------------------------------------------------------
    */
/*
|--------------------------------------------------------------------------
| ADMIN SIGNUP
|--------------------------------------------------------------------------
*/

if ($form_type === 'admin_signup') {

    $org_name     = trim($_POST['org_name'] ?? '');
    $org_type     = trim($_POST['org_type'] ?? '');
    $date_est     = trim($_POST['date_est'] ?? '');

    $adm_fname    = trim($_POST['adm_fname'] ?? '');
    $adm_bday     = trim($_POST['adm_bday'] ?? '');
    $adm_role     = trim($_POST['adm_role'] ?? '');

    $adm_email    = trim($_POST['adm_email'] ?? '');
    $adm_num      = trim($_POST['adm_num'] ?? '');
    $adm_alt      = trim($_POST['adm_alt'] ?? '');

    $adm_country  = trim($_POST['adm_country'] ?? '');
    $adm_province = trim($_POST['adm_province'] ?? '');
    $adm_city     = trim($_POST['adm_city'] ?? '');
    $adm_brgy     = trim($_POST['adm_brgy'] ?? '');

    $adm_usern    = trim($_POST['adm_usern'] ?? '');
    $adm_pass     = $_POST['adm_pass'] ?? '';
    $confirm_pass = $_POST['confirm_pass'] ?? '';

    $id_type      = trim($_POST['id_type'] ?? '');
    $id_document  = $_FILES['id_document'] ?? null;


    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    if (
        empty($org_name) ||
        empty($org_type) ||
        empty($adm_fname) ||
        empty($adm_email) ||
        empty($adm_usern) ||
        empty($adm_pass) ||
        empty($confirm_pass) ||
        empty($id_type)
    ) {

        $error = "Please fill in all required fields.";

    } elseif ($adm_pass !== $confirm_pass) {

        $error = "Passwords do not match.";

    } elseif (strlen($adm_pass) < 6) {

        $error = "Password must be at least 6 characters long.";

    } elseif (!$id_document || $id_document['error'] !== UPLOAD_ERR_OK) {

        $error = "Please upload a valid government-issued ID.";

    } else {

        /*
        |--------------------------------------------------------------------------
        | DATABASE CONNECTION
        |--------------------------------------------------------------------------
        */

        $conn = connectDatabase();

        if (!$conn) {

            $error = "Database connection failed.";

        } else {

            /*
            |--------------------------------------------------------------------------
            | CHECK DUPLICATE USERNAME / EMAIL
            | CHECK BOTH APPROVED ADMINS AND PENDING APPLICATIONS
            |--------------------------------------------------------------------------
            */

                    $check = $conn->prepare(
                        "SELECT id
                        FROM admin_log
                        WHERE adm_usern = ? OR adm_email = ?
                        
                        UNION ALL
                        
                        SELECT id
                        FROM admin_verifications
                        WHERE (adm_usern = ? OR adm_email = ?)
                        AND verification_status <> 'rejected'
                        
                        LIMIT 1"
                    );

            if (!$check) {

                $error = "Database error: " . $conn->error;

            } else {

                $check->bind_param(
                    "ssss",
                    $adm_usern,
                    $adm_email,
                    $adm_usern,
                    $adm_email
                );

                $check->execute();

                $result = $check->get_result();


                    if ($result->num_rows > 0) {
                        header("Location: homepage.php?signup_error=exists");
                        exit();
                    }else {

                    /*
                    |--------------------------------------------------------------------------
                    | HASH PASSWORD
                    |--------------------------------------------------------------------------
                    */

                    $hashed_pass = password_hash(
                        $adm_pass,
                        PASSWORD_DEFAULT
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | CREATE UPLOAD DIRECTORY
                    |--------------------------------------------------------------------------
                    */

                    $upload_dir = __DIR__ . "/uploads/admin_ids/";

                    if (!is_dir($upload_dir)) {

                        if (!mkdir($upload_dir, 0755, true)) {

                            $error = "Could not create ID upload folder.";

                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | PROCESS ID UPLOAD
                    |--------------------------------------------------------------------------
                    */

                    if (empty($error)) {

                        $original_name = $id_document['name'];
                        $tmp_name      = $id_document['tmp_name'];

                        $extension = strtolower(
                            pathinfo(
                                $original_name,
                                PATHINFO_EXTENSION
                            )
                        );


                        /*
                        |--------------------------------------------------------------------------
                        | ALLOWED FILE TYPES
                        |--------------------------------------------------------------------------
                        */

                        $allowed_extensions = [
                            'jpg',
                            'jpeg',
                            'png'
                        ];


                        if (!in_array($extension, $allowed_extensions)) {

                            $error =
                                "Only JPG, JPEG, and PNG files are allowed.";

                        } else {

                            /*
                            |--------------------------------------------------------------------------
                            | TEMPORARY FILE NAME
                            |--------------------------------------------------------------------------
                            | We don't have admin_log ID yet.
                            | So we use the verification ID after insertion.
                            |--------------------------------------------------------------------------
                            */

                            $temp_file_name =
                                "pending_" .
                                time() .
                                "_" .
                                bin2hex(random_bytes(5)) .
                                "." .
                                $extension;


                            $file_path =
                                "uploads/admin_ids/" .
                                $temp_file_name;


                            $full_file_path =
                                __DIR__ . "/" .
                                $file_path;


                            /*
                            |--------------------------------------------------------------------------
                            | MOVE UPLOADED FILE
                            |--------------------------------------------------------------------------
                            */

                            if (
                                move_uploaded_file(
                                    $tmp_name,
                                    $full_file_path
                                )
                            ) {

                                /*
                                |--------------------------------------------------------------------------
                                | INSERT APPLICATION INTO ADMIN_VERIFICATIONS
                                |--------------------------------------------------------------------------
                                |
                                | IMPORTANT:
                                | admin_id is NULL because this person
                                | is NOT an approved admin yet.
                                |
                                */

                                $verification = $conn->prepare(
                                    "INSERT INTO admin_verifications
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
                                        admin_id,
                                        id_type,
                                        id_document,
                                        verification_status
                                    )
                                    VALUES
                                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, 'pending')"
                                );


                                if (!$verification) {

                                    $error =
                                        "Verification database error: " .
                                        $conn->error;

                                } else {

                                    $verification->bind_param(
                                        "sssssssssssssssss",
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
                                        $hashed_pass,
                                        $id_type,
                                        $file_path
                                    );


                                    /*
                                    |--------------------------------------------------------------------------
                                    | SAVE APPLICATION
                                    |--------------------------------------------------------------------------
                                    */

                                    if ($verification->execute()) {

                                        /*
                                        |--------------------------------------------------------------------------
                                        | SUCCESS
                                        |--------------------------------------------------------------------------
                                        */

                                        header(
                                            "Location: homepage.php?signup=pending"
                                        );

                                        exit();

                                    } else {

                                        $error =
                                            "Verification could not be saved: " .
                                            $verification->error;
                                    }

                                    $verification->close();
                                }

                            } else {

                                $error =
                                    "The ID file could not be uploaded.";
                            }
                        }
                    }
                }

                $check->close();
            }

            $conn->close();
        }
    }
}

    /*
    |--------------------------------------------------------------------------
    | MEMBER SIGNUP
    |--------------------------------------------------------------------------
    */


elseif ($form_type === 'member_signup') {

    // Collect and sanitize form inputs
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $mobile   = trim($_POST['mobile'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    // Validate required fields
    if (
        $fullname === '' ||
        $email === '' ||
        $username === '' ||
        $mobile === '' ||
        $password === '' ||
        $confirm === ''
    ) {
        $error = "Please fill in all required fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";

    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";

    } else {

        $conn = connectDatabase();

        if (!$conn) {
            $error = "Database connection failed.";

        } else {

            // Check username and email separately
            $check = $conn->prepare(
                "SELECT username, email
                 FROM member_log
                 WHERE username = ? OR email = ?"
            );

            if (!$check) {
                error_log("Member signup prepare error: " . $conn->error);
                $error = "Registration is temporarily unavailable.";

            } else {

                $check->bind_param("ss", $username, $email);

                if (!$check->execute()) {
                    error_log("Member signup check error: " . $check->error);
                    $error = "Registration is temporarily unavailable.";

                } else {

                    $result = $check->get_result();

                    $usernameExists = false;
                    $emailExists = false;

                    while ($existing = $result->fetch_assoc()) {
                        if (strcasecmp($existing['username'], $username) === 0) {
                            $usernameExists = true;
                        }

                        if (strcasecmp($existing['email'], $email) === 0) {
                            $emailExists = true;
                        }
                    }

                    $check->close();

                    if ($usernameExists && $emailExists) {
                        $error = "Both username and email are already registered.";

                    } elseif ($usernameExists) {
                        $error = "Username already exists. Please choose another.";

                    } elseif ($emailExists) {
                        $error = "Email already exists. Please use another email.";

                    } else {

                        // Hash the password before storing it
                        $hashedPassword = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        $insert = $conn->prepare(
                            "INSERT INTO member_log
                                (fullname, email, mobile, username, password)
                             VALUES (?, ?, ?, ?, ?)"
                        );

                        if (!$insert) {
                            error_log("Member signup insert prepare error: " . $conn->error);
                            $error = "Registration is temporarily unavailable.";

                        } else {

                            $insert->bind_param(
                                "sssss",
                                $fullname,
                                $email,
                                $mobile,
                                $username,
                                $hashedPassword
                            );

                            if ($insert->execute()) {

                                $insert->close();
                                $conn->close();

                                header(
                                    "Location: homepage.php?signup=success"
                                );
                                exit();

                            } else {

                                // Log technical details privately
                                error_log("Member signup insert error: " . $insert->error);

                                $error = "Registration failed. Please try again.";

                                $insert->close();
                            }
                        }
                    }
                }
            }

            $conn->close();
        }
    }
}



    /*
    |--------------------------------------------------------------------------
    | ADMIN LOGIN
    |--------------------------------------------------------------------------
    */


elseif ($form_type === 'admin_login') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {

        $admin_login_error =
            "Please enter username and password.";

    } else {

        $conn = connectDatabase();

        if (!$conn) {

            $admin_login_error =
                "Database connection failed.";

        } else {

            // Check whether this account/IP is still blocked
            $remaining = getLoginBlockRemainingSeconds(
                $conn,
                'admin',
                $username
            );

            if ($remaining > 0) {

                $admin_login_error =
                    "Too many failed attempts.";
                $admin_login_wait = $remaining;

            } else {

                $stmt = $conn->prepare(
                    "SELECT id, adm_pass, adm_fname, adm_usern
                     FROM admin_log
                     WHERE adm_usern = ?"
                );

                if (!$stmt) {

                    $admin_login_error =
                        "Login temporarily unavailable.";

                } else {

                    $stmt->bind_param("s", $username);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    if ($result->num_rows === 1) {

                        $admin = $result->fetch_assoc();

                        if (password_verify(
                            $password,
                            $admin['adm_pass']
                        )) {

                            clearFailedLogins(
                                $conn,
                                'admin',
                                $username
                            );

                            session_regenerate_id(true);

                            $_SESSION['admin_id'] =
                                $admin['id'];
                            $_SESSION['admin_username'] =
                                $admin['adm_usern'];
                            $_SESSION['admin_fullname'] =
                                $admin['adm_fname'];

                            $stmt->close();
                            $conn->close();

                            header(
                                "Location: admin/dashboard_adm.php"
                            );
                            exit();

                        } else {

                            recordFailedLogin(
                                $conn,
                                'admin',
                                $username
                            );

                            $admin_login_error =
                                "Invalid username or password.";
                        }

                    } else {

                        recordFailedLogin(
                            $conn,
                            'admin',
                            $username
                        );

                        $admin_login_error =
                            "Invalid username or password.";
                    }

                    $stmt->close();
                }
            }

            $conn->close();
        }
    }
}


/*
|--------------------------------------------------------------------------
| MEMBER LOGIN
|--------------------------------------------------------------------------
*/

elseif ($form_type === 'member_login') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {

        $member_login_error =
            "Please enter username and password.";

    } else {

        $conn = connectDatabase();

        if (!$conn) {

            $member_login_error =
                "Database connection failed.";

        } else {

            // Check whether this account is still blocked
            $remaining = getLoginBlockRemainingSeconds(
                $conn,
                'member',
                $username
            );

            if ($remaining > 0) {

                $member_login_error =
                    "Too many failed attempts.";

                $member_login_wait = $remaining;

            } else {

                $stmt = $conn->prepare(
                    "SELECT id, password, username
                     FROM member_log
                     WHERE username = ?"
                );

                if (!$stmt) {

                    $member_login_error =
                        "Login temporarily unavailable.";

                } else {

                    $stmt->bind_param("s", $username);
                    $stmt->execute();

                    $result = $stmt->get_result();

                    if ($result->num_rows === 1) {

                        $member = $result->fetch_assoc();

                        if (password_verify(
                            $password,
                            $member['password']
                        )) {

                            // Clear failed attempts after successful login
                            clearFailedLogins(
                                $conn,
                                'member',
                                $username
                            );

                            // Prevent session fixation
                            session_regenerate_id(true);

                            $_SESSION['member_id'] =
                                $member['id'];

                            $_SESSION['member_username'] =
                                $member['username'];

                            $stmt->close();
                            $conn->close();

                            header(
                                "Location: member/dashboard_mem.php"
                            );
                            exit();

                        } else {

                            // Record incorrect password
                            recordFailedLogin(
                                $conn,
                                'member',
                                $username
                            );

                            $member_login_error =
                                "Invalid username or password.";
                        }

                    } else {

                        // Record attempt for an unknown username too
                        recordFailedLogin(
                            $conn,
                            'member',
                            $username
                        );

                        $member_login_error =
                            "Invalid username or password.";
                    }

                    $stmt->close();
                }
            }

                $conn->close();
            }
        }
    }
}   

?>
<?php
$loginError = '';
$loginWait = 0;

if (!empty($admin_login_error)) {
    $loginError = $admin_login_error;
    $loginWait = (int)($admin_login_wait ?? 0);
} elseif (!empty($member_login_error)) {
    $loginError = $member_login_error;
    $loginWait = (int)($member_login_wait ?? 0);
}
?>

<?php if ($loginError !== ''): ?>
<script>
window.addEventListener('load', function () {
    const message = <?= json_encode($loginError) ?>;
    const waitSeconds = <?= $loginWait ?>;

    if (waitSeconds > 0) {
        showErrorWithCountdown(message, waitSeconds);
    } else {
        showError(message);
    }
});

function showErrorWithCountdown(message, seconds) {
    const endTime = Date.now() + seconds * 1000;

    function updateCountdown() {
        const remaining = Math.max(
            0,
            Math.ceil((endTime - Date.now()) / 1000)
        );

        const minutes = Math.floor(remaining / 60);
        const secs = remaining % 60;

        const timer =
            String(minutes).padStart(2, '0') + ':' +
            String(secs).padStart(2, '0');

        if (remaining > 0) {
            showError(
                message + ' Please try again in ' + timer + '.'
            );
            setTimeout(updateCountdown, 1000);
        } else {
            showError('You may try logging in again.');
        }
    }

    updateCountdown();
}


function showErrorWithCountdown(message, seconds) {
    // Temporary fallback until the popup's HTML is connected.
    const endTime = Date.now() + seconds * 1000;

    function updateCountdown() {
        const remaining = Math.max(
            0,
            Math.ceil((endTime - Date.now()) / 1000)
        );

        const minutes = Math.floor(remaining / 60);
        const secs = remaining % 60;

        const timer =
            String(minutes).padStart(2, '0') + ':' +
            String(secs).padStart(2, '0');

        if (remaining > 0) {
            showError(message + ' Please try again in ' + timer + '.');
            setTimeout(updateCountdown, 1000);
        } else {
            showError('You may try logging in again.');
        }
    }

    updateCountdown();
}
</script>

<?php endif; ?>

<?php
require_once __DIR__ . '/includes/redirect_helper.php';
 ?>
<!DOCTYPE html>

<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PondoLink Login</title>


<style>
body {
    width:100%;
    margin:0;
    height: 100vh;
    display:flex;
    justify-content:center;
    align-items:center;
    background: linear-gradient(135deg,#3a5fc8,#6a7bff);
    font-family: Arial, sans-serif;
}
* {
    box-sizing: border-box;
}
.container {
    width: 100%;
    max-width: 800px;
    height:80%;
    perspective: 1000px;
    margin: 10%;


}
.welcome {
    font-size: clamp(10px, 4vw, 10px);
    text-align: center;
}
form {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.form-row {
    display: flex;
    flex-direction: column;
    gap: 10px;
    width: 100%;
}
.form-scroll {
    max-height: 50vh;  
    overflow-y: auto;
}
.form-group {
    width: 100%;
    display: flex;
    flex-direction: column;
}
select {
    width: 100%;
    padding: 10px;
    border-radius: 6px;
    border: 1px solid #ccc;
    background: white;
}
label {
    font-size: 14px;
 
    padding-left: 8%;
}
.card {
    width:100%;
    height:100%;
    position:relative;
    transform-style:preserve-3d;
    transition: transform 0.8s ease-in-out;
}

.card.flip {
    transform: rotateY(180deg);
}

.side {
    position:absolute;
    width:100%;
    height:auto;
    min-height: 100%;
    overflow-y: auto;
    background:white;
    border-radius:15px;
    box-shadow:0 15px 40px rgba(0,0,0,0.3);
    backface-visibility:hidden;
    display:flex;
    flex-direction:column;
    justify-content:center;
    align-items:center;
    padding:20px;
    
}

.back {
    transform: rotateY(180deg);
}

h2 {
    margin-bottom:20px;
}

button {
    padding:12px 20px;
    margin:10px;
    border:none;
    border-radius:8px;
    cursor:pointer;
    background:#3a5fc8;
    color:white;
    font-weight:bold;
    width:80%;
}

input {
    width:100%;
    padding:10px;
    border-radius:6px;
    margin: 10px 0px;
    border:1px solid #ccc;
    
}

.link {
    margin-top:10px;
    font-size:13px;
    cursor:pointer;
    color:#3a5fc8;
}
.new_account {
    color:#3a5fc8;
    cursor:pointer;
}
.text {
    font-size: 14px;
    color: #333;
    margin-top: 10px;
    padding: 50px;
    text-align: center;
}

 .options {
        display: flex;
        justify-content: space-around;
        margin-bottom: 20px;
        padding: 0% 10%;
    }
.adminForm, .memberForm {
    font-size: 14px;
    color: #333;
    margin-top: 10px;
    padding: 30px;
    text-align: center;
    border: 1px solid #ccc;
}
.error-box {
    position: absolute;
    margin-top: -80px;
    right: 210px;
    background: #ff4d4d;
    color: white;
    padding: 15px 25px;
    border-radius: 10px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.3);
    font-weight: bold;
    display: none;
    z-index: 9999;
    animation: fadeIn 0.4s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-20px);}
    to { opacity: 1; transform: translateY(0);}
}
.pondo {
    width: 100%;
    height: auto;
    background: url('home_img/pondolink.png') no-repeat center center;
    background-size: contain;
    padding: 10%;
}
.error-msg {
    color: red;
    font-weight: bold;
    font-size: 14px;
}

.password-match-indicator.match { 
    color: green; 
}
.password-match-indicator.mismatch { 
    color: red;
     }
</style>

<script>
function showError(message) {
    const box = document.getElementById("errorBox");
    box.innerText = message;
    box.style.display = "block";

    setTimeout(() => {
        box.style.display = "none";
    }, 3000);
}


</script>

</head>
<body>



<?php if(isset($_GET['signup']) && $_GET['signup'] === 'pending'): ?>
<script>
    alert("Pending sign up please see Gmail for notification.");
</script>
<?php endif; ?>

<?php if(isset($_GET['signup_error']) && $_GET['signup_error'] === 'exists'): ?>
<script>
    alert("Username or email already exists.");
</script>
<?php endif; ?>
<div class="container">
<div class="card" id="card">



<div class="side">
     <div id="errorBox" class="error-box"></div> 

     <div id="img" class="pondo">
     </div>
     <div class="welcome">
        <h1>Welcome to PondoLink</h1>
    </div>

    <?php if (!empty($error)) echo $error; ?>

<?php
if (!empty($member_error)) {
    echo '<div style="color:red; font-weight:bold;">' . $member_error . '</div>';
} elseif (!empty($member_success)) {
    echo '<div style="color:green; font-weight:bold;">' . $member_success . '</div>';
}
?>
   

    <button onclick="showAdmin()">Admin</button>
    <button onclick="showMember()">Member</button>

        <h5>New to PondoLink? <span class="new_account" onclick="showCreate()">Create an Account</span></h5>

</div>

<!-- BACK SIDE (LOGIN FORM) ADMIN -->
<div class="side back" id="loginSideAdmin">
<!-- Admin Login -->
    <form method="POST" action="">
    <div class = "text">
    <h2 id="loginTitle1">Admin Login</h2>
    <input type="hidden" name="form_type" value="admin_login">
    <input type="text" name="username" placeholder="Username" required>
    <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Login</button>
    <div class="link" onclick="goBack()">← Back</div>
    </div>
  </form>
</div>

<!-- BACK SIDE (LOGIN FORM) MEMBER -->
<div class="side back" id="loginSideMember">
    <div class="text">
        <h2 id="loginTitle2">Member Login</h2>
        <!-- Member Login Form -->
        <form method="POST" action="">
            <input type="hidden" name="form_type" value="member_login">

            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>

            <button type="submit">Login</button>
        </form>

        <div class="link" onclick="goBack()">← Back</div>
    </div>
</div>



<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>
<!--------------------------------------------------- LOGIN SIDE ------------------------------------------------>










<!-- BACK SIDE (CREATE ACCOUNT)  -->
<div class="side back" id="loginSideCreate">
                <div class="link" onclick="goBack()">← Back</div>

    <div class="options">
        <h3>Create Account</h3>

        <label><input type="radio" name="mode" value="admin" onclick="showForm('admin')"> Admin</label>
        <label><input type="radio" name="mode" value="member" onclick="showForm('member')"> Member</label>
    </div>

    <div class="form-scroll">
    <!-- Admin Form -->
<form id="adminForm"
      method="POST"
      enctype="multipart/form-data"
      onsubmit="return validateAdminForm()"
      style="display:none;"
      class="adminForm">

    <input type="hidden" name="form_type" value="admin_signup">

        <h2>Admin Signup</h2>
    <!-- Organization Info -->
     
    <div class="section-title"><span style="font-size: 20px;">Organization Information</span></div>
    <br>
    <div class="form-row full">
        <div class="form-group">
            <input placeholder="Organization Name" id="org_name" name="org_name"  required>
        </div>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label for="org_type"><span style="font-size: 15px;">Organization Type *</span></label>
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

    <label for="id_type">Government-Issued ID</label>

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
    <label for="id_document">Upload your ID</label>

    <input 
        type="file"
        name="id_document"
        id="id_document"
        accept="image/jpeg,image/png"
        required
    >

    <!-- Admin Info -->
    <div class="section-title"><span style="font-size: 20px;">Administrator Information</span></div>
    <br>
    <div class="form-row">
        <div class="form-group">
          
            <input placeholder="Full Name" id="adm_fname" name="adm_fname" required>
        </div>
        <div class="form-group">
            <label for="adm_bday">Birthdate</label>
            <input type="date" id="adm_bday" name="adm_bday">
        </div>
    </div>
    <div class="form-row full">
        <div class="form-group">
            <label for="adm_role">Role</label>
            <input type="text" id="adm_role" name="adm_role" value="Founder / Admin" readonly>
        </div>
    </div>

    <!-- Contact Info -->
    <div class="section-title"><span style="font-size: 20px;">Contact Information</span></div>
    <div class="form-row">
        <div class="form-group">
    <input placeholder="Email" type="email" id="adm_email" name="adm_email" required>

    <span id="email-status"></span>
</div>
        <div class="form-group">
            <input placeholder="Mobile Number" type="tel" id="adm_num" name="adm_num">
        </div>
    </div>
    <div class="form-row full">
        <div class="form-group">
            <input placeholder="Alternate Contact" type="tel" id="adm_alt" name="adm_alt">
        </div>
    </div>

    <!-- Address -->
    <div class="section-title"><span style="font-size: 20px;">Address</span></div>
    <br>
    <div class="form-row">
        <div class="form-group">
            <input placeholder="Country" type="text" id="adm_country" name="adm_country" value="Philippines">
        </div>
        <div class="form-group">
            <input placeholder="Province" type="text" id="adm_province" name="adm_province">
        </div>
    </div>
    <div class="form-row">
        <div class="form-group">
            <input placeholder="City" type="text" id="adm_city" name="adm_city">
        </div>
        <div class="form-group">
            <input placeholder="Barangay" type="text" id="adm_brgy" name="adm_brgy">
        </div>
    </div>

    <!-- Credentials -->
    <div class="section-title"><span style="font-size: 20px;">Account Credentials</span></div>
    <br>
    <div class="form-row">
        <div class="form-group">
    <input placeholder="Username" type="text" id="adm_usern" name="adm_usern"required >

    <span id="username-status"></span>
</div>
        <div class="form-group">
            <input placeholder="Password" type="password" id="adm_pass" name="adm_pass" required minlength="6">
            <div class="password-match-indicator" id="password-indicator">

            </div>
        </div>
    </div>
    <div class="form-row full">
        <div class="form-group">
            <input placeholder="Confirm Password" type="password" id="confirm_pass" name="confirm_pass" required minlength="6">
        </div>
    </div>

    <button type="submit">Create Account</button>
</form>
</div>
    <script>
const passwordInput = document.getElementById('adm_pass');
const confirmPasswordInput = document.getElementById('confirm_pass');
const passwordIndicator = document.getElementById('password-indicator');
function checkAdminPasswordMatch() {
    if (confirmPasswordInput.value === '') {
        passwordIndicator.classList.remove('match', 'mismatch');
        passwordIndicator.textContent = '';

    } else if (passwordInput.value === confirmPasswordInput.value) {

        passwordIndicator.textContent = '✓ Passwords match';
        passwordIndicator.classList.add('match');
        passwordIndicator.classList.remove('mismatch');

    } else {

        passwordIndicator.textContent = '✗ Passwords do not match';
        passwordIndicator.classList.add('mismatch');
        passwordIndicator.classList.remove('match');
    }
}

passwordInput.addEventListener(
    'input',
    checkAdminPasswordMatch
);

confirmPasswordInput.addEventListener(
    'input',
    checkAdminPasswordMatch
);


</script>
    <div class="form-scroll">

    <!-- Member Form -->
<div class="memberForm" id="memberForm" style="display:none;">

<h2>Member Signup</h2>

<!-- Member Signup -->

<?php if (!empty($error)): ?>
    <div style="color:red; margin-bottom:10px;">
        <?= $error ?>
    </div>
<?php endif; ?>

<?php
if (!empty($member_error)) {
    echo '<div style="color:red; font-weight:bold;">' . $member_error . '</div>';
} elseif (!empty($member_success)) {
    echo '<div style="color:green; font-weight:bold;">' . $member_success . '</div>';
}
?>


<form method="POST" onsubmit="return validateMemberForm()">
            <input type="hidden" name="form_type" value="member_signup">
<input type="text" name="fullname" placeholder="Full Name *" required>

<input type="email" id="mem_email" name="email" placeholder="Email *" required>
<span id="mem_email_status"></span>

<input type="text" name="mobile" placeholder="Mobile Number" required>

<input type="text" id="mem_username" name="username" placeholder="Username *" required>
<span id="mem_username_status"></span>

<input id="mem_pass" type="password" name="password" placeholder="Password *" required>
    <input id="mem_confirm_pass" type="password" name="confirm_password" placeholder="Confirm Password *" required>
        <span id="mem_password-indicator" class="password-match-indicator"></span>

<button type="submit">Create Account</button>

</form>
</div>


</div>
</div>
</div>
</form>
<script>
const mem_pass = document.getElementById("mem_pass");
const mem_confirm_pass = document.getElementById("mem_confirm_pass");
const mem_password_indicator = document.getElementById("mem_password-indicator");


function checkPasswordMatch() {

    if (mem_confirm_pass.value === '') {

        mem_password_indicator.classList.remove('match', 'mismatch');
        mem_password_indicator.textContent = '';

    } else if (mem_pass.value === mem_confirm_pass.value) {

        mem_password_indicator.textContent = '✓ Passwords match';
        mem_password_indicator.classList.add('match');
        mem_password_indicator.classList.remove('mismatch');

    } else {

        mem_password_indicator.textContent = '✗ Passwords do not match';
        mem_password_indicator.classList.add('mismatch');
        mem_password_indicator.classList.remove('match');
    }
}


mem_pass.addEventListener("input", checkPasswordMatch);
mem_confirm_pass.addEventListener("input", checkPasswordMatch);




</script>
<script>
function showAdmin() {
    document.getElementById("card").classList.add("flip");
    document.getElementById("loginSideAdmin").style.display = "block";
    document.getElementById("loginSideMember").style.display = "none";
    document.getElementById("loginSideCreate").style.display = "none";
}

function showMember() {
    document.getElementById("card").classList.add("flip");
    document.getElementById("loginSideMember").style.display = "block";
    document.getElementById("loginSideAdmin").style.display = "none";
    document.getElementById("loginSideCreate").style.display = "none";
}

function showCreate() {
    document.getElementById("card").classList.add("flip");
    document.getElementById("loginSideCreate").style.display = "block";
    document.getElementById("loginSideAdmin").style.display = "none";
    document.getElementById("loginSideMember").style.display = "none";
}

function goBack() {
    document.getElementById("card").classList.remove("flip");
    document.getElementById("loginSideAdmin").style.display = "none";
    document.getElementById("loginSideMember").style.display = "none";
    document.getElementById("loginSideCreate").style.display = "none";
}

function goBack() {
    document.getElementById("card").classList.remove("flip");
}
function showForm(type) {
    document.getElementById("adminForm").style.display = "none";
    document.getElementById("memberForm").style.display = "none";

    if (type === "admin") {
        document.getElementById("adminForm").style.display = "block";
    } else if (type === "member") {
        document.getElementById("memberForm").style.display = "block";
    } 
}



const adminEmail = document.getElementById("adm_email");
const adminUsername = document.getElementById("adm_usern");

const emailStatus = document.getElementById("email-status");
const usernameStatus = document.getElementById("username-status");

let emailExists = false;
let usernameExists = false;


// =========================
// CHECK EMAIL WHILE TYPING
// =========================
adminEmail.addEventListener("input", function () {

    const email = this.value.trim();

    emailExists = false;

    if (email === "") {
        emailStatus.textContent = "";
        return;
    }

    // CHECK EMAIL FORMAT
    const emailPattern = /^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/;

    if (!emailPattern.test(email)) {

        emailStatus.textContent = "⚠ Invalid email format";
        emailStatus.style.color = "red";

        return;
    }

    // CHECK DATABASE
    fetch(
        "check_admin_account.php?type=email&value=" +
        encodeURIComponent(email)
    )
    .then(response => response.json())
    .then(data => {

        console.log("EMAIL CHECK:", data);

        if (data.status === "exists") {

            emailStatus.textContent = "⚠ Email already taken";
            emailStatus.style.color = "red";

            emailExists = true;

        } else if (data.status === "available") {

            emailStatus.textContent = "✓ Email available: please double check your email";
            emailStatus.style.color = "green";

            emailExists = false;
        }

    })
    .catch(error => {

        console.error("Email check error:", error);

    });

});

// ============================
// CHECK USERNAME WHILE TYPING
// ============================

adminUsername.addEventListener("input", function () {

    const username = this.value.trim();

    usernameExists = false;

    if (username === "") {
        usernameStatus.textContent = "";
        return;
    }

    fetch("check_admin_account.php?type=username&value=" + encodeURIComponent(username))
        .then(response => response.json())
        .then(data => {

            console.log("USERNAME CHECK:", data);

            if (data.status === "exists") {

                usernameStatus.textContent = "⚠ Username already taken";
                usernameStatus.style.color = "red";

                usernameExists = true;

            } else if (data.status === "available") {

                usernameStatus.textContent = "✓ Username available";
                usernameStatus.style.color = "green";

                usernameExists = false;

            }

        })
        .catch(error => {

            console.error("Username check error:", error);

        });

});


// ============================
// FORM VALIDATION
// ============================


function validateAdminForm() {

    if (emailExists) {
        alert("This email is already registered.");
        adminEmail.focus();
        return false;
    }

    if (usernameExists) {
        alert("This username is already taken.");
        adminUsername.focus();
        return false;
    }

    if (passwordInput.value.length < 6) {
        alert("Password must be at least 6 characters.");
        passwordInput.focus();
        return false;
    }

    if (passwordInput.value !== confirmPasswordInput.value) {
        alert("Passwords do not match.");
        confirmPasswordInput.focus();
        return false;
    }

    return true;
}


function validateMemberForm() {

    if (memberEmailExists) {
        alert("This email is already registered.");
        memberEmail.focus();
        return false;
    }

    if (memberUsernameExists) {
        alert("This username is already taken.");
        memberUsername.focus();
        return false;
    }
    
   if (mem_pass.value !== mem_confirm_pass.value) {
        alert("Passwords do not match.");
        mem_confirm_pass.focus();
        return false;
    }


    return true;
}

const memberUsername = document.getElementById("mem_username");
const memberEmail = document.getElementById("mem_email");

const memberUsernameStatus = document.getElementById("mem_username_status");
const memberEmailStatus = document.getElementById("mem_email_status");
let memberEmailExists = false;
let memberUsernameExists = false;


function checkMemberField(type, value, statusElement) {

    if (value.trim() === "") {
        statusElement.textContent = "";

        if (type === "email") memberEmailExists = false;
        if (type === "username") memberUsernameExists = false;

        return;
    }

    fetch(
        "check_member_account.php?type=" +
        encodeURIComponent(type) +
        "&value=" +
        encodeURIComponent(value)
    )
    .then(response => response.json())
    .then(data => {

        if (type === "email") memberEmailExists = data.exists;
        if (type === "username") memberUsernameExists = data.exists;

        if (data.exists) {
            statusElement.textContent = "Already exists";
            statusElement.style.color = "red";
        } else {
            statusElement.textContent = "Available";
            statusElement.style.color = "green";
        }

    })
    .catch(error => {
        console.error("Checking error:", error);
    });
}



memberUsername.addEventListener("input", function() {

    checkMemberField(
        "username",
        this.value,
        memberUsernameStatus
    );

});


memberEmail.addEventListener("input", function() {

    checkMemberField(
        "email",
        this.value,
        memberEmailStatus
    );

});
</script>



</body>
</html>