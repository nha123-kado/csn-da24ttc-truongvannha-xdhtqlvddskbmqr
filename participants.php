<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Lấy từ khóa tìm kiếm
$keyword = trim($_GET["keyword"] ?? "");

// Truy vấn danh sách người tham gia
$sql = "SELECT * FROM participants";

if ($keyword !== "") {
    $sql .= " WHERE full_name LIKE ?
              OR email LIKE ?
              OR phone LIKE ?
              OR student_id LIKE ?
              OR organization LIKE ?";

    $search = "%" . $keyword . "%";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        $search,
        $search,
        $search,
        $search,
        $search
    ]);
} else {
    $sql .= " ORDER BY participant_id DESC";
    $stmt = $conn->query($sql);
}

$participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý người tham gia</title>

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

        .dashboard-content h1 {
            color: #1e293b;
            margin-bottom: 10px;
        }

        .participant-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin: 25px 0;
        }

        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .search-form input {
            padding: 11px 14px;
            border: 1px solid #ddd;
            border-radius: 7px;
            min-width: 260px;
        }

        .search-form button,
        .add-button {
            padding: 11px 17px;
            border: none;
            border-radius: 7px;
            background: #2878e5;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .add-button {
            background: #16a34a;
        }

        .participant-table-wrapper {
            width: 100%;
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.04);
        }

        .participant-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .participant-table th,
        .participant-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #eee;
            text-align: left;
            font-size: 14px;
        }

        .participant-table th {
            background: #f1f5f9;
            color: #334155;
        }

        .participant-table tr:hover {
            background: #f8fafc;
        }

        .empty-message {
            text-align: center !important;
            padding: 30px !important;
            color: #777;
        }

        .participant-count {
            color: #64748b;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .action-buttons a {
            text-decoration: none;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
        }

        .edit-button {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .delete-button {
            background: #fee2e2;
            color: #dc2626;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 18px;
            }

            .search-form input {
                min-width: 200px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <?php include "includes/sidebar.php"; ?>

    <main class="main-content">

        <header class="topbar">
            <h2>Quản lý người tham gia</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?php
                    echo htmlspecialchars(
                        $_SESSION["full_name"] ?? "Quản trị viên"
                    );
                    ?>
                </strong>
            </div>
        </header>

        <section class="dashboard-content">

            <h1>Danh sách người tham gia</h1>

            <div class="participant-toolbar">

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="keyword"
                        placeholder="Tìm tên, email, số điện thoại..."
                        value="<?php echo htmlspecialchars($keyword); ?>"
                    >

                    <button type="submit">
                        Tìm kiếm
                    </button>

                </form>

                <a href="add_participant.php" class="add-button">
                    + Thêm người tham gia
                </a>

            </div>

            <div class="participant-count">
                Tổng số người tham gia:
                <strong><?php echo count($participants); ?></strong>
            </div>

            <div class="participant-table-wrapper">

                <table class="participant-table">

                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>Họ và tên</th>
                            <th>Email</th>
                            <th>Số điện thoại</th>
                            <th>Mã sinh viên</th>
                            <th>Đơn vị</th>
                            <th>Ngày tạo</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($participants) > 0): ?>

                        <?php foreach ($participants as $index => $p): ?>

                            <tr>

                                <!-- SỐ THỨ TỰ -->
                                <td>
                                    <?php echo $index + 1; ?>
                                </td>

                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($p["full_name"]); ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($p["email"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($p["phone"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($p["student_id"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($p["organization"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php
                                    echo !empty($p["created_at"])
                                        ? date("d/m/Y H:i", strtotime($p["created_at"]))
                                        : "";
                                    ?>
                                </td>

                                <td>
                                    <div class="action-buttons">

                                        <a
                                            href="edit_participant.php?id=<?php echo $p['participant_id']; ?>"
                                            class="edit-button">
                                            Sửa
                                        </a>

                                        <a
                                            href="delete_participant.php?id=<?php echo $p['participant_id']; ?>"
                                            class="delete-button"
                                            onclick="return confirm('Bạn có chắc chắn muốn xóa người tham gia này?');">
                                            Xóa
                                        </a>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty-message">
                                Không tìm thấy người tham gia.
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
