<?php
require_once "../config/database.php";
require_once "../includes/jdf.php";

$batch_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($batch_id <= 0) {
    die("شناسه بچ معتبر نیست");
}

// دریافت اطلاعات بچ
$stmt = $pdo->prepare("
    SELECT 
        batches.*,
        parts.name AS part_name,
        operations.name AS operation_name,
        operations.id AS operation_id,
        operations.part_id,
        operations.step_order
    FROM batches
    JOIN parts ON batches.part_id = parts.id
    JOIN operations ON batches.current_operation_id = operations.id
    WHERE batches.id = ?
");
$stmt->execute([$batch_id]);
$batch = $stmt->fetch();

if (!$batch) {
    die("بچ مورد نظر یافت نشد");
}

// بررسی اینکه بچ قبلاً تمام نشده باشد
if ($batch['status'] == 'completed' || $batch['status'] == 'finished') {
    die("این بچ قبلاً تمام شده است");
}

// دریافت موجودی مرحله قبلی
$prev_quantity = 0;
$prev_operation_name = '';
$prev_stmt = $pdo->prepare("
    SELECT 
        operations.id,
        operations.name,
        COALESCE(inventory_stage.quantity, 0) AS quantity
    FROM operations
    LEFT JOIN inventory_stage 
        ON operations.id = inventory_stage.operation_id 
        AND operations.part_id = inventory_stage.part_id
    WHERE operations.part_id = ? AND operations.step_order < ?
    ORDER BY operations.step_order DESC 
    LIMIT 1
");
$prev_stmt->execute([$batch['part_id'], $batch['step_order']]);
$prev_op = $prev_stmt->fetch();

if ($prev_op) {
    $prev_quantity = $prev_op['quantity'];
    $prev_operation_name = $prev_op['name'];
}
?>

<!DOCTYPE html>
<html dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>اتمام بچ</title>
    <style>
        body {
            background: #102018;
            color: white;
            font-family: tahoma;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }
        .finish-container {
            background: #1b2420;
            padding: 40px;
            border-radius: 16px;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 10px 40px rgba(0,0,0,0.5);
        }
        h2 {
            margin-top: 0;
            color: #fca5a5;
        }
        .info-box {
            background: #101513;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
        }
        .info-box p {
            margin: 8px 0;
            display: flex;
            justify-content: space-between;
        }
        .info-box strong {
            color: #d1fae5;
        }
        .prev-alert {
            background: #7f1d1d;
            padding: 15px;
            border-radius: 10px;
            margin: 15px 0;
            border-right: 4px solid #f87171;
        }
        .prev-alert strong {
            color: #fca5a5;
        }
        label {
            display: block;
            margin: 15px 0 8px;
            font-weight: bold;
        }
        input[type="number"] {
            width: 100%;
            padding: 12px;
            border-radius: 8px;
            border: 1px solid #26342d;
            background: #101513;
            color: white;
            font-size: 18px;
            box-sizing: border-box;
        }
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        .btn-finish {
            flex: 1;
            background: #dc2626;
            color: white;
            padding: 14px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }
        .btn-finish:hover {
            background: #b91c1c;
        }
        .btn-cancel {
            flex: 1;
            background: #374151;
            color: white;
            padding: 14px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            text-align: center;
            text-decoration: none;
        }
        .btn-cancel:hover {
            background: #4b5563;
        }
        .hint {
            color: #9ca3af;
            font-size: 13px;
            margin-top: 10px;
        }
        .error-box {
            background: #7f1d1d;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #fca5a5;
            border-right: 4px solid #dc2626;
        }
        .capacity-edit {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-top: 10px;
        }
        .capacity-edit input {
            flex: 1;
        }
        .capacity-edit small {
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="finish-container">
        <h2>✅ اتمام بچ</h2>
        
        <?php if (isset($_GET['error'])): ?>
            <div class="error-box">
                ❌ <?= htmlspecialchars(urldecode($_GET['error'])) ?>
            </div>
        <?php endif; ?>
        
        <div class="info-box">
            <p>
                <span>🆔 شماره بچ</span>
                <strong>#<?= $batch['id'] ?></strong>
            </p>
            <p>
                <span>🔩 قطعه</span>
                <strong><?= htmlspecialchars($batch['part_name']) ?></strong>
            </p>
            <p>
                <span>⚙ مرحله</span>
                <strong><?= htmlspecialchars($batch['operation_name']) ?></strong>
            </p>
            <p>
                <span>📦 تعداد اولیه</span>
                <strong><?= number_format($batch['input_quantity']) ?> عدد</strong>
            </p>
            <p>
                <span>⚡ ظرفیت تولید</span>
                <strong><?= number_format($batch['quantity_per_hour']) ?> عدد/ساعت</strong>
            </p>
            <p>
                <span>📅 تاریخ شروع</span>
                <strong><?= jdate("Y/m/d H:i", strtotime($batch['created_at'])) ?></strong>
            </p>
        </div>
        
        <!-- هشدار موجودی مرحله قبل -->
        <?php if ($prev_op && $prev_quantity > 0): ?>
            <div class="prev-alert">
                ⚠️ موجودی مرحله قبل (<?= htmlspecialchars($prev_operation_name) ?>): 
                <strong><?= number_format($prev_quantity) ?> عدد</strong>
                <br>
                <span style="font-size:13px;color:#9ca3af;">
                    با اتمام این بچ، موجودی مرحله قبل صفر می‌شود
                </span>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="finish_batch.php?id=<?= $batch_id ?>">
            <label for="finished_quantity">تعداد تولید شده (عدد):</label>
            <input 
                type="number" 
                id="finished_quantity" 
                name="finished_quantity" 
                value="<?= $batch['input_quantity'] ?>"
                min="1"
                required
            >
            
            <div class="capacity-edit">
                <label style="margin:0;">ظرفیت تولید (عدد/ساعت):</label>
                <input 
                    type="number" 
                    name="quantity_per_hour" 
                    value="<?= $batch['quantity_per_hour'] ?>"
                    min="1"
                    style="width:120px;"
                >
                <small>(قابل ویرایش)</small>
            </div>
            
            <p class="hint">💡 اگر تعداد تولید شده با تعداد اولیه متفاوت است، عدد دقیق را وارد کنید</p>
            
            <div class="button-group">
                <a href="../index.php?page=batch" class="btn-cancel">🔙 بازگشت</a>
                <button type="submit" class="btn-finish">✅ پایان بچ</button>
            </div>
        </form>
    </div>
</body>
</html>