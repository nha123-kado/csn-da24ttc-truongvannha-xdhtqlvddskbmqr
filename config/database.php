<?php

date_default_timezone_set("Asia/Ho_Chi_Minh");

$host = "db";
$port = "3306";
$dbname = "quanly_sukien_qr";
$username = "root";
$password = "Vannha205206@";

try {
    $conn = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Đồng bộ múi giờ MySQL với PHP
    $conn->exec("SET time_zone = '+07:00'");

} catch (PDOException $e) {
    die("Lỗi kết nối MySQL: " . $e->getMessage());
}
