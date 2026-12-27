<?php
require_once "config/auth.php";
requireRole(["Admin"]);


// Kiểm tra mã đăng ký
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
    SELECT *
    FROM registrations
    WHERE registration_id = ?
");
$stmt->execute([$id]);

$registration = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$registration) {
    header("Location: registrations.php");
    exit();
}

// Kiểm tra đăng ký đã có QR hoặc điểm danh chưa
$check = $conn->prepare("
    SELECT
        (SELECT COUNT(*) FROM qr_codes
         WHERE registration_id = ?) AS qr_count,
        (SELECT COUNT(*) FROM attendances
         WHERE registration_id = ?) AS attendance_count
");

$check->execute([$id, $id]);
$related_data = $check->fetch(PDO::FETCH_ASSOC);

$has_related_data =
    $related_data["qr_count"] > 0 ||
    $related_data["attendance_count"] > 0;

// Lấy danh sách sự kiện
$events = $conn->query("
    SELECT event_id, event_name
    FROM events
    ORDER BY event_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Lấy danh sách người tham gia
$participants = $conn->query("
    SELECT participant_id, full_name, student_id
    FROM participants
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$error = "";

// Xử lý cập nhật
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $event_id = trim($_POST["event_id"] ?? "");
    $participant_id = trim($_POST["participant_id"] ?? "");
    $status = $_POST["registration_status"] ?? "";

    // Kiểm tra dữ liệu
    if (
        !ctype_digit($event_id) ||
        (int)$event_id <= 0 ||
        !ctype_digit($participant_id) ||
        (int)$participant_id <= 0
    ) {
        $error = "Vui lòng chọn sự kiện và người tham gia hợp lệ!";

    } elseif (!in_array($status, ["REGISTERED", "CANCELLED"], true)) {

        $error = "Trạng thái đăng ký không hợp lệ!";

    } elseif (
        $has_related_data &&
        (
            (int)$event_id !== (int)$registration["event_id"] ||
            (int)$participant_id !== (int)$registration["participant_id"]
        )
    ) {

        $error = "Không thể đổi sự kiện hoặc người tham gia vì đăng ký đã có mã QR hoặc dữ liệu điểm danh.";

    } else {

        // Kiểm tra sự kiện tồn tại
        $check = $conn->prepare("
            SELECT COUNT(*)
            FROM events
            WHERE event_id = ?
        ");
        $check->execute([(int)$event_id]);
        $event_exists = $check->fetchColumn();

        // Kiểm tra người tham gia tồn tại
        $check = $conn->prepare("
            SELECT COUNT(*)
            FROM participants
            WHERE participant_id = ?
        ");
        $check->execute([(int)$participant_id]);
        $participant_exists = $check->fetchColumn();

        if (!$event_exists || !$participant_exists) {

            $error = "Sự kiện hoặc người tham gia không tồn tại!";

        } else {

            // Kiểm tra đăng ký trùng
            $check = $conn->prepare("
                SELECT COUNT(*)
                FROM registrations
                WHERE event_id = ?
                  AND participant_id = ?
                  AND registration_id != ?
            ");

            $check->execute([
                (int)$event_id,
                (int)$participant_id,
                $id
            ]);

            if ($check->fetchColumn() > 0) {

                $error = "Người tham gia đã đăng ký sự kiện này!";

            } else {

                try {

                    $update = $conn->prepare("
                        UPDATE registrations
                        SET event_id = ?,
                            participant_id = ?,
                            registration_status = ?
                        WHERE registration_id = ?
                    ");

                    $update->execute([
                        (int)$event_id,
                        (int)$participant_id,
                        $status,
                        $id
                    ]);

                    header("Location: registrations.php?success=updated");
                    exit();

                } catch (PDOException $e) {

                    $error = "Không thể cập nhật đăng ký. Vui lòng kiểm tra lại!";
                }
            }
        }
    }

    // Giữ lại dữ liệu đã chọn khi có lỗi
    $registration["event_id"] = $event_id;
    $registration["participant_id"] = $participant_id;
    $registration["registration_status"] = $status;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Chỉnh sửa đăng ký</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
        }

        .container {
            max-width: 600px;
            margin: 30px auto;
            padding: 30px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
        }

        h2 {
            margin-top: 0;
            margin-bottom: 25px;
            text-align: center;
            color: #1e40af;
        }

        label {
            display: block;
            margin: 18px 0 8px;
            font-weight: bold;
        }

        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
            background: white;
        }

        select:focus {
            outline: none;
            border-color: #2563eb;
        }

        .error {
            padding: 12px;
            margin-bottom: 15px;
            color: #b91c1c;
            background: #fee2e2;
            border-radius: 7px;
            line-height: 1.5;
        }

        .notice {
            padding: 12px;
            margin-bottom: 15px;
            color: #92400e;
            background: #fef3c7;
            border-radius: 7px;
            line-height: 1.5;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        button, .back {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 7px;
            text-align: center;
            text-decoration: none;
            font-size: 15px;
            cursor: pointer;
        }

        button {
            color: white;
            background: #2563eb;
        }

        button:hover {
            background: #1d4ed8;
        }

        .back {
            color: #334155;
            background: #e2e8f0;
        }

        .back:hover {
            background: #cbd5e1;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>Chỉnh sửa đăng ký sự kiện</h2>

    <?php if ($has_related_data): ?>
        <div class="notice">
            Đăng ký này đã có mã QR hoặc dữ liệu điểm danh.
            Bạn chỉ có thể thay đổi trạng thái đăng ký.
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Sự kiện</label>

        <select
            name="event_id"
            required
            <?= $has_related_data ? "disabled" : "" ?>
        >

            <?php foreach ($events as $event): ?>

                <option
                    value="<?= (int)$event["event_id"] ?>"
                    <?= (string)$event["event_id"] ===
                        (string)$registration["event_id"] ? "selected" : "" ?>
                >
                    <?= htmlspecialchars($event["event_name"]) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <?php if ($has_related_data): ?>
            <input
                type="hidden"
                name="event_id"
                value="<?= (int)$registration["event_id"] ?>"
            >
        <?php endif; ?>

        <label>Người tham gia</label>

        <select
            name="participant_id"
            required
            <?= $has_related_data ? "disabled" : "" ?>
        >

            <?php foreach ($participants as $participant): ?>

                <option
                    value="<?= (int)$participant["participant_id"] ?>"
                    <?= (string)$participant["participant_id"] ===
                        (string)$registration["participant_id"] ? "selected" : "" ?>
                >
                    <?= htmlspecialchars($participant["full_name"]) ?>

                    <?= !empty($participant["student_id"])
                        ? " (" . htmlspecialchars($participant["student_id"]) . ")"
                        : "" ?>
                </option>

            <?php endforeach; ?>

        </select>

        <?php if ($has_related_data): ?>
            <input
                type="hidden"
                name="participant_id"
                value="<?= (int)$registration["participant_id"] ?>"
            >
        <?php endif; ?>

        <label>Trạng thái đăng ký</label>

        <select name="registration_status" required>

            <option
                value="REGISTERED"
                <?= $registration["registration_status"] === "REGISTERED"
                    ? "selected" : "" ?>
            >
                Đã đăng ký
            </option>

            <option
                value="CANCELLED"
                <?= $registration["registration_status"] === "CANCELLED"
                    ? "selected" : "" ?>
            >
                Đã hủy
            </option>

        </select>

        <div class="actions">

            <a href="registrations.php" class="back">
                Quay lại
            </a>

            <button type="submit">
                Lưu thay đổi
            </button>

        </div>

    </form>

</div>

</body>
</html>
