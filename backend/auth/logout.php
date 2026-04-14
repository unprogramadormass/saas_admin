<?php
require_once __DIR__ . '/../../backend/config/db.php';
session_destroy();
header('Location: ../../index.php');
exit;
?>
