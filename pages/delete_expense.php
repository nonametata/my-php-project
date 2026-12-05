<?php
require_once __DIR__ . "/../config/database.php";

$input = json_decode(file_get_contents('php://input'), true);
$id = isset($input['id']) ? (int)$input['id'] : 0;

if ($id > 0) {
    // حذف فایل رسید
    $stmt = $pdo->prepare("SELECT receipt_image FROM daily_expenses WHERE id = ?");
    $stmt->execute([$id]);
    $expense = $stmt->fetch();
    if ($expense && $expense['receipt_image']) {
        $file_path = __DIR__ . "/../" . $expense['receipt_image'];
        if (file_exists($file_path)) unlink($file_path);
    }

    $stmt = $pdo->prepare("DELETE FROM daily_expenses WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
exit;
?>