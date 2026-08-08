<?php
require_once "../config/database.php";

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header("Location: ../index.php?page=batch&error=" . urlencode("شناسه بچ معتبر نیست"));
    exit;
}

// دریافت اطلاعات بچ
$stmt = $pdo->prepare("
    SELECT
        batches.*,
        operations.id AS operation_id,
        operations.part_id,
        operations.step_order
    FROM batches
    JOIN operations ON batches.current_operation_id = operations.id
    WHERE batches.id = ?
");
$stmt->execute([$id]);
$batch = $stmt->fetch();

if (!$batch) {
    header("Location: ../index.php?page=batch&error=" . urlencode("بچ مورد نظر یافت نشد"));
    exit;
}

if ($batch['status'] == 'completed' || $batch['status'] == 'finished') {
    header("Location: ../index.php?page=batch&error=" . urlencode("این بچ قبلاً تمام شده است"));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $finished = isset($_POST['finished_quantity']) ? (int)$_POST['finished_quantity'] : 0;
    $quantity_per_hour = isset($_POST['quantity_per_hour']) ? (int)$_POST['quantity_per_hour'] : $batch['quantity_per_hour'];
    
    if ($finished <= 0) {
        header("Location: finish_batch_form.php?id=" . $id . "&error=" . urlencode("تعداد تولید شده باید بیشتر از صفر باشد"));
        exit;
    }
    
    if ($quantity_per_hour <= 0) {
        $quantity_per_hour = $batch['quantity_per_hour'];
    }
    
    try {
        $pdo->beginTransaction();
        
        // 1. به‌روزرسانی بچ
        $update_batch = $pdo->prepare("
            UPDATE batches
            SET 
                finished_quantity = ?,
                quantity_per_hour = ?,
                finished_at = NOW(),
                status = 'completed'
            WHERE id = ?
        ");
        $update_batch->execute([$finished, $quantity_per_hour, $id]);
        
        // 2. اضافه کردن به موجودی مرحله فعلی
        $check_current = $pdo->prepare("
            SELECT id, quantity 
            FROM inventory_stage 
            WHERE operation_id = ? AND part_id = ?
        ");
        $check_current->execute([$batch['operation_id'], $batch['part_id']]);
        $current_inv = $check_current->fetch();
        
        if ($current_inv) {
            $new_current_quantity = $current_inv['quantity'] + $finished;
            $update_current = $pdo->prepare("
                UPDATE inventory_stage 
                SET quantity = ? 
                WHERE operation_id = ? AND part_id = ?
            ");
            $update_current->execute([$new_current_quantity, $batch['operation_id'], $batch['part_id']]);
        } else {
            $insert_current = $pdo->prepare("
                INSERT INTO inventory_stage (part_id, operation_id, quantity) 
                VALUES (?, ?, ?)
            ");
            $insert_current->execute([$batch['part_id'], $batch['operation_id'], $finished]);
        }
        
        // 3. صفر کردن موجودی مرحله قبل
        $prev_operation = $pdo->prepare("
            SELECT id 
            FROM operations 
            WHERE part_id = ? AND step_order < ?
            ORDER BY step_order DESC 
            LIMIT 1
        ");
        $prev_operation->execute([$batch['part_id'], $batch['step_order']]);
        $prev_op = $prev_operation->fetch();
        
        if ($prev_op) {
            $update_prev = $pdo->prepare("
                UPDATE inventory_stage 
                SET quantity = 0 
                WHERE operation_id = ? AND part_id = ?
            ");
            $update_prev->execute([$prev_op['id'], $batch['part_id']]);
        }
        
        $pdo->commit();
        
        header("Location: ../index.php?page=batch&success=1&msg=" . urlencode("بچ با موفقیت به اتمام رسید"));
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: finish_batch_form.php?id=" . $id . "&error=" . urlencode("خطا: " . $e->getMessage()));
        exit;
    }
} else {
    header("Location: finish_batch_form.php?id=" . $id);
    exit;
}
?>