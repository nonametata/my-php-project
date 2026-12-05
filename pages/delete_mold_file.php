<?php
require_once "../config/database.php";

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    die("شناسه فایل معتبر نیست");
}

// دریافت اطلاعات فایل
$stmt = $pdo->prepare("
    SELECT image_path, operation_id FROM mold_images WHERE id = ?
");
$stmt->execute([$id]);
$file = $stmt->fetch();

if (!$file) {
    die("فایل یافت نشد");
}

// حذف فایل از سرور
$file_path = "../" . $file['image_path'];
if (file_exists($file_path)) {
    unlink($file_path);
}

// حذف از دیتابیس
$stmt = $pdo->prepare("DELETE FROM mold_images WHERE id = ?");
$stmt->execute([$id]);

// بازگشت به صفحه قبلی
header("Location: mold_detail.php?operation_id=" . $file['operation_id'] . "&deleted=1");
exit;
?>