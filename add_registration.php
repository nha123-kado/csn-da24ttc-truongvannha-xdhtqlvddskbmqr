<?php
date_default_timezone_set("Asia/Ho_Chi_Minh");

require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

$timezone = new DateTimeZone("Asia/Ho_Chi_Minh");
$error = "";

// Lấy danh sách sự kiện
$events = $conn->query("
    SELECT event_id, event_name
    FROM events
    ORDER BY event_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Lấy danh sách người tham gia, bao gồm số điện thoại
$participants = $conn->query("
    SELECT
        participant_id,
        full_name,
        student_id,
        phone
    FROM participants
    ORDER BY participant_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $event_id = trim($_POST["event_id"] ?? "");
    $participant_id = trim($_POST["participant_id"] ?? "");
    $registration_status = $_POST["registration_status"] ?? "REGISTERED";

    if (
        !ctype_digit($event_id) || (int)$event_id <= 0 ||
        !ctype_digit($participant_id) || (int)$participant_id <= 0
    ) {

        $error = "Vui lòng chọn sự kiện và người tham gia hợp lệ!";

    } elseif (
        !in_array(
            $registration_status,
            ["REGISTERED", "CANCELLED"],
            true
        )
    ) {

        $error = "Trạng thái đăng ký không hợp lệ!";

    } else {

        try {

            $conn->beginTransaction();

            // 1. Khóa sự kiện để tránh đăng ký vượt sức chứa
            $checkEvent = $conn->prepare("
                SELECT
                    event_id,
                    event_name,
                    registration_start_time,
                    registration_end_time,
                    start_time,
                    end_time,
                    max_participants
                FROM events
                WHERE event_id = ?
                FOR UPDATE
            ");

            $checkEvent->execute([(int)$event_id]);
            $event = $checkEvent->fetch(PDO::FETCH_ASSOC);

            // 2. Kiểm tra người tham gia và số điện thoại
            $checkParticipant = $conn->prepare("
                SELECT
                    participant_id,
                    full_name,
                    phone
                FROM participants
                WHERE participant_id = ?
                FOR UPDATE
            ");

            $checkParticipant->execute([(int)$participant_id]);
            $participant = $checkParticipant->fetch(PDO::FETCH_ASSOC);

            if (!$event || !$participant) {
                throw new Exception(
                    "Sự kiện hoặc người tham gia không tồn tại!"
                );
            }

            // Số điện thoại là thông tin bắt buộc
            if (trim((string)$participant["phone"]) === "") {
                throw new Exception(
                    "Người tham gia này chưa có số điện thoại. Vui lòng bổ sung số điện thoại trong hồ sơ người tham gia trước khi đăng ký!"
                );
            }

            // 3. Kiểm tra đăng ký trùng
            $duplicate = $conn->prepare("
                SELECT registration_id
                FROM registrations
                WHERE event_id = ?
                  AND participant_id = ?
                LIMIT 1
            ");

            $duplicate->execute([
                (int)$event_id,
                (int)$participant_id
            ]);

            if ($duplicate->fetch()) {
                throw new Exception(
                    "Người tham gia này đã có đăng ký cho sự kiện!"
                );
            }

            // 4. Kiểm tra điều kiện thời gian và sức chứa
            // Chỉ áp dụng khi tạo đăng ký ở trạng thái REGISTERED.
            if ($registration_status === "REGISTERED") {

                // Kiểm tra đầy đủ 4 mốc thời gian
                if (
                    empty($event["registration_start_time"]) ||
                    empty($event["registration_end_time"]) ||
                    empty($event["start_time"]) ||
                    empty($event["end_time"])
                ) {
                    throw new Exception(
                        "Sự kiện chưa được thiết lập đầy đủ thời gian!"
                    );
                }

                // Đọc thời gian theo múi giờ Việt Nam
                $now = new DateTimeImmutable("now", $timezone);

                $registration_start = new DateTimeImmutable(
                    $event["registration_start_time"],
                    $timezone
                );

                $registration_end = new DateTimeImmutable(
                    $event["registration_end_time"],
                    $timezone
                );

                $start_time = new DateTimeImmutable(
                    $event["start_time"],
                    $timezone
                );

                $end_time = new DateTimeImmutable(
                    $event["end_time"],
                    $timezone
                );

                // Kiểm tra thời gian mở và đóng đăng ký
                if ($registration_end <= $registration_start) {
                    throw new Exception(
                        "Thời gian kết thúc đăng ký phải sau thời gian bắt đầu đăng ký!"
                    );
                }

                // Thời gian đóng đăng ký không được sau giờ bắt đầu sự kiện
                // Cho phép hai thời điểm bằng nhau.
                if ($registration_end > $start_time) {
                    throw new Exception(
                        "Thời gian kết thúc đăng ký không được sau thời gian bắt đầu sự kiện!"
                    );
                }

                // Kiểm tra thời gian sự kiện
                if ($end_time <= $start_time) {
                    throw new Exception(
                        "Thời gian kết thúc sự kiện phải sau thời gian bắt đầu!"
                    );
                }

                // Chưa đến thời gian mở đăng ký
                if ($now < $registration_start) {
                    throw new Exception(
                        "Sự kiện chưa mở đăng ký. Vui lòng quay lại sau!"
                    );
                }

                // Đến hoặc vượt thời gian đóng đăng ký
                if ($now >= $registration_end) {
                    throw new Exception(
                        "Đã hết thời gian đăng ký sự kiện!"
                    );
                }

                // Không cho đăng ký khi sự kiện đã bắt đầu
                if ($now >= $start_time) {
                    throw new Exception(
                        "Sự kiện đã bắt đầu, không thể đăng ký!"
                    );
                }

                // 5. Kiểm tra số lượng người tham gia tối đa
                if ($event["max_participants"] !== null) {

                    $count = $conn->prepare("
                        SELECT COUNT(*)
                        FROM registrations
                        WHERE event_id = ?
                          AND registration_status = 'REGISTERED'
                    ");

                    $count->execute([(int)$event_id]);

                    $registered_count = (int)$count->fetchColumn();

                    if (
                        $registered_count >=
                        (int)$event["max_participants"]
                    ) {
                        throw new Exception(
                            "Sự kiện đã đạt số lượng người tham gia tối đa!"
                        );
                    }
                }
            }

            // 6. Thêm đăng ký
            $insert = $conn->prepare("
                INSERT INTO registrations
                    (
                        event_id,
                        participant_id,
                        registration_status
                    )
                VALUES (?, ?, ?)
            ");

            $insert->execute([
                (int)$event_id,
                (int)$participant_id,
                $registration_status
            ]);

            // 7. Hoàn tất transaction
            $conn->commit();

            header("Location: registrations.php?success=added");
            exit();

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($e instanceof PDOException) {

                error_log(
                    "Lỗi thêm đăng ký sự kiện: " . $e->getMessage()
                );

                $error = "Không thể thêm đăng ký. Vui lòng kiểm tra lại dữ liệu!";

            } else {

                $error = $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thêm đăng ký sự kiện</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            display: block;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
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

        .form-container {
            width: 100%;
            max-width: none;
            flex: 1;
            min-height: 650px;
            background: white;
            padding: 40px;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
            display: flex;
            flex-direction: column;
        }

        .form-container h1 {
            color: #1e293b;
            margin-bottom: 8px;
            font-size: 28px;
        }

        .description {
            color: #64748b;
            margin-bottom: 35px;
            font-size: 16px;
        }

        .form-group {
            margin-bottom: 28px;
            width: 100%;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            color: #334155;
            font-weight: bold;
            font-size: 16px;
        }

        .form-group select {
            width: 100%;
            padding: 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }

        .form-group select:focus {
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
            gap: 15px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .buttons button,
        .back-button {
            padding: 15px 28px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
        }

        .buttons button {
            background: #2563eb;
            color: white;
        }

        .buttons button:hover {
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

            .form-container {
                padding: 22px;
                min-height: auto;
            }

            .form-container h1 {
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
            <h2>Thêm đăng ký sự kiện</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"] ?? "Quản trị viên"
                    ) ?>
                </strong>
            </div>
        </header>

        <div class="form-container">

            <h1>Thêm đăng ký sự kiện</h1>

            <p class="description">
                Chọn sự kiện và người tham gia để tạo đăng ký mới.
                Người tham gia phải có số điện thoại trong hồ sơ.
            </p>

            <?php if ($error !== ""): ?>
                <div class="error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="form-group">
                    <label>Chọn sự kiện *</label>

                    <select name="event_id" required>
                        <option value="">-- Chọn sự kiện --</option>

                        <?php foreach ($events as $event): ?>
                            <option
                                value="<?= (int)$event["event_id"] ?>"
                                <?= (string)($_POST["event_id"] ?? "") ===
                                    (string)$event["event_id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($event["event_name"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Chọn người tham gia *</label>

                    <select name="participant_id" required>
                        <option value="">-- Chọn người tham gia --</option>

                        <?php foreach ($participants as $p): ?>
                            <option
                                value="<?= (int)$p["participant_id"] ?>"
                                <?= (string)($_POST["participant_id"] ?? "") ===
                                    (string)$p["participant_id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($p["full_name"]) ?>

                                <?= !empty($p["student_id"])
                                    ? " - " . htmlspecialchars($p["student_id"])
                                    : "" ?>

                                <?= trim((string)$p["phone"]) === ""
                                    ? " - [Chưa có SĐT]"
                                    : " - [Có SĐT]" ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Trạng thái đăng ký</label>

                    <select name="registration_status">

                        <option
                            value="REGISTERED"
                            <?= ($_POST["registration_status"] ?? "REGISTERED") === "REGISTERED"
                                ? "selected" : "" ?>
                        >
                            Đã đăng ký
                        </option>

                        <option
                            value="CANCELLED"
                            <?= ($_POST["registration_status"] ?? "") === "CANCELLED"
                                ? "selected" : "" ?>
                        >
                            Đã hủy
                        </option>

                    </select>
                </div>

                <div class="buttons">

                    <button type="submit">
                        Lưu đăng ký
                    </button>

                    <a href="registrations.php" class="back-button">
                        Quay lại
                    </a>

                </div>

            </form>

        </div>

    </main>

</div>

</body>
</html>
