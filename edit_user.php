<?php
require_once "config/auth.php";

requireRole(["Admin"]);

$error = "";

// Kiểm tra ID tài khoản
$userId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$userId || $userId <= 0) {
    header("Location: users.php");
    exit();
}

// Tạo CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Lấy thông tin tài khoản
$stmt = $conn->prepare("
    SELECT
        u.user_id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        u.status,
        ur.role_id,
        r.role_name
    FROM users u
    LEFT JOIN user_roles ur ON u.user_id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE u.user_id = ?
");

$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: users.php");
    exit();
}

// Chỉ hỗ trợ hai vai trò Admin và Staff
$roleStmt = $conn->query("
    SELECT role_id, role_name
    FROM roles
    WHERE role_name IN ('Admin', 'Staff')
    ORDER BY role_id
");

$roles = $roleStmt->fetchAll(PDO::FETCH_ASSOC);

$roleMap = [];

foreach ($roles as $role) {
    $roleMap[$role["role_name"]] = (int)$role["role_id"];
}

if (!isset($roleMap["Admin"]) || !isset($roleMap["Staff"])) {
    exit("Cơ sở dữ liệu chưa có đầy đủ vai trò Admin và Staff.");
}

// Lấy dữ liệu ban đầu
$full_name = $user["full_name"];
$username = $user["username"];
$email = $user["email"] ?? "";
$phone = $user["phone"] ?? "";
$currentRole = $user["role_name"] ?? "";
$password = "";

// Xử lý khi gửi biểu mẫu
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrfToken)) {
        $error = "Yêu cầu không hợp lệ. Vui lòng tải lại trang.";
    } else {

        $full_name = trim($_POST["full_name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $password = $_POST["password"] ?? "";
        $newRole = $_POST["role"] ?? "";

        if (
            $full_name === "" ||
            $username === "" ||
            !in_array($newRole, ["Admin", "Staff"], true)
        ) {
            $error = "Vui lòng nhập đầy đủ thông tin bắt buộc.";
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
            $error = "Tên đăng nhập phải có từ 3 đến 50 ký tự, chỉ gồm chữ, số và dấu gạch dưới.";
        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Địa chỉ email không hợp lệ.";
        } elseif ($password !== "" && strlen($password) < 8) {
            $error = "Mật khẩu mới phải có ít nhất 8 ký tự.";
        } elseif (
            (int)$userId === (int)$_SESSION["user_id"] &&
            $newRole !== "Admin"
        ) {
            $error = "Bạn không thể tự hạ quyền Admin của chính mình.";
        } else {

            try {
                $conn->beginTransaction();

                // Kiểm tra tên đăng nhập trùng với tài khoản khác
                $check = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE username = ?
                      AND user_id <> ?
                ");

                $check->execute([$username, $userId]);

                if ($check->fetch()) {
                    throw new Exception("Tên đăng nhập đã được sử dụng.");
                }

                $newRoleId = $roleMap[$newRole];
                $oldRole = $user["role_name"];

                // Không cho hạ quyền Admin cuối cùng đang hoạt động
                if ($oldRole === "Admin" && $newRole !== "Admin") {

                    $adminCountStmt = $conn->prepare("
                        SELECT COUNT(DISTINCT u.user_id)
                        FROM users u
                        JOIN user_roles ur ON u.user_id = ur.user_id
                        JOIN roles r ON ur.role_id = r.role_id
                        WHERE r.role_name = 'Admin'
                          AND u.status = 'ACTIVE'
                    ");

                    $adminCountStmt->execute();

                    $activeAdminCount = (int)$adminCountStmt->fetchColumn();

                    if ($activeAdminCount <= 1) {
                        throw new Exception(
                            "Không thể hạ quyền vì đây là tài khoản Admin hoạt động cuối cùng."
                        );
                    }
                }

                // Cập nhật thông tin tài khoản
                if ($password !== "") {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $update = $conn->prepare("
                        UPDATE users
                        SET full_name = ?,
                            username = ?,
                            email = ?,
                            phone = ?,
                            password_hash = ?
                        WHERE user_id = ?
                    ");

                    $update->execute([
                        $full_name,
                        $username,
                        $email !== "" ? $email : null,
                        $phone !== "" ? $phone : null,
                        $passwordHash,
                        $userId
                    ]);

                } else {

                    $update = $conn->prepare("
                        UPDATE users
                        SET full_name = ?,
                            username = ?,
                            email = ?,
                            phone = ?
                        WHERE user_id = ?
                    ");

                    $update->execute([
                        $full_name,
                        $username,
                        $email !== "" ? $email : null,
                        $phone !== "" ? $phone : null,
                        $userId
                    ]);
                }

                // Cập nhật vai trò
                $deleteRole = $conn->prepare("
                    DELETE FROM user_roles
                    WHERE user_id = ?
                ");

                $deleteRole->execute([$userId]);

                $insertRole = $conn->prepare("
                    INSERT INTO user_roles (user_id, role_id)
                    VALUES (?, ?)
                ");

                $insertRole->execute([
                    $userId,
                    $newRoleId
                ]);

                $conn->commit();

                header("Location: users.php?success=updated");
                exit();

            } catch (Exception $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = $e->getMessage();

            } catch (PDOException $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = "Không thể cập nhật tài khoản. Vui lòng kiểm tra lại dữ liệu.";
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

    <title>Chỉnh sửa tài khoản</title>

    <!-- CSS chung -->
    <link rel="stylesheet" href="/assets/css/style.css?v=5">

    <style>
        /* ========================================
           GIAO DIỆN CHỈNH SỬA TÀI KHOẢN
        ======================================== */

        .edit-user-page {
            width: 100%;
            min-width: 0;
            padding: 25px;
        }

        /* Tiêu đề */
        .edit-user-page .page-heading {
            max-width: 750px;
            margin: 0 auto 22px;
            text-align: center;
        }

        .edit-user-page .page-heading h1 {
            font-size: 25px;
            margin-bottom: 8px;
            color: #172b4d;
        }

        .edit-user-page .page-heading p {
            color: #64748b;
            font-size: 14px;
        }

        /* Khung biểu mẫu */
        .edit-user-page .form-container {
            background: white;
            width: 100%;
            max-width: 750px;
            margin: 0 auto;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        /* Trường nhập */
        .edit-user-page .form-group {
            margin-bottom: 18px;
        }

        .edit-user-page .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 14px;
            color: #1e293b;
        }

        .edit-user-page .form-group input,
        .edit-user-page .form-group select {
            width: 100%;
            max-width: 100%;
            padding: 11px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 14px;
            outline: none;
            background: white;
        }

        .edit-user-page .form-group input:focus,
        .edit-user-page .form-group select:focus {
            border-color: #2563eb;
        }

        /* Ghi chú */
        .edit-user-page .form-note {
            margin-top: 6px;
            color: #64748b;
            font-size: 12px;
        }

        /* Thông báo lỗi */
        .edit-user-page .error-message {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        /* Nút chức năng */
        .edit-user-page .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 25px;
        }

        .edit-user-page .btn {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .edit-user-page .btn-save {
            background: #16a34a;
            color: white;
        }

        .edit-user-page .btn-save:hover {
            background: #15803d;
        }

        .edit-user-page .btn-back {
            background: #64748b;
            color: white;
        }

        .edit-user-page .btn-back:hover {
            background: #475569;
        }

        /* ========================================
           RESPONSIVE - ĐIỆN THOẠI
        ======================================== */

        @media (max-width: 700px) {

            .edit-user-page {
                padding: 15px;
            }

            .edit-user-page .page-heading h1 {
                font-size: 22px;
            }

            .edit-user-page .form-container {
                padding: 18px;
            }

            .edit-user-page .form-actions {
                flex-direction: column;
            }

            .edit-user-page .form-actions .btn {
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
    <main class="main-content edit-user-page">

        <div class="topbar">
            <strong>Hệ thống quản lý sự kiện QR</strong>
        </div>

        <div class="page-heading">
            <h1>Chỉnh sửa tài khoản</h1>
            <p>Cập nhật thông tin và vai trò của tài khoản.</p>
        </div>

        <div class="form-container">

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
                    <label for="role">Vai trò *</label>

                    <select id="role" name="role" required>

                        <option value="Admin"
                            <?= $currentRole === "Admin" ? "selected" : "" ?>>
                            Admin - Quản trị viên
                        </option>

                        <option value="Staff"
                            <?= $currentRole === "Staff" ? "selected" : "" ?>>
                            Staff - Nhân viên
                        </option>

                    </select>
                </div>

                <!-- Mật khẩu mới -->
                <div class="form-group">
                    <label for="password">Mật khẩu mới</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        placeholder="Để trống nếu không muốn đổi mật khẩu"
                    >

                    <p class="form-note">
                        Chỉ nhập khi muốn thay đổi mật khẩu.
                        Mật khẩu mới phải có ít nhất 8 ký tự.
                    </p>
                </div>

                <!-- Nút chức năng -->
                <div class="form-actions">

                    <button type="submit" class="btn btn-save">
                        Lưu thay đổi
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
