<?php
date_default_timezone_set("Asia/Ho_Chi_Minh");

require_once "config/auth.php";
requireRole(["Admin"]);

// Kiểm tra ID đăng ký
if (
    !isset($_GET["id"]) ||
    !ctype_digit($_GET["id"]) ||
    (int)$_GET["id"] <= 0
) {
    header("Location: registrations.php");
    exit();
}

$id = (int)$_GET["id"];

// Lấy thông tin đăng ký
$stmt = $conn->prepare("
    SELECT
        r.registration_id,
        r.registration_status,
        e.event_name,
        p.full_name
    FROM registrations r
    INNER JOIN events e ON r.event_id = e.event_id
    INNER JOIN participants p ON r.participant_id = p.participant_id
    WHERE r.registration_id = ?
");

$stmt->execute([$id]);
$registration = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$registration) {
    header("Location: registrations.php");
    exit();
}

$error = "";

// Xử lý xác nhận xóa
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {
        // Kiểm tra dữ liệu điểm danh liên quan
        $check = $conn->prepare("
            SELECT COUNT(*)
            FROM attendances
            WHERE registration_id = ?
        ");

        $check->execute([$id]);

        if ($check->fetchColumn() > 0) {

            $error = "Không thể xóa đăng ký này vì đã có dữ liệu điểm danh liên quan.";

        } else {

            $conn->beginTransaction();

            // Xóa mã QR trước
            $deleteQR = $conn->prepare("
                DELETE FROM qr_codes
                WHERE registration_id = ?
            ");

            $deleteQR->execute([$id]);

            // Xóa đăng ký
            $delete = $conn->prepare("
                DELETE FROM registrations
                WHERE registration_id = ?
            ");

            $delete->execute([$id]);

            if ($delete->rowCount() > 0) {

                $conn->commit();

                header("Location: registrations.php?success=deleted");
                exit();

            } else {

                $conn->rollBack();

                $error = "Không tìm thấy đăng ký cần xóa.";
            }
        }

    } catch (PDOException $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $error = "Không thể xóa đăng ký. Vui lòng kiểm tra dữ liệu liên quan.";
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Xóa đăng ký</title>

    <!-- CSS dùng chung -->
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Trang xác nhận xóa đăng ký */

        .delete-page {
            width: 100%;
            min-width: 0;
            padding: 30px;
        }

        .delete-topbar {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            margin-bottom: 25px;
        }

        .delete-admin-info {
            padding: 11px 18px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            font-weight: bold;
            color: #334155;
        }

        .delete-card {
            width: 100%;
            max-width: 600px;
            margin: 35px auto;
            padding: 35px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.08);
            text-align: center;
        }

        .delete-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }

        .delete-card h2 {
            color: #dc2626;
            margin-bottom: 18px;
            font-size: 24px;
        }

        .delete-description {
            color: #64748b;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .delete-info {
            padding: 20px;
            margin: 20px 0;
            background: #f8fafc;
            border-radius: 9px;
            text-align: left;
            line-height: 2;
            overflow-wrap: anywhere;
            color: #334155;
        }

        .delete-info strong {
            color: #172b4d;
        }

        .delete-warning {
            color: #b91c1c;
            background: #fee2e2;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 15px;
            line-height: 1.6;
            text-align: left;
        }

        .delete-actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }

        .delete-actions a,
        .delete-actions button {
            flex: 1;
            min-width: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 13px 16px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s;
        }

        .delete-back {
            color: #334155;
            background: #e2e8f0;
        }

        .delete-back:hover {
            background: #cbd5e1;
        }

        .delete-confirm {
            color: white;
            background: #dc2626;
        }

        .delete-confirm:hover {
            background: #b91c1c;
        }

        .delete-actions form {
            flex: 1;
            min-width: 0;
            display: flex;
        }

        .delete-actions form button {
            width: 100%;
        }

        @media (max-width: 768px) {
            .delete-page {
                padding: 15px;
            }

            .delete-card {
                margin: 20px auto;
                padding: 25px 20px;
            }
        }

        @media (max-width: 480px) {
            .delete-actions {
                flex-direction: column;
            }

            .delete-actions a,
            .delete-actions button {
                width: 100%;
                min-height: 45px;
            }

            .delete-card h2 {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <!-- Thanh menu -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Nội dung chính -->
    <main class="main-content">

        <div class="delete-page">

            <!-- Thông tin Admin -->
            <div class="delete-topbar">
                <div class="delete-admin-info">
                    Xin chào,
                    <?= htmlspecialchars(
                        $_SESSION["full_name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </div>
            </div>

            <!-- Khung xác nhận xóa -->
            <div class="delete-card">

                <div class="delete-icon">⚠️</div>

                <h2>Xác nhận xóa đăng ký</h2>

                <p class="delete-description">
                    Bạn có chắc chắn muốn xóa lượt đăng ký này không?
                </p>

                <!-- Thông tin đăng ký -->
                <div class="delete-info">

                    <strong>Mã đăng ký:</strong>
                    <?= (int)$registration["registration_id"] ?>
                    <br>

                    <strong>Sự kiện:</strong>
                    <?= htmlspecialchars(
                        $registration["event_name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                    <br>

                    <strong>Người tham gia:</strong>
                    <?= htmlspecialchars(
                        $registration["full_name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                    <br>

                    <strong>Trạng thái:</strong>
                    <?= $registration["registration_status"] === "REGISTERED"
                        ? "Đã đăng ký"
                        : "Đã hủy" ?>

                </div>

                <!-- Thông báo lỗi -->
                <?php if ($error !== ""): ?>

                    <div class="delete-warning">
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>
                    </div>

                <?php endif; ?>

                <!-- Các nút chức năng -->
                <div class="delete-actions">

                    <a href="registrations.php" class="delete-back">
                        Quay lại
                    </a>

                    <form method="POST">

                        <button
                            type="submit"
                            class="delete-confirm"
                            onclick="return confirm('Bạn chắc chắn muốn xóa đăng ký này?')"
                        >
                            Xác nhận xóa
                        </button>

                    </form>

                </div>

            </div>

        </div>

    </main>

</div>

</body>
</html>
