<?php
function get_db_connection() {
    $conn = new mysqli("localhost", "root", "", "paluwagan");

    if ($conn->connect_error) {
        return null;
    }

    return $conn;
}