<?php
require_once __DIR__ . "/../config/auth.php";

requireLogin();

$current_page = basename($_SERVER["PHP_SELF"]);

$isAdmin = hasRole("Admin");
$isStaff = hasRole("Staff");

// Menu dành cho Admin
$admin_menu = [
    ["file" => "dashboard.php", "icon" => "🏠", "label" => "Trang chủ"],
    ["file" => "events.php", "icon" => "▦", "label" => "Quản lý sự kiện"],
    ["file" => "event_types.php", "icon" => "📁", "label" => "Loại sự kiện"],
    ["file" => "participants.php", "icon" => "👥", "label" => "Người tham gia"],
    ["file" => "registrations.php", "icon" => "📝", "label" => "Đăng ký tham gia"],
    ["file" => "add_qr_code.php", "icon" => "＋", "label" => "Tạo mã QR"],
    ["file" => "qr_codes.php", "icon" => "▣", "label" => "Quản lý mã QR"],
    ["file" => "scan_qr.php", "icon" => "▧", "label" => "Quét mã QR"],
    ["file" => "manual_checkin.php", "icon" => "✍️", "label" => "Điểm danh thủ công"],
    ["file" => "attendances.php", "icon" => "📋", "label" => "Quản lý điểm danh"],
    ["file" => "users.php", "icon" => "👤", "label" => "Quản lý tài khoản"]
];

// Menu dành cho Staff
$staff_menu = [
    ["file" => "dashboard.php", "icon" => "🏠", "label" => "Dashboard"],
    ["file" => "scan_qr.php", "icon" => "▧", "label" => "Quét mã QR"],
    ["file" => "manual_checkin.php", "icon" => "✍️", "label" => "Điểm danh thủ công"],
    ["file" => "attendances.php", "icon" => "📋", "label" => "Quản lý điểm danh"]
];

// Xác định menu theo quyền
$menu_items = [];

if ($isAdmin) {
    $menu_items = $admin_menu;
} elseif ($isStaff) {
    $menu_items = $staff_menu;
}
?>

<aside class="sidebar">

    <!-- Logo -->
    <div class="sidebar-logo">

        <div class="logo-icon">QR</div>

        <h2>QUẢN LÝ SỰ KIỆN</h2>

    </div>

    <!-- Menu chính -->
    <nav class="sidebar-menu">

        <?php foreach ($menu_items as $item): ?>

            <a
                href="<?= htmlspecialchars($item["file"], ENT_QUOTES, "UTF-8") ?>"
                class="<?= ($current_page === $item["file"]) ? "active" : "" ?>"
            >

                <span class="menu-icon">
                    <?= htmlspecialchars($item["icon"], ENT_QUOTES, "UTF-8") ?>
                </span>

                <span class="menu-label">
                    <?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?>
                </span>

            </a>

        <?php endforeach; ?>

    </nav>

    <!-- Đăng xuất -->
    <div class="sidebar-bottom">

        <a href="logout.php">

            <span class="menu-icon">🚪</span>

            <span>Đăng xuất</span>

        </a>

    </div>

</aside>
