<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Chỉ cho phép POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: qr_codes.php");
    exit();
}

// Lấy dữ liệu
$qr_id = filter_input(INPUT_POST, "qr_id", FILTER_VALIDATE_INT);
$csrf_token = $_POST["csrf_token"] ?? "";

// Kiểm tra mã QR
if (!$qr_id || $qr_id <= 0) {
    header("Location: qr_codes.php?error=invalid");
    exit();
}

// Kiểm tra CSRF
if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrf_token)
) {
    header("Location: qr_codes.php?error=csrf");
    exit();
}

try {

    // Bắt đầu giao dịch
    $conn->beginTransaction();

    // Kiểm tra mã QR có tồn tại không
    $stmt = $conn->prepare("
        SELECT qr_id
        FROM qr_codes
        WHERE qr_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$qr_id]);

    $qr = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$qr) {
        $conn->rollBack();

        header("Location: qr_codes.php?error=notfound");
        exit();
    }

    // Giữ nguyên lịch sử điểm danh
    // Chỉ ngắt liên kết với mã QR sắp xóa
    $stmt = $conn->prepare("
        UPDATE attendances
        SET qr_id = NULL
        WHERE qr_id = ?
    ");

    $stmt->execute([$qr_id]);

    // Xóa mã QR
    $stmt = $conn->prepare("
        DELETE FROM qr_codes
        WHERE qr_id = ?
    ");

    $stmt->execute([$qr_id]);

    // Hoàn tất giao dịch
    $conn->commit();

    header("Location: qr_codes.php?success=deleted");
    exit();

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("Lỗi xóa mã QR: " . $e->getMessage());

    header("Location: qr_codes.php?error=delete_failed");
    exit();
}

