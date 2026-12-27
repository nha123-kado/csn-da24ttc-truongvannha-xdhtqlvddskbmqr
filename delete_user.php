<?php
require_once "config/auth.php";

// Chỉ Admin được xóa tài khoản
requireRole(["Admin"]);

// Chỉ chấp nhận POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: users.php");
    exit();
}

// Kiểm tra CSRF
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrfToken)
) {
    header("Location: users.php?error=failed");
    exit();
}

// Lấy ID tài khoản
$userId = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);

if (!$userId || $userId <= 0) {
    header("Location: users.php?error=not_found");
    exit();
}

// Không cho phép xóa chính mình
if ($userId == $_SESSION["user_id"]) {
    header("Location: users.php?error=self_delete");
    exit();
}

try {

    $conn->beginTransaction();

    // Kiểm tra tài khoản tồn tại
    $stmt = $conn->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$userId]);

    if (!$stmt->fetch()) {
        $conn->rollBack();
        header("Location: users.php?error=not_found");
        exit();
    }

    // Lấy vai trò tài khoản
    $stmt = $conn->prepare("
        SELECT r.role_name
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.role_id
        WHERE ur.user_id = ?
    ");

    $stmt->execute([$userId]);

    $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Chỉ cho phép xóa Staff, không cho xóa Admin
    if (
        !in_array("Staff", $roles, true) ||
        in_array("Admin", $roles, true)
    ) {
        $conn->rollBack();
        header("Location: users.php?error=not_staff");
        exit();
    }

    // Kiểm tra nhân viên có tạo sự kiện hay không
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM events
        WHERE created_by = ?
    ");

    $stmt->execute([$userId]);

    $createdEvents = (int)$stmt->fetchColumn();

    // Kiểm tra nhân viên có thực hiện điểm danh hay không
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM attendances
        WHERE checked_by = ?
    ");

    $stmt->execute([$userId]);

    $checkedAttendances = (int)$stmt->fetchColumn();

    // Nếu đã có dữ liệu liên quan thì không xóa
    if ($createdEvents > 0 || $checkedAttendances > 0) {

        $conn->rollBack();

        header("Location: users.php?error=has_data");
        exit();
    }

    // Xóa liên kết vai trò
    $stmt = $conn->prepare("
        DELETE FROM user_roles
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    // Xóa tài khoản
    $stmt = $conn->prepare("
        DELETE FROM users
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    // Hoàn tất giao dịch
    $conn->commit();

    header("Location: users.php?success=deleted");
    exit();

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    header("Location: users.php?error=failed");
    exit();

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    header("Location: users.php?error=failed");
    exit();
}

