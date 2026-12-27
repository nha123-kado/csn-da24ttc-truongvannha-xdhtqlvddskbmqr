<?php
date_default_timezone_set("Asia/Ho_Chi_Minh");
require_once "config/database.php";

$error = "";
$success = false;

$full_name = "";
$email = "";
$phone = "";
$student_id = "";
$organization = "";
$event_id = "";

$qr_token = "";
$event_name_success = "";
$valid_from_success = "";
$valid_until_success = "";
$registration_id_success = 0;

$registration_rank_success = 0;
$registration_total_success = 0;

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Chỉ lấy sự kiện đang trong thời gian đăng ký và còn chỗ.
function getOpenEvents($conn)
{
    $sql = "
        SELECT
            e.event_id,
            e.event_name,
            e.registration_start_time,
            e.registration_end_time,
            e.start_time,
            e.end_time,
            e.max_participants,
            (
                SELECT COUNT(*)
                FROM registrations r
                WHERE r.event_id = e.event_id
                  AND r.registration_status = 'REGISTERED'
            ) AS registered_count
        FROM events e
        WHERE e.registration_start_time IS NOT NULL
          AND e.registration_end_time IS NOT NULL
          AND e.registration_start_time <= NOW()
          AND e.registration_end_time > e.registration_start_time
          AND e.registration_end_time <= e.start_time
          AND e.registration_end_time > NOW()
          AND e.start_time > NOW()
          AND e.end_time > e.start_time
          AND (
              e.max_participants IS NULL
              OR (
                  SELECT COUNT(*)
                  FROM registrations r2
                  WHERE r2.event_id = e.event_id
                    AND r2.registration_status = 'REGISTERED'
              ) < e.max_participants
          )
        ORDER BY e.start_time ASC
    ";

    return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

$events = getOpenEvents($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $event_id = trim($_POST["event_id"] ?? "");
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $organization = trim($_POST["organization"] ?? "");

    if (!ctype_digit($event_id) || (int)$event_id <= 0) {

        $error = "Vui lòng chọn sự kiện hợp lệ!";

    } elseif ($full_name === "" || mb_strlen($full_name) > 150) {

        $error = "Vui lòng nhập họ tên (không quá 150 ký tự)!";

    } elseif (
        $email === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150
    ) {

        $error = "Vui lòng nhập email hợp lệ!";

    } elseif ($phone === "") {

        $error = "Vui lòng nhập số điện thoại!";

    } elseif (strlen($phone) > 20) {

        $error = "Số điện thoại không được vượt quá 20 ký tự!";

    } elseif (
        strlen($student_id) > 50 ||
        mb_strlen($organization) > 150
    ) {

        $error = "Thông tin nhập vượt quá độ dài cho phép!";

    } else {

        try {

            $conn->beginTransaction();

            // Khóa sự kiện để tránh đăng ký vượt sức chứa
            // khi nhiều người đăng ký cùng lúc.
            $eventStmt = $conn->prepare("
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

            $eventStmt->execute([(int)$event_id]);
            $event = $eventStmt->fetch(PDO::FETCH_ASSOC);

            if (!$event) {
                throw new Exception("Sự kiện không tồn tại!");
            }

            // Kiểm tra đầy đủ các mốc thời gian.
            if (
                empty($event["registration_start_time"]) ||
                empty($event["registration_end_time"]) ||
                empty($event["start_time"]) ||
                empty($event["end_time"])
            ) {
                throw new Exception(
                    "Sự kiện chưa được thiết lập đầy đủ thời gian đăng ký!"
                );
            }

            $registration_start = new DateTimeImmutable(
                $event["registration_start_time"]
            );

            $registration_end = new DateTimeImmutable(
                $event["registration_end_time"]
            );

            $event_start = new DateTimeImmutable(
                $event["start_time"]
            );

            $event_end = new DateTimeImmutable(
                $event["end_time"]
            );

            $now = new DateTimeImmutable("now");

            // Kiểm tra tính hợp lệ của thời gian.
            if ($registration_end <= $registration_start) {
                throw new Exception(
                    "Khoảng thời gian đăng ký của sự kiện không hợp lệ!"
                );
            }

            if ($registration_end > $event_start) {
                throw new Exception(
                    "Thời gian đóng đăng ký không được muộn hơn thời gian bắt đầu sự kiện!"
                );
            }

            if ($event_end <= $event_start) {
                throw new Exception(
                    "Thời gian kết thúc sự kiện không hợp lệ!"
                );
            }

            // Chưa đến thời gian mở đăng ký.
            if ($now < $registration_start) {
                throw new Exception(
                    "Sự kiện chưa mở đăng ký. Vui lòng quay lại sau!"
                );
            }

            // Đã đến hoặc vượt thời gian đóng đăng ký.
            if ($now >= $registration_end) {
                throw new Exception(
                    "Đã hết thời gian đăng ký sự kiện!"
                );
            }

            // Sự kiện đã bắt đầu.
            if ($now >= $event_start) {
                throw new Exception(
                    "Sự kiện đã bắt đầu, không thể đăng ký thêm!"
                );
            }

            // Kiểm tra số lượng người tham gia tối đa.
            if ($event["max_participants"] !== null) {

                $countStmt = $conn->prepare("
                    SELECT COUNT(*)
                    FROM registrations
                    WHERE event_id = ?
                      AND registration_status = 'REGISTERED'
                ");

                $countStmt->execute([(int)$event_id]);

                $registered_count = (int)$countStmt->fetchColumn();

                if ($registered_count >= (int)$event["max_participants"]) {
                    throw new Exception(
                        "Sự kiện đã đủ số lượng người tham gia!"
                    );
                }
            }

            // Tìm người tham gia theo email.
            $participantStmt = $conn->prepare("
                SELECT participant_id
                FROM participants
                WHERE email = ?
                LIMIT 1
                FOR UPDATE
            ");

            $participantStmt->execute([$email]);

            $participant = $participantStmt->fetch(PDO::FETCH_ASSOC);

            if ($participant) {

                $participant_id = (int)$participant["participant_id"];

                // Cập nhật thông tin SĐT nếu người tham gia đã tồn tại.
                $updateParticipant = $conn->prepare("
                    UPDATE participants
                    SET
                        full_name = ?,
                        phone = ?,
                        student_id = ?,
                        organization = ?
                    WHERE participant_id = ?
                ");

                $updateParticipant->execute([
                    $full_name,
                    $phone,
                    $student_id !== "" ? $student_id : null,
                    $organization !== "" ? $organization : null,
                    $participant_id
                ]);

            } else {

                $insertParticipant = $conn->prepare("
                    INSERT INTO participants
                        (full_name, email, phone, student_id, organization)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $insertParticipant->execute([
                    $full_name,
                    $email,
                    $phone,
                    $student_id !== "" ? $student_id : null,
                    $organization !== "" ? $organization : null
                ]);

                $participant_id = (int)$conn->lastInsertId();
            }

            // Kiểm tra đăng ký trùng.
            $duplicateStmt = $conn->prepare("
                SELECT registration_id
                FROM registrations
                WHERE event_id = ?
                  AND participant_id = ?
                LIMIT 1
            ");

            $duplicateStmt->execute([
                (int)$event_id,
                $participant_id
            ]);

            if ($duplicateStmt->fetch()) {
                throw new Exception(
                    "Email này đã được đăng ký tham gia sự kiện!"
                );
            }

            // Tạo lượt đăng ký.
            $insertRegistration = $conn->prepare("
                INSERT INTO registrations
                    (event_id, participant_id, registration_status)
                VALUES (?, ?, 'REGISTERED')
            ");

            $insertRegistration->execute([
                (int)$event_id,
                $participant_id
            ]);

            $registration_id = (int)$conn->lastInsertId();

            // Lấy thời gian đăng ký.
            $timeStmt = $conn->prepare("
                SELECT registration_time
                FROM registrations
                WHERE registration_id = ?
            ");

            $timeStmt->execute([$registration_id]);

            $registration_time = $timeStmt->fetchColumn();

            if (!$registration_time) {
                throw new Exception(
                    "Không thể xác định thời gian đăng ký!"
                );
            }

            // Tính thứ tự đăng ký trong sự kiện.
            $rankStmt = $conn->prepare("
                SELECT COUNT(*)
                FROM registrations
                WHERE event_id = ?
                  AND registration_status = 'REGISTERED'
                  AND (
                      registration_time < ?
                      OR (
                          registration_time = ?
                          AND registration_id <= ?
                      )
                  )
            ");

            $rankStmt->execute([
                (int)$event_id,
                $registration_time,
                $registration_time,
                $registration_id
            ]);

            $registration_rank = (int)$rankStmt->fetchColumn();

            // Tổng số người đã đăng ký.
            $totalStmt = $conn->prepare("
                SELECT COUNT(*)
                FROM registrations
                WHERE event_id = ?
                  AND registration_status = 'REGISTERED'
            ");

            $totalStmt->execute([(int)$event_id]);

            $total_registered = (int)$totalStmt->fetchColumn();

            if ($event["max_participants"] !== null) {
                $registration_total = (int)$event["max_participants"];
            } else {
                $registration_total = $total_registered;
            }

            // Tạo token QR ngẫu nhiên.
            $qr_token = bin2hex(random_bytes(32));

            // QR chỉ có hiệu lực trong thời gian diễn ra sự kiện.
            $valid_from = $event["start_time"];
            $valid_until = $event["end_time"];

            $insertQR = $conn->prepare("
                INSERT INTO qr_codes (
                    registration_id,
                    qr_token,
                    valid_from,
                    valid_until,
                    qr_status
                )
                VALUES (?, ?, ?, ?, 'ACTIVE')
            ");

            $insertQR->execute([
                $registration_id,
                $qr_token,
                $valid_from,
                $valid_until
            ]);

            // Hoàn tất giao dịch.
            $conn->commit();

            $success = true;

            $registration_id_success = $registration_id;
            $event_name_success = $event["event_name"];
            $valid_from_success = $valid_from;
            $valid_until_success = $valid_until;

            $registration_rank_success = $registration_rank;
            $registration_total_success = $registration_total;

            // Xóa thông tin biểu mẫu sau khi đăng ký thành công.
            $full_name = "";
            $email = "";
            $phone = "";
            $student_id = "";
            $organization = "";
            $event_id = "";

            $events = getOpenEvents($conn);

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Lỗi đăng ký sự kiện: " . $e->getMessage());

            $error = "Không thể hoàn tất đăng ký và tạo mã QR. Vui lòng thử lại!";

        } catch (Exception $e) {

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
<title>Đăng ký tham gia sự kiện</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 30px 15px;
    background: #f1f5f9;
    font-family: Arial, sans-serif;
    color: #1e293b;
}

.container {
    max-width: 680px;
    margin: auto;
    background: white;
    padding: 30px;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(0,0,0,.07);
}

h1 { font-size: 25px; margin: 0 0 8px; }

.desc {
    color: #64748b;
    margin: 0 0 24px;
    line-height: 1.5;
}

.group { margin-bottom: 17px; }

label {
    display: block;
    font-weight: bold;
    margin-bottom: 7px;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 15px;
    background: white;
}

input:focus, select:focus {
    outline: none;
    border-color: #2563eb;
}

button, .download-button, .back-button {
    display: inline-block;
    padding: 12px 20px;
    background: #2563eb;
    color: white;
    border: 0;
    border-radius: 7px;
    font-size: 15px;
    cursor: pointer;
    text-decoration: none;
}

button:hover, .download-button:hover { background: #1d4ed8; }

.error, .success {
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 18px;
    line-height: 1.5;
}

.error { background: #fee2e2; color: #b91c1c; }
.success { background: #dcfce7; color: #166534; }

.qr-result {
    margin-top: 22px;
    padding: 22px;
    border: 1px solid #bbf7d0;
    border-radius: 12px;
    background: #f0fdf4;
    text-align: center;
}

.qr-result h2 { color: #166534; font-size: 21px; }

.qr-image {
    display: flex;
    justify-content: center;
    margin: 20px auto;
    padding: 15px;
    background: white;
    width: fit-content;
    border-radius: 10px;
}

.qr-image img { display: block; width: 260px; height: 260px; }

.qr-info {
    text-align: left;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.registration-order {
    margin: 20px 0;
    padding: 18px;
    background: white;
    border: 1px solid #bbf7d0;
    border-radius: 10px;
}

.registration-order .order-label {
    display: block;
    color: #64748b;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 8px;
}

.registration-order .order-number {
    display: block;
    color: #16a34a;
    font-size: 36px;
    font-weight: bold;
}

.registration-order .order-note {
    color: #64748b;
    font-size: 13px;
    margin-top: 7px;
}

.qr-actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

.back-button { background: #64748b; }
.back-button:hover { background: #475569; }

.qr-note {
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
    margin-top: 15px;
}

small {
    display: block;
    color: #64748b;
    margin-top: 5px;
}

@media(max-width:520px) {
    .container { padding: 22px 18px; }
    .qr-image img { width: 220px; height: 220px; }
    .qr-actions button, .qr-actions a {
        width: 100%;
        text-align: center;
    }
}
</style>
</head>

<body>
<div class="container">

<h1>Đăng ký tham gia sự kiện</h1>

<p class="desc">
Vui lòng điền thông tin bên dưới để đăng ký tham gia.
Các trường có dấu * là bắt buộc.
</p>

<?php if ($success): ?>

    <div class="success">
        Đăng ký thành công! Hệ thống đã ghi nhận thông tin
        và tự động cấp mã QR cho bạn.
    </div>

    <div class="qr-result">
        <h2>Mã QR tham gia sự kiện</h2>
        <p>Vui lòng lưu mã QR này và xuất trình khi đến sự kiện.</p>

        <div class="registration-order">
            <span class="order-label">BẠN LÀ NGƯỜI ĐĂNG KÝ THỨ</span>

            <span class="order-number">
                <?= $registration_rank_success ?>/<?= $registration_total_success ?>
            </span>

            <div class="order-note">
                Thứ tự đăng ký của bạn trong sự kiện này.
            </div>
        </div>

        <div class="qr-image">
            <div id="qrcode"></div>
        </div>

        <div class="qr-info">
            <strong>Sự kiện:</strong>
            <?= h($event_name_success) ?><br>

            <strong>Hiệu lực từ:</strong>
            <?= h(date("d/m/Y H:i", strtotime($valid_from_success))) ?><br>

            <strong>Hiệu lực đến:</strong>
            <?= h(date("d/m/Y H:i", strtotime($valid_until_success))) ?>
        </div>

        <div class="qr-actions">
            <button type="button" id="downloadQR">
                Tải mã QR về máy
            </button>

            <a href="register_event.php" class="back-button">
                Quay về trang đăng ký
            </a>
        </div>

        <p class="qr-note">
            Hãy lưu ảnh QR cẩn thận. Mỗi lượt đăng ký chỉ có một mã QR.
            Không chia sẻ mã QR cho người khác.
        </p>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <script>
    const qrToken = <?= json_encode($qr_token) ?>;
    const qrContainer = document.getElementById("qrcode");

    new QRCode(qrContainer, {
        text: qrToken,
        width: 260,
        height: 260,
        colorDark: "#000000",
        colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.H
    });

    document.getElementById("downloadQR").addEventListener("click", function () {

        const canvas = qrContainer.querySelector("canvas");
        const image = qrContainer.querySelector("img");

        let imageURL = "";

        if (canvas) {
            imageURL = canvas.toDataURL("image/png");
        } else if (image) {
            imageURL = image.src;
        }

        if (!imageURL) {
            alert("Mã QR chưa được tạo xong. Vui lòng thử lại!");
            return;
        }

        const link = document.createElement("a");

        link.href = imageURL;
        link.download = "ma-QR-su-kien.png";

        document.body.appendChild(link);
        link.click();
        link.remove();
    });
    </script>

<?php else: ?>

    <?php if ($error !== ""): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (count($events) === 0): ?>

        <p>Hiện không có sự kiện nào đang mở đăng ký.</p>

    <?php else: ?>

        <form method="POST">

            <div class="group">
                <label for="event_id">Sự kiện *</label>

                <select name="event_id" id="event_id" required>

                    <option value="">-- Chọn sự kiện --</option>

                    <?php foreach ($events as $event): ?>

                        <option
                            value="<?= (int)$event["event_id"] ?>"
                            <?= $event_id == $event["event_id"] ? "selected" : "" ?>
                        >
                            <?= h($event["event_name"]) ?>
                            — bắt đầu
                            <?= h(date(
                                "d/m/Y H:i",
                                strtotime($event["start_time"])
                            )) ?>
                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

            <div class="group">
                <label for="full_name">Họ và tên *</label>

                <input
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    value="<?= h($full_name) ?>"
                    required
                >
            </div>

            <div class="group">
                <label for="email">Email *</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    value="<?= h($email) ?>"
                    required
                >

                <small>
                    Email được dùng để nhận diện hồ sơ người tham gia.
                </small>
            </div>

            <div class="group">
                <label for="phone">Số điện thoại *</label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    maxlength="20"
                    value="<?= h($phone) ?>"
                    required
                >
            </div>

            <div class="group">
                <label for="student_id">Mã sinh viên</label>

                <input
                    id="student_id"
                    name="student_id"
                    maxlength="50"
                    value="<?= h($student_id) ?>"
                >
            </div>

            <div class="group">
                <label for="organization">Đơn vị / Tổ chức</label>

                <input
                    id="organization"
                    name="organization"
                    maxlength="150"
                    value="<?= h($organization) ?>"
                >
            </div>

            <button type="submit">
                Đăng ký và nhận mã QR
            </button>

        </form>

    <?php endif; ?>

<?php endif; ?>

</div>
</body>
</html>
