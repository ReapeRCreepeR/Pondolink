<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header("Location: /OnlinePaluwaganSystem/homepage.php");
    exit;
}