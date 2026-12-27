<?php
session_start();

require_once "config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit();
}

$username = trim($_POST["username"] ?? "");
$password = $_POST["password"] ?? "";

$sql = "
    SELECT
        user_id,
        full_name,
        username,
        password_hash,
        status
    FROM users
    WHERE username = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->execute([$username]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && password_verify($password, $user["password_hash"])) {

    // Kiểm tra trạng thái tài khoản
    if (strtoupper($user["status"]) !== "ACTIVE") {
        die("Tài khoản đã bị khóa!");
    }

    // Lấy danh sách vai trò của tài khoản
    $role_sql = "
        SELECT r.role_name
        FROM user_roles ur
        INNER JOIN roles r
            ON ur.role_id = r.role_id
        WHERE ur.user_id = ?
    ";

    $role_stmt = $conn->prepare($role_sql);
    $role_stmt->execute([$user["user_id"]]);

    $roles = $role_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Tài khoản chưa được phân quyền
    if (empty($roles)) {
        die("Tài khoản chưa được phân quyền!");
    }

    // Tạo session mới
    session_regenerate_id(true);

    $_SESSION["user_id"] = $user["user_id"];
    $_SESSION["username"] = $user["username"];
    $_SESSION["full_name"] = $user["full_name"];
    $_SESSION["roles"] = $roles;

    header("Location: dashboard.php");
    exit();

} else {

    echo "Tên đăng nhập hoặc mật khẩu không chính xác!";
    echo '<br><a href="index.php">Quay lại đăng nhập</a>';
}
