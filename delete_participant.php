<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Kiểm tra ID người tham gia
if (
    !isset($_GET["id"]) ||
    !ctype_digit($_GET["id"]) ||
    (int)$_GET["id"] <= 0
) {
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

    // Kiểm tra người tham gia đã đăng ký sự kiện chưa
    $check = $conn->prepare(
        "SELECT COUNT(*) FROM registrations
         WHERE participant_id = :id"
    );

    $check->execute([":id" => $id]);

    $registration_count = $check->fetchColumn();

    if ($registration_count > 0) {
        $error = "Không thể xóa người tham gia này vì đã có dữ liệu đăng ký sự kiện.";
    } else {
        try {
            // Xóa người tham gia
            $stmt = $conn->prepare(
                "DELETE FROM participants
                 WHERE participant_id = :id"
            );

            $stmt->execute([":id" => $id]);

            if ($stmt->rowCount() > 0) {
                header("Location: participants.php?success=deleted");
                exit();
            } else {
                $error = "Không tìm thấy người tham gia để xóa!";
            }

        } catch (PDOException $e) {
            $error = "Không thể xóa người tham gia!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xóa người tham gia</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f1f5f9;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 500px;
            background: white;
            padding: 35px;
            border-radius: 14px;
            text-align: center;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .icon {
            font-size: 45px;
            margin-bottom: 15px;
        }

        h2 {
            color: #1e293b;
            margin-bottom: 15px;
        }

        .info {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
            color: #334155;
            line-height: 1.7;
        }

        .warning {
            color: #64748b;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            line-height: 1.5;
        }

        .buttons {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 20px;
        }

        button, .back-button {
            padding: 12px 20px;
            border: none;
            border-radius: 7px;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
        }

        button {
            background: #dc2626;
            color: white;
        }

        button:hover {
            background: #b91c1c;
        }

        .back-button {
            background: #e2e8f0;
            color: #334155;
        }

        .back-button:hover {
            background: #cbd5e1;
        }
    </style>
</head>

<body>

<div class="container">

    <div class="icon">⚠️</div>

    <h2>Xác nhận xóa người tham gia</h2>

    <p class="warning">
        Bạn có chắc chắn muốn xóa người tham gia này không?
    </p>

    <div class="info">
        <strong>
            <?= htmlspecialchars($participant["full_name"]) ?>
        </strong>

        <br>

        Mã người tham gia:
        <?= htmlspecialchars((string)$participant["participant_id"]) ?>

        <br>

        Email:
        <?= htmlspecialchars($participant["email"] ?? "Chưa có") ?>

        <br>

        Số điện thoại:
        <?= htmlspecialchars($participant["phone"] ?? "Chưa có") ?>
    </div>

    <?php if ($error !== ""): ?>

        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php else: ?>

        <p class="warning">
            Thao tác xóa không thể hoàn tác.
        </p>

    <?php endif; ?>

    <div class="buttons">

        <a href="participants.php" class="back-button">
            Quay lại
        </a>

        <?php if ($error === ""): ?>

            <form method="POST">
                <button
                    type="submit"
                    onclick="return confirm('Bạn chắc chắn muốn xóa người tham gia này?')">
                    Xác nhận xóa
                </button>
            </form>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
