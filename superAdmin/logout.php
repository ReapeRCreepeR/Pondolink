<?php
session_start();

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

// Validate CSRF token
if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['logout_csrf_token']) ||
    !hash_equals($_SESSION['logout_csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Invalid logout request.');
}

// Clear session data
$_SESSION = [];

// Expire the session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]
    );
}

// Destroy the session
session_destroy();

header("Location: homePage_superAdmin.php");
exit;
?>