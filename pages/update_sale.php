<?php
require_once __DIR__ . "/../config/database.php";

$input = json_decode(file_get_contents('php://input'), true);
$sale_id = isset($input['id']) ? (int)$input['id'] : 0;
$quantity = isset($input['quantity']) ? (int)$input['quantity'] : 0;
$price_per_unit = isset($input['price_per_unit']) ? floatval($input['price_per_unit']) : 0;
$returned = isset($input['returned']) ? (int)$input['returned'] : 0;
$warranty_serial = isset($input['warranty_serial']) ? trim($input['warranty_serial']) : '';

if ($sale_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه فروش نامعتبر']);
    exit;
}
if ($quantity <= 0) {
    echo json_encode(['success' => false, 'message' => 'تعداد باید بیشتر از صفر باشد']);
    exit;
}
if ($returned > $quantity) {
    echo json_encode(['success' => false, 'message' => 'تعداد برگشتی نمی‌تواند از تعداد فروش بیشتر باشد']);
    exit;
}

try {
    $pdo->beginTransaction();

    // دریافت اطلاعات قدیمی فروش
    $stmt = $pdo->prepare("SELECT quantity, returned FROM sales WHERE id = ?");
    $stmt->execute([$sale_id]);
    $old_sale = $stmt->fetch();
    if (!$old_sale) {
        echo json_encode(['success' => false, 'message' => 'فروش یافت نشد']);
        exit;
    }

    $old_quantity = $old_sale['quantity'];
    $old_returned = $old_sale['returned'];
    $diff_qty = $quantity - $old_quantity;
    $diff_returned = $returned - $old_returned;

    // ۱. به‌روزرسانی فروش
    $stmt = $pdo->prepare("
        UPDATE sales 
        SET quantity = ?, price_per_unit = ?, returned = ?, warranty_serial = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$quantity, $price_per_unit, $returned, $warranty_serial, $sale_id]);

    // ۲. اصلاح موجودی بر اساس تغییرات
    $final_parts = $pdo->query("SELECT id, name, quantity FROM final_parts")->fetchAll();

    if ($diff_qty != 0) {
        foreach ($final_parts as $part) {
            $new_quantity = $part['quantity'] - $diff_qty;
            if ($new_quantity < 0) $new_quantity = 0;
            $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$new_quantity, $part['id']]);
            $stmt = $pdo->prepare("INSERT INTO final_part_logs (final_part_id, sale_id, quantity_change, remaining_quantity) VALUES (?, ?, ?, ?)");
            $stmt->execute([$part['id'], $sale_id, -$diff_qty, $new_quantity]);
        }
    }

    // ۳. اصلاح برگشتی (فقط سه قطعه خاص)
    if ($diff_returned != 0) {
        $return_parts = ['هسته', 'واشر لاستیکی', 'واشر سرامیکی'];
        $stmt = $pdo->prepare("SELECT id, name, quantity FROM final_parts WHERE name IN ('هسته', 'واشر لاستیکی', 'واشر سرامیکی')");
        $stmt->execute();
        $return_parts_data = $stmt->fetchAll();

        foreach ($return_parts_data as $part) {
            $new_quantity = $part['quantity'] + $diff_returned;
            if ($new_quantity < 0) $new_quantity = 0;
            $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$new_quantity, $part['id']]);
            $stmt = $pdo->prepare("INSERT INTO final_part_logs (final_part_id, sale_id, quantity_change, remaining_quantity) VALUES (?, ?, ?, ?)");
            $stmt->execute([$part['id'], $sale_id, $diff_returned, $new_quantity]);
        }
    }

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit;