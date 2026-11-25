
<?php
session_start();

require_once __DIR__ . '/paluwagan.php';

$conn = get_db_connection();

if (!$conn) {
    exit('Database connection failed.');
}

date_default_timezone_set('Asia/Manila');

function get_db_connection() {
    $conn = new mysqli("localhost", "root", "", "paluwagan");

    if ($conn->connect_error) {
        return null;
    }

    return $conn;
}