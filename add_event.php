<?php
date_default_timezone_set("Asia/Ho_Chi_Minh");

require_once "config/auth.php";

// Chỉ Admin được phép thêm sự kiện
requireRole(["Admin"]);

$error = "";
$timezone = new DateTimeZone("Asia/Ho_Chi_Minh");

// Chuyển datetime-local thành DATETIME theo giờ Việt Nam
function convertLocalDateTime($value, $timezone)
{
    if ($value === "") {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d\TH:i",
        $value,
        $timezone
    );

    $errors = DateTimeImmutable::getLastErrors();

    if (
        $date === false ||
        ($errors !== false &&
            ($errors["warning_count"] > 0 || $errors["error_count"] > 0)) ||
        $date->format("Y-m-d\TH:i") !== $value
    ) {
        return false;
    }

    return $date;
}

// Lấy danh sách loại sự kiện
$sql = "SELECT * FROM event_types ORDER BY type_name";
$stmt = $conn->query($sql);
$event_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $event_type_id = filter_var(
        $_POST["event_type_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $event_name = trim($_POST["event_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $location = trim($_POST["location"] ?? "");

    // Lấy 4 mốc thời gian
    $registration_start_input = trim(
        $_POST["registration_start_time"] ?? ""
    );

    $registration_end_input = trim(
        $_POST["registration_end_time"] ?? ""
    );

    $start_time_input = trim($_POST["start_time"] ?? "");
    $end_time_input = trim($_POST["end_time"] ?? "");

    $max_participants_input = trim(
        $_POST["max_participants"] ?? ""
    );

    $max_participants = null;

    if ($max_participants_input !== "") {
        $max_participants = filter_var(
            $max_participants_input,
            FILTER_VALIDATE_INT
        );
    }

    // Chuyển đổi thời gian theo múi giờ Việt Nam
    $registration_start_date = convertLocalDateTime(
        $registration_start_input,
        $timezone
    );

    $registration_end_date = convertLocalDateTime(
        $registration_end_input,
        $timezone
    );

    $start_date = convertLocalDateTime(
        $start_time_input,
        $timezone
    );

    $end_date = convertLocalDateTime(
        $end_time_input,
        $timezone
    );

    // Kiểm tra thông tin bắt buộc
    if (
        !$event_type_id ||
        $event_name === "" ||
        $registration_start_input === "" ||
        $registration_end_input === "" ||
        $start_time_input === "" ||
        $end_time_input === ""
    ) {

        $error = "Vui lòng nhập đầy đủ các thông tin bắt buộc!";

    } elseif (mb_strlen($event_name) > 200) {

        $error = "Tên sự kiện không được vượt quá 200 ký tự!";

    } elseif (
        $registration_start_date === false ||
        $registration_end_date === false ||
        $start_date === false ||
        $end_date === false
    ) {

        $error = "Thời gian không hợp lệ! Vui lòng kiểm tra lại.";

   } elseif ($registration_end_date <= $registration_start_date) {

    $error = "Thời gian kết thúc đăng ký phải sau thời gian mở đăng ký!";
    
    } elseif ($start_date < $registration_end_date) {

    $error = "Thời gian kết thúc đăng ký không được sau thời gian bắt đầu sự kiện!";
    
    } elseif ($end_date <= $start_date) {

    $error = "Thời gian kết thúc sự kiện phải sau thời gian bắt đầu!";

    } elseif (
        $max_participants_input !== "" &&
        ($max_participants === false || $max_participants <= 0)
    ) {

        $error = "Số lượng người tham gia phải là số nguyên lớn hơn 0!";

    } else {

        try {

            // Kiểm tra loại sự kiện có tồn tại
            $check = $conn->prepare(
                "SELECT COUNT(*)
                 FROM event_types
                 WHERE event_type_id = ?"
            );

            $check->execute([$event_type_id]);

            if ((int)$check->fetchColumn() === 0) {

                $error = "Loại sự kiện không hợp lệ!";

            } else {

                // Định dạng thời gian lưu vào MySQL
                $registration_start_time =
                    $registration_start_date->format("Y-m-d H:i:s");

                $registration_end_time =
                    $registration_end_date->format("Y-m-d H:i:s");

                $start_time = $start_date->format("Y-m-d H:i:s");

                $end_time = $end_date->format("Y-m-d H:i:s");

                // Bắt đầu transaction
                $conn->beginTransaction();

                // 1. Thêm sự kiện
                $sql = "INSERT INTO events
                        (
                            event_type_id,
                            created_by,
                            event_name,
                            description,
                            location,
                            registration_start_time,
                            registration_end_time,
                            start_time,
                            end_time,
                            registration_deadline,
                            max_participants,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'UPCOMING')";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $event_type_id,
                    $_SESSION["user_id"],
                    $event_name,
                    $description !== "" ? $description : null,
                    $location !== "" ? $location : null,
                    $registration_start_time,
                    $registration_end_time,
                    $start_time,
                    $end_time,

                    // Giữ tương thích với các trang cũ
                    $registration_end_time,

                    $max_participants
                ]);

                // Lấy ID sự kiện vừa tạo
                $event_id = (int)$conn->lastInsertId();

                // 2. Tự động tạo buổi tham gia
                $sql_session = "INSERT INTO event_sessions
                                (
                                    event_id,
                                    session_name,
                                    start_time,
                                    end_time,
                                    location,
                                    status
                                )
                                VALUES (?, ?, ?, ?, ?, 'ACTIVE')";

                $stmt_session = $conn->prepare($sql_session);

                $stmt_session->execute([
                    $event_id,
                    "Buổi tham gia",
                    $start_time,
                    $end_time,
                    $location !== "" ? $location : null
                ]);

                // Hoàn tất cả hai thao tác
                $conn->commit();

                header("Location: events.php");
                exit();
            }

        } catch (Throwable $e) {

            // Hoàn tác nếu xảy ra lỗi
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Lỗi thêm sự kiện: " . $e->getMessage());

            $error = "Không thể thêm sự kiện hoặc buổi tham gia. Vui lòng kiểm tra lại dữ liệu!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thêm sự kiện</title>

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
            min-width: 0;
            padding: 30px;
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
            color: #475569;
            font-size: 14px;
        }

        .dashboard-content {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }

        .dashboard-content h1 {
            margin-top: 0;
            margin-bottom: 25px;
            color: #172b4d;
            font-size: 24px;
        }

        .form-error {
            padding: 12px 15px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .event-form {
            width: 100%;
            max-width: none;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-weight: 600;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 14px;
            font-family: inherit;
            background: white;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #2878e5;
            box-shadow: 0 0 0 2px rgba(40, 120, 229, 0.1);
        }

        .form-group textarea {
            resize: vertical;
        }

        .form-note {
            display: block;
            margin-top: 6px;
            color: #64748b;
            font-size: 13px;
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        .login-button {
            padding: 12px 20px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .login-button:hover {
            background: #1d4ed8;
        }

        .cancel-button {
            display: inline-block;
            padding: 12px 20px;
            background: #e2e8f0;
            color: #334155;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
        }

        .cancel-button:hover {
            background: #cbd5e1;
        }

        @media (max-width: 768px) {
            .admin-container {
                flex-direction: column;
            }

            .main-content {
                padding: 18px;
            }

            .dashboard-content {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <h2>Thêm sự kiện</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"] ?? "Quản trị viên",
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>
            </div>

        </header>

        <section class="dashboard-content">

            <h1>Thông tin sự kiện</h1>

            <?php if ($error !== ""): ?>

                <p class="form-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </p>

            <?php endif; ?>

            <form method="POST" action="add_event.php" class="event-form">

                <div class="form-group">

                    <label>Loại sự kiện *</label>

                    <select name="event_type_id" required>

                        <option value="">-- Chọn loại sự kiện --</option>

                        <?php foreach ($event_types as $type): ?>

                            <option
                                value="<?= (int)$type["event_type_id"] ?>"
                                <?= (($_POST["event_type_id"] ?? "") == $type["event_type_id"]) ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($type["type_name"], ENT_QUOTES, "UTF-8") ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Tên sự kiện *</label>

                    <input
                        type="text"
                        name="event_name"
                        maxlength="200"
                        required
                        value="<?= htmlspecialchars($_POST["event_name"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Mô tả</label>

                    <textarea
                        name="description"
                        rows="4"
                    ><?= htmlspecialchars($_POST["description"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

                </div>

                <div class="form-group">

                    <label>Địa điểm</label>

                    <input
                        type="text"
                        name="location"
                        maxlength="255"
                        value="<?= htmlspecialchars($_POST["location"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Thời gian mở đăng ký *</label>

                    <input
                        type="datetime-local"
                        name="registration_start_time"
                        required
                        value="<?= htmlspecialchars($_POST["registration_start_time"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                    <small class="form-note">
                        Thời điểm hệ thống bắt đầu cho phép đăng ký.
                    </small>

                </div>

                <div class="form-group">

                    <label>Thời gian kết thúc đăng ký *</label>

                    <input
                        type="datetime-local"
                        name="registration_end_time"
                        required
                        value="<?= htmlspecialchars($_POST["registration_end_time"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                    <small class="form-note">
                        Đến thời điểm này, hệ thống sẽ ngừng nhận đăng ký.
                    </small>

                </div>

                <div class="form-group">

                    <label>Thời gian bắt đầu sự kiện *</label>

                    <input
                        type="datetime-local"
                        name="start_time"
                        required
                        value="<?= htmlspecialchars($_POST["start_time"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Thời gian kết thúc sự kiện *</label>

                    <input
                        type="datetime-local"
                        name="end_time"
                        required
                        value="<?= htmlspecialchars($_POST["end_time"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Số người tham gia tối đa</label>

                    <input
                        type="number"
                        name="max_participants"
                        min="1"
                        step="1"
                        value="<?= htmlspecialchars($_POST["max_participants"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-actions">

                    <button type="submit" class="login-button">
                        LƯU SỰ KIỆN
                    </button>

                    <a href="events.php" class="cancel-button">
                        HỦY
                    </a>

                </div>

            </form>

        </section>

    </main>

</div>

</body>
</html>