<?php
require_once "config/auth.php";

// Chỉ Admin được quản lý tài khoản
requireRole(["Admin"]);

// Tạo CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Lấy từ khóa tìm kiếm
$keyword = trim($_GET["keyword"] ?? "");

// Truy vấn danh sách tài khoản và vai trò
$sql = "
    SELECT
        u.user_id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        u.status,
        u.created_at,
        GROUP_CONCAT(
            DISTINCT r.role_name
            ORDER BY r.role_name
            SEPARATOR ', '
        ) AS roles
    FROM users u
    LEFT JOIN user_roles ur ON u.user_id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE
        u.full_name LIKE :keyword
        OR u.username LIKE :keyword
        OR u.email LIKE :keyword
        OR u.phone LIKE :keyword
    GROUP BY
        u.user_id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        u.status,
        u.created_at
    ORDER BY u.user_id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute([
    "keyword" => "%" . $keyword . "%"
]);

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hàm hiển thị dữ liệu an toàn
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý tài khoản</title>

    <!-- CSS dùng chung -->
    <link rel="stylesheet" href="/assets/css/style.css?v=4">

    <style>
        /* ========================================
           GIAO DIỆN RIÊNG TRANG QUẢN LÝ TÀI KHOẢN
        ======================================== */

        .main-content {
            padding: 25px;
        }

        .users-topbar {
            background: white;
            padding: 18px 22px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .page-heading {
            margin-bottom: 22px;
        }

        .page-heading h1 {
            font-size: 25px;
            margin-bottom: 8px;
            color: #172b4d;
        }

        .page-heading p {
            color: #64748b;
            font-size: 14px;
        }

        .user-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .search-form {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .search-form input {
            width: 300px;
            max-width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 14px;
        }

        .users-page .btn {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
            color: white;
            white-space: nowrap;
        }

        .users-page .btn-search {
            background: #2563eb;
        }

        .users-page .btn-add {
            background: #16a34a;
        }

        .users-page .btn-edit {
            background: #2563eb;
        }

        .users-page .btn-disable {
            background: #dc2626;
        }

        .users-page .btn-enable {
            background: #16a34a;
        }

        .users-page .btn-delete {
            background: #991b1b;
        }

        .users-page .btn:hover {
            opacity: 0.85;
        }

        .user-table-wrapper {
            width: 100%;
            background: white;
            border-radius: 10px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .user-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        .user-table th,
        .user-table td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }

        .user-table th {
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
            white-space: nowrap;
        }

        .user-table tbody tr:hover {
            background: #f8fafc;
        }

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-active {
            background: #dcfce7;
            color: #15803d;
        }

        .status-inactive {
            background: #fee2e2;
            color: #b91c1c;
        }

        .role-label {
            display: inline-block;
            background: #e0e7ff;
            color: #3730a3;
            padding: 5px 9px;
            border-radius: 5px;
            font-size: 12px;
        }

        .action-group {
            display: flex;
            gap: 7px;
            align-items: center;
            flex-wrap: wrap;
        }

        .action-group form {
            margin: 0;
        }

        .empty-message {
            text-align: center !important;
            padding: 30px !important;
            color: #64748b;
        }

        .users-page .message {
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .users-page .message-success {
            background: #dcfce7;
            color: #15803d;
        }

        .users-page .message-error {
            background: #fee2e2;
            color: #b91c1c;
        }

        /* ========================================
           RESPONSIVE ĐIỆN THOẠI
        ======================================== */

        @media (max-width: 700px) {

            .main-content {
                padding: 15px;
                width: 100%;
                min-width: 0;
            }

            .users-topbar {
                padding: 15px;
                margin-bottom: 20px;
            }

            .page-heading h1 {
                font-size: 22px;
            }

            .user-toolbar {
                align-items: stretch;
                flex-direction: column;
            }

            .search-form {
                display: flex;
                flex-direction: column;
                width: 100%;
            }

            .search-form input {
                width: 100%;
            }

            .users-page .btn-search,
            .users-page .btn-add {
                width: 100%;
                text-align: center;
            }

            .user-table-wrapper {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .action-group {
                flex-wrap: wrap;
            }
        }

        @media (max-width: 400px) {

            .main-content {
                padding: 10px;
            }

            .page-heading h1 {
                font-size: 20px;
            }
        }
    </style>

</head>

<body>

<div class="admin-container">

    <!-- MENU DÙNG CHUNG -->
    <?php include "includes/sidebar.php"; ?>

    <!-- NỘI DUNG CHÍNH -->
    <main class="main-content users-page">

        <div class="users-topbar">
            <strong>Hệ thống quản lý sự kiện QR</strong>
        </div>

        <div class="page-heading">

            <h1>Quản lý tài khoản</h1>

            <p>
                Quản lý tài khoản nhân viên và quyền truy cập hệ thống.
            </p>

        </div>

        <!-- Thông báo thành công -->
        <?php if (isset($_GET["success"]) && $_GET["success"] === "deleted"): ?>

            <div class="message message-success">
                Xóa tài khoản Staff thành công!
            </div>

        <?php endif; ?>

        <!-- Thông báo lỗi -->
        <?php if (isset($_GET["error"])): ?>

            <?php
            $messages = [
                "not_found" => "Không tìm thấy tài khoản.",
                "not_staff" => "Chỉ được phép xóa tài khoản Staff.",
                "self_delete" => "Không thể xóa tài khoản đang đăng nhập.",
                "has_data" => "Không thể xóa vì nhân viên đã tạo sự kiện hoặc thực hiện điểm danh.",
                "failed" => "Không thể xóa tài khoản. Vui lòng thử lại."
            ];

            $errorMessage = $messages[$_GET["error"]] ?? "Đã xảy ra lỗi.";
            ?>

            <div class="message message-error">
                <?= e($errorMessage) ?>
            </div>

        <?php endif; ?>

        <!-- Tìm kiếm và thêm tài khoản -->
        <div class="user-toolbar">

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="keyword"
                    placeholder="Tìm tên, username, email, số điện thoại..."
                    value="<?= e($keyword) ?>"
                >

                <button type="submit" class="btn btn-search">
                    Tìm kiếm
                </button>

            </form>

            <a href="add_user.php" class="btn btn-add">
                + Thêm tài khoản
            </a>

        </div>

        <!-- Bảng tài khoản -->
        <div class="user-table-wrapper">

            <table class="user-table">

                <thead>
                    <tr>
                        <th>STT</th>
                        <th>Họ và tên</th>
                        <th>Tên đăng nhập</th>
                        <th>Email</th>
                        <th>Số điện thoại</th>
                        <th>Vai trò</th>
                        <th>Trạng thái</th>
                        <th>Ngày tạo</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($users) > 0): ?>

                        <?php foreach ($users as $index => $user): ?>

                            <?php
                            $roles = array_filter(
                                array_map(
                                    "trim",
                                    explode(",", $user["roles"] ?? "")
                                )
                            );

                            $isStaffOnly = in_array("Staff", $roles, true)
                                && !in_array("Admin", $roles, true);
                            ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td><?= e($user["full_name"]) ?></td>

                                <td><?= e($user["username"]) ?></td>

                                <td><?= e($user["email"]) ?></td>

                                <td><?= e($user["phone"]) ?></td>

                                <td>
                                    <?php if (!empty($user["roles"])): ?>

                                        <span class="role-label">
                                            <?= e($user["roles"]) ?>
                                        </span>

                                    <?php else: ?>

                                        Chưa phân quyền

                                    <?php endif; ?>
                                </td>

                                <td>

                                    <?php if ($user["status"] === "ACTIVE"): ?>

                                        <span class="status status-active">
                                            Đang hoạt động
                                        </span>

                                    <?php else: ?>

                                        <span class="status status-inactive">
                                            Đã khóa
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= e($user["created_at"]) ?>
                                </td>

                                <td>

                                    <div class="action-group">

                                        <!-- Sửa tài khoản -->
                                        <a
                                            href="edit_user.php?id=<?= (int)$user["user_id"] ?>"
                                            class="btn btn-edit"
                                        >
                                            Sửa
                                        </a>

                                        <!-- Khóa / mở khóa -->
                                        <form
                                            method="POST"
                                            action="toggle_user_status.php"
                                            onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái tài khoản này?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?= (int)$user["user_id"] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION["csrf_token"]) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn <?= $user["status"] === "ACTIVE" ? "btn-disable" : "btn-enable" ?>"
                                            >
                                                <?= $user["status"] === "ACTIVE" ? "Khóa" : "Mở khóa" ?>
                                            </button>

                                        </form>

                                        <!-- Chỉ Staff mới có nút xóa -->
                                        <?php if ($isStaffOnly): ?>

                                            <form
                                                method="POST"
                                                action="delete_user.php"
                                                onsubmit="return confirm('Bạn có chắc chắn muốn XÓA VĨNH VIỄN tài khoản Staff này không?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="user_id"
                                                    value="<?= (int)$user["user_id"] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION["csrf_token"]) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn btn-delete"
                                                >
                                                    Xóa
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="empty-message">
                                Không tìm thấy tài khoản nào.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </main>

</div>

</body>
</html>
