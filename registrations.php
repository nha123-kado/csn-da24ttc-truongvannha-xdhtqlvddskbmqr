<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Lấy từ khóa tìm kiếm
$keyword = trim($_GET["keyword"] ?? "");

// Truy vấn danh sách đăng ký
$sql = "
    SELECT
        r.registration_id,
        r.registration_time,
        r.registration_status,
        e.event_name,
        p.full_name,
        p.email,
        p.phone
    FROM registrations r
    INNER JOIN events e
        ON r.event_id = e.event_id
    INNER JOIN participants p
        ON r.participant_id = p.participant_id
";

$params = [];

if ($keyword !== "") {
    $sql .= "
        WHERE e.event_name LIKE ?
        OR p.full_name LIKE ?
        OR r.registration_status LIKE ?
    ";

    $search = "%" . $keyword . "%";

    $params = [
        $search,
        $search,
        $search
    ];
}

// Sắp xếp đăng ký mới nhất lên trước
$sql .= " ORDER BY r.registration_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Thông báo
$success = $_GET["success"] ?? "";
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý đăng ký sự kiện</title>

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
            gap: 10px;
            margin-bottom: 25px;
        }

        .registration-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: 25px 0;
        }

        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .search-form input {
            padding: 11px 14px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            min-width: 280px;
            font-size: 14px;
            outline: none;
        }

        .search-form input:focus {
            border-color: #2878e5;
        }

        .search-form button {
            padding: 11px 17px;
            background: #2878e5;
            color: white;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 14px;
        }

        .search-form button:hover {
            background: #1764c5;
        }

        .add-registration-button {
            display: inline-block;
            padding: 11px 17px;
            background: #16a34a;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: bold;
        }

        .add-registration-button:hover {
            background: #15803d;
        }

        .registration-count {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .registration-table-wrapper {
            width: 100%;
            overflow-x: auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .registration-table {
            width: 100%;
            min-width: 1000px;
            border-collapse: collapse;
        }

        .registration-table th,
        .registration-table td {
            padding: 15px 13px;
            border-bottom: 1px solid #e8edf3;
            text-align: left;
            font-size: 14px;
        }

        .registration-table th {
            background: #f1f5f9;
            color: #172b4d;
            white-space: nowrap;
        }

        .registration-table td {
            color: #475569;
        }

        .registration-table tbody tr:hover {
            background: #f8fafc;
        }

        .registration-id {
            color: #2878e5 !important;
            font-weight: bold;
        }

        .registration-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-registered {
            background: #dcfce7;
            color: #15803d;
        }

        .status-cancelled {
            background: #fee2e2;
            color: #dc2626;
        }

        .status-other {
            background: #e2e8f0;
            color: #475569;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .action-buttons a {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .edit-button {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .edit-button:hover {
            background: #bfdbfe;
        }

        .delete-button {
            background: #fee2e2;
            color: #dc2626;
        }

        .delete-button:hover {
            background: #fecaca;
        }

        .empty-message {
            text-align: center !important;
            padding: 35px !important;
            color: #64748b !important;
        }

        .success-message {
            padding: 12px 15px;
            margin-bottom: 18px;
            border-radius: 7px;
            background: #dcfce7;
            color: #15803d;
            font-size: 14px;
        }

        @media (max-width: 700px) {
            .main-content {
                padding: 18px;
            }

            .search-form {
                width: 100%;
            }

            .search-form input {
                min-width: 100%;
                box-sizing: border-box;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">
            <h2>Quản lý đăng ký sự kiện</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars($_SESSION["full_name"] ?? "Quản trị viên") ?>
                </strong>
            </div>
        </header>

        <section class="dashboard-content">

            <h1>Danh sách đăng ký sự kiện</h1>

            <p class="description">
                Quản lý thông tin đăng ký tham gia các sự kiện trong hệ thống.
            </p>

            <!-- THÔNG BÁO -->
            <?php if ($success === "added"): ?>
                <div class="success-message">
                    Thêm đăng ký sự kiện thành công!
                </div>

            <?php elseif ($success === "updated"): ?>
                <div class="success-message">
                    Cập nhật đăng ký sự kiện thành công!
                </div>

            <?php elseif ($success === "deleted"): ?>
                <div class="success-message">
                    Xóa đăng ký sự kiện thành công!
                </div>
            <?php endif; ?>

            <!-- THANH TÌM KIẾM VÀ THÊM -->
            <div class="registration-toolbar">

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="keyword"
                        placeholder="Tìm sự kiện, người tham gia..."
                        value="<?= htmlspecialchars($keyword) ?>"
                    >

                    <button type="submit">
                        Tìm kiếm
                    </button>

                </form>

                <a
                    href="add_registration.php"
                    class="add-registration-button"
                >
                    + Thêm đăng ký
                </a>

            </div>

            <!-- TỔNG SỐ ĐĂNG KÝ -->
            <div class="registration-count">
                Tổng số lượt đăng ký:
                <strong><?= count($registrations) ?></strong>
            </div>

            <!-- BẢNG DANH SÁCH -->
            <div class="registration-table-wrapper">

                <table class="registration-table">

                    <thead>
                        <tr>
                            <th>Mã đăng ký</th>
                            <th>Tên sự kiện</th>
                            <th>Người tham gia</th>
                            <th>Email</th>
                            <th>Số điện thoại</th>
                            <th>Thời gian đăng ký</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($registrations)): ?>

                        <?php foreach ($registrations as $index => $r): ?>

                            <?php
                            $status = strtoupper($r["registration_status"]);

                            if ($status === "REGISTERED") {
                                $status_text = "Đã đăng ký";
                                $status_class = "status-registered";
                            } elseif ($status === "CANCELLED") {
                                $status_text = "Đã hủy";
                                $status_class = "status-cancelled";
                            } else {
                                $status_text = $r["registration_status"];
                                $status_class = "status-other";
                            }
                            ?>

                            <tr>

                                <!-- MÃ HIỂN THỊ LIÊN TỤC -->
                                <td class="registration-id">
                                    #<?= $index + 1 ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($r["event_name"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($r["full_name"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($r["email"] ?? "") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($r["phone"] ?? "") ?>
                                </td>

                                <td>
                                    <?= !empty($r["registration_time"])
                                        ? date(
                                            "d/m/Y H:i:s",
                                            strtotime($r["registration_time"])
                                        )
                                        : "" ?>
                                </td>

                                <td>
                                    <span class="registration-status <?= $status_class ?>">
                                        <?= htmlspecialchars($status_text) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="action-buttons">

                                        <a
                                            href="edit_registration.php?id=<?= (int)$r["registration_id"] ?>"
                                            class="edit-button"
                                        >
                                            Sửa
                                        </a>

                                        <a
                                            href="delete_registration.php?id=<?= (int)$r["registration_id"] ?>"
                                            class="delete-button"
                                            onclick="return confirm('Bạn có chắc chắn muốn xóa đăng ký này?');"
                                        >
                                            Xóa
                                        </a>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty-message">
                                Không tìm thấy đăng ký sự kiện.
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
