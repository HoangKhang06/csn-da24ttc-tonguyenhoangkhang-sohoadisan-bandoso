<?php
session_start();
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['role']);
session_regenerate_id(true);
header('Location: index.php');
exit;
