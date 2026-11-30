<?php
session_start();
if (!empty($_SESSION['admin_id'])) {
    header('Location: admin.php');
    exit;
}
header('Location: login.php');
exit;
