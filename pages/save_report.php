<?php
require_once "../config/database.php";

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    
    // ✅ متن گزارش اختیاری است — اگر خالی باشد، رشته خالی ذخیره می‌شود
    $report_text = trim($_POST['report_text'] ?? '');
    
    // ===== ۱. ساخت آرایه فعالیت بچ‌ها =====
    $activities = [];
    if (isset($_POST['batch_checked']) && is_array($_POST['batch_checked'])) {
        foreach ($_POST['batch_checked'] as $batch_id) {
            if (isset($_POST['batch_hours'][$batch_id]) && !empty($_POST['batch_hours'][$batch_id])) {
                $stmt = $pdo->prepare("
                    SELECT 
                        parts.name AS part_name,
                        operations.name AS operation_name
                    FROM batches 
                    JOIN parts ON batches.part_id = parts.id 
                    JOIN operations ON batches.current_operation_id = operations.id
                    WHERE batches.id = ?
                ");
                $stmt->execute([$batch_id]);
                $data = $stmt->fetch();
                
                if ($data) {
                    $activities[] = [
                        'batch_id'  => $batch_id,
                        'part'      => $data['part_name'],
                        'operation' => $data['operation_name'],
                        'hours'     => $_POST['batch_hours'][$batch_id]
                    ];
                }
            }
        }
    }
    
    $activities_json = json_encode($activities, JSON_UNESCAPED_UNICODE);
    
    // ===== ۲. ذخیره گزارش اصلی =====
    $stmt = $pdo->prepare("
        INSERT INTO daily_reports (report_text, batch_activities, created_at) 
        VALUES (?, ?, NOW())
    ");
    $stmt->execute([$report_text, $activities_json]);
    $report_id = $pdo->lastInsertId();
    
    // ===== ۳. ذخیره حضور کارکنان =====
    if (isset($_POST['attendance']) && is_array($_POST['attendance'])) {
        foreach ($_POST['attendance'] as $employee_id => $data) {
            if (isset($data['present']) && $data['present'] == 1) {
                $attendance_type = isset($data['type']) ? $data['type'] : 'full_time';
                $hours_absent    = isset($data['hours']) ? (float)$data['hours'] : 0;
                
                $stmt = $pdo->prepare("
                    INSERT INTO daily_attendance (report_id, employee_id, attendance_type, hours_absent) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$report_id, $employee_id, $attendance_type, $hours_absent]);
            }
        }
    }
    
    // ===== ۴. ذخیره مونتاژ (تعداد + ساعت) + جوش لیزر + پروانه-پولیش-حک-بسته‌بندی =====
    // ✅ هر فیلد چک‌باکس مستقل خودش را دارد
    // مونتاژ: assembly_done → assembly_count و assembly_hours_done → assembly_hours
    
    $assembly_count   = 0;
    $assembly_hours   = 0;
    $laser_weld_hours = null;
    $engraving_hours  = null;
    $has_data         = false;
    
    // مونتاژ — تعداد
    if (isset($_POST['assembly_done']) && $_POST['assembly_done'] == 1) {
        $assembly_count = isset($_POST['assembly_count']) ? (int)$_POST['assembly_count'] : 0;
        if ($assembly_count < 0) $assembly_count = 0;
        if ($assembly_count > 0) $has_data = true;
    }
    
    // مونتاژ — ساعت (چک‌باکس مستقل)
    if (isset($_POST['assembly_hours_done']) && $_POST['assembly_hours_done'] == 1) {
        $assembly_hours = isset($_POST['assembly_hours']) ? (float)$_POST['assembly_hours'] : 0;
        if ($assembly_hours < 0) $assembly_hours = 0;
        if ($assembly_hours > 0) $has_data = true;
    }
    
    // جوش لیزر
    if (isset($_POST['laser_weld_done']) && $_POST['laser_weld_done'] == 1) {
        $val = isset($_POST['laser_weld_hours']) ? trim($_POST['laser_weld_hours']) : '';
        if ($val !== '' && floatval($val) > 0) {
            $laser_weld_hours = $val;
            $has_data = true;
        }
    }
    
    // پروانه-پولیش-حک-بسته‌بندی (ستون دیتابیس همچنان engraving_hours است)
    if (isset($_POST['engraving_done']) && $_POST['engraving_done'] == 1) {
        $val = isset($_POST['engraving_hours']) ? trim($_POST['engraving_hours']) : '';
        if ($val !== '' && floatval($val) > 0) {
            $engraving_hours = $val;
            $has_data = true;
        }
    }
    
    if ($has_data) {
        $stmt = $pdo->prepare("
            INSERT INTO daily_assembly 
                (report_id, assembly_count, assembly_hours, laser_weld_hours, engraving_hours) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $report_id,
            $assembly_count,
            $assembly_hours,
            $laser_weld_hours,
            $engraving_hours
        ]);
    }
    
    // ===== ۵. ذخیره هزینه‌ها =====
    if (isset($_POST['expenses']) && is_array($_POST['expenses'])) {
        foreach ($_POST['expenses'] as $expense) {
            if (isset($expense['title']) && !empty(trim($expense['title'])) && 
                isset($expense['amount']) && floatval($expense['amount']) > 0) {
                
                $title         = trim($expense['title']);
                $amount        = floatval($expense['amount']);
                $category      = isset($expense['category']) ? $expense['category'] : 'other';
                $receipt_image = isset($expense['receipt']) && !empty($expense['receipt']) ? $expense['receipt'] : null;
                
                $stmt = $pdo->prepare("
                    INSERT INTO daily_expenses (report_id, title, amount, category, receipt_image) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$report_id, $title, $amount, $category, $receipt_image]);
            }
        }
    }
    
    header("Location: ../index.php?page=reports&success=1");
} else {
    header("Location: ../index.php?page=reports&error=1");
}
exit;
?>