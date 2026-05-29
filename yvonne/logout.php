<?php
require_once 'db.php';

if (isLoggedIn()) {
    logActivity($_SESSION['user_id'], 'Logout', 'User logged out');
    session_destroy();
}

header("Location: login.php");
exit();
?>
