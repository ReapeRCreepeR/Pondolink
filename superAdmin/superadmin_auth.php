<?php

session_start();

require_once 'db_connect.php';

// Make sure the form was submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: homePage_superAdmin.php");
    exit();
}

// Get login information
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

// Check empty fields
if ($username === '' || $password === '') {
    $_SESSION['login_error'] = "Please enter your username and password.";
    header("Location: homePage_superAdmin.php");
    exit();
}

// Find Super Admin by username OR email
$sql = "SELECT id, fullname, username, email, password, is_default_account
        FROM super_admins
        WHERE username = ? OR email = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database error: " . $conn->error);
}

$stmt->bind_param("ss", $username, $username);

$stmt->execute();

$result = $stmt->get_result();

$admin = $result->fetch_assoc();

$stmt->close();

// Account doesn't exist
if (!$admin) {
    $_SESSION['login_error'] = "Incorrect username or password.";
    header("Location: homePage_superAdmin.php");
    exit();
}

// Check password
if (!password_verify($password, $admin['password'])) {
    $_SESSION['login_error'] = "Incorrect username or password.";
    header("Location: homePage_superAdmin.php");
    exit();
}

// Generate a new session ID for security
session_regenerate_id(true);

// Save Super Admin information in session
$_SESSION['super_admin_logged_in'] = true;
$_SESSION['super_admin_id'] = $admin['id'];
$_SESSION['super_admin_name'] = $admin['fullname'];
$_SESSION['super_admin_username'] = $admin['username'];
$_SESSION['super_admin_email'] = $admin['email'];

// Check if this is still the default account
if ($admin['is_default_account'] == 1) {
    header("Location: change_credentials.php");
    exit();
}

// Login successful
header("Location: dashboard_super.php");
exit();

?>