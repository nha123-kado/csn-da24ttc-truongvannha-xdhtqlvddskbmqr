<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit();
}

require_once "config/database.php";

// Lấy danh sách loại sự kiện
$sql = "
    SELECT event_type_id, type_name
    FROM event_types
    ORDER BY event_type_id DESC
";

$stmt = $conn->query($sql);
$event_types = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý loại sự kiện</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        body {
            display: block;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
            font-family: Arial, sans-serif;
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

        .heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

        .heading h1 {
            margin: 0 0 8px;
            color: #1e293b;
            font-size: 24px;
        }

        .heading p {
            margin: 0;
            color: #64748b;
        }

        .btn-add {
            display: inline-block;
            padding: 11px 16px;
            background: #16a34a;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-size: 14px;
        }

        .table-box {
            overflow-x: auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        th {
            background: #eaf0ff;
            color: #1e40af;
        }

        tr:hover {
            background: #f8fafc;
        }

        .edit-button, .delete-button {
            display: inline-block;
            padding: 7px 10px;
            margin: 2px;
            border-radius: 5px;
            color: white;
            text-decoration: none;
            font-size: 12px;
        }

        .edit-button {
            background: #2563eb;
        }

        .delete-button {
            background: #dc2626;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 900px) {
            .admin-container {
                flex-direction: column;
            }

            .main-content {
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
            <h2>Quản lý loại sự kiện</h2>

            <div class="admin-info">
                Xin chào,
                <strong>
                    <?= htmlspecialchars(
                        $_SESSION["full_name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>
            </div>
        </header>

        <section>

            <div class="heading">
                <div>
                    <h1>Danh sách loại sự kiện</h1>
                    <p>Quản lý các loại sự kiện trong hệ thống.</p>
                </div>

                <a href="add_event_type.php" class="btn-add">
                    + Thêm loại sự kiện
                </a>
            </div>

            <div class="table-box">

                <table>
                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>Tên loại sự kiện</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($event_types) > 0): ?>

                        <?php $stt = 1; ?>

                        <?php foreach ($event_types as $type): ?>
                            <tr>
                                <td>
                                    <?= $stt++ ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        $type["type_name"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </td>

                                <td>
                                    <a
                                        class="edit-button"
                                        href="edit_event_type.php?id=<?= (int)$type["event_type_id"] ?>"
                                    >
                                        Chỉnh sửa
                                    </a>

                                    <a
                                        class="delete-button"
                                        href="delete_event_type.php?id=<?= (int)$type["event_type_id"] ?>"
                                        onclick="return confirm('Bạn có chắc chắn muốn xóa loại sự kiện này không?');"
                                    >
                                        Xóa
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="3" class="empty">
                                Chưa có loại sự kiện nào.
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
