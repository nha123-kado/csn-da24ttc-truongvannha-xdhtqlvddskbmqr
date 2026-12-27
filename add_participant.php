<?php
require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

$error = "";

$full_name = "";
$email = "";
$phone = "";
$student_id = "";
$organization = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $organization = trim($_POST["organization"] ?? "");

    if ($full_name === "") {
        $error = "Vui lòng nhập họ và tên!";

    } elseif (mb_strlen($full_name) > 150) {
        $error = "Họ và tên không được vượt quá 150 ký tự!";

    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email không đúng định dạng!";

    } elseif (strlen($email) > 150) {
        $error = "Email không được vượt quá 150 ký tự!";

    } elseif (strlen($phone) > 20) {
        $error = "Số điện thoại không được vượt quá 20 ký tự!";

    } elseif (strlen($student_id) > 50) {
        $error = "Mã sinh viên không được vượt quá 50 ký tự!";

    } elseif (mb_strlen($organization) > 150) {
        $error = "Đơn vị không được vượt quá 150 ký tự!";

    } else {

        try {
            $sql = "INSERT INTO participants
                    (full_name, email, phone, student_id, organization)
                    VALUES (:full_name, :email, :phone, :student_id, :organization)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":full_name" => $full_name,
                ":email" => $email ?: null,
                ":phone" => $phone ?: null,
                ":student_id" => $student_id ?: null,
                ":organization" => $organization ?: null
            ]);

            header("Location: participants.php?success=added");
            exit();

        } catch (PDOException $e) {
            $error = "Không thể thêm người tham gia. Vui lòng kiểm tra lại dữ liệu!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thêm người tham gia</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f1f5f9;
            display: block;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            min-height: 100vh;
            padding: 30px;
            display: flex;
            flex-direction: column;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 25px;
        }

        .topbar h2 {
            color: #1e293b;
            margin: 0;
        }

        .admin-info {
            padding: 10px 16px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .container {
            width: 100%;
            max-width: none;
            flex: 1;
            background: white;
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
        }

        .container h1 {
            color: #1e293b;
            margin-bottom: 10px;
            font-size: 28px;
        }

        .description {
            color: #64748b;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 22px;
            width: 100%;
        }

        label {
            display: block;
            margin-bottom: 9px;
            color: #334155;
            font-weight: bold;
            font-size: 15px;
        }

        input {
            width: 100%;
            padding: 15px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
            background: white;
        }

        input:focus {
            outline: none;
            border-color: #2563eb;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 22px;
            line-height: 1.5;
        }

        .buttons {
            display: flex;
            gap: 12px;
            margin-top: 28px;
            flex-wrap: wrap;
        }

        button, .back-button {
            padding: 14px 25px;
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

        .back-button:hover {
            background: #cbd5e1;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 18px;
            }

            .container {
                padding: 22px;
            }

            .container h1 {
                font-size: 23px;
            }

            .buttons {
                flex-direction: column;
            }

            .buttons button,
            .buttons a {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <h2>Thêm người tham gia</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"] ?? "Quản trị viên"
                    ) ?>
                </strong>
            </div>

        </header>

        <div class="container">

            <h1>Thêm người tham gia</h1>

            <p class="description">
                Nhập thông tin người tham gia vào hệ thống.
            </p>

            <?php if ($error !== ""): ?>
                <div class="error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="form-group">
                    <label>Họ và tên *</label>

                    <input
                        type="text"
                        name="full_name"
                        maxlength="150"
                        value="<?= htmlspecialchars($full_name) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Email</label>

                    <input
                        type="email"
                        name="email"
                        maxlength="150"
                        value="<?= htmlspecialchars($email) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Số điện thoại</label>

                    <input
                        type="text"
                        name="phone"
                        maxlength="20"
                        value="<?= htmlspecialchars($phone) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Mã sinh viên</label>

                    <input
                        type="text"
                        name="student_id"
                        maxlength="50"
                        value="<?= htmlspecialchars($student_id) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Đơn vị / Tổ chức</label>

                    <input
                        type="text"
                        name="organization"
                        maxlength="150"
                        value="<?= htmlspecialchars($organization) ?>"
                    >
                </div>

                <div class="buttons">

                    <button type="submit">
                        Lưu thông tin
                    </button>

                    <a href="participants.php" class="back-button">
                        Quay lại
                    </a>

                </div>

            </form>

        </div>

    </main>

</div>

</body>
</html>
