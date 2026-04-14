<?php
require_once __DIR__ . '/backend/config/db.php';
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: views/dashboard.php');
} else {
    header('Location: views/login.php');
}
exit;
?>
