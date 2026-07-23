<?php
// config/db.php — single shared database connection

$host = "localhost";
$dbUsername = "root";
$dbPassword = "";
$dbName = "enrollero_db";

$conn = new mysqli($host, $dbUsername, $dbPassword, $dbName);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>