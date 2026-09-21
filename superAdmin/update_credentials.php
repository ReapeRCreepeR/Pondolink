<?php

session_start();

require_once 'db_connect.php';

// Make sure Super Admin is logged in
if (!isset($_SESSION['super_admin_logged_in']) || $_SESSION['super_admin_logged_in'] !== true) {
    header("Location: homePage_superAdmin.php");
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: change_credentials.php");
    exit();
}

$admin_id = $_SESSION['super_admin_id'];

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';


// Check username
if ($username === '') {
    $_SESSION['credential_error'] = "Please enter your new username.";
    header("Location: change_credentials.php");
    exit();
}


// Check password
if ($password === '') {
    $_SESSION['credential_error'] = "Please enter your new password.";
    header("Location: change_credentials.php");
    exit();
}


// Check if passwords match
if ($password !== $confirm_password) {
    $_SESSION['credential_error'] = "Passwords do not match.";
    header("Location: change_credentials.php");
    exit();
}


// Check password length
if (strlen($password) < 8) {
    $_SESSION['credential_error'] = "Password must be at least 8 characters.";
    header("Location: change_credentials.php");
    exit();
}


// Check if username is already being used
$sql = "SELECT id
        FROM super_admins
        WHERE username = ? AND id != ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

$stmt->bind_param("si", $username, $admin_id);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {

    $stmt->close();

    $_SESSION['credential_error'] = "That username is already being used.";
    header("Location: change_credentials.php");
    exit();
}

$stmt->close();


// Hash the new password
$password_hash = password_hash($password, PASSWORD_DEFAULT);


// Update username and password
$sql = "UPDATE super_admins
        SET username = ?, password = ?, is_default_account = 0
        WHERE id = ?";

$stmt = $conn->prepare($sql);

$stmt->bind_param("ssi", $username, $password_hash, $admin_id);


if ($stmt->execute()) {

    // Update session username
    $_SESSION['super_admin_username'] = $username;

    // Remove any previous error
    unset($_SESSION['credential_error']);

    // Go to dashboard
    header("Location: dashboard_super.php");
    exit();

} else {

    $_SESSION['credential_error'] = "Unable to update your credentials.";
    header("Location: change_credentials.php");
    exit();
}

?>