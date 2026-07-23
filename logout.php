<?php
// logout.php — destroy user session
session_start();
$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
?>