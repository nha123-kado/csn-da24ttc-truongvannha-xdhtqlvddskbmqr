<?php
require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

date_default_timezone_set("Asia/Ho_Chi_Minh");

// Kiểm tra quyền Admin
$isAdmin = hasRole("Admin");

// Khởi tạo thống kê
$total_events = 0;
$total_participants = 0;
$total_registrations = 0;
$total_qr_codes = 0;
$total_attendances = 0;
$today_attendances = 0;

$total_registered = 0;
$total_checked_in = 0;
$total_not_checked_in = 0;
$attendance_rate = 0;

$event_statistics = [];

// Ngày hiện tại theo múi giờ Việt Nam
$today = date("Y-m-d");

// Tổng số lượt điểm danh
$total_attendances = $conn->query("
    SELECT COUNT(*) FROM attendances
")->fetchColumn();

// Số lượt điểm danh hôm nay
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM attendances
    WHERE DATE(checkin_time) = :today
");
$stmt->execute(["today" => $today]);
$today_attendances = $stmt->fetchColumn();

// Thống kê dành cho Admin
if ($isAdmin) {

    // Tổng số sự kiện
    $total_events = $conn->query("
        SELECT COUNT(*) FROM events
    ")->fetchColumn();

    // Tổng số người tham gia
    $total_participants = $conn->query("
        SELECT COUNT(*) FROM participants
    ")->fetchColumn();

    // Tổng số lượt đăng ký
    $total_registrations = $conn->query("
        SELECT COUNT(*) FROM registrations
    ")->fetchColumn();

    // Tổng số mã QR
    $total_qr_codes = $conn->query("
        SELECT COUNT(*) FROM qr_codes
    ")->fetchColumn();

    // Tổng số đăng ký hợp lệ
    $total_registered = $conn->query("
        SELECT COUNT(*)
        FROM registrations
        WHERE registration_status = 'REGISTERED'
    ")->fetchColumn();

    // Số người đã điểm danh (không tính trùng)
    $total_checked_in = $conn->query("
        SELECT COUNT(DISTINCT r.registration_id)
        FROM registrations r
        INNER JOIN attendances a
            ON a.registration_id = r.registration_id
        WHERE r.registration_status = 'REGISTERED'
    ")->fetchColumn();

    // Số người chưa điểm danh
    $total_not_checked_in = max(
        0,
        (int)$total_registered - (int)$total_checked_in
    );

    // Tỷ lệ điểm danh
    if ((int)$total_registered > 0) {
        $attendance_rate = round(
            ($total_checked_in / $total_registered) * 100,
            2
        );
    }

    // Thống kê chi tiết theo từng sự kiện
    $event_statistics = $conn->query("
        SELECT
            e.event_id,
            e.event_name,
            e.start_time,
            e.end_time,

            COUNT(DISTINCT r.registration_id) AS total_registered,

            COUNT(DISTINCT a.registration_id) AS total_checked_in

        FROM events e

        LEFT JOIN registrations r
            ON r.event_id = e.event_id
            AND r.registration_status = 'REGISTERED'

        LEFT JOIN attendances a
            ON a.registration_id = r.registration_id

        GROUP BY
            e.event_id,
            e.event_name,
            e.start_time,
            e.end_time

        ORDER BY e.start_time DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trang quản trị - Quản lý sự kiện QR</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        body {
            display: block;
            justify-content: flex-start;
            align-items: stretch;
            min-height: 100vh;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
        }

        .admin-container {
            display: flex;
            width: 100%;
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
            margin-bottom: 30px;
        }

        .topbar h2 {
            margin: 0;
            color: #1e40af;
        }

        .admin-info {
            color: #475569;
            font-size: 14px;
        }

        .admin-info strong {
            color: #1e293b;
        }

        .dashboard-content h1 {
            margin-bottom: 10px;
            color: #1e293b;
        }

        .description {
            margin-bottom: 25px;
            color: #64748b;
            line-height: 1.6;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            padding: 22px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .stat-card h3 {
            margin: 0 0 15px;
            color: #64748b;
            font-size: 15px;
        }

        .stat-card p {
            margin: 0;
            color: #2563eb;
            font-size: 30px;
            font-weight: bold;
        }

        .welcome-card,
        .statistics-card {
            padding: 25px;
            margin-bottom: 25px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .welcome-card h2,
        .statistics-card h2 {
            margin-top: 0;
            color: #1e40af;
        }

        .welcome-card p {
            margin-bottom: 0;
            color: #475569;
            line-height: 1.7;
        }

        .statistics-card {
            overflow: hidden;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .statistics-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .statistics-table th,
        .statistics-table td {
            padding: 13px 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        .statistics-table th {
            background: #f8fafc;
            color: #334155;
            font-size: 14px;
        }

        .statistics-table td {
            color: #475569;
            font-size: 14px;
        }

        .rate {
            color: #2563eb;
            font-weight: bold;
        }

        .empty-message {
            padding: 20px;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 1000px) {
            .stats-container {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .admin-container {
                flex-direction: column;
            }

            .main-content {
                padding: 20px;
            }
        }

        @media (max-width: 550px) {
            .stats-container {
                grid-template-columns: 1fr;
            }

            .main-content {
                padding: 15px;
            }
        }
    </style>

</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <h2>Trang tổng quan</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"] ?? "",
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>
            </div>

        </header>

        <section class="dashboard-content">

            <h1>Tổng quan hệ thống</h1>

            <p class="description">
                Chào mừng bạn đến với hệ thống quản lý và điểm danh sự kiện QR.
            </p>

            <!-- THỐNG KÊ CƠ BẢN -->
            <div class="stats-container">

                <?php if ($isAdmin): ?>

                    <div class="stat-card">
                        <h3>Tổng sự kiện</h3>
                        <p><?= (int)$total_events ?></p>
                    </div>

                    <div class="stat-card">
                        <h3>Người tham gia</h3>
                        <p><?= (int)$total_participants ?></p>
                    </div>

                    <div class="stat-card">
                        <h3>Lượt đăng ký</h3>
                        <p><?= (int)$total_registrations ?></p>
                    </div>

                <?php endif; ?>

                <div class="stat-card">
                    <h3>Lượt điểm danh</h3>
                    <p><?= (int)$total_attendances ?></p>
                </div>

                <?php if ($isAdmin): ?>

                    <div class="stat-card">
                        <h3>Tổng mã QR</h3>
                        <p><?= (int)$total_qr_codes ?></p>
                    </div>

                <?php endif; ?>

                <div class="stat-card">
                    <h3>Điểm danh hôm nay</h3>
                    <p><?= (int)$today_attendances ?></p>
                </div>

            </div>

            <?php if ($isAdmin): ?>

                <!-- THỐNG KÊ THAM DỰ -->
                <div class="statistics-card">

                    <h2>Thống kê tham dự sự kiện</h2>

                    <div class="stats-container">

                        <div class="stat-card">
                            <h3>Đăng ký hợp lệ</h3>
                            <p><?= (int)$total_registered ?></p>
                        </div>

                        <div class="stat-card">
                            <h3>Đã điểm danh</h3>
                            <p><?= (int)$total_checked_in ?></p>
                        </div>

                        <div class="stat-card">
                            <h3>Chưa điểm danh</h3>
                            <p><?= (int)$total_not_checked_in ?></p>
                        </div>

                        <div class="stat-card">
                            <h3>Tỷ lệ tham dự</h3>
                            <p><?= $attendance_rate ?>%</p>
                        </div>

                    </div>

                </div>

                <!-- THỐNG KÊ THEO SỰ KIỆN -->
                <div class="statistics-card">

                    <h2>Thống kê chi tiết theo sự kiện</h2>

                    <div class="table-wrapper">

                        <table class="statistics-table">

                            <thead>
                                <tr>
                                    <th>STT</th>
                                    <th>Tên sự kiện</th>
                                    <th>Đăng ký</th>
                                    <th>Đã tham dự</th>
                                    <th>Chưa tham dự</th>
                                    <th>Tỷ lệ</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (count($event_statistics) > 0): ?>

                                    <?php foreach ($event_statistics as $index => $event): ?>

                                        <?php
                                            $registered = (int)$event["total_registered"];
                                            $checked = (int)$event["total_checked_in"];
                                            $not_checked = max(0, $registered - $checked);

                                            $rate = $registered > 0
                                                ? round(($checked / $registered) * 100, 2)
                                                : 0;
                                        ?>

                                        <tr>

                                            <td><?= $index + 1 ?></td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $event["event_name"],
                                                    ENT_QUOTES,
                                                    "UTF-8"
                                                ) ?>
                                            </td>

                                            <td><?= $registered ?></td>

                                            <td><?= $checked ?></td>

                                            <td><?= $not_checked ?></td>

                                            <td class="rate">
                                                <?= $rate ?>%
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="6" class="empty-message">
                                            Chưa có dữ liệu sự kiện.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            <?php endif; ?>

            <!-- GIỚI THIỆU HỆ THỐNG -->
            <div class="welcome-card">

                <h2>Chức năng quản lý sự kiện QR</h2>

                <p>
                    Hệ thống hỗ trợ tạo sự kiện, quản lý người tham gia,
                    đăng ký sự kiện, tạo mã QR và điểm danh bằng mã QR
                    hoặc điểm danh thủ công.
                </p>

            </div>

        </section>

    </main>

</div>

</body>
</html>
