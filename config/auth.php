<?php

// Khởi động session nếu chưa được khởi động
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kết nối cơ sở dữ liệu
require_once __DIR__ . "/database.php";

/**
 * Kiểm tra người dùng đã đăng nhập chưa
 */
function requireLogin()
{
    if (!isset($_SESSION["user_id"])) {
        header("Location: index.php");
        exit();
    }
}

/**
 * Lấy danh sách vai trò của tài khoản hiện tại
 */
function getUserRoles()
{
    global $conn;

    static $roles = null;

    if ($roles !== null) {
        return $roles;
    }

    if (!isset($_SESSION["user_id"])) {
        $roles = [];
        return $roles;
    }

    $sql = "SELECT r.role_name
            FROM user_roles ur
            JOIN roles r ON ur.role_id = r.role_id
            WHERE ur.user_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$_SESSION["user_id"]]);

    $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

    return $roles;
}

/**
 * Kiểm tra tài khoản có vai trò được yêu cầu không
 */
function hasRole($roleName)
{
    return in_array($roleName, getUserRoles(), true);
}

/**
 * Chỉ cho phép các vai trò được chỉ định truy cập
 */
function requireRole($allowedRoles)
{
    requireLogin();

    $userRoles = getUserRoles();

    foreach ($allowedRoles as $role) {
        if (in_array($role, $userRoles, true)) {
            return;
        }
    }

    http_response_code(403);
    exit("Ban khong co quyen truy cap chuc nang nay!");
}
