<?php
require_once "../config/database.php";

$username = "admin";
$password = "Admin@123";

$sql = "SELECT password_hash FROM users WHERE username = ?";
$stmt = $conn->prepare($sql);
$stmt->execute([$username]);

$user = $stmt->fetch();

if ($user && password_verify($password, $user["password_hash"])) {
    echo "MAT KHAU CHINH XAC!";
} else {
    echo "MAT KHAU KHONG CHINH XAC!";
}
?>
