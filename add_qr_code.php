<?php
require_once "config/auth.php";
requireRole(["Admin"]);

date_default_timezone_set("Asia/Ho_Chi_Minh");

$error = "";
$registration_id = "";

// Lấy danh sách đăng ký chưa có mã QR
$stmt = $conn->query("
    SELECT
        r.registration_id,
        e.event_name,
        p.full_name,
        e.start_time,
        e.end_time
    FROM registrations r
    INNER JOIN events e
        ON r.event_id = e.event_id
    INNER JOIN participants p
        ON r.participant_id = p.participant_id
    LEFT JOIN qr_codes q
        ON r.registration_id = q.registration_id
    WHERE r.registration_status = 'REGISTERED'
      AND q.qr_id IS NULL
      AND e.start_time IS NOT NULL
      AND e.end_time IS NOT NULL
      AND e.end_time > e.start_time
    ORDER BY r.registration_id DESC
");

$registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Xử lý khi gửi biểu mẫu
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $registration_id = trim($_POST["registration_id"] ?? "");

    if (
        $registration_id === "" ||
        !ctype_digit($registration_id) ||
        (int)$registration_id <= 0
    ) {

        $error = "Vui lòng chọn đăng ký cần tạo mã QR!";

    } else {

        try {

            $conn->beginTransaction();

            // 1. Khóa đăng ký và lấy thông tin sự kiện
            $check = $conn->prepare("
                SELECT
                    r.registration_id,
                    r.registration_status,
                    e.event_name,
                    e.start_time,
                    e.end_time
                FROM registrations r
                INNER JOIN events e
                    ON r.event_id = e.event_id
                WHERE r.registration_id = ?
                FOR UPDATE
            ");

            $check->execute([(int)$registration_id]);

            $registration = $check->fetch(PDO::FETCH_ASSOC);

            if (!$registration) {
                throw new Exception(
                    "Đăng ký hoặc sự kiện không tồn tại!"
                );
            }

            // 2. Kiểm tra trạng thái đăng ký
            if ($registration["registration_status"] !== "REGISTERED") {
                throw new Exception(
                    "Đăng ký đã bị hủy, không thể tạo mã QR!"
                );
            }

            // 3. Kiểm tra thời gian sự kiện
            if (
                empty($registration["start_time"]) ||
                empty($registration["end_time"])
            ) {
                throw new Exception(
                    "Sự kiện chưa được thiết lập đầy đủ thời gian!"
                );
            }

            $start_time = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $registration["start_time"],
                new DateTimeZone("Asia/Ho_Chi_Minh")
            );

            $end_time = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $registration["end_time"],
                new DateTimeZone("Asia/Ho_Chi_Minh")
            );

            if (
                !$start_time ||
                !$end_time ||
                $start_time->format("Y-m-d H:i:s") !== $registration["start_time"] ||
                $end_time->format("Y-m-d H:i:s") !== $registration["end_time"]
            ) {
                throw new Exception(
                    "Thời gian sự kiện không hợp lệ!"
                );
            }

            if ($end_time <= $start_time) {
                throw new Exception(
                    "Thời gian kết thúc sự kiện phải sau thời gian bắt đầu!"
                );
            }

            // 4. Kiểm tra đăng ký đã có mã QR chưa
            $check_qr = $conn->prepare("
                SELECT qr_id
                FROM qr_codes
                WHERE registration_id = ?
                LIMIT 1
            ");

            $check_qr->execute([(int)$registration_id]);

            if ($check_qr->fetch()) {
                throw new Exception(
                    "Đăng ký này đã có mã QR!"
                );
            }

            // 5. Lấy thời gian hiệu lực từ sự kiện
            $valid_from = $start_time->format("Y-m-d H:i:s");
            $valid_until = $end_time->format("Y-m-d H:i:s");

            // 6. Tạo mã QR ngẫu nhiên
            $qr_token = bin2hex(random_bytes(32));

            // 7. Thêm mã QR vào cơ sở dữ liệu
            $insert = $conn->prepare("
                INSERT INTO qr_codes (
                    registration_id,
                    qr_token,
                    valid_from,
                    valid_until,
                    qr_status
                )
                VALUES (?, ?, ?, ?, 'ACTIVE')
            ");

            $insert->execute([
                (int)$registration_id,
                $qr_token,
                $valid_from,
                $valid_until
            ]);

            $conn->commit();

            header("Location: qr_codes.php?success=added");
            exit();

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log(
                "Lỗi tạo mã QR: " . $e->getMessage()
            );

            $error = "Không thể tạo mã QR. Vui lòng kiểm tra lại dữ liệu!";

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tạo mã QR</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
            display: block;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 30px;
            display: flex;
            flex-direction: column;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .topbar h2 {
            margin: 0;
            color: #1e293b;
        }

        .admin-info {
            padding: 10px 16px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            font-weight: bold;
        }

        .dashboard-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 20px 0;
        }

        .dashboard-content h1 {
            margin-bottom: 10px;
            color: #1e293b;
            font-size: 25px;
            text-align: center;
        }

        .description {
            color: #64748b;
            line-height: 1.6;
            text-align: center;
            margin-bottom: 5px;
        }

        .qr-form {
            width: 100%;
            max-width: 750px;
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
            margin-top: 25px;
        }

        .qr-form .form-group {
            margin-bottom: 22px;
        }

        .qr-form label {
            display: block;
            margin-bottom: 9px;
            color: #172b4d;
            font-weight: bold;
            font-size: 14px;
        }

        .qr-form select {
            width: 100%;
            padding: 13px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            font-size: 14px;
            font-family: inherit;
            background: white;
        }

        .qr-form select:focus {
            outline: none;
            border-color: #2878e5;
        }

        .qr-form button {
            padding: 13px 22px;
            background: #2878e5;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .qr-form button:hover {
            background: #1764c5;
        }

        .qr-cancel-button {
            display: inline-block;
            padding: 13px 22px;
            background: #64748b;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-size: 14px;
        }

        .qr-cancel-button:hover {
            background: #475569;
        }

        .qr-error {
            width: 100%;
            max-width: 750px;
            margin-top: 20px;
            padding: 13px 16px;
            background: #fee2e2;
            color: #b91c1c;
            border-radius: 7px;
            font-size: 14px;
        }

        .qr-note {
            width: 100%;
            max-width: 750px;
            margin-top: 18px;
            padding: 15px;
            background: #eff6ff;
            color: #1e40af;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.6;
        }

        .qr-empty {
            width: 100%;
            max-width: 750px;
            padding: 18px;
            background: #fff7ed;
            color: #9a3412;
            border-radius: 8px;
            margin-top: 20px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }

            .dashboard-content {
                justify-content: flex-start;
            }
        }

        @media (max-width: 600px) {
            .qr-form {
                padding: 18px;
            }

            .form-actions {
                flex-direction: column;
            }

            .form-actions button,
            .form-actions a {
                text-align: center;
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

            <h2>Tạo mã QR</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars($_SESSION["full_name"] ?? "Quản trị viên") ?>
                </strong>
            </div>

        </header>

        <section class="dashboard-content">

            <h1>Tạo mã QR cho người tham gia</h1>

            <p class="description">
                Tạo mã QR để xác nhận và điểm danh người tham gia sự kiện.
            </p>

            <?php if ($error !== ""): ?>

                <div class="qr-error">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>

            <?php if (count($registrations) > 0): ?>

                <form method="POST" class="qr-form">

                    <div class="form-group">

                        <label for="registration_id">
                            Chọn người tham gia và sự kiện
                        </label>

                        <select
                            name="registration_id"
                            id="registration_id"
                            required
                        >

                            <option value="">
                                -- Chọn người tham gia và sự kiện --
                            </option>

                            <?php foreach ($registrations as $r): ?>

                                <option
                                    value="<?= (int)$r["registration_id"] ?>"
                                    <?= $registration_id == $r["registration_id"] ? "selected" : "" ?>
                                >
                                    <?= htmlspecialchars(
                                        $r["full_name"] . " - " . $r["event_name"]
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-actions">

                        <button type="submit">
                            Tạo mã QR
                        </button>

                        <a href="qr_codes.php" class="qr-cancel-button">
                            Quản lý mã QR
                        </a>

                    </div>

                </form>

            <?php else: ?>

                <div class="qr-empty">
                    Hiện không có đăng ký nào đủ điều kiện tạo mã QR.
                    Bạn cần có đăng ký ở trạng thái "Đã đăng ký",
                    chưa được tạo mã QR và sự kiện có thời gian hợp lệ.
                </div>

            <?php endif; ?>

            <div class="qr-note">

                <strong>Lưu ý:</strong>

                Mỗi lượt đăng ký chỉ được tạo một mã QR.
                Thời gian hiệu lực của mã QR được tự động lấy theo
                thời gian bắt đầu và kết thúc của sự kiện.
                Mã QR chỉ sử dụng được khi trạng thái mã còn hoạt động.

            </div>

        </section>

    </main>

</div>

</body>
</html>
