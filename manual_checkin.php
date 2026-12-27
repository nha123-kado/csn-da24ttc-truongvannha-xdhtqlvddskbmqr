<?php
require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

date_default_timezone_set("Asia/Ho_Chi_Minh");

$message = "";
$message_type = "";

$event_id = trim($_POST["event_id"] ?? $_GET["event_id"] ?? "");
$session_id = trim($_POST["session_id"] ?? "");
$registration_id = trim($_POST["registration_id"] ?? "");

$now = date("Y-m-d H:i:s");

// Hàm xử lý dữ liệu hiển thị an toàn
function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Lấy các sự kiện đang có buổi tham gia diễn ra
$event_stmt = $conn->prepare("
    SELECT DISTINCT
        e.event_id,
        e.event_name
    FROM events e
    INNER JOIN event_sessions s
        ON e.event_id = s.event_id
    WHERE s.status = 'ACTIVE'
      AND s.start_time <= ?
      AND s.end_time >= ?
    ORDER BY e.event_name
");

$event_stmt->execute([$now, $now]);
$events = $event_stmt->fetchAll(PDO::FETCH_ASSOC);

// Kiểm tra sự kiện được chọn có hợp lệ không
$valid_event_ids = array_column($events, "event_id");

if (
    $event_id !== "" &&
    (!ctype_digit($event_id) || !in_array((int)$event_id, array_map("intval", $valid_event_ids), true))
) {
    $event_id = "";
}

// Lấy các buổi tham gia đang diễn ra của sự kiện
$sessions = [];

if ($event_id !== "") {
    $session_stmt = $conn->prepare("
        SELECT
            session_id,
            session_name,
            start_time,
            end_time,
            location
        FROM event_sessions
        WHERE event_id = ?
          AND status = 'ACTIVE'
          AND start_time <= ?
          AND end_time >= ?
        ORDER BY start_time ASC
    ");

    $session_stmt->execute([
        (int)$event_id,
        $now,
        $now
    ]);

    $sessions = $session_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Lấy danh sách người đã đăng ký sự kiện
$participants = [];

if ($event_id !== "") {
    $participant_stmt = $conn->prepare("
        SELECT
            r.registration_id,
            p.full_name,
            p.student_id,
            p.phone,
            p.email,
            r.registration_status
        FROM registrations r
        INNER JOIN participants p
            ON r.participant_id = p.participant_id
        WHERE r.event_id = ?
          AND r.registration_status = 'REGISTERED'
        ORDER BY p.full_name ASC
    ");

    $participant_stmt->execute([(int)$event_id]);
    $participants = $participant_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Xử lý điểm danh thủ công
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        $event_id === "" ||
        $session_id === "" ||
        $registration_id === "" ||
        !ctype_digit($session_id) ||
        !ctype_digit($registration_id)
    ) {
        $message = "Vui lòng chọn đầy đủ sự kiện, buổi tham gia và người tham gia!";
        $message_type = "error";

    } else {

        try {

            $conn->beginTransaction();

            // Khóa thông tin đăng ký để tránh hai lần điểm danh đồng thời
            $stmt = $conn->prepare("
                SELECT
                    r.registration_id,
                    r.event_id,
                    r.registration_status,
                    p.full_name,
                    e.event_name
                FROM registrations r
                INNER JOIN participants p
                    ON r.participant_id = p.participant_id
                INNER JOIN events e
                    ON r.event_id = e.event_id
                WHERE r.registration_id = ?
                  AND r.event_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                (int)$registration_id,
                (int)$event_id
            ]);

            $registration = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$registration) {

                throw new Exception("Không tìm thấy thông tin đăng ký!");

            } elseif (
                strtoupper($registration["registration_status"]) !== "REGISTERED"
            ) {

                throw new Exception("Người tham gia không có đăng ký hợp lệ!");

            } else {

                // Kiểm tra buổi tham gia có đang diễn ra không
                $stmt = $conn->prepare("
                    SELECT
                        session_id,
                        session_name
                    FROM event_sessions
                    WHERE session_id = ?
                      AND event_id = ?
                      AND status = 'ACTIVE'
                      AND start_time <= ?
                      AND end_time >= ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->execute([
                    (int)$session_id,
                    (int)$event_id,
                    $now,
                    $now
                ]);

                $session = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$session) {

                    throw new Exception(
                        "Buổi tham gia không hợp lệ hoặc hiện không diễn ra!"
                    );

                } else {

                    // Kiểm tra đã điểm danh trong buổi này chưa
                    $stmt = $conn->prepare("
                        SELECT attendance_id
                        FROM attendances
                        WHERE registration_id = ?
                          AND session_id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        (int)$registration_id,
                        (int)$session_id
                    ]);

                    $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($attendance) {

                        throw new Exception(
                            "Người tham gia đã được điểm danh trong buổi này!"
                        );

                    } else {

                        // Tài khoản Admin hoặc Staff đang thực hiện
                        $checked_by = (int)$_SESSION["user_id"];

                        // Ghi nhận điểm danh thủ công
                        $stmt = $conn->prepare("
                            INSERT INTO attendances
                            (
                                registration_id,
                                session_id,
                                qr_id,
                                checked_by,
                                checkin_time,
                                attendance_method,
                                attendance_status
                            )
                            VALUES (?, ?, NULL, ?, ?, 'MANUAL', 'PRESENT')
                        ");

                        $stmt->execute([
                            (int)$registration_id,
                            (int)$session_id,
                            $checked_by,
                            $now
                        ]);

                        $message = "Điểm danh thủ công thành công!";
                        $message_type = "success";
                    }
                }
            }

            $conn->commit();

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = $e->getMessage();
            $message_type = "error";

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = "Không thể lưu điểm danh. Vui lòng thử lại!";
            $message_type = "error";
        }
    }

    // Sau khi POST, giữ lại sự kiện đang chọn
    if ($event_id !== "") {
        $event_id = (string)(int)$event_id;
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Điểm danh thủ công - Quản lý sự kiện</title>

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

        .manual-container {
            width: 100%;
            max-width: 850px;
            margin: 0 auto;
            padding: 30px;
            box-sizing: border-box;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .05);
        }

        .manual-container h3 {
            margin-top: 0;
            margin-bottom: 10px;
            color: #1e40af;
        }

        .manual-description {
            margin-bottom: 25px;
            color: #64748b;
            line-height: 1.6;
        }

        .manual-form {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            color: #334155;
            font-size: 14px;
            font-weight: bold;
        }

        .form-group select {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: white;
            font-size: 14px;
            outline: none;
        }

        .form-group select:focus {
            border-color: #2563eb;
        }

        .participant-details {
            padding: 15px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            color: #475569;
            line-height: 1.8;
            font-size: 14px;
        }

        .manual-button {
            width: 100%;
            padding: 13px 18px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        .manual-button:hover {
            background: #1d4ed8;
        }

        .manual-button:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }

        .result {
            margin-bottom: 20px;
            padding: 13px 16px;
            border-radius: 7px;
            line-height: 1.6;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .notice {
            margin-top: 20px;
            padding: 14px;
            background: #eff6ff;
            border-radius: 7px;
            color: #1e40af;
            font-size: 13px;
            line-height: 1.7;
        }

        .empty-message {
            padding: 15px;
            background: #fff7ed;
            border-radius: 7px;
            color: #9a3412;
            font-size: 14px;
            line-height: 1.6;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 20px;
        }

        .actions a {
            padding: 11px 16px;
            border-radius: 7px;
            background: #64748b;
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .actions a:hover {
            background: #475569;
        }

        .actions a.primary {
            background: #2563eb;
        }

        .actions a.primary:hover {
            background: #1d4ed8;
        }

        @media (max-width: 768px) {
            .admin-container {
                flex-direction: column;
            }

            .main-content {
                padding: 18px;
            }

            .manual-container {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <h2>Điểm danh thủ công</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= h($_SESSION["full_name"] ?? "Người dùng") ?>
                </strong>
            </div>

        </header>

        <section class="manual-container">

            <h3>Xác nhận điểm danh người tham gia</h3>

            <p class="manual-description">
                Chọn sự kiện, buổi tham gia và người đăng ký để ghi nhận có mặt
                mà không cần sử dụng mã QR.
            </p>

            <?php if ($message !== ""): ?>

                <div class="result <?= h($message_type) ?>">
                    <?= h($message) ?>
                </div>

            <?php endif; ?>

            <?php if (empty($events)): ?>

                <div class="empty-message">
                    Hiện không có sự kiện nào có buổi tham gia đang diễn ra.
                    Vui lòng quay lại khi có buổi tham gia hoạt động.
                </div>

            <?php else: ?>

                <form method="GET" class="manual-form">

                    <div class="form-group">

                        <label for="event_id">
                            1. Chọn sự kiện
                        </label>

                        <select
                            name="event_id"
                            id="event_id"
                            onchange="this.form.submit()"
                            required
                        >

                            <option value="">
                                -- Chọn sự kiện --
                            </option>

                            <?php foreach ($events as $event): ?>

                                <option
                                    value="<?= (int)$event["event_id"] ?>"
                                    <?= (string)$event_id === (string)$event["event_id"] ? "selected" : "" ?>
                                >
                                    <?= h($event["event_name"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </form>

                <?php if ($event_id !== ""): ?>

                    <?php if (empty($sessions)): ?>

                        <div class="empty-message">
                            Sự kiện này hiện không có buổi tham gia đang diễn ra.
                        </div>

                    <?php elseif (empty($participants)): ?>

                        <div class="empty-message">
                            Sự kiện chưa có người tham gia đăng ký hợp lệ.
                        </div>

                    <?php else: ?>

                        <form method="POST" class="manual-form">

                            <input
                                type="hidden"
                                name="event_id"
                                value="<?= (int)$event_id ?>"
                            >

                            <div class="form-group">

                                <label for="session_id">
                                    2. Chọn buổi tham gia
                                </label>

                                <select
                                    name="session_id"
                                    id="session_id"
                                    required
                                >

                                    <option value="">
                                        -- Chọn buổi tham gia --
                                    </option>

                                    <?php foreach ($sessions as $session): ?>

                                        <option
                                            value="<?= (int)$session["session_id"] ?>"
                                            <?= (string)$session_id === (string)$session["session_id"] ? "selected" : "" ?>
                                        >
                                            <?= h($session["session_name"]) ?>
                                            <?php if (!empty($session["location"])): ?>
                                                - <?= h($session["location"]) ?>
                                            <?php endif; ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-group">

                                <label for="registration_id">
                                    3. Chọn người tham gia
                                </label>

                                <select
                                    name="registration_id"
                                    id="registration_id"
                                    required
                                    onchange="showParticipantInfo()"
                                >

                                    <option value="">
                                        -- Chọn người tham gia --
                                    </option>

                                    <?php foreach ($participants as $participant): ?>

                                        <option
                                            value="<?= (int)$participant["registration_id"] ?>"
                                            data-name="<?= h($participant["full_name"]) ?>"
                                            data-student="<?= h($participant["student_id"] ?? "") ?>"
                                            data-phone="<?= h($participant["phone"] ?? "") ?>"
                                            data-email="<?= h($participant["email"] ?? "") ?>"
                                            <?= (string)$registration_id === (string)$participant["registration_id"] ? "selected" : "" ?>
                                        >
                                            <?= h($participant["full_name"]) ?>
                                            <?php if (!empty($participant["student_id"])): ?>
                                                - <?= h($participant["student_id"]) ?>
                                            <?php endif; ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div
                                class="participant-details"
                                id="participant-info"
                                style="display:none;"
                            >
                                <strong>Thông tin người tham gia</strong>
                                <div id="participant-name"></div>
                                <div id="participant-student"></div>
                                <div id="participant-phone"></div>
                                <div id="participant-email"></div>
                            </div>

                            <button
                                type="submit"
                                class="manual-button"
                            >
                                Xác nhận điểm danh
                            </button>

                        </form>

                    <?php endif; ?>

                <?php endif; ?>

            <?php endif; ?>

            <div class="notice">
                <strong>Lưu ý:</strong>
                <br>
                - Chỉ người đã đăng ký hợp lệ mới được điểm danh.
                <br>
                - Mỗi người chỉ được điểm danh một lần trong cùng một buổi.
                <br>
                - Hệ thống tự động lưu tài khoản và thời gian xác nhận.
            </div>

            <div class="actions">

                <a href="dashboard.php">
                    Quay lại Dashboard
                </a>

                <a href="attendances.php" class="primary">
                    Xem danh sách điểm danh
                </a>

            </div>

        </section>

    </main>

</div>

<script>
function showParticipantInfo() {

    const select = document.getElementById("registration_id");
    const info = document.getElementById("participant-info");

    const option = select.options[select.selectedIndex];

    if (!option || !option.value) {
        info.style.display = "none";
        return;
    }

    document.getElementById("participant-name").textContent =
        "Họ tên: " + (option.dataset.name || "");

    document.getElementById("participant-student").textContent =
        "Mã sinh viên: " + (option.dataset.student || "Không có");

    document.getElementById("participant-phone").textContent =
        "Số điện thoại: " + (option.dataset.phone || "Không có");

    document.getElementById("participant-email").textContent =
        "Email: " + (option.dataset.email || "Không có");

    info.style.display = "block";
}

// Hiển thị thông tin nếu đã chọn người tham gia
showParticipantInfo();
</script>

</body>
</html>
