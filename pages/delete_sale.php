<?php
require_once __DIR__ . "/../config/database.php";

$input = json_decode(file_get_contents('php://input'), true);
$sale_id = isset($input['id']) ? (int)$input['id'] : 0;

if ($sale_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه نامعتبر']);
    exit;
}

try {
    $pdo->beginTransaction();

    // ۱. دریافت تعداد فروش برای بازگرداندن موجودی
    $stmt = $pdo->prepare("SELECT quantity FROM sales WHERE id = ?");
    $stmt->execute([$sale_id]);
    $sale = $stmt->fetch();
    if (!$sale) {
        echo json_encode(['success' => false, 'message' => 'فروش یافت نشد']);
        exit;
    }
    $quantity = $sale['quantity'];

    // ۲. بازگرداندن موجودی قطعات نهایی
    $final_parts = $pdo->query("SELECT id, quantity FROM final_parts")->fetchAll();
    foreach ($final_parts as $part) {
        $new_quantity = $part['quantity'] + $quantity;
        $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$new_quantity, $part['id']]);

        // ثبت لاگ بازگشت
        $stmt = $pdo->prepare("INSERT INTO final_part_logs (final_part_id, sale_id, quantity_change, remaining_quantity) VALUES (?, ?, ?, ?)");
        $stmt->execute([$part['id'], $sale_id, $quantity, $new_quantity]);
    }

    // ۳. حذف لاگ‌های مربوط به این فروش (برای رعایت کلید خارجی)
    $stmt = $pdo->prepare("DELETE FROM final_part_logs WHERE sale_id = ?");
    $stmt->execute([$sale_id]);

    // ۴. حذف فروش
    $stmt = $pdo->prepare("DELETE FROM sales WHERE id = ?");
    $stmt->execute([$sale_id]);

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit;