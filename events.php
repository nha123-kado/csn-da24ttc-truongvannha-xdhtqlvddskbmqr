<?php
require_once "config/auth.php";

// Chỉ Admin được truy cập trang quản lý sự kiện
requireRole(["Admin"]);

date_default_timezone_set("Asia/Ho_Chi_Minh");

// Lấy danh sách sự kiện và số người đã đăng ký
$sql = "
    SELECT
        e.event_id,
        e.event_name,
        e.location,
        e.registration_start_time,
        e.registration_end_time,
        e.start_time,
        e.end_time,
        e.max_participants,
        e.status,
        et.type_name,
        u.full_name AS creator,

        (
            SELECT COUNT(*)
            FROM registrations r
            WHERE r.event_id = e.event_id
              AND r.registration_status = 'REGISTERED'
        ) AS registration_count

    FROM events e

    LEFT JOIN event_types et
        ON e.event_type_id = et.event_type_id

    LEFT JOIN users u
        ON e.created_by = u.user_id

    ORDER BY e.created_at DESC
";

$stmt = $conn->query($sql);
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hàm định dạng thời gian
function formatEventDateTime($datetime)
{
    if (empty($datetime)) {
        return "Chưa cập nhật";
    }

    $timestamp = strtotime($datetime);

    if ($timestamp === false) {
        return "Chưa cập nhật";
    }

    return date("d/m/Y H:i", $timestamp);
}

// Xác định trạng thái sự kiện theo thời gian
function getEventStatus($event)
{
    $now = time();

    $startTime = !empty($event["start_time"])
        ? strtotime($event["start_time"])
        : false;

    $endTime = !empty($event["end_time"])
        ? strtotime($event["end_time"])
        : false;

    if ($startTime === false || $endTime === false) {
        return "Chưa xác định";
    }

    if ($now < $startTime) {
        return "Được đăng kí SK";
    }

    if ($now >= $startTime && $now < $endTime) {
        return "Đang diễn ra SK";
    }

    return "Kết thúc SK";
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý sự kiện</title>

    <link rel="stylesheet" href="/assets/css/style.css?v=3">

    <style>
        /* Chỉ định dạng riêng cho trang quản lý sự kiện */

        .main-content {
            padding: 30px;
        }

        .topbar {
            margin-bottom: 30px;
        }

        .event-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .event-heading h1 {
            margin-bottom: 8px;
            color: #172b4d;
            font-size: 24px;
        }

        .event-heading p {
            color: #64748b;
            font-size: 14px;
        }

        .event-table-container {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background: white;
            padding: 15px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }

        .event-table {
            width: 100%;
            min-width: 1450px;
            border-collapse: collapse;
        }

        .event-table th,
        .event-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }

        .event-table th {
            background: #eaf0ff;
            color: #1e40af;
            white-space: nowrap;
        }

        .event-table td {
            white-space: nowrap;
        }

        .event-table tbody tr:hover {
            background: #f8fafc;
        }

        .event-table .edit-button,
        .event-table .delete-button {
            display: inline-block;
            padding: 7px 10px;
            margin: 2px;
            border-radius: 5px;
            color: white;
            text-decoration: none;
            font-size: 12px;
            white-space: nowrap;
        }

        .event-table .edit-button {
            background: #2563eb;
        }

        .event-table .delete-button {
            background: #dc2626;
        }

        .event-table .empty-message {
            padding: 25px;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 700px) {
            .main-content {
                padding: 15px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
                margin-bottom: 20px;
            }

            .event-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .event-heading h1 {
                font-size: 21px;
            }

            .event-heading .add-event-button {
                width: 100%;
                text-align: center;
            }

            .event-table-container {
                padding: 10px;
            }
        }

        @media (max-width: 400px) {
            .main-content {
                padding: 10px;
            }

            .event-heading h1 {
                font-size: 19px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <!-- MENU DÙNG CHUNG -->
    <?php include "includes/sidebar.php"; ?>

    <!-- NỘI DUNG CHÍNH -->
    <main class="main-content">

        <header class="topbar">

            <h2>Quản lý sự kiện</h2>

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

            <div class="event-heading">

                <div>
                    <h1>Danh sách sự kiện</h1>

                    <p>
                        Quản lý các sự kiện trong hệ thống.
                    </p>
                </div>

                <a href="add_event.php" class="add-event-button">
                    + Thêm sự kiện
                </a>

            </div>

            <div class="event-table-container">

                <table class="event-table">

                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>Tên sự kiện</th>
                            <th>Loại sự kiện</th>
                            <th>Địa điểm</th>
                            <th>Mở đăng ký</th>
                            <th>Đóng đăng ký</th>
                            <th>Bắt đầu sự kiện</th>
                            <th>Kết thúc sự kiện</th>
                            <th>Số lượng</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($events) > 0): ?>

                            <?php $stt = 1; ?>

                            <?php foreach ($events as $event): ?>

                                <tr>

                                    <td><?= $stt++ ?></td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars(
                                                $event["event_name"],
                                                ENT_QUOTES,
                                                "UTF-8"
                                            ) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $event["type_name"] ?? "Chưa phân loại",
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $event["location"] ?? "Chưa cập nhật",
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </td>

                                    <!-- Thời gian mở đăng ký -->
                                    <td>
                                        <?= formatEventDateTime(
                                            $event["registration_start_time"]
                                        ) ?>
                                    </td>

                                    <!-- Thời gian đóng đăng ký -->
                                    <td>
                                        <?= formatEventDateTime(
                                            $event["registration_end_time"]
                                        ) ?>
                                    </td>

                                    <!-- Thời gian bắt đầu sự kiện -->
                                    <td>
                                        <?= formatEventDateTime(
                                            $event["start_time"]
                                        ) ?>
                                    </td>

                                    <!-- Thời gian kết thúc sự kiện -->
                                    <td>
                                        <?= formatEventDateTime(
                                            $event["end_time"]
                                        ) ?>
                                    </td>

                                    <!-- Số người đã đăng ký / số lượng tối đa -->
                                    <td>
                                        <?php
                                        $registered = (int)$event["registration_count"];
                                        ?>

                                        <?php if ($event["max_participants"] !== null): ?>

                                            <?= $registered ?>/<?= (int)$event["max_participants"] ?>

                                        <?php else: ?>

                                            <?= $registered ?>/Không giới hạn

                                        <?php endif; ?>
                                    </td>

                                    <!-- Trạng thái sự kiện -->
                                    <td>
                                        <?= htmlspecialchars(
                                            getEventStatus($event),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </td>

                                    <td>
                                        <a
                                            href="edit_event.php?id=<?= (int)$event["event_id"] ?>"
                                            class="edit-button"
                                        >
                                            Chỉnh sửa
                                        </a>

                                        <a
                                            href="delete_event.php?id=<?= (int)$event["event_id"] ?>"
                                            class="delete-button"
                                        >
                                            Xóa
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="11" class="empty-message">
                                    Chưa có sự kiện nào trong hệ thống.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>
