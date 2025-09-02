<?php
// config.php - Veritabanı yapılandırması
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "capitalx";

try {
    $pdo = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Bağlantı hatası: " . $e->getMessage());
}

session_start();
?>