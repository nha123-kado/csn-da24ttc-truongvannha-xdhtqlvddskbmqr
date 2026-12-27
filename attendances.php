<?php
require_once "config/auth.php";
requireRole(["Admin", "Staff"]);

$keyword = trim($_GET["keyword"] ?? "");
$event_id = trim($_GET["event_id"] ?? "");

// Lấy danh sách sự kiện
$events = $conn->query("
    SELECT event_id, event_name
    FROM events
    ORDER BY event_name
")->fetchAll(PDO::FETCH_ASSOC);

// Xây dựng điều kiện tìm kiếm
$where = [];
$params = [];

if ($keyword !== "") {
    $where[] = "(
        p.full_name LIKE ?
        OR p.student_id LIKE ?
        OR e.event_name LIKE ?
    )";

    $search = "%" . $keyword . "%";

    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

if ($event_id !== "" && ctype_digit($event_id)) {
    $where[] = "e.event_id = ?";
    $params[] = (int)$event_id;
}

// Truy vấn danh sách điểm danh
$sql = "
    SELECT
        a.attendance_id,
        a.registration_id,
        a.checkin_time,
        a.attendance_method,
        a.attendance_status,
        p.full_name,
        p.student_id,
        e.event_name,
        s.session_name,
        u.full_name AS checked_by_name
    FROM attendances a
    INNER JOIN registrations r
        ON a.registration_id = r.registration_id
    INNER JOIN participants p
        ON r.participant_id = p.participant_id
    INNER JOIN events e
        ON r.event_id = e.event_id
    INNER JOIN event_sessions s
        ON a.session_id = s.session_id
    INNER JOIN users u
        ON a.checked_by = u.user_id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.checkin_time DESC, a.attendance_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$attendances = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total_attendances = count($attendances);
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý điểm danh</title>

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

        .attendance-heading {
            margin-bottom: 8px;
            color: #172b4d;
        }

        .attendance-description {
            color: #64748b;
        }

        .attendance-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: 25px 0;
        }

        .attendance-filter {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            width: 100%;
        }

        .attendance-filter input,
        .attendance-filter select {
            padding: 11px 13px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            background: white;
            font-size: 14px;
            outline: none;
        }

        .attendance-filter input {
            min-width: 250px;
        }

        .attendance-filter select {
            min-width: 200px;
        }

        .attendance-filter input:focus,
        .attendance-filter select:focus {
            border-color: #2878e5;
        }

        .attendance-filter button {
            padding: 11px 17px;
            background: #2878e5;
            color: white;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 14px;
        }

        .attendance-filter button:hover {
            background: #1764c5;
        }

        .reset-button {
            padding: 11px 15px;
            background: #e2e8f0;
            color: #334155;
            text-decoration: none;
            border-radius: 7px;
            font-size: 14px;
        }

        .attendance-summary {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .attendance-table-wrapper {
            width: 100%;
            overflow-x: auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }

        .attendance-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        .attendance-table th,
        .attendance-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #e8edf3;
            text-align: left;
            font-size: 14px;
        }

        .attendance-table th {
            background: #f1f5f9;
            color: #172b4d;
            white-space: nowrap;
        }

        .attendance-table td {
            color: #475569;
        }

        .attendance-table tbody tr:hover {
            background: #f8fafc;
        }

        .attendance-stt {
            color: #2878e5 !important;
            font-weight: bold;
            text-align: center !important;
            width: 60px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-present {
            background: #dcfce7;
            color: #15803d;
        }

        .status-absent {
            background: #fee2e2;
            color: #dc2626;
        }

        .status-other {
            background: #e2e8f0;
            color: #475569;
        }

        .method-badge {
            display: inline-block;
            padding: 6px 10px;
            background: #dbeafe;
            color: #1d4ed8;
            border-radius: 6px;
            font-size: 12px;
            font-weight: bold;
        }

        .empty-message {
            text-align: center !important;
            padding: 35px !important;
            color: #64748b !important;
        }

        @media (max-width: 768px) {
            .admin-container {
                flex-direction: column;
            }

            .main-content {
                padding: 18px;
            }
        }

        @media (max-width: 700px) {
            .attendance-filter {
                width: 100%;
            }

            .attendance-filter input,
            .attendance-filter select {
                width: 100%;
                min-width: 0;
                box-sizing: border-box;
            }

            .attendance-filter button,
            .reset-button {
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">

            <h2>Quản lý điểm danh</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars($_SESSION["full_name"] ?? "Quản trị viên") ?>
                </strong>
            </div>

        </header>

        <section class="dashboard-content">

            <h1 class="attendance-heading">
                Danh sách điểm danh
            </h1>

            <p class="attendance-description">
                Theo dõi thông tin và lịch sử điểm danh của người tham gia sự kiện.
            </p>

            <!-- TÌM KIẾM VÀ LỌC SỰ KIỆN -->
            <div class="attendance-toolbar">

                <form method="GET" class="attendance-filter">

                    <input
                        type="text"
                        name="keyword"
                        placeholder="Tìm tên, mã sinh viên, sự kiện..."
                        value="<?= htmlspecialchars($keyword) ?>"
                    >

                    <select name="event_id">

                        <option value="">-- Tất cả sự kiện --</option>

                        <?php foreach ($events as $event): ?>

                            <option
                                value="<?= $event["event_id"] ?>"
                                <?= $event_id == $event["event_id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($event["event_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="submit">
                        Lọc dữ liệu
                    </button>

                    <a href="attendances.php" class="reset-button">
                        Làm mới
                    </a>

                </form>

            </div>

            <!-- TỔNG SỐ -->
            <div class="attendance-summary">
                Tổng số lượt điểm danh:
                <strong><?= $total_attendances ?></strong>
            </div>

            <!-- BẢNG ĐIỂM DANH -->
            <div class="attendance-table-wrapper">

                <table class="attendance-table">

                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>Người tham gia</th>
                            <th>Mã sinh viên</th>
                            <th>Sự kiện</th>
                            <th>Buổi tham gia</th>
                            <th>Thời gian điểm danh</th>
                            <th>Hình thức</th>
                            <th>Trạng thái</th>
                            <th>Người xác nhận</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($attendances)): ?>

                        <?php foreach ($attendances as $index => $a): ?>

                            <?php
                            $status = strtoupper($a["attendance_status"]);

                            if ($status === "PRESENT") {
                                $status_text = "Có mặt";
                                $status_class = "status-present";
                            } elseif ($status === "ABSENT") {
                                $status_text = "Vắng mặt";
                                $status_class = "status-absent";
                            } else {
                                $status_text = $a["attendance_status"];
                                $status_class = "status-other";
                            }
                            ?>

                            <tr>

                                <td class="attendance-stt">
                                    <?= $index + 1 ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($a["full_name"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a["student_id"] ?? "") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a["event_name"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a["session_name"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "d/m/Y H:i:s",
                                        strtotime($a["checkin_time"])
                                    ) ?>
                                </td>

                                <td>
                                    <span class="method-badge">
                                        <?= htmlspecialchars($a["attendance_method"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="status-badge <?= $status_class ?>">
                                        <?= htmlspecialchars($status_text) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a["checked_by_name"]) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="empty-message">
                                Không tìm thấy dữ liệu điểm danh.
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
