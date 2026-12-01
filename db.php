<?php
// Local XAMPP database settings. Keep these values aligned with phpMyAdmin.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$servername = getenv('BAKERY_DB_HOST') ?: 'localhost';
$username = getenv('BAKERY_DB_USER') ?: 'root';
$password = getenv('BAKERY_DB_PASSWORD') ?: '';
$dbname = getenv('BAKERY_DB_NAME') ?: 'bakery_reservation_system';

$conn = new mysqli($servername, $username, $password, $dbname);
$conn->set_charset('utf8mb4');
?>
