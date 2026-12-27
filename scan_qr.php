<?php
require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

// ========================================
// 1. CÀI ĐẶT CHUNG
// ========================================

date_default_timezone_set("Asia/Ho_Chi_Minh");

$now = date("Y-m-d H:i:s");

$message = "";
$message_type = "";

// ========================================
// 2. XỬ LÝ QUÉT MÃ QR
// ========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = trim($_POST["token"] ?? "");

    if ($token === "") {

        $message = "Vui lòng quét hoặc nhập mã QR!";
        $message_type = "error";

    } else {

        try {

            $conn->beginTransaction();

            // 2.1. TÌM VÀ KHÓA THÔNG TIN MÃ QR
            $stmt = $conn->prepare("
                SELECT
                    q.qr_id,
                    q.registration_id,
                    q.qr_token,
                    q.valid_from,
                    q.valid_until,
                    q.qr_status,

                    r.registration_status,
                    r.event_id,

                    e.event_name,
                    e.start_time AS event_start_time,
                    e.end_time AS event_end_time,

                    p.full_name

                FROM qr_codes q

                INNER JOIN registrations r
                    ON q.registration_id = r.registration_id

                INNER JOIN events e
                    ON r.event_id = e.event_id

                INNER JOIN participants p
                    ON r.participant_id = p.participant_id

                WHERE q.qr_token = ?

                FOR UPDATE
            ");

            $stmt->execute([$token]);

            $qr = $stmt->fetch(PDO::FETCH_ASSOC);

            // 2.2. KIỂM TRA MÃ QR
            if (!$qr) {

                throw new Exception(
                    "Mã QR không tồn tại!"
                );

            }

            // 2.3. KIỂM TRA TRẠNG THÁI MÃ QR
            if (
                strtoupper(trim($qr["qr_status"])) !== "ACTIVE"
            ) {

                throw new Exception(
                    "Mã QR đã bị khóa hoặc không còn hiệu lực!"
                );

            }

            // 2.4. KIỂM TRA TRẠNG THÁI ĐĂNG KÝ
            if (
                strtoupper(trim($qr["registration_status"])) !== "REGISTERED"
            ) {

                throw new Exception(
                    "Đăng ký tham gia sự kiện không còn hợp lệ!"
                );

            }

            // 2.5. KIỂM TRA THỜI GIAN SỰ KIỆN VÀ QR
            if (
                empty($qr["event_start_time"]) ||
                empty($qr["event_end_time"]) ||
                empty($qr["valid_from"]) ||
                empty($qr["valid_until"])
            ) {

                throw new Exception(
                    "Thời gian hiệu lực của sự kiện hoặc mã QR chưa được thiết lập!"
                );

            }

            $timezone = new DateTimeZone("Asia/Ho_Chi_Minh");

            $event_start = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $qr["event_start_time"],
                $timezone
            );

            $event_end = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $qr["event_end_time"],
                $timezone
            );

            $qr_start = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $qr["valid_from"],
                $timezone
            );

            $qr_end = DateTimeImmutable::createFromFormat(
                "!Y-m-d H:i:s",
                $qr["valid_until"],
                $timezone
            );

            $current_time = new DateTimeImmutable(
                $now,
                $timezone
            );

            if (
                !$event_start ||
                !$event_end ||
                !$qr_start ||
                !$qr_end
            ) {

                throw new Exception(
                    "Dữ liệu thời gian không hợp lệ!"
                );

            }

            // Kiểm tra khoảng thời gian sự kiện
            if ($event_end <= $event_start) {

                throw new Exception(
                    "Thời gian diễn ra sự kiện không hợp lệ!"
                );

            }

            // Kiểm tra khoảng thời gian hiệu lực QR
            if ($qr_end <= $qr_start) {

                throw new Exception(
                    "Thời gian hiệu lực mã QR không hợp lệ!"
                );

            }

            // QR phải khớp với thời gian của sự kiện
            if (
                $qr_start != $event_start ||
                $qr_end != $event_end
            ) {

                throw new Exception(
                    "Thời gian hiệu lực mã QR không khớp với thời gian sự kiện!"
                );

            }

            // Kiểm tra thời điểm sử dụng QR
            if (
                $current_time < $event_start ||
                $current_time > $event_end
            ) {

                throw new Exception(
                    "Sự kiện chưa bắt đầu hoặc đã kết thúc. Không thể điểm danh!"
                );

            }

            if (
                $current_time < $qr_start ||
                $current_time > $qr_end
            ) {

                throw new Exception(
                    "Mã QR chưa đến hạn hoặc đã hết hạn!"
                );

            }

            // ========================================
            // 3. TÌM BUỔI THAM GIA ĐANG DIỄN RA
            // ========================================

            $event_id = (int)$qr["event_id"];

            $stmt = $conn->prepare("
                SELECT
                    session_id,
                    session_name,
                    start_time,
                    end_time,
                    status

                FROM event_sessions

                WHERE event_id = ?
                  AND UPPER(TRIM(status)) = 'ACTIVE'
                  AND start_time <= ?
                  AND end_time >= ?

                ORDER BY start_time ASC

                LIMIT 1
            ");

            $stmt->execute([
                $event_id,
                $now,
                $now
            ]);

            $session = $stmt->fetch(PDO::FETCH_ASSOC);

            // 3.1. KIỂM TRA BUỔI THAM GIA
            if (!$session) {

                throw new Exception(
                    "Hiện không có buổi tham gia nào đang diễn ra!"
                );

            }

            // ========================================
            // 4. KIỂM TRA ĐIỂM DANH TRÙNG
            // ========================================

            $stmt = $conn->prepare("
                SELECT attendance_id

                FROM attendances

                WHERE registration_id = ?
                  AND session_id = ?

                LIMIT 1
            ");

            $stmt->execute([
                $qr["registration_id"],
                $session["session_id"]
            ]);

            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {

                throw new Exception(
                    "Người tham gia đã được điểm danh trong buổi này!"
                );

            }

            // ========================================
            // 5. LƯU THÔNG TIN ĐIỂM DANH
            // ========================================

            $stmt = $conn->prepare("
                INSERT INTO attendances (
                    registration_id,
                    session_id,
                    qr_id,
                    checked_by,
                    checkin_time,
                    attendance_method,
                    attendance_status
                )

                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $qr["registration_id"],
                $session["session_id"],
                $qr["qr_id"],
                $_SESSION["user_id"],
                $now,
                "QR",
                "PRESENT"
            ]);

            // ========================================
            // 6. HOÀN TẤT ĐIỂM DANH
            // ========================================

            $conn->commit();

            $message =
                "ĐIỂM DANH THÀNH CÔNG!" .
                "\n\nNgười tham gia: " . $qr["full_name"] .
                "\nSự kiện: " . $qr["event_name"] .
                "\nBuổi tham gia: " . $session["session_name"] .
                "\nThời gian: " . $now;

            $message_type = "success";

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log(
                "Lỗi điểm danh QR: " . $e->getMessage()
            );

            $message =
                "Có lỗi xảy ra khi điểm danh. Vui lòng kiểm tra lại dữ liệu!";

            $message_type = "error";

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Quét mã QR - Quản lý sự kiện</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <script src="https://unpkg.com/html5-qrcode"></script>

    <style>

        .scan-page {
            padding: 30px;
        }

        .scan-page .topbar {
            margin: -30px -30px 25px;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 16px;
            margin-bottom: 25px;
            background: #e2e8f0;
            color: #334155;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            transition: 0.3s;
        }

        .back-button:hover {
            background: #cbd5e1;
        }

        .scan-container {
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
            padding: 30px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.06);
        }

        .scan-container h3 {
            text-align: center;
            margin-bottom: 10px;
            color: #172b4d;
            font-size: 23px;
        }

        .scan-description {
            text-align: center;
            color: #64748b;
            margin-bottom: 25px;
            line-height: 1.6;
            font-size: 14px;
        }

        #reader {
            width: 100%;
            max-width: 500px;
            margin: 0 auto 25px;
            overflow: hidden;
            border-radius: 10px;
        }

        #reader video {
            border-radius: 8px;
            object-fit: cover;
        }

        #reader button {
            padding: 9px 15px;
            margin: 5px;
            border: none;
            border-radius: 6px;
            background: #2878e5;
            color: white;
            cursor: pointer;
        }

        #reader select {
            max-width: 100%;
            padding: 9px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        #reader a {
            color: #2878e5;
        }

        .scan-form-group {
            margin-top: 20px;
        }

        .scan-form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #334155;
        }

        .scan-form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
            outline: none;
            font-family: inherit;
        }

        .scan-form-group input:focus {
            border-color: #2878e5;
            box-shadow: 0 0 0 3px rgba(40, 120, 229, 0.1);
        }

        .submit-button {
            width: 100%;
            padding: 14px;
            margin-top: 18px;
            border: none;
            border-radius: 7px;
            background: #2878e5;
            color: white;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .submit-button:hover {
            background: #1764c5;
        }

        .scan-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            white-space: pre-line;
            line-height: 1.7;
            overflow-wrap: anywhere;
            font-size: 14px;
        }

        .scan-message.success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .scan-message.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .scan-note {
            margin-top: 22px;
            padding: 15px;
            background: #eff6ff;
            color: #1e40af;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.7;
        }

        @media (max-width: 700px) {

            .scan-page {
                padding: 15px;
            }

            .scan-page .topbar {
                margin: -15px -15px 20px;
                padding: 15px;
            }

            .scan-container {
                padding: 20px 15px;
            }

            .scan-container h3 {
                font-size: 19px;
            }

            .scan-description {
                font-size: 13px;
            }

            #reader {
                margin-bottom: 20px;
            }

            .back-button {
                margin-bottom: 18px;
            }
        }

        @media (max-width: 400px) {

            .scan-page {
                padding: 10px;
            }

            .scan-page .topbar {
                margin: -10px -10px 15px;
                padding: 12px;
            }

            .scan-container {
                padding: 15px 12px;
            }

            .scan-container h3 {
                font-size: 17px;
            }

            .scan-form-group input {
                font-size: 14px;
            }

            .submit-button {
                font-size: 14px;
            }
        }

    </style>

</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content scan-page">

        <div class="topbar">

            <h2>Quét mã QR điểm danh</h2>

            <div class="admin-info">

                Xin chào,

                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"] ?? "Người dùng",
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>

            </div>

        </div>

        <a href="dashboard.php" class="back-button">
            ← Quay lại Dashboard
        </a>

        <div class="scan-container">

            <h3>QUÉT MÃ QR ĐIỂM DANH</h3>

            <p class="scan-description">
                Đưa mã QR của người tham gia vào camera để thực hiện điểm danh.
            </p>

            <?php if ($message !== ""): ?>

                <div class="scan-message <?= htmlspecialchars(
                    $message_type,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>">

                    <?= htmlspecialchars(
                        $message,
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>

                </div>

            <?php endif; ?>

            <div id="reader"></div>

            <form
                method="POST"
                action="scan_qr.php"
                id="scanForm"
            >

                <div class="scan-form-group">

                    <label for="qr_token">
                        Mã QR:
                    </label>

                    <input
                        type="text"
                        id="qr_token"
                        name="token"
                        placeholder="Quét QR hoặc nhập mã QR..."
                        autocomplete="off"
                        required
                    >

                </div>

                <button
                    type="submit"
                    class="submit-button"
                >
                    XÁC NHẬN ĐIỂM DANH
                </button>

            </form>

            <div class="scan-note">

                <strong>Lưu ý:</strong>

                Mỗi người tham gia chỉ được điểm danh một lần trong cùng một buổi.
                Hãy kiểm tra thông tin trước khi xác nhận.

            </div>

        </div>

    </main>

</div>

<script>

let html5QrcodeScanner = null;
let isSubmitting = false;

function onScanSuccess(decodedText, decodedResult) {

    if (isSubmitting) {
        return;
    }

    isSubmitting = true;

    const tokenInput = document.getElementById("qr_token");
    const scanForm = document.getElementById("scanForm");

    tokenInput.value = decodedText;

    if (html5QrcodeScanner) {

        html5QrcodeScanner.clear()
            .then(() => {
                scanForm.submit();
            })
            .catch(error => {
                console.error("Không thể dừng camera:", error);
                scanForm.submit();
            });

    } else {

        scanForm.submit();

    }
}

document.addEventListener("DOMContentLoaded", function () {

    const reader = document.getElementById("reader");

    if (typeof Html5QrcodeScanner === "undefined") {

        reader.innerHTML =
            "<p style='color:#b91c1c;text-align:center'>" +
            "Không tải được thư viện quét QR. " +
            "Vui lòng kiểm tra kết nối Internet." +
            "</p>";

        return;
    }

    html5QrcodeScanner = new Html5QrcodeScanner(
        "reader",
        {
            fps: 10,

            qrbox: {
                width: 250,
                height: 250
            },

            rememberLastUsedCamera: true
        },
        false
    );

    html5QrcodeScanner.render(onScanSuccess);

});

</script>

</body>
</html>
