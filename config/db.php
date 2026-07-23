<?php
// config/db.php — single shared database connection
// Every page that needs the database includes this file once at the top.

$host = "localhost";
$dbUsername = "root";
$dbPassword = ""; // XAMPP's default MySQL has no password
$dbName = "enrollero_db";

$conn = new mysqli($host, $dbUsername, $dbPassword, $dbName);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>