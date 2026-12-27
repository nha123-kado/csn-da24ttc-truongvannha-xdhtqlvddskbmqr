<?php
require_once "config/auth.php";
requireRole(["Admin"]);

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $type_name = trim($_POST["type_name"] ?? "");

    if ($type_name === "") {
        $error = "Vui lòng nhập tên loại sự kiện!";
    } else {
        // Kiểm tra loại sự kiện đã tồn tại
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM event_types WHERE type_name = ?"
        );
        $stmt->execute([$type_name]);

        if ($stmt->fetchColumn() > 0) {
            $error = "Loại sự kiện này đã tồn tại!";
        } else {
            // Thêm loại sự kiện
            $stmt = $conn->prepare(
                "INSERT INTO event_types (type_name) VALUES (?)"
            );
            $stmt->execute([$type_name]);

            header("Location: event_types.php");
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm loại sự kiện</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        body {
            display: block;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            padding: 30px;
        }

        .topbar {
            margin-bottom: 25px;
        }

        .form-container {
            max-width: 600px;
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .form-container label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-container input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .btn-submit, .btn-back {
            display: inline-block;
            padding: 10px 18px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .btn-submit {
            background: #2563eb;
            color: white;
        }

        .btn-back {
            background: #64748b;
            color: white;
            margin-left: 8px;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 18px;
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <div class="topbar">
            <h2>Thêm loại sự kiện</h2>
        </div>

        <div class="form-container">

            <?php if ($error !== ""): ?>
                <div class="error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <label for="type_name">Tên loại sự kiện</label>

                <input
                    type="text"
                    id="type_name"
                    name="type_name"
                    placeholder="Nhập tên loại sự kiện..."
                    value="<?= htmlspecialchars($_POST["type_name"] ?? "") ?>"
                    required
                >

                <button type="submit" class="btn-submit">
                    Thêm loại sự kiện
                </button>

                <a href="event_types.php" class="btn-back">
                    Quay lại
                </a>

            </form>

        </div>

    </main>

</div>

</body>
</html>
