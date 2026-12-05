<?php
require_once __DIR__ . "/../config/database.php";

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 0;
    $price_per_unit = isset($_POST['price_per_unit']) ? floatval($_POST['price_per_unit']) : 0;
    $returned = isset($_POST['returned']) ? (int)$_POST['returned'] : 0;
    $sale_date = isset($_POST['sale_date']) ? $_POST['sale_date'] : date('Y-m-d');
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    $warranty_serial = isset($_POST['warranty_serial']) ? trim($_POST['warranty_serial']) : '';

    // اعتبارسنجی
    if ($quantity <= 0) {
        header("Location: ../index.php?page=sales&error=1&msg=" . urlencode("تعداد فروش باید بیشتر از صفر باشد"));
        exit;
    }
    if ($returned > $quantity) {
        header("Location: ../index.php?page=sales&error=1&msg=" . urlencode("تعداد برگشتی نمی‌تواند از تعداد فروش بیشتر باشد"));
        exit;
    }

    try {
        $pdo->beginTransaction();

        // بررسی موجودی کافی
        $final_parts = $pdo->query("SELECT id, name, quantity FROM final_parts")->fetchAll();
        foreach ($final_parts as $part) {
            if ($part['quantity'] < $quantity) {
                throw new Exception("موجودی قطعه '{$part['name']}' برای این تعداد فروش کافی نیست (موجودی: {$part['quantity']})");
            }
        }

        // ===== ثبت فروش (رکورد جدید) =====
        $stmt = $pdo->prepare("
            INSERT INTO sales (quantity, price_per_unit, returned, sale_date, description, warranty_serial, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$quantity, $price_per_unit, $returned, $sale_date, $description, $warranty_serial]);
        $sale_id = $pdo->lastInsertId();

        // کاهش موجودی
        foreach ($final_parts as $part) {
            $new_quantity = $part['quantity'] - $quantity;
            $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$new_quantity, $part['id']]);
            $stmt = $pdo->prepare("INSERT INTO final_part_logs (final_part_id, sale_id, quantity_change, remaining_quantity) VALUES (?, ?, ?, ?)");
            $stmt->execute([$part['id'], $sale_id, -$quantity, $new_quantity]);
        }

        // برگشتی
        if ($returned > 0) {
            $return_parts = ['هسته', 'واشر لاستیکی', 'واشر سرامیکی'];
            $stmt = $pdo->prepare("SELECT id, name, quantity FROM final_parts WHERE name IN ('هسته', 'واشر لاستیکی', 'واشر سرامیکی')");
            $stmt->execute();
            $return_parts_data = $stmt->fetchAll();

            foreach ($return_parts_data as $part) {
                $new_quantity = $part['quantity'] + $returned;
                $stmt = $pdo->prepare("UPDATE final_parts SET quantity = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$new_quantity, $part['id']]);
                $stmt = $pdo->prepare("INSERT INTO final_part_logs (final_part_id, sale_id, quantity_change, remaining_quantity) VALUES (?, ?, ?, ?)");
                $stmt->execute([$part['id'], $sale_id, $returned, $new_quantity]);
            }
        }

        $pdo->commit();
        header("Location: ../index.php?page=sales&success=1");
    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: ../index.php?page=sales&error=1&msg=" . urlencode($e->getMessage()));
    }
} else {
    header("Location: ../index.php?page=sales");
}
exit;