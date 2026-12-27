<?php
require_once "config/auth.php";

// Chỉ Admin được thêm tài khoản
requireRole(["Admin"]);

$error = "";

// Tạo CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Lưu dữ liệu đã nhập để không mất khi có lỗi
$full_name = "";
$username = "";
$email = "";
$phone = "";

// Xử lý khi gửi biểu mẫu
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Kiểm tra CSRF
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrfToken)) {
        $error = "Yêu cầu không hợp lệ. Vui lòng tải lại trang.";
    } else {

        $full_name = trim($_POST["full_name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        // Kiểm tra dữ liệu
        if ($full_name === "" || $username === "" || $password === "") {
            $error = "Vui lòng nhập đầy đủ họ tên, tên đăng nhập và mật khẩu.";
        } elseif (strlen($password) < 8) {
            $error = "Mật khẩu phải có ít nhất 8 ký tự.";
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
            $error = "Tên đăng nhập phải có từ 3 đến 50 ký tự, chỉ gồm chữ, số và dấu gạch dưới.";
        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Địa chỉ email không hợp lệ.";
        } else {

            try {
                // Kiểm tra tên đăng nhập đã tồn tại
                $check = $conn->prepare(
                    "SELECT user_id FROM users WHERE username = ?"
                );
                $check->execute([$username]);

                if ($check->fetch()) {
                    $error = "Tên đăng nhập đã tồn tại. Vui lòng chọn tên khác.";
                } else {

                    // Lấy role_id của Staff
                    $roleStmt = $conn->prepare(
                        "SELECT role_id FROM roles WHERE role_name = ?"
                    );
                    $roleStmt->execute(["Staff"]);

                    $staffRole = $roleStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$staffRole) {
                        $error = "Không tìm thấy vai trò Staff trong cơ sở dữ liệu.";
                    } else {

                        // Bắt đầu transaction
                        $conn->beginTransaction();

                        // Mã hóa mật khẩu
                        $passwordHash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        // Thêm tài khoản
                        $insertUser = $conn->prepare("
                            INSERT INTO users
                                (full_name, username, password_hash, email, phone, status)
                            VALUES
                                (?, ?, ?, ?, ?, 'ACTIVE')
                        ");

                        $insertUser->execute([
                            $full_name,
                            $username,
                            $passwordHash,
                            $email !== "" ? $email : null,
                            $phone !== "" ? $phone : null
                        ]);

                        // Lấy ID tài khoản vừa tạo
                        $userId = $conn->lastInsertId();

                        // Gán vai trò Staff
                        $insertRole = $conn->prepare("
                            INSERT INTO user_roles (user_id, role_id)
                            VALUES (?, ?)
                        ");

                        $insertRole->execute([
                            $userId,
                            $staffRole["role_id"]
                        ]);

                        // Hoàn tất transaction
                        $conn->commit();

                        header("Location: users.php?success=added");
                        exit();
                    }
                }

            } catch (PDOException $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = "Không thể tạo tài khoản. Vui lòng kiểm tra lại dữ liệu.";
            }
        }
    }
}

// Hàm hiển thị dữ liệu an toàn
function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thêm tài khoản</title>

    <!-- CSS chung của hệ thống -->
    <link rel="stylesheet" href="/assets/css/style.css?v=5">

    <style>
        /* ========================================
           GIAO DIỆN TRANG THÊM TÀI KHOẢN
        ======================================== */

        .add-user-page {
            width: 100%;
            min-width: 0;
        }

        .add-user-page .page-heading {
            margin-bottom: 22px;
        }

        .add-user-page .page-heading h1 {
            font-size: 25px;
            margin-bottom: 8px;
            color: #1e293b;
        }

        .add-user-page .page-heading p {
            color: #64748b;
            font-size: 14px;
        }

        /* Khung biểu mẫu */
        .add-user-page .form-container {
            background: white;
            width: 100%;
            max-width: 750px;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        /* Các trường nhập liệu */
        .add-user-page .form-group {
            margin-bottom: 18px;
        }

        .add-user-page .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 14px;
        }

        .add-user-page .form-group input {
            width: 100%;
            max-width: 100%;
            padding: 11px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 14px;
            outline: none;
        }

        .add-user-page .form-group input:focus {
            border-color: #2563eb;
        }

        /* Ghi chú */
        .add-user-page .form-note {
            margin-top: 6px;
            color: #64748b;
            font-size: 12px;
        }

        /* Vai trò tài khoản */
        .add-user-page .role-box {
            padding: 12px;
            background: #e0e7ff;
            color: #3730a3;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
        }

        /* Thông báo lỗi */
        .add-user-page .error-message {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        /* Nút chức năng */
        .add-user-page .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 25px;
        }

        .add-user-page .btn {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .add-user-page .btn-save {
            background: #16a34a;
            color: white;
        }

        .add-user-page .btn-save:hover {
            background: #15803d;
        }

        .add-user-page .btn-back {
            background: #64748b;
            color: white;
        }

        .add-user-page .btn-back:hover {
            background: #475569;
        }

        /* ========================================
           RESPONSIVE - ĐIỆN THOẠI
        ======================================== */

        @media (max-width: 700px) {

            .add-user-page .page-heading h1 {
                font-size: 22px;
            }

            .add-user-page .form-container {
                padding: 18px;
            }

            .add-user-page .form-actions {
                flex-direction: column;
            }

            .add-user-page .form-actions .btn {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <!-- Menu bên trái -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Nội dung chính -->
    <main class="main-content add-user-page">

        <div class="topbar">
            <strong>Hệ thống quản lý sự kiện QR</strong>
        </div>

        <div class="page-heading">
            <h1>Thêm tài khoản</h1>
            <p>Tạo tài khoản nhân viên để sử dụng hệ thống.</p>
        </div>

        <div class="form-container">

            <!-- Hiển thị lỗi -->
            <?php if ($error !== ""): ?>
                <div class="error-message">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_token"]) ?>"
                >

                <!-- Họ và tên -->
                <div class="form-group">
                    <label for="full_name">Họ và tên *</label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="150"
                        value="<?= e($full_name) ?>"
                        required
                    >
                </div>

                <!-- Tên đăng nhập -->
                <div class="form-group">
                    <label for="username">Tên đăng nhập *</label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        maxlength="50"
                        value="<?= e($username) ?>"
                        required
                    >

                    <p class="form-note">
                        Từ 3 đến 50 ký tự, chỉ sử dụng chữ, số và dấu gạch dưới.
                    </p>
                </div>

                <!-- Mật khẩu -->
                <div class="form-group">
                    <label for="password">Mật khẩu *</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        required
                    >

                    <p class="form-note">
                        Mật khẩu phải có ít nhất 8 ký tự.
                    </p>
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label for="email">Email</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="150"
                        value="<?= e($email) ?>"
                    >
                </div>

                <!-- Số điện thoại -->
                <div class="form-group">
                    <label for="phone">Số điện thoại</label>

                    <input
                        type="text"
                        id="phone"
                        name="phone"
                        maxlength="20"
                        value="<?= e($phone) ?>"
                    >
                </div>

                <!-- Vai trò -->
                <div class="form-group">
                    <label>Vai trò tài khoản</label>

                    <div class="role-box">
                        Nhân viên (Staff)
                    </div>

                    <p class="form-note">
                        Tài khoản mới được tự động gán quyền Staff.
                    </p>
                </div>

                <!-- Các nút -->
                <div class="form-actions">

                    <button type="submit" class="btn btn-save">
                        Tạo tài khoản
                    </button>

                    <a href="users.php" class="btn btn-back">
                        Quay lại
                    </a>

                </div>

            </form>

        </div>

    </main>

</div>

</body>
</html>
