<?php
require_once "../config/database.php";

$full_name = "Quản trị viên";
$username = "admin";
$password = "Admin@123";
$email = "admin@gmail.com";

try {
    $conn->beginTransaction();

    // 1. Kiểm tra quyền Admin
    $role = $conn->prepare(
        "SELECT role_id FROM roles WHERE role_name = ?"
    );
    $role->execute(["Admin"]);

    $role_id = $role->fetchColumn();

    // Nếu chưa có quyền Admin thì tạo mới
    if (!$role_id) {
        $insert_role = $conn->prepare(
            "INSERT INTO roles (role_name, description)
             VALUES (?, ?)"
        );

        $insert_role->execute([
            "Admin",
            "Quản trị toàn bộ hệ thống"
        ]);

        $role_id = $conn->lastInsertId();
    }

    // 2. Kiểm tra tài khoản admin
    $check = $conn->prepare(
        "SELECT user_id FROM users WHERE username = ?"
    );
    $check->execute([$username]);

    if ($check->fetch()) {
        throw new Exception("Tai khoan admin da ton tai!");
    }

    // 3. Tạo tài khoản
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    $sql = "INSERT INTO users
            (full_name, username, password_hash, email, status)
            VALUES (?, ?, ?, ?, 'ACTIVE')";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        $full_name,
        $username,
        $password_hash,
        $email
    ]);

    $user_id = $conn->lastInsertId();

    // 4. Gán quyền Admin cho tài khoản
    $assign = $conn->prepare(
        "INSERT INTO user_roles (user_id, role_id)
         VALUES (?, ?)"
    );

    $assign->execute([$user_id, $role_id]);

    $conn->commit();

    echo "TAO TAI KHOAN ADMIN THANH CONG!";

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    echo "LOI: " . $e->getMessage();
}
?>
