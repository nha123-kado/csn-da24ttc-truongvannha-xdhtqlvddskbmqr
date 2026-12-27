<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Hàm xử lý dữ liệu hiển thị an toàn
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// ========================================
// 1. TẠO CSRF TOKEN
// ========================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// ========================================
// 2. XỬ LÝ THU HỒI MÃ QR
// ========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["revoke_qr"])) {

    $qr_id = filter_input(INPUT_POST, "qr_id", FILTER_VALIDATE_INT);
    $csrf_token = $_POST["csrf_token"] ?? "";

    if (!$qr_id || $qr_id <= 0) {
        header("Location: qr_codes.php?error=invalid");
        exit();
    }

    if (!hash_equals($_SESSION["csrf_token"], $csrf_token)) {
        header("Location: qr_codes.php?error=csrf");
        exit();
    }

    $stmt = $conn->prepare("
        UPDATE qr_codes
        SET qr_status = 'REVOKED',
            revoked_at = NOW()
        WHERE qr_id = ?
          AND qr_status = 'ACTIVE'
          AND revoked_at IS NULL
    ");

    $stmt->execute([$qr_id]);

    if ($stmt->rowCount() > 0) {
        header("Location: qr_codes.php?success=revoked");
        exit();
    } else {
        header("Location: qr_codes.php?error=notfound");
        exit();
    }
}

// ========================================
// 3. TÌM KIẾM
// ========================================

$keyword = trim($_GET["keyword"] ?? "");

// ========================================
// 4. LẤY DANH SÁCH MÃ QR
// ========================================

$sql = "
    SELECT
        q.qr_id,
        q.registration_id,
        q.qr_token,
        q.valid_from,
        q.valid_until,
        q.qr_status,
        q.created_at,
        q.revoked_at,

        r.registration_status,

        e.event_name,
        e.location,
        e.start_time AS event_start,
        e.end_time AS event_end,

        p.full_name,
        p.email,
        p.phone,
        p.student_id,
        p.organization

    FROM qr_codes q

    INNER JOIN registrations r
        ON q.registration_id = r.registration_id

    INNER JOIN events e
        ON r.event_id = e.event_id

    INNER JOIN participants p
        ON r.participant_id = p.participant_id
";

if ($keyword !== "") {
    $sql .= "
        WHERE q.qr_token LIKE ?
           OR e.event_name LIKE ?
           OR p.full_name LIKE ?
           OR q.qr_status LIKE ?
           OR p.email LIKE ?
           OR p.phone LIKE ?
    ";
}

$sql .= " ORDER BY q.qr_id DESC";

$stmt = $conn->prepare($sql);

if ($keyword !== "") {

    $search = "%" . $keyword . "%";

    $stmt->execute([
        $search,
        $search,
        $search,
        $search,
        $search,
        $search
    ]);

} else {

    $stmt->execute();
}

$qr_codes = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý mã QR</title>

    <!-- CSS CHUNG -->
    <link rel="stylesheet" href="assets/css/style.css">

    <!-- THƯ VIỆN TẠO QR -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <style>

        /* ========================================
           1. GIAO DIỆN CHUNG TRANG QR
        ======================================== */

        .qr-page {
            padding: 30px;
            min-width: 0;
        }

        .qr-page .topbar {
            margin: -30px -30px 25px;
        }

        .qr-page-title {
            color: #172b4d;
            font-size: 25px;
            margin: 0;
        }

        /* ========================================
           2. THANH ĐIỀU HƯỚNG
        ======================================== */

        .qr-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .qr-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        /* ========================================
           3. NÚT CHỨC NĂNG
        ======================================== */

        .qr-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
            white-space: nowrap;
        }

        .qr-btn-add {
            color: white;
            background: #16a34a;
        }

        .qr-btn-add:hover {
            background: #15803d;
        }

        .qr-btn-back {
            color: #334155;
            background: #e2e8f0;
        }

        .qr-btn-back:hover {
            background: #cbd5e1;
        }

        .qr-btn-revoke {
            color: white;
            background: #dc2626;
        }

        .qr-btn-revoke:hover {
            background: #b91c1c;
        }

        .qr-btn-delete {
            color: white;
            background: #991b1b;
        }

        .qr-btn-delete:hover {
            background: #7f1d1d;
        }

        .qr-action-buttons {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 7px;
        }

        /* ========================================
           4. FORM TÌM KIẾM
        ======================================== */

        .qr-search-form {
            display: flex;
            gap: 8px;
            width: 100%;
            max-width: 550px;
        }

        .qr-search-form input {
            flex: 1;
            min-width: 0;
            padding: 11px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 14px;
            outline: none;
        }

        .qr-search-form input:focus {
            border-color: #2878e5;
            box-shadow: 0 0 0 3px rgba(40, 120, 229, 0.1);
        }

        .qr-search-form button {
            padding: 11px 18px;
            border: none;
            border-radius: 7px;
            color: white;
            background: #2878e5;
            font-weight: bold;
            cursor: pointer;
        }

        .qr-search-form button:hover {
            background: #1764c5;
        }

        /* ========================================
           5. THÔNG BÁO
        ======================================== */

        .qr-alert {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 8px;
            line-height: 1.6;
            font-size: 14px;
        }

        .qr-alert.success {
            color: #166534;
            background: #dcfce7;
            border: 1px solid #86efac;
        }

        .qr-alert.error {
            color: #991b1b;
            background: #fee2e2;
            border: 1px solid #fca5a5;
        }

        /* ========================================
           6. BẢNG DANH SÁCH QR
        ======================================== */

        .qr-table-box {
            width: 100%;
            overflow-x: auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .qr-table {
            width: 100%;
            min-width: 1250px;
            border-collapse: collapse;
        }

        .qr-table th,
        .qr-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
            font-size: 13px;
        }

        .qr-table th {
            background: #eaf0ff;
            color: #172b4d;
            white-space: nowrap;
        }

        .qr-table tbody tr:hover {
            background: #f8fafc;
        }

        .qr-table tbody tr:last-child td {
            border-bottom: none;
        }

        .qr-token {
            max-width: 180px;
            overflow-wrap: anywhere;
            font-size: 12px;
        }

        .qr-empty {
            text-align: center !important;
            padding: 30px !important;
            color: #64748b;
        }

        .qr-action-cell {
            min-width: 140px;
        }

        /* ========================================
           7. ẢNH QR TRONG BẢNG
        ======================================== */

        .qr-image {
            width: 120px;
            min-height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-open-button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 5px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            cursor: pointer;
            transition: 0.2s;
        }

        .qr-open-button:hover {
            border-color: #2878e5;
            transform: scale(1.04);
            box-shadow: 0 3px 10px rgba(40, 120, 229, 0.15);
        }

        .qr-image-content img {
            display: block;
            width: 105px;
            height: 105px;
        }

        /* ========================================
           8. TRẠNG THÁI
        ======================================== */

        .qr-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .qr-status.active {
            color: #166534;
            background: #dcfce7;
        }

        .qr-status.revoked {
            color: #991b1b;
            background: #fee2e2;
        }

        /* ========================================
           9. CỬA SỔ CHI TIẾT QR
        ======================================== */

        .qr-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.75);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .qr-modal.show {
            display: flex;
        }

        .qr-modal-content {
            position: relative;
            display: grid;
            grid-template-columns: minmax(280px, 1fr) minmax(300px, 0.9fr);
            width: 100%;
            max-width: 950px;
            max-height: 90vh;
            overflow-y: auto;
            background: white;
            border-radius: 16px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.25);
            animation: qrModalShow 0.2s ease;
        }

        @keyframes qrModalShow {

            from {
                opacity: 0;
                transform: translateY(15px) scale(0.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }

        }

        /* Khu vực ảnh QR */

        .qr-preview-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 25px;
            background: #f8fafc;
            border-right: 1px solid #e2e8f0;
            text-align: center;
        }

        .qr-preview-section h3 {
            margin: 0 0 10px;
            color: #172b4d;
            font-size: 21px;
        }

        .qr-preview-section p {
            margin: 0 0 25px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.5;
        }

        .qr-large-box {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 310px;
            height: 310px;
            max-width: 100%;
            padding: 15px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.06);
        }

        .qr-large-box img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .qr-preview-note {
            margin-top: 20px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.5;
        }

        /* Cột thông tin */

        .qr-detail-section {
            padding: 35px 28px;
            min-width: 0;
        }

        .qr-detail-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 25px;
        }

        .qr-detail-header h3 {
            margin: 0;
            color: #172b4d;
            font-size: 21px;
        }

        .qr-detail-header p {
            margin: 7px 0 0;
            color: #64748b;
            font-size: 13px;
        }

        .qr-close {
            width: 35px;
            height: 35px;
            flex-shrink: 0;
            border: none;
            border-radius: 50%;
            background: #f1f5f9;
            color: #475569;
            font-size: 22px;
            cursor: pointer;
        }

        .qr-close:hover {
            background: #fee2e2;
            color: #dc2626;
        }

        .qr-detail-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .qr-detail-item {
            padding-bottom: 13px;
            border-bottom: 1px solid #e2e8f0;
        }

        .qr-detail-label {
            display: block;
            margin-bottom: 6px;
            color: #64748b;
            font-size: 12px;
        }

        .qr-detail-value {
            display: block;
            color: #1e293b;
            font-size: 14px;
            font-weight: bold;
            overflow-wrap: anywhere;
            line-height: 1.5;
        }

        .qr-detail-token {
            padding: 9px;
            background: #f1f5f9;
            border-radius: 6px;
            font-size: 12px;
            font-weight: normal;
        }

        .qr-modal-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .qr-modal-footer button {
            padding: 10px 18px;
            border: none;
            border-radius: 7px;
            background: #2878e5;
            color: white;
            cursor: pointer;
        }

        .qr-modal-footer button:hover {
            background: #1764c5;
        }

        /* ========================================
           10. RESPONSIVE TABLET
        ======================================== */

        @media (max-width: 900px) {

            .qr-modal-content {
                grid-template-columns: 1fr;
                max-width: 550px;
            }

            .qr-preview-section {
                padding: 30px 20px;
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
            }

            .qr-large-box {
                width: 250px;
                height: 250px;
            }

            .qr-detail-section {
                padding: 25px;
            }

        }

        /* ========================================
           11. RESPONSIVE ĐIỆN THOẠI
        ======================================== */

        @media (max-width: 700px) {

            .qr-page {
                padding: 15px;
            }

            .qr-page .topbar {
                margin: -15px -15px 20px;
                padding: 15px;
            }

            .qr-page-title {
                font-size: 21px;
            }

            .qr-toolbar {
                align-items: stretch;
                flex-direction: column;
            }

            .qr-toolbar-left {
                width: 100%;
            }

            .qr-search-form {
                max-width: none;
            }

            .qr-search-form input {
                width: 100%;
            }

            .qr-modal {
                padding: 10px;
            }

            .qr-modal-content {
                max-height: 95vh;
            }

            .qr-large-box {
                width: 220px;
                height: 220px;
            }

            .qr-detail-section {
                padding: 20px;
            }

        }

        /* ========================================
           12. ĐIỆN THOẠI NHỎ
        ======================================== */

        @media (max-width: 400px) {

            .qr-page {
                padding: 10px;
            }

            .qr-page .topbar {
                margin: -10px -10px 15px;
                padding: 12px;
            }

            .qr-toolbar-left {
                flex-direction: column;
                align-items: stretch;
            }

            .qr-toolbar-left .qr-btn {
                width: 100%;
            }

            .qr-search-form {
                flex-direction: column;
            }

            .qr-search-form button {
                width: 100%;
            }

            .qr-preview-section {
                padding: 25px 15px;
            }

            .qr-large-box {
                width: 190px;
                height: 190px;
            }

            .qr-detail-section {
                padding: 15px;
            }

            .qr-detail-header h3 {
                font-size: 18px;
            }

        }

    </style>

</head>

<body>

<div class="admin-container">

    <!-- THANH MENU BÊN TRÁI -->
    <?php include "includes/sidebar.php"; ?>

    <!-- NỘI DUNG CHÍNH -->
    <main class="main-content qr-page">

        <!-- THANH TRÊN -->
        <div class="topbar">

            <h2 class="qr-page-title">Quản lý mã QR</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= e($_SESSION["full_name"] ?? "Quản trị viên") ?>
                </strong>
            </div>

        </div>

        <!-- THANH ĐIỀU HƯỚNG -->
        <div class="qr-toolbar">

            <div class="qr-toolbar-left">

                <a href="dashboard.php" class="qr-btn qr-btn-back">
                    ← Quay lại Dashboard
                </a>

                <a href="add_qr_code.php" class="qr-btn qr-btn-add">
                    + Tạo mã QR
                </a>

            </div>

        </div>

        <!-- THÔNG BÁO -->
        <?php if (isset($_GET["success"]) && $_GET["success"] === "added"): ?>

            <div class="qr-alert success">
                Tạo mã QR thành công!
            </div>

        <?php elseif (isset($_GET["success"]) && $_GET["success"] === "revoked"): ?>

            <div class="qr-alert success">
                Thu hồi mã QR thành công!
            </div>

        <?php elseif (isset($_GET["success"]) && $_GET["success"] === "deleted"): ?>

            <div class="qr-alert success">
                Xóa mã QR thành công! Lịch sử điểm danh vẫn được giữ nguyên.
            </div>

        <?php elseif (isset($_GET["error"]) && $_GET["error"] === "invalid"): ?>

            <div class="qr-alert error">
                Mã QR không hợp lệ!
            </div>

        <?php elseif (isset($_GET["error"]) && $_GET["error"] === "csrf"): ?>

            <div class="qr-alert error">
                Yêu cầu không hợp lệ. Vui lòng thử lại!
            </div>

        <?php elseif (isset($_GET["error"]) && $_GET["error"] === "notfound"): ?>

            <div class="qr-alert error">
                Không tìm thấy mã QR hoặc mã QR không còn hoạt động!
            </div>

        <?php elseif (isset($_GET["error"]) && $_GET["error"] === "delete_failed"): ?>

            <div class="qr-alert error">
                Không thể xóa mã QR. Vui lòng kiểm tra lại dữ liệu!
            </div>

        <?php endif; ?>

        <!-- TÌM KIẾM -->
        <div class="qr-toolbar">

            <form method="GET" class="qr-search-form">

                <input
                    type="text"
                    name="keyword"
                    placeholder="Tìm mã QR, sự kiện, người tham gia..."
                    value="<?= e($keyword) ?>"
                >

                <button type="submit">
                    Tìm kiếm
                </button>

            </form>

        </div>

        <!-- BẢNG DANH SÁCH QR -->
        <div class="qr-table-box">

            <table class="qr-table">

                <thead>
                    <tr>
                        <th>STT QR</th>
                        <th>Sự kiện</th>
                        <th>Người tham gia</th>
                        <th>QR Token</th>
                        <th>Hình ảnh QR</th>
                        <th>Bắt đầu</th>
                        <th>Kết thúc</th>
                        <th>Trạng thái</th>
                        <th>Ngày tạo</th>
                        <th>Ngày thu hồi</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($qr_codes) > 0): ?>

                        <?php foreach ($qr_codes as $index => $qr): ?>

                            <tr>

                                <!-- STT QR -->
                                <td>
                                    <?= $index + 1 ?>
                                </td>

                                <!-- SỰ KIỆN -->
                                <td>
                                    <?= e($qr["event_name"]) ?>
                                </td>

                                <!-- NGƯỜI THAM GIA -->
                                <td>
                                    <?= e($qr["full_name"]) ?>
                                </td>

                                <!-- QR TOKEN -->
                                <td class="qr-token">
                                    <?= e($qr["qr_token"]) ?>
                                </td>

                                <!-- ẢNH QR -->
                                <td>

                                    <div class="qr-image">

                                        <button
                                            type="button"
                                            class="qr-open-button"
                                            data-qr-id="<?= (int)$qr["qr_id"] ?>"
                                            data-token="<?= e($qr["qr_token"]) ?>"
                                            data-event="<?= e($qr["event_name"]) ?>"
                                            data-location="<?= e($qr["location"]) ?>"
                                            data-name="<?= e($qr["full_name"]) ?>"
                                            data-email="<?= e($qr["email"]) ?>"
                                            data-phone="<?= e($qr["phone"]) ?>"
                                            data-student-id="<?= e($qr["student_id"]) ?>"
                                            data-organization="<?= e($qr["organization"]) ?>"
                                            data-valid-from="<?= e($qr["valid_from"]) ?>"
                                            data-valid-until="<?= e($qr["valid_until"]) ?>"
                                            data-status="<?= e($qr["qr_status"]) ?>"
                                            data-registration-status="<?= e($qr["registration_status"]) ?>"
                                            data-created="<?= e($qr["created_at"]) ?>"
                                            data-revoked="<?= e($qr["revoked_at"] ?: "Chưa thu hồi") ?>"
                                            title="Nhấn để xem chi tiết mã QR"
                                        >

                                            <div
                                                class="qr-image-content"
                                                data-token="<?= e($qr["qr_token"]) ?>"
                                            ></div>

                                        </button>

                                    </div>

                                </td>

                                <!-- THỜI GIAN BẮT ĐẦU -->
                                <td>
                                    <?= e($qr["valid_from"]) ?>
                                </td>

                                <!-- THỜI GIAN KẾT THÚC -->
                                <td>
                                    <?= e($qr["valid_until"]) ?>
                                </td>

                                <!-- TRẠNG THÁI -->
                                <td>

                                    <?php if (strtoupper($qr["qr_status"]) === "ACTIVE"): ?>

                                        <span class="qr-status active">
                                            Hoạt động
                                        </span>

                                    <?php else: ?>

                                        <span class="qr-status revoked">
                                            Đã thu hồi
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <!-- NGÀY TẠO -->
                                <td>
                                    <?= e($qr["created_at"]) ?>
                                </td>

                                <!-- NGÀY THU HỒI -->
                                <td>
                                    <?= e($qr["revoked_at"] ?: "Chưa thu hồi") ?>
                                </td>

                                <!-- THAO TÁC -->
                                <td class="qr-action-cell">

                                    <div class="qr-action-buttons">

                                        <?php if (
                                            strtoupper($qr["qr_status"]) === "ACTIVE"
                                            && empty($qr["revoked_at"])
                                        ): ?>

                                            <form
                                                method="POST"
                                                action="qr_codes.php"
                                                onsubmit="return confirm('Bạn có chắc chắn muốn thu hồi mã QR này không?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="qr_id"
                                                    value="<?= (int)$qr["qr_id"] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION["csrf_token"]) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="revoke_qr"
                                                    class="qr-btn qr-btn-revoke"
                                                >
                                                    Thu hồi
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="qr-status revoked">
                                                Đã thu hồi
                                            </span>

                                        <?php endif; ?>

                                        <!-- XÓA QR -->
                                        <form
                                            method="POST"
                                            action="delete_qr.php"
                                            onsubmit="return confirm('Bạn có chắc chắn muốn xóa mã QR này? Lịch sử điểm danh sẽ được giữ nguyên.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="qr_id"
                                                value="<?= (int)$qr["qr_id"] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION["csrf_token"]) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="qr-btn qr-btn-delete"
                                            >
                                                Xóa
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="11" class="qr-empty">
                                Không tìm thấy dữ liệu mã QR.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </main>

</div>

<!-- ========================================
     CỬA SỔ XEM CHI TIẾT MÃ QR
======================================== -->

<div class="qr-modal" id="qrModal">

    <div class="qr-modal-content">

        <!-- KHU VỰC ẢNH QR PHÓNG TO -->
        <div class="qr-preview-section">

            <h3>Mã QR tham gia</h3>

            <p>
                Quét mã QR để xác nhận tham gia sự kiện
            </p>

            <div class="qr-large-box">
                <div id="qrLarge"></div>
            </div>

            <div class="qr-preview-note">
                Mã QR được tạo từ QR Token của người tham gia.
            </div>

        </div>

        <!-- CỘT THÔNG TIN -->
        <div class="qr-detail-section">

            <div class="qr-detail-header">

                <div>
                    <h3>Thông tin mã QR</h3>

                    <p id="detailQrId">
                        Mã QR
                    </p>
                </div>

                <button
                    type="button"
                    class="qr-close"
                    id="closeQrModal"
                    title="Đóng"
                >
                    &times;
                </button>

            </div>

            <div class="qr-detail-list">

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Người tham gia</span>
                    <span class="qr-detail-value" id="detailName">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Sự kiện</span>
                    <span class="qr-detail-value" id="detailEvent">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Địa điểm</span>
                    <span class="qr-detail-value" id="detailLocation">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Email</span>
                    <span class="qr-detail-value" id="detailEmail">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Số điện thoại</span>
                    <span class="qr-detail-value" id="detailPhone">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Mã sinh viên</span>
                    <span class="qr-detail-value" id="detailStudentId">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Đơn vị / Tổ chức</span>
                    <span class="qr-detail-value" id="detailOrganization">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Thời gian bắt đầu hiệu lực</span>
                    <span class="qr-detail-value" id="detailValidFrom">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Thời gian kết thúc hiệu lực</span>
                    <span class="qr-detail-value" id="detailValidUntil">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Trạng thái mã QR</span>
                    <span class="qr-detail-value" id="detailStatus">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Trạng thái đăng ký</span>
                    <span class="qr-detail-value" id="detailRegistrationStatus">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Ngày tạo mã QR</span>
                    <span class="qr-detail-value" id="detailCreated">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">Ngày thu hồi</span>
                    <span class="qr-detail-value" id="detailRevoked">-</span>
                </div>

                <div class="qr-detail-item">
                    <span class="qr-detail-label">QR Token</span>
                    <span class="qr-detail-value qr-detail-token" id="detailToken">-</span>
                </div>

            </div>

            <div class="qr-modal-footer">

                <button
                    type="button"
                    id="closeQrModalBottom"
                >
                    Đóng cửa sổ
                </button>

            </div>

        </div>

    </div>

</div>

<script>

// ========================================
// 1. TẠO QR TRONG BẢNG
// ========================================

document.querySelectorAll(".qr-image-content").forEach(function(element) {

    const token = element.getAttribute("data-token");

    if (typeof QRCode === "undefined") {
        element.textContent = "Không tải được thư viện QR";
        return;
    }

    new QRCode(element, {
        text: token,
        width: 105,
        height: 105,
        correctLevel: QRCode.CorrectLevel.H
    });

});

// ========================================
// 2. CÁC THÀNH PHẦN CỬA SỔ CHI TIẾT
// ========================================

const qrModal = document.getElementById("qrModal");
const qrLarge = document.getElementById("qrLarge");

const closeQrModal = document.getElementById("closeQrModal");
const closeQrModalBottom = document.getElementById("closeQrModalBottom");

// Hàm đưa dữ liệu vào phần thông tin
function setDetail(id, value) {

    const element = document.getElementById(id);

    if (element) {
        element.textContent = value || "Chưa cập nhật";
    }

}

// ========================================
// 3. NHẤN VÀO ẢNH QR ĐỂ XEM CHI TIẾT
// ========================================

document.querySelectorAll(".qr-open-button").forEach(function(button) {

    button.addEventListener("click", function() {

        const data = this.dataset;

        // Xóa QR cũ trước khi tạo QR mới
        qrLarge.innerHTML = "";

        // Tạo QR kích thước lớn
        new QRCode(qrLarge, {
            text: data.token,
            width: 280,
            height: 280,
            correctLevel: QRCode.CorrectLevel.H
        });

        // Hiển thị thông tin
        setDetail("detailQrId", "Mã QR: #" + data.qrId);

        setDetail("detailName", data.name);
        setDetail("detailEvent", data.event);
        setDetail("detailLocation", data.location);

        setDetail("detailEmail", data.email);
        setDetail("detailPhone", data.phone);
        setDetail("detailStudentId", data.studentId);
        setDetail("detailOrganization", data.organization);

        setDetail("detailValidFrom", data.validFrom);
        setDetail("detailValidUntil", data.validUntil);

        // Trạng thái QR
        let statusText = data.status;

        if (statusText === "ACTIVE") {
            statusText = "Đang hoạt động";
        } else if (statusText === "REVOKED") {
            statusText = "Đã thu hồi";
        }

        setDetail("detailStatus", statusText);

        // Trạng thái đăng ký
        let registrationStatus = data.registrationStatus;

        if (registrationStatus === "REGISTERED") {
            registrationStatus = "Đã đăng ký";
        }

        setDetail("detailRegistrationStatus", registrationStatus);

        setDetail("detailCreated", data.created);
        setDetail("detailRevoked", data.revoked);
        setDetail("detailToken", data.token);

        // Mở cửa sổ
        qrModal.classList.add("show");

        // Không cho trang phía sau cuộn
        document.body.style.overflow = "hidden";

    });

});

// ========================================
// 4. ĐÓNG CỬA SỔ
// ========================================

function closeModal() {

    qrModal.classList.remove("show");

    document.body.style.overflow = "";

    qrLarge.innerHTML = "";

}

closeQrModal.addEventListener("click", closeModal);

closeQrModalBottom.addEventListener("click", closeModal);

// Nhấn bên ngoài cửa sổ để đóng
qrModal.addEventListener("click", function(event) {

    if (event.target === qrModal) {
        closeModal();
    }

});

// Nhấn ESC để đóng
document.addEventListener("keydown", function(event) {

    if (event.key === "Escape" && qrModal.classList.contains("show")) {
        closeModal();
    }

});

</script>

</body>
</html>
