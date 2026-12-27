<?php
date_default_timezone_set("Asia/Ho_Chi_Minh");

session_start();

require_once "config/auth.php";
requireRole(["Admin"]);

$timezone = new DateTimeZone("Asia/Ho_Chi_Minh");

// Chuyển thời gian về định dạng datetime-local
function formatDateTimeLocal($value)
{
    if (empty($value)) {
        return "";
    }

    try {
        return (new DateTimeImmutable(
            (string)$value,
            new DateTimeZone("Asia/Ho_Chi_Minh")
        ))->format("Y-m-d\TH:i");
    } catch (Throwable $e) {
        return "";
    }
}

// Chuyển datetime-local thành DateTimeImmutable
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
        (
            $errors !== false &&
            (
                $errors["warning_count"] > 0 ||
                $errors["error_count"] > 0
            )
        ) ||
        $date->format("Y-m-d\TH:i") !== $value
    ) {
        return false;
    }

    return $date;
}

// Lấy mã sự kiện
$event_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$event_id || $event_id <= 0) {
    die("Mã sự kiện không hợp lệ!");
}

// Lấy thông tin sự kiện
$sql = "SELECT * FROM events WHERE event_id = ?";
$stmt = $conn->prepare($sql);
$stmt->execute([$event_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    die("Không tìm thấy sự kiện!");
}

// Lấy danh sách loại sự kiện
$stmt = $conn->query(
    "SELECT * FROM event_types ORDER BY type_name"
);

$event_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

$error = "";

// Xử lý cập nhật
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $event_type_id = trim($_POST["event_type_id"] ?? "");
    $event_name = trim($_POST["event_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $location = trim($_POST["location"] ?? "");

    // Lấy 4 mốc thời gian
    $registration_start_time = trim(
        $_POST["registration_start_time"] ?? ""
    );

    $registration_end_time = trim(
        $_POST["registration_end_time"] ?? ""
    );

    $start_time = trim($_POST["start_time"] ?? "");
    $end_time = trim($_POST["end_time"] ?? "");

    $max_participants = trim(
        $_POST["max_participants"] ?? ""
    );

    // Giữ dữ liệu vừa nhập nếu xảy ra lỗi
    $event = array_merge($event, [
        "event_type_id" => $event_type_id,
        "event_name" => $event_name,
        "description" => $description,
        "location" => $location,
        "registration_start_time" => $registration_start_time,
        "registration_end_time" => $registration_end_time,
        "start_time" => $start_time,
        "end_time" => $end_time,
        "max_participants" => $max_participants
    ]);

    if (
        $event_type_id === "" ||
        $event_name === "" ||
        $registration_start_time === "" ||
        $registration_end_time === "" ||
        $start_time === "" ||
        $end_time === ""
    ) {

        $error = "Vui lòng nhập đầy đủ thông tin bắt buộc!";

    } elseif (
        !ctype_digit((string)$event_type_id) ||
        !in_array(
            (int)$event_type_id,
            array_map(
                "intval",
                array_column($event_types, "event_type_id")
            ),
            true
        )
    ) {

        $error = "Loại sự kiện không hợp lệ!";

    } elseif (
        mb_strlen($event_name) > 200
    ) {

        $error = "Tên sự kiện không được vượt quá 200 ký tự!";

    } else {

        // Phân tích 4 mốc thời gian theo múi giờ Việt Nam
        $registration_start_date = convertLocalDateTime(
            $registration_start_time,
            $timezone
        );

        $registration_end_date = convertLocalDateTime(
            $registration_end_time,
            $timezone
        );

        $startDate = convertLocalDateTime(
            $start_time,
            $timezone
        );

        $endDate = convertLocalDateTime(
            $end_time,
            $timezone
        );

        if (
            $registration_start_date === false ||
            $registration_end_date === false ||
            $startDate === false ||
            $endDate === false
        ) {

            $error = "Thời gian không hợp lệ! Vui lòng kiểm tra lại.";

        } elseif (
            $registration_end_date <= $registration_start_date
        ) {

            $error = "Thời gian kết thúc đăng ký phải sau thời gian mở đăng ký!";

        } elseif (
            $registration_end_date > $startDate
        ) {

            $error = "Thời gian kết thúc đăng ký không được muộn hơn thời gian bắt đầu sự kiện!";

        } elseif ($endDate <= $startDate) {

            $error = "Thời gian kết thúc sự kiện phải sau thời gian bắt đầu!";

        } elseif (
            $max_participants !== "" &&
            (
                !ctype_digit((string)$max_participants) ||
                (int)$max_participants <= 0
            )
        ) {

            $error = "Số lượng người tham gia phải là số nguyên lớn hơn 0!";

        } else {

            // Chuẩn hóa thời gian theo giờ Việt Nam
            $registration_start_datetime =
                $registration_start_date->format("Y-m-d H:i:s");

            $registration_end_datetime =
                $registration_end_date->format("Y-m-d H:i:s");

            $start_datetime =
                $startDate->format("Y-m-d H:i:s");

            $end_datetime =
                $endDate->format("Y-m-d H:i:s");

            try {

                // Bắt đầu giao dịch
                $conn->beginTransaction();

                // 1. Cập nhật thông tin sự kiện
                $sql = "UPDATE events SET
                            event_type_id = ?,
                            event_name = ?,
                            description = ?,
                            location = ?,
                            registration_start_time = ?,
                            registration_end_time = ?,
                            start_time = ?,
                            end_time = ?,
                            registration_deadline = ?,
                            max_participants = ?
                        WHERE event_id = ?";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    (int)$event_type_id,
                    $event_name,
                    $description !== "" ? $description : null,
                    $location !== "" ? $location : null,
                    $registration_start_datetime,
                    $registration_end_datetime,
                    $start_datetime,
                    $end_datetime,

                    // Giữ tương thích với các trang cũ
                    $registration_end_datetime,

                    $max_participants !== ""
                        ? (int)$max_participants
                        : null,

                    $event_id
                ]);

                // 2. Đồng bộ buổi tham gia mặc định
                $sql = "UPDATE event_sessions
                        SET
                            start_time = ?,
                            end_time = ?,
                            location = ?
                        WHERE event_id = ?
                        AND session_name = ?";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $start_datetime,
                    $end_datetime,
                    $location !== "" ? $location : null,
                    $event_id,
                    "Buổi tham gia"
                ]);

                // Kiểm tra buổi tham gia mặc định
                $sql = "SELECT COUNT(*)
                        FROM event_sessions
                        WHERE event_id = ?
                        AND session_name = ?";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $event_id,
                    "Buổi tham gia"
                ]);

                $session_count = (int)$stmt->fetchColumn();

                // Nếu chưa có thì tạo buổi tham gia mặc định
                if ($session_count === 0) {

                    $sql = "INSERT INTO event_sessions (
                                event_id,
                                session_name,
                                start_time,
                                end_time,
                                location,
                                status
                            ) VALUES (?, ?, ?, ?, ?, ?)";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $event_id,
                        "Buổi tham gia",
                        $start_datetime,
                        $end_datetime,
                        $location !== "" ? $location : null,
                        "ACTIVE"
                    ]);
                }

                // 3. Đồng bộ thời hạn của các mã QR đang ACTIVE
                // QR đã REVOKED được giữ nguyên.
                $sql = "UPDATE qr_codes q
                        INNER JOIN registrations r
                            ON q.registration_id = r.registration_id
                        SET
                            q.valid_from = ?,
                            q.valid_until = ?
                        WHERE r.event_id = ?
                        AND UPPER(TRIM(q.qr_status)) = 'ACTIVE'";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $start_datetime,
                    $end_datetime,
                    $event_id
                ]);

                // Hoàn tất toàn bộ cập nhật
                $conn->commit();

                header("Location: events.php");
                exit();

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log(
                    "Lỗi cập nhật sự kiện ID {$event_id}: " .
                    $e->getMessage()
                );

                $error = "Không thể cập nhật sự kiện và đồng bộ mã QR. Vui lòng kiểm tra lại hoặc thử lại!";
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

    <title>Chỉnh sửa sự kiện</title>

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
            max-width: 850px;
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

            <h2>Chỉnh sửa sự kiện</h2>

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

            <h1>Cập nhật thông tin sự kiện</h1>

            <?php if ($error !== ""): ?>

                <p class="form-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </p>

            <?php endif; ?>

            <form
                method="POST"
                action="edit_event.php?id=<?= (int)$event_id ?>"
                class="event-form"
            >

                <div class="form-group">

                    <label>Loại sự kiện *</label>

                    <select name="event_type_id" required>

                        <?php foreach ($event_types as $type): ?>

                            <option
                                value="<?= (int)$type["event_type_id"] ?>"
                                <?= (string)$event["event_type_id"] === (string)$type["event_type_id"] ? "selected" : "" ?>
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
                        value="<?= htmlspecialchars($event["event_name"], ENT_QUOTES, "UTF-8") ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Mô tả</label>

                    <textarea
                        name="description"
                        rows="4"
                    ><?= htmlspecialchars($event["description"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

                </div>

                <div class="form-group">

                    <label>Địa điểm</label>

                    <input
                        type="text"
                        name="location"
                        maxlength="255"
                        value="<?= htmlspecialchars($event["location"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Thời gian mở đăng ký *</label>

                    <input
                        type="datetime-local"
                        name="registration_start_time"
                        value="<?= htmlspecialchars(
                            formatDateTimeLocal(
                                $event["registration_start_time"] ?? ""
                            ),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                        required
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
                        value="<?= htmlspecialchars(
                            formatDateTimeLocal(
                                $event["registration_end_time"] ?? ""
                            ),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                        required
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
                        value="<?= htmlspecialchars(
                            formatDateTimeLocal($event["start_time"]),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Thời gian kết thúc sự kiện *</label>

                    <input
                        type="datetime-local"
                        name="end_time"
                        value="<?= htmlspecialchars(
                            formatDateTimeLocal($event["end_time"]),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Số người tham gia tối đa</label>

                    <input
                        type="number"
                        name="max_participants"
                        min="1"
                        step="1"
                        value="<?= htmlspecialchars(
                            (string)($event["max_participants"] ?? ""),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                    >

                </div>

                <div class="form-actions">

                    <button type="submit" class="login-button">
                        CẬP NHẬT
                    </button>

                    <a href="events.php" class="cancel-button">
                        QUAY LẠI
                    </a>

                </div>

            </form>

        </section>

    </main>

</div>

</body>
</html>