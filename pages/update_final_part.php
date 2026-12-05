<?php
require_once __DIR__ . "/../config/database.php";

$input = json_decode(file_get_contents('php://input'), true);
$id = isset($input['id']) ? (int)$input['id'] : 0;
$quantity = isset($input['quantity']) ? (int)$input['quantity'] : 0;
$min_stock = isset($input['min_stock']) ? (int)$input['min_stock'] : 0;

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه نامعتبر']);
    exit;
}

try {
    $pdo->beginTransaction();

    // به‌روزرسانی final_parts
    $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, min_stock = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$quantity, $min_stock, $id]);

    // اگر قطعه از نوع تولیدی است، inventory_stage را هم به‌روز کن
    $part = $pdo->prepare("SELECT name FROM final_parts WHERE id = ?");
    $part->execute([$id]);
    $part_name = $part->fetchColumn();

    $production_parts = ['لیوانی', 'نعلبکی بزرگ', 'نعلبکی کوچک', 'هسته'];
    if (in_array($part_name, $production_parts)) {
        // پیدا کردن مرحله آخر آن قطعه
        $stmt = $pdo->prepare("
            SELECT op.id 
            FROM operations op
            JOIN parts p ON op.part_id = p.id
            WHERE p.name = ?
            ORDER BY op.step_order DESC
            LIMIT 1
        ");
        $stmt->execute([$part_name]);
        $op_id = $stmt->fetchColumn();

        if ($op_id) {
            // به‌روزرسانی inventory_stage
            $stmt = $pdo->prepare("
                UPDATE inventory_stage 
                SET quantity = ? 
                WHERE operation_id = ?
            ");
            $stmt->execute([$quantity, $op_id]);
        }
    }

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit;