<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

session_name('dcms_admin'); // Must match admin session name
session_start();

// Log the logout action before destroying session
if (isset($_SESSION['user_id'])) {
    log_action($conn, $_SESSION['user_id'], $_SESSION['full_name'], 'Logged Out', 'auth', $_SESSION['user_id'], 'User logged out.');
}

session_unset();
session_destroy();

header('Location: ' . BASE_URL . 'index.php');
exit();
?>
