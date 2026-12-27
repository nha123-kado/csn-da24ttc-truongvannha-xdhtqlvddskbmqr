<?php
session_start();

// Xóa toàn bộ thông tin đăng nhập
$_SESSION = [];

// Hủy phiên đăng nhập
session_destroy();

// Quay về trang đăng nhập
header("Location: index.php");
exit();
?>
