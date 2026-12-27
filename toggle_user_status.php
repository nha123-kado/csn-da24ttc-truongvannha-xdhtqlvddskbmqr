<?php
require_once "config/auth.php";

// Chỉ Admin được khóa/mở khóa tài khoản
requireRole(["Admin"]);

// Chỉ chấp nhận POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: users.php");
    exit();
}

// Kiểm tra CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrfToken)
) {
    exit("Yêu cầu không hợp lệ. Vui lòng quay lại và thử lại.");
}

// Kiểm tra ID tài khoản
$userId = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);

if (!$userId || $userId <= 0) {
    header("Location: users.php");
    exit();
}

// Không cho phép tự khóa tài khoản
if ((int)$userId === (int)$_SESSION["user_id"]) {
    header("Location: users.php?error=self");
    exit();
}

try {
    $conn->beginTransaction();

    // Lấy thông tin tài khoản và khóa bản ghi để tránh cập nhật đồng thời
    $stmt = $conn->prepare("
        SELECT
            u.user_id,
            u.status,
            r.role_name
        FROM users u
        LEFT JOIN user_roles ur ON u.user_id = ur.user_id
        LEFT JOIN roles r ON ur.role_id = r.role_id
        WHERE u.user_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $conn->rollBack();
        header("Location: users.php?error=notfound");
        exit();
    }

    // Xác định trạng thái mới
    if ($user["status"] === "ACTIVE") {

        // Nếu là Admin, kiểm tra còn Admin hoạt động khác không
        if ($user["role_name"] === "Admin") {

            $adminStmt = $conn->prepare("
                SELECT COUNT(DISTINCT u.user_id)
                FROM users u
                JOIN user_roles ur ON u.user_id = ur.user_id
                JOIN roles r ON ur.role_id = r.role_id
                WHERE r.role_name = 'Admin'
                  AND u.status = 'ACTIVE'
                  AND u.user_id <> ?
            ");

            $adminStmt->execute([$userId]);
            $otherActiveAdmins = (int)$adminStmt->fetchColumn();

            if ($otherActiveAdmins < 1) {
                $conn->rollBack();
                header("Location: users.php?error=lastadmin");
                exit();
            }
        }

        $newStatus = "INACTIVE";
        $message = "disabled";

    } else {

        $newStatus = "ACTIVE";
        $message = "enabled";
    }

    // Cập nhật trạng thái
    $update = $conn->prepare("
        UPDATE users
        SET status = ?
        WHERE user_id = ?
    ");

    $update->execute([$newStatus, $userId]);

    $conn->commit();

    header("Location: users.php?success=" . $message);
    exit();

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    header("Location: users.php?error=database");
    exit();
}

