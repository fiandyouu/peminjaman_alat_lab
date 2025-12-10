<?php
session_start();
include '../config/database.php';
include '../config/helper.php';

if (isset($_SESSION['user'])) {
    $uid = $_SESSION['user']['user_id'];
    log_activity($conn, $uid, "Logout dari sistem");
}

// Bersihkan session
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();
header('Location: ../auth/login.php');
exit;
?>
