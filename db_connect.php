<?php
$host = 'localhost';
$db   = 'vesa_voting';
$user = 'root';
$pass = ''; // XAMPP default is empty
$charset = 'utf8mb4';

date_default_timezone_set('Africa/Lagos');

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

try {
    $pdo = new PDO("mysql:host=localhost;dbname=vesa_voting", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>