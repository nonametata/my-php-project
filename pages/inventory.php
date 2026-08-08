<?php
require_once "config/database.php";
require_once "includes/jdf.php";

// دریافت قطعات
$parts = $pdo->query("
    SELECT *
    FROM parts
    ORDER BY id
")->fetchAll();

// دریافت موجودی برای هر قطعه و مرحله
$inventory_data = [];
$total_by_part = [];
$progress_data = [];
$bottlenecks = [];

foreach ($parts as $part) {
    $stmt = $pdo->prepare("
        SELECT 
            operations.id AS operation_id,
            operations.name AS operation_name,
            operations.step_order,
            COALESCE(inventory_stage.quantity, 0) AS quantity
        FROM operations
        LEFT JOIN inventory_stage 
            ON operations.id = inventory_stage.operation_id 
            AND operations.part_id = inventory_stage.part_id
        WHERE operations.part_id = ?
        ORDER BY operations.step_order ASC
    ");
    $stmt->execute([$part['id']]);
    $inventory_data[$part['id']] = $stmt->fetchAll();
    
    // محاسبه مجموع
    $total = 0;
    $max_qty = 0;
    $bottleneck_step = '';
    $steps_with_stock = 0;
    $total_steps = count($inventory_data[$part['id']]);
    
    foreach ($inventory_data[$part['id']] as $op) {
        $total += $op['quantity'];
        if ($op['quantity'] > $max_qty) {
            $max_qty = $op['quantity'];
            $bottleneck_step = $op['operation_name'];
        }
        if ($op['quantity'] > 0) {
            $steps_with_stock++;
        }
    }
    
    $total_by_part[$part['id']] = $total;
    $bottlenecks[$part['id']] = [
        'name' => $bottleneck_step,
        'quantity' => $max_qty
    ];
    
    $progress_data[$part['id']] = [
        'percent' => ($total_steps > 0) ? round(($steps_with_stock / $total_steps) * 100) : 0,
        'steps_with_stock' => $steps_with_stock,
        'total_steps' => $total_steps
    ];
}

// آماده مونتاژ (آخرین مرحله هر قطعه)
$ready = [];
foreach ($parts as $part) {
    $last = $pdo->prepare("
        SELECT 
            operations.name,
            COALESCE(inventory_stage.quantity, 0) AS quantity
        FROM operations
        LEFT JOIN inventory_stage 
            ON operations.id = inventory_stage.operation_id 
            AND operations.part_id = inventory_stage.part_id
        WHERE operations.part_id = ?
        ORDER BY operations.step_order DESC
        LIMIT 1
    ");
    $last->execute([$part['id']]);
    $ready[$part['id']] = $last->fetch();
}
?>

<style>
/* استایل‌های جدید برای موجودی */
.inventory-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 30px;
}

.summary-card {
    background: #1b2420;
    padding: 20px;
    border-radius: 12px;
    text-align: center;
    border: 1px solid rgba(255,255,255,0.05);
}

.summary-card .number {
    font-size: 32px;
    font-weight: bold;
    color: #34d399;
    margin: 10px 0;
}

.summary-card .label {
    color: #9ca3af;
    font-size: 13px;
}

.summary-card .icon {
    font-size: 28px;
}

.progress-bar-container {
    width: 100%;
    height: 8px;
    background: #101513;
    border-radius: 4px;
    margin-top: 10px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #22c55e, #34d399);
    border-radius: 4px;
    transition: width 0.5s ease;
}

.progress-text {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    color: #9ca3af;
    margin-top: 5px;
}

.bottleneck-warning {
    background: #7f1d1d;
    padding: 8px 12px;
    border-radius: 6px;
    font-size: 12px;
    color: #fca5a5;
    margin-top: 8px;
    display: inline-block;
}

.step-highlight {
    border-right: 4px solid #22c55e !important;
}

.step-warning {
    border-right: 4px solid #f59e0b !important;
}

.step-danger {
    border-right: 4px solid #dc2626 !important;
}

.part-flow-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.part-flow-header h2 {
    margin: 0;
}

.part-stats {
    display: flex;
    gap: 20px;
    font-size: 13px;
    color: #9ca3af;
}

.part-stats span {
    background: #101513;
    padding: 5px 12px;
    border-radius: 6px;
}

.part-stats .count {
    color: #34d399;
    font-weight: bold;
}

@media(max-width: 800px) {
    .inventory-summary {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .part-flow-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
    
    .part-stats {
        flex-wrap: wrap;
        gap: 10px;
    }
}

@media(max-width: 500px) {
    .inventory-summary {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="main">
    <div class="card inventory-page">
        <h1>📊 کنترل جریان تولید</h1>
        <p>وضعیت لحظه‌ای قطعات در مراحل تولید</p>
        
        <?php if (isset($_GET['success'])): ?>
            <div style="background:#064e3b;padding:15px;border-radius:8px;margin-bottom:20px;color:#34d399;border-right:4px solid #34d399;">
                ✅ <?= htmlspecialchars($_GET['msg'] ?? 'عملیات با موفقیت انجام شد') ?>
            </div>
        <?php endif; ?>
        
        <!-- خلاصه آماری -->
        <div class="inventory-summary">
            <div class="summary-card">
                <div class="icon">🏭</div>
                <div class="number"><?= count($parts) ?></div>
                <div class="label">قطعه در حال تولید</div>
            </div>
            <div class="summary-card">
                <div class="icon">📦</div>
                <div class="number"><?= number_format(array_sum($total_by_part)) ?></div>
                <div class="label">مجموع موجودی</div>
            </div>
            <div class="summary-card">
                <div class="icon">✅</div>
                <div class="number">
                    <?php 
                    $ready_count = 0;
                    foreach ($ready as $r) {
                        if ($r['quantity'] > 0) $ready_count++;
                    }
                    echo $ready_count;
                    ?>
                </div>
                <div class="label">قطعه آماده مونتاژ</div>
            </div>
            <div class="summary-card">
                <div class="icon">⚠️</div>
                <div class="number" style="color:#f59e0b;">
                    <?php 
                    $warning_count = 0;
                    foreach ($bottlenecks as $b) {
                        if ($b['quantity'] > 0) $warning_count++;
                    }
                    echo $warning_count;
                    ?>
                </div>
                <div class="label">گلوگاه تولید</div>
            </div>
        </div>
        
        <!-- آماده مونتاژ -->
        <h2>🔩 آماده مونتاژ</h2>
        <div class="ready-grid">
            <?php foreach ($parts as $part): ?>
                <div class="ready-card">
                    <h3><?= htmlspecialchars($part['name']); ?></h3>
                    <div class="ready-number">
                        <?= number_format($ready[$part['id']]['quantity'] ?? 0); ?>
                    </div>
                    <span>عدد آماده</span>
                    
                    <!-- نوار پیشرفت -->
                    <div class="progress-bar-container">
                        <div class="progress-fill" style="width: <?= $progress_data[$part['id']]['percent']; ?>%;"></div>
                    </div>
                    <div class="progress-text">
                        <span><?= $progress_data[$part['id']]['steps_with_stock']; ?>/<?= $progress_data[$part['id']]['total_steps']; ?> مرحله</span>
                        <span><?= $progress_data[$part['id']]['percent']; ?>%</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- جریان تولید -->
        <h2 class="flow-title">🏭 جریان تولید قطعات</h2>
        
        <?php foreach ($parts as $part): 
            $has_bottleneck = ($bottlenecks[$part['id']]['quantity'] > 0);
        ?>
            <div class="part-flow">
                <div class="part-flow-header">
                    <h2><?= htmlspecialchars($part['name']); ?></h2>
                    <div class="part-stats">
                        <span>📦 مجموع: <span class="count"><?= number_format($total_by_part[$part['id']]); ?></span></span>
                        <span>📊 پیشرفت: <span class="count"><?= $progress_data[$part['id']]['percent']; ?>%</span></span>
                        <?php if ($has_bottleneck): ?>
                            <span style="color:#f59e0b;">⚠️ گلوگاه: <?= htmlspecialchars($bottlenecks[$part['id']]['name']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="steps">
                    <?php 
                    $max_qty = 0;
                    foreach ($inventory_data[$part['id']] as $op) {
                        if ($op['quantity'] > $max_qty) {
                            $max_qty = $op['quantity'];
                        }
                    }
                    
                    foreach ($inventory_data[$part['id']] as $op): 
                        $active = ($op['quantity'] > 0) ? "active-step" : "";
                        
                        // تعیین رنگ بر اساس مقدار
                        $step_class = "";
                        if ($op['quantity'] > 0 && $op['quantity'] == $max_qty && $max_qty > 0) {
                            $step_class = "step-warning"; // گلوگاه
                        } elseif ($op['quantity'] > 0) {
                            $step_class = "step-highlight";
                        }
                        
                        // هشدار برای موجودی صفر در مراحل میانی
                        $is_middle = ($op['step_order'] > 1 && $op['step_order'] < count($inventory_data[$part['id']]));
                        $show_warning = ($is_middle && $op['quantity'] == 0 && $total_by_part[$part['id']] > 0);
                    ?>
                        <div class="step <?= $active; ?> <?= $step_class; ?>">
                            <div class="step-name">
                                <?= htmlspecialchars($op['operation_name']); ?>
                                <span style="font-size:12px;color:#9ca3af;font-weight:normal;">
                                    (مرحله <?= $op['step_order']; ?>)
                                </span>
                                <?php if ($op['quantity'] > 0): ?>
                                    <span style="font-size:14px;color:#34d399;"> ✅</span>
                                <?php endif; ?>
                                <?php if ($show_warning): ?>
                                    <span style="font-size:12px;color:#f87171;"> ⚠️ مرحله خالی</span>
                                <?php endif; ?>
                            </div>
                            <div class="step-count" style="<?= $op['quantity'] > 0 ? 'color:#34d399;' : ($show_warning ? 'color:#f87171;' : '') ?>">
                                <?= number_format($op['quantity']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>