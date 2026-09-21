<?php
include '../db.php';


if (!isset($_SESSION['member_id'])) {
    die("Member not logged in.");
}

$member_id = $_SESSION['member_id'];

$sql = "SELECT * FROM member_log WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Member not found.");
}

$member = $result->fetch_assoc();



require_once '../db.php';

/*
|--------------------------------------------------------------------------
| 1. CHECK IF MEMBER IS LOGGED IN
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['member_id'])) {
    header("Location: ../login.php");
    exit();
}

$member_id = $_SESSION['member_id'];

$message = "";
$message_type = "";


/*
|--------------------------------------------------------------------------
| 2. PROCESS FORM SUBMISSION
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get submitted values
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $mobile   = trim($_POST['mobile'] ?? '');
    $username = trim($_POST['username'] ?? '');


    /*
    |--------------------------------------------------------------------------
    | 3. BASIC VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($fullname === "" || $email === "" || $mobile === "" || $username === "") {

        $message = "All fields are required.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } else {

        /*
        |--------------------------------------------------------------------------
        | 4. CHECK IF EMAIL OR USERNAME IS ALREADY USED
        |    BY ANOTHER MEMBER
        |--------------------------------------------------------------------------
        */

        $check_sql = "
            SELECT email, username
            FROM member_log
            WHERE (email = ? OR username = ?)
            AND id != ?
        ";

        $check_stmt = $conn->prepare($check_sql);

        if (!$check_stmt) {
            $message = "Something went wrong. Please try again.";
            $message_type = "error";

        } else {

            $check_stmt->bind_param(
                "ssi",
                $email,
                $username,
                $member_id
            );

            $check_stmt->execute();

            $result = $check_stmt->get_result();

            if ($result->num_rows > 0) {

                $existing = $result->fetch_assoc();

                if ($existing['email'] === $email) {
                    $message = "This email is already being used by another member.";
                } else {
                    $message = "This username is already being used by another member.";
                }

                $message_type = "error";

            } else {

                /*
                |--------------------------------------------------------------------------
                | 5. UPDATE ONLY THE LOGGED-IN MEMBER
                |--------------------------------------------------------------------------
                */

                $update_sql = "
                    UPDATE member_log
                    SET
                        fullname = ?,
                        email = ?,
                        mobile = ?,
                        username = ?
                    WHERE id = ?
                ";

                $update_stmt = $conn->prepare($update_sql);

                if (!$update_stmt) {

                    $message = "Something went wrong. Please try again.";
                    $message_type = "error";

                } else {

                    $update_stmt->bind_param(
                        "ssssi",
                        $fullname,
                        $email,
                        $mobile,
                        $username,
                        $member_id
                    );

if ($update_stmt->execute()) {

    // Update session username
    $_SESSION['member_username'] = $username;

    // Redirect to member profile
    header("Location: ../member-prof.php?updated=1");
    exit();

}
else {

                        $message = "Unable to update your account. Please try again.";
                        $message_type = "error";
                    }

                    $update_stmt->close();
                }
            }

            $check_stmt->close();
        }
    }
}


/*
|--------------------------------------------------------------------------
| 6. GET CURRENT MEMBER INFORMATION
|--------------------------------------------------------------------------
*/

$fetch_sql = "
    SELECT fullname, email, mobile, username
    FROM member_log
    WHERE id = ?
";

$fetch_stmt = $conn->prepare($fetch_sql);
$fetch_stmt->bind_param("i", $member_id);
$fetch_stmt->execute();

$result = $fetch_stmt->get_result();
$current_data = $result->fetch_assoc();

$fetch_stmt->close();


// If the member record no longer exists
if (!$current_data) {
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$conn->close();


?>
<style>

    
        

</style>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../dashboard_mem.css">
    <link rel="stylesheet" href="change-cred.css">
    <script src="../function.js"></script>

        <title>Document</title>
</head>

<style>

@media (min-width:426px) and (max-width:768px){
    .content{
        padding-left:30px;
    }
}
    @media (min-width:769px) and (max-width: 1440px){
    .content{
        padding-left:260px;
    }
}
</style>
<body>


    <div class="dashboard-container">
        <!-- TOP NAVBAR --> 
<?php  ?>
                    <?php include '../navbar.php'; ?>


        <div class="main-wrapper">
            <!-- SIDEBAR MENU -->
            <aside class="sidebar">
                <ul class="menu">
                    <br><br><br>
                    <button class="menu-toggle-in" onclick="toggleSidebar()">☰</button>
                    <?php include '../sidebar.php'; ?>
                </ul>
            </aside>

            <!-- MAIN CONTENT -->
            <main class="content">
                <div class="container">

    <h2>Change Credentials</h2>

    <p class="description">
        Update your personal account information.
    </p>


    <?php if ($message !== ""): ?>

        <div class="message <?php echo htmlspecialchars($message_type); ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>


    <form method="POST" action="">

        <div class="form-group">

            <label for="fullname">
                Full Name
            </label>

            <input
                type="text"
                id="fullname"
                name="fullname"
                value="<?php echo htmlspecialchars($current_data['fullname']); ?>"
                required
            >

        </div>


        <div class="form-group">

            <label for="email">
                Email
            </label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?php echo htmlspecialchars($current_data['email']); ?>"
                required
            >

        </div>


        <div class="form-group">

            <label for="mobile">
                Mobile Number
            </label>

            <input
                type="text"
                id="mobile"
                name="mobile"
                value="<?php echo htmlspecialchars($current_data['mobile']); ?>"
                required
            >

        </div>


        <div class="form-group">

            <label for="username">
                Username
            </label>

            <input
                type="text"
                id="username"
                name="username"
                value="<?php echo htmlspecialchars($current_data['username']); ?>"
                required
            >

        </div>


        <div class="buttons">

            <button
                type="submit"
                class="btn save-btn"
            >
                Save Changes
            </button>


            <a
                href="../member-prof.php"
                class="btn cancel-btn"
            >
                Cancel
            </a>

        </div>

    </form>

</div>
                </main>

</body>
</html>