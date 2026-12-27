<?php
require_once "config/auth.php";
requireRole(["Admin"]);

// Kiểm tra ID loại sự kiện
if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    header("Location: event_types.php");
    exit();
}

$id = (int) $_GET["id"];

// Kiểm tra loại sự kiện có tồn tại không
$stmt = $conn->prepare(
    "SELECT * FROM event_types WHERE event_type_id = ?"
);
$stmt->execute([$id]);

$type = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$type) {
    header("Location: event_types.php");
    exit();
}

// Kiểm tra loại sự kiện có đang được sử dụng không
$stmt = $conn->prepare(
    "SELECT COUNT(*) FROM events WHERE event_type_id = ?"
);
$stmt->execute([$id]);

$event_count = (int) $stmt->fetchColumn();

if ($event_count > 0) {
    echo "<script>
        alert('Không thể xóa loại sự kiện này vì đang được sử dụng!');
        window.location.href = 'event_types.php';
    </script>";
    exit();
}

// Xóa loại sự kiện
$stmt = $conn->prepare(
    "DELETE FROM event_types WHERE event_type_id = ?"
);
$stmt->execute([$id]);

header("Location: event_types.php");
exit();
?>
