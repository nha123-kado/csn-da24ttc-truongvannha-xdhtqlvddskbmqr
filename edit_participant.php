<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Kiểm tra ID
if (!isset($_GET["id"]) || !ctype_digit($_GET["id"]) || (int)$_GET["id"] <= 0) {
    die("ID người tham gia không hợp lệ!");
}

$id = (int) $_GET["id"];

// Lấy thông tin người tham gia
$stmt = $conn->prepare(
    "SELECT * FROM participants WHERE participant_id = :id"
);
$stmt->execute([":id" => $id]);

$participant = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$participant) {
    die("Không tìm thấy người tham gia!");
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $organization = trim($_POST["organization"] ?? "");

    // Giữ lại dữ liệu vừa nhập
    $participant = [
        "full_name" => $full_name,
        "email" => $email,
        "phone" => $phone,
        "student_id" => $student_id,
        "organization" => $organization
    ];

    if ($full_name === "") {
        $error = "Vui lòng nhập họ và tên!";
    } elseif (mb_strlen($full_name) > 150) {
        $error = "Họ và tên không được vượt quá 150 ký tự!";
    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Địa chỉ email không hợp lệ!";
    } elseif (strlen($email) > 150) {
        $error = "Email không được vượt quá 150 ký tự!";
    } elseif (strlen($phone) > 20) {
        $error = "Số điện thoại không được vượt quá 20 ký tự!";
    } elseif (strlen($student_id) > 50) {
        $error = "Mã sinh viên không được vượt quá 50 ký tự!";
    } elseif (mb_strlen($organization) > 150) {
        $error = "Đơn vị / Tổ chức không được vượt quá 150 ký tự!";
    } else {
        try {
            $sql = "UPDATE participants SET
                        full_name = :full_name,
                        email = :email,
                        phone = :phone,
                        student_id = :student_id,
                        organization = :organization
                    WHERE participant_id = :id";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":full_name" => $full_name,
                ":email" => $email ?: null,
                ":phone" => $phone ?: null,
                ":student_id" => $student_id ?: null,
                ":organization" => $organization ?: null,
                ":id" => $id
            ]);

            header("Location: participants.php?success=updated");
            exit();

        } catch (PDOException $e) {
            $error = "Không thể cập nhật thông tin người tham gia!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sửa người tham gia</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f1f5f9;
            padding: 35px 15px;
        }

        .container {
            max-width: 650px;
            margin: auto;
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
        }

        h2 {
            color: #1e293b;
            margin-bottom: 8px;
        }

        .description {
            color: #64748b;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
        }

        input:focus {
            outline: none;
            border-color: #2563eb;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .buttons {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }

        button, .back-button {
            padding: 12px 20px;
            border: none;
            border-radius: 7px;
            font-size: 15px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
        }

        button {
            background: #2563eb;
            color: white;
        }

        button:hover {
            background: #1d4ed8;
        }

        .back-button {
            background: #e2e8f0;
            color: #334155;
        }
    </style>
</head>

<body>
<div class="container">

    <h2>Sửa thông tin người tham gia</h2>
    <p class="description">Cập nhật thông tin bên dưới.</p>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <div class="form-group">
            <label>Họ và tên *</label>
            <input type="text" name="full_name"
                maxlength="150"
                value="<?= htmlspecialchars($participant["full_name"] ?? "") ?>"
                required>
        </div>

        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email"
                maxlength="150"
                value="<?= htmlspecialchars($participant["email"] ?? "") ?>">
        </div>

        <div class="form-group">
            <label>Số điện thoại</label>
            <input type="text" name="phone"
                maxlength="20"
                value="<?= htmlspecialchars($participant["phone"] ?? "") ?>">
        </div>

        <div class="form-group">
            <label>Mã sinh viên</label>
            <input type="text" name="student_id"
                maxlength="50"
                value="<?= htmlspecialchars($participant["student_id"] ?? "") ?>">
        </div>

        <div class="form-group">
            <label>Đơn vị / Tổ chức</label>
            <input type="text" name="organization"
                maxlength="150"
                value="<?= htmlspecialchars($participant["organization"] ?? "") ?>">
        </div>

        <div class="buttons">
            <button type="submit">Lưu thay đổi</button>
            <a href="participants.php" class="back-button">Quay lại</a>
        </div>

    </form>
</div>
</body>
</html>
