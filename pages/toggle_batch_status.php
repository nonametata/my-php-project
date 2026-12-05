<?php
require_once "../config/database.php";

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$action = isset($_GET['action']) ? $_GET['action'] : '';
$reason = isset($_GET['reason']) ? trim($_GET['reason']) : '';

if ($id <= 0) {
    header("Location: ../index.php?page=batch&error=1&msg=" . urlencode("شناسه نامعتبر"));
    exit;
}

try {
    $pdo->beginTransaction();

    if ($action === 'stop') {
        // تغییر وضعیت بچ به متوقف
        $stmt = $pdo->prepare("UPDATE batches SET status = 'stopped' WHERE id = ?");
        $stmt->execute([$id]);
        
        // ثبت رکورد در جدول توقف‌ها
        $stmt = $pdo->prepare("INSERT INTO batch_stops (batch_id, reason, stop_time, created_at) VALUES (?, ?, NOW(), NOW())");
        $stmt->execute([$id, $reason ?: 'بدون دلیل مشخص']);
        
        $msg = "بچ با موفقیت متوقف شد و از گزارش روزانه خارج شد";
        
    } elseif ($action === 'resume') {
        // تغییر وضعیت بچ به فعال
        $stmt = $pdo->prepare("UPDATE batches SET status = 'active', resumed_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
        
        // بستن آخرین رکورد توقف (ثبت زمان شروع مجدد)
        $stmt = $pdo->prepare("UPDATE batch_stops SET resume_time = NOW() WHERE batch_id = ? AND resume_time IS NULL ORDER BY id DESC LIMIT 1");
        $stmt->execute([$id]);
        
        $msg = "بچ با موفقیت به چرخه تولید برگشت";
    }

    $pdo->commit();
    header("Location: ../index.php?page=batch&success=1&msg=" . urlencode($msg));
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    header("Location: ../index.php?page=batch&error=1&msg=" . urlencode("خطا: " . $e->getMessage()));
    exit;
}
?>