<?php
require_once "config/auth.php";

// Chỉ Admin được phép xóa sự kiện
requireRole(["Admin"]);

// Kiểm tra mã sự kiện
if (
    !isset($_GET["id"]) ||
    !ctype_digit($_GET["id"]) ||
    (int)$_GET["id"] <= 0
) {
    die("Mã sự kiện không hợp lệ!");
}

$event_id = (int)$_GET["id"];

// Kiểm tra sự kiện tồn tại
$stmt = $conn->prepare(
    "SELECT * FROM events WHERE event_id = ?"
);
$stmt->execute([$event_id]);

$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    die("Không tìm thấy sự kiện!");
}

$error = "";

// Xử lý xác nhận xóa
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {
        $conn->beginTransaction();

        // 1. Xóa lượt điểm danh
        $stmt = $conn->prepare("
            DELETE FROM attendances
            WHERE registration_id IN (
                SELECT registration_id
                FROM registrations
                WHERE event_id = ?
            )
        ");
        $stmt->execute([$event_id]);

        // 2. Xóa mã QR
        $stmt = $conn->prepare("
            DELETE FROM qr_codes
            WHERE registration_id IN (
                SELECT registration_id
                FROM registrations
                WHERE event_id = ?
            )
        ");
        $stmt->execute([$event_id]);

        // 3. Xóa đăng ký
        $stmt = $conn->prepare("
            DELETE FROM registrations
            WHERE event_id = ?
        ");
        $stmt->execute([$event_id]);

        // 4. Xóa phiên sự kiện
        $stmt = $conn->prepare("
            DELETE FROM event_sessions
            WHERE event_id = ?
        ");
        $stmt->execute([$event_id]);

        // 5. Xóa sự kiện
        $stmt = $conn->prepare("
            DELETE FROM events
            WHERE event_id = ?
        ");
        $stmt->execute([$event_id]);

        // Kiểm tra sự kiện có được xóa không
        if ($stmt->rowCount() === 0) {
            throw new Exception("Không thể xóa sự kiện!");
        }

        // Hoàn tất giao dịch
        $conn->commit();

        header("Location: events.php");
        exit();

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $error = "Lỗi khi xóa sự kiện: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Xác nhận xóa sự kiện</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            display: block;
            margin: 0;
            padding: 0;
            min-height: 100vh;
            background: #f1f5f9;
            font-family: Arial, sans-serif;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 35px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .delete-wrapper {
            width: 100%;
            max-width: 500px;
            padding: 20px;
        }

        .delete-card {
            background: #ffffff;
            padding: 40px 35px;
            border-radius: 16px;
            text-align: center;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.08);
        }

        .warning-icon {
            width: 75px;
            height: 75px;
            margin: 0 auto 22px;
            border-radius: 50%;
            background: #fee2e2;
            color: #dc2626;
            font-size: 40px;
            font-weight: bold;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .delete-card h1 {
            font-size: 25px;
            color: #1e293b;
            margin: 0 0 15px;
        }

        .description {
            color: #64748b;
            font-size: 14px;
            line-height: 1.7;
        }

        .event-name {
            margin: 22px 0;
            padding: 18px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            color: #1e293b;
            font-size: 17px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .warning-message {
            background: #fff7ed;
            color: #c2410c;
            padding: 15px;
            border-radius: 9px;
            font-size: 13px;
            line-height: 1.7;
            text-align: left;
            margin-bottom: 25px;
        }

        .form-error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
            overflow-wrap: anywhere;
        }

        .delete-actions {
            display: flex;
            gap: 12px;
        }

        .delete-actions button,
        .delete-actions a {
            flex: 1;
            padding: 14px 10px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            transition: 0.2s;
            text-align: center;
        }

        .confirm-delete {
            background: #dc2626;
            color: white;
        }

        .confirm-delete:hover {
            background: #b91c1c;
        }

        .cancel-delete {
            background: #e2e8f0;
            color: #334155;
        }

        .cancel-delete:hover {
            background: #cbd5e1;
        }

        @media (max-width: 700px) {
            .main-content {
                padding: 15px;
            }
        }

        @media (max-width: 450px) {
            .delete-card {
                padding: 30px 20px;
            }

            .delete-actions {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

    <div class="admin-container">

        <?php include "includes/sidebar.php"; ?>

        <main class="main-content">

            <div class="delete-wrapper">

                <div class="delete-card">

                    <div class="warning-icon">!</div>

                    <h1>Xác nhận xóa sự kiện</h1>

                    <?php if ($error !== ""): ?>
                        <p class="form-error">
                            <?php
                            echo htmlspecialchars(
                                $error,
                                ENT_QUOTES,
                                "UTF-8"
                            );
                            ?>
                        </p>
                    <?php endif; ?>

                    <p class="description">
                        Bạn có chắc chắn muốn xóa sự kiện này không?
                        Vui lòng kiểm tra thông tin trước khi tiếp tục.
                    </p>

                    <div class="event-name">
                        <?php
                        echo htmlspecialchars(
                            $event["event_name"],
                            ENT_QUOTES,
                            "UTF-8"
                        );
                        ?>
                    </div>

                    <div class="warning-message">
                        <strong>⚠ Lưu ý quan trọng:</strong>
                        <br>
                        Thao tác này sẽ xóa sự kiện cùng các dữ liệu
                        đăng ký, mã QR, lượt điểm danh và phiên sự kiện
                        liên quan.
                        <br>
                        Dữ liệu đã xóa không thể khôi phục bằng giao diện này.
                    </div>

                    <form method="POST" class="delete-actions">

                        <a href="events.php" class="cancel-delete">
                            HỦY BỎ
                        </a>

                        <button type="submit" class="confirm-delete">
                            XÁC NHẬN XÓA
                        </button>

                    </form>

                </div>

            </div>

        </main>

    </div>

</body>
</html>
