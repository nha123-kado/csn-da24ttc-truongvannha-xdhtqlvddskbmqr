<?php
session_start();

// Nếu đã đăng nhập thì chuyển đến Dashboard
if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit();
}

// Kết nối cơ sở dữ liệu
require_once "config/database.php";
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Đăng nhập - Quản lý sự kiện QR</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <div class="login-container">

        <div class="login-box">

            <div class="logo">

                <div class="logo-icon">QR</div>

                <h1>QUẢN LÝ SỰ KIỆN</h1>

                <p>HỆ THỐNG ĐIỂM DANH BẰNG MÃ QR</p>

            </div>

            <h2>Đăng nhập</h2>

            <p class="description">
                Vui lòng đăng nhập để sử dụng hệ thống
            </p>

            <form action="login.php" method="POST">

                <div class="form-group">

                    <label for="username">Tên đăng nhập</label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Nhập tên đăng nhập"
                        required
                        autocomplete="username"
                    >

                </div>

                <div class="form-group">

                    <label for="password">Mật khẩu</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Nhập mật khẩu"
                        required
                        autocomplete="current-password"
                    >

                </div>

                <button type="submit" class="login-button">
                    ĐĂNG NHẬP
                </button>

            </form>

            <p class="footer-text">
                © 2026 - Hệ thống quản lý và điểm danh sự kiện QR
            </p>

        </div>

    </div>

</body>
</html>
