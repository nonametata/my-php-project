<?php
require_once "config/database.php";
require_once "includes/jdf.php";

// هدف سالانه هر قطعه
$TARGET = 13000;

// دریافت قطعات
$parts = $pdo->query("
    SELECT *
    FROM parts
    ORDER BY id
")->fetchAll();

// دریافت موجودی برای هر قطعه و مرحله
$inventory_data = [];
$total_by_part = [];
$last_two_quantity_by_part = [];

foreach ($parts as $part) {
    $stmt = $pdo->prepare("
        SELECT 
            operations.id AS operation_id,
            operations.name AS operation_name,
            operations.step_order,
            operations.weight_factor,
            COALESCE(inventory_stage.quantity, 0) AS quantity
        FROM operations
        LEFT JOIN inventory_stage 
            ON operations.id = inventory_stage.operation_id 
            AND operations.part_id = inventory_stage.part_id
        WHERE operations.part_id = ?
        ORDER BY operations.step_order ASC
    ");
    $stmt->execute([$part['id']]);
    $ops = $stmt->fetchAll();
    $inventory_data[$part['id']] = $ops;
    
    $total = 0;
    $total_steps = count($ops);
    $last_two_quantity = 0;
    
    foreach ($ops as $index => $op) {
        $total += $op['quantity'];
        if ($index >= $total_steps - 2) {
            $last_two_quantity += $op['quantity'];
        }
    }
    
    $total_by_part[$part['id']] = $total;
    $last_two_quantity_by_part[$part['id']] = $last_two_quantity;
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

// بیشترین آماده مونتاژ
$max_ready = 0;
$max_ready_part = '';
foreach ($ready as $part_id => $data) {
    if ($data['quantity'] > $max_ready) {
        $max_ready = $data['quantity'];
        foreach ($parts as $part) {
            if ($part['id'] == $part_id) {
                $max_ready_part = $part['name'];
                break;
            }
        }
    }
}

// ===== دریافت قطعات نهایی =====
$final_parts = $pdo->query("
    SELECT * FROM final_parts 
    ORDER BY id
")->fetchAll();

// ===== دریافت پیام موفقیت =====
$success_msg = '';
if (isset($_GET['success']) && isset($_GET['msg'])) {
    $success_msg = htmlspecialchars(urldecode($_GET['msg']));
}
?>

<style>
.inventory-page h1 {
    margin-bottom: 5px;
}

.inventory-page .sub {
    color: #9ca3af;
    font-size: 14px;
    margin-bottom: 25px;
}

.ready-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 40px;
}

.ready-card {
    background: #1b2420;
    padding: 25px;
    border-radius: 16px;
    text-align: center;
    border: 1px solid rgba(255,255,255,0.05);
}

.ready-card h3 {
    margin: 0 0 5px;
    font-size: 18px;
    color: #d1d5db;
}

.ready-number {
    font-size: 48px;
    font-weight: bold;
    color: #34d399;
    margin: 5px 0;
}

.ready-card .label {
    color: #6b7280;
    font-size: 13px;
}

.progress-section {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid rgba(255,255,255,0.05);
}

.progress-bar-container {
    width: 100%;
    height: 6px;
    background: #101513;
    border-radius: 4px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.5s ease;
}

.progress-fill.green {
    background: linear-gradient(90deg, #22c55e, #34d399);
}

.progress-fill.yellow {
    background: linear-gradient(90deg, #f59e0b, #fbbf24);
}

.progress-fill.red {
    background: linear-gradient(90deg, #dc2626, #f87171);
}

.progress-info {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    color: #6b7280;
    margin-top: 4px;
}

.progress-info .num {
    color: #d1d5db;
}

.part-flow {
    background: #1b2420;
    border-radius: 14px;
    padding: 20px 24px;
    margin-bottom: 20px;
    border: 1px solid rgba(255,255,255,0.05);
}

.part-flow-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    flex-wrap: wrap;
    gap: 10px;
}

.part-flow-header h2 {
    margin: 0;
    font-size: 18px;
    color: #e5e7eb;
}

.part-flow-header .total {
    font-size: 14px;
    color: #9ca3af;
}

.part-flow-header .total .num {
    color: #34d399;
    font-weight: bold;
}

/* ===== مراحل ===== */
.steps {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.step {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #101513;
    padding: 10px 16px;
    border-radius: 8px;
    cursor: pointer;
    transition: 0.2s;
    border-right: 3px solid transparent;
}

.step:hover {
    background: #1a2420;
}

.step.has-stock {
    border-right-color: #22c55e;
    background: #0a1a12;
}

.step.has-stock:hover {
    background: #0f2418;
}

.step .name {
    font-size: 14px;
    color: #d1d5db;
}

.step .name .badge {
    font-size: 11px;
    color: #6b7280;
    font-weight: normal;
}

.step .name .tag {
    font-size: 10px;
    padding: 1px 8px;
    border-radius: 10px;
    margin-right: 5px;
}

.step .name .tag.kashsh {
    background: #7f1d1d;
    color: #fca5a5;
}

.step .name .tag.barghoo {
    background: #1a1a2e;
    color: #a5b4fc;
}

.step .qty {
    font-size: 15px;
    font-weight: bold;
    color: #6b7280;
}

.step .qty.has {
    color: #34d399;
}

/* ===== قطعات نهایی ===== */
.final-parts-section {
    background: #1b2420;
    border-radius: 14px;
    padding: 20px 24px;
    margin-top: 30px;
    border: 1px solid rgba(255,255,255,0.05);
}

.final-parts-section .section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    flex-wrap: wrap;
    gap: 10px;
}

.final-parts-section .section-header h2 {
    margin: 0;
    font-size: 18px;
    color: #e5e7eb;
}

.final-parts-section .section-header .actions {
    display: flex;
    gap: 10px;
}

.final-parts-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.final-parts-table th {
    text-align: right;
    padding: 10px 12px;
    color: #9ca3af;
    font-weight: 600;
    border-bottom: 1px solid #26342d;
}

.final-parts-table td {
    padding: 8px 12px;
    border-bottom: 1px solid rgba(255,255,255,0.04);
    color: #d1d5db;
}

.final-parts-table tr:hover td {
    background: #101513;
}

.final-parts-table .qty {
    font-weight: 600;
    color: #34d399;
}

.final-parts-table .qty.low {
    color: #f87171;
}

.final-parts-table .qty.medium {
    color: #f59e0b;
}

.final-parts-table .edit-btn {
    background: #2d3748;
    border: none;
    color: #9ca3af;
    padding: 2px 10px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
}

.final-parts-table .edit-btn:hover {
    background: #374151;
    color: white;
}

.final-parts-table .qty-input {
    width: 80px;
    padding: 4px 8px;
    border-radius: 4px;
    border: 1px solid #26342d;
    background: #101513;
    color: white;
    font-size: 14px;
}

.final-parts-table .save-btn {
    background: #25c45a;
    border: none;
    padding: 4px 12px;
    border-radius: 4px;
    color: #102018;
    font-weight: bold;
    cursor: pointer;
    font-size: 12px;
}

.final-parts-table .save-btn:hover {
    background: #1fa653;
}

.final-parts-table .cancel-btn {
    background: #374151;
    border: none;
    padding: 4px 12px;
    border-radius: 4px;
    color: white;
    cursor: pointer;
    font-size: 12px;
}

.final-parts-table .cancel-btn:hover {
    background: #4b5563;
}

.final-parts-table .empty-row td {
    text-align: center;
    color: #6b7280;
    padding: 30px 0;
}

@media(max-width: 1000px) {
    .ready-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .ready-grid {
        grid-template-columns: 1fr;
    }
    .part-flow-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .step {
        flex-wrap: wrap;
        gap: 5px;
    }
    .final-parts-table {
        font-size: 12px;
    }
    .final-parts-table td,
    .final-parts-table th {
        padding: 6px 8px;
    }
    .final-parts-table .qty-input {
        width: 60px;
    }
}
</style>

<div class="main">
    <div class="card inventory-page">
        
        <h1>📊 کنترل جریان تولید</h1>
        <div class="sub">وضعیت لحظه‌ای قطعات در مراحل تولید</div>
        
        <!-- نمایش پیام موفقیت -->
        <?php if ($success_msg): ?>
            <div style="background:#064e3b;padding:12px 18px;border-radius:8px;margin-bottom:20px;color:#34d399;border-right:4px solid #34d399;">
                ✅ <?= $success_msg ?>
            </div>
        <?php endif; ?>
        
        <!-- ===== آماده مونتاژ ===== -->
        <div class="ready-grid">
            <?php foreach ($parts as $part): 
                $last_two = $last_two_quantity_by_part[$part['id']];
                $percent = ($last_two > 0) ? min(round(($last_two / $TARGET) * 100, 1), 100) : 0;
                $color = ($percent >= 80) ? 'green' : (($percent >= 40) ? 'yellow' : 'red');
            ?>
                <div class="ready-card">
                    <h3><?= htmlspecialchars($part['name']); ?></h3>
                    <div class="ready-number">
                        <?= number_format($ready[$part['id']]['quantity'] ?? 0); ?>
                    </div>
                    <div class="label">عدد آماده مونتاژ</div>
                    
                    <div class="progress-section">
                        <div class="progress-bar-container">
                            <div class="progress-fill <?= $color; ?>" style="width: <?= $percent; ?>%;"></div>
                        </div>
                        <div class="progress-info">
                            <span>دو مرحله آخر: <span class="num"><?= number_format($last_two); ?></span></span>
                            <span><?= $percent; ?>% از <?= number_format($TARGET) ?></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- ===== جریان تولید ===== -->
        <h2 style="margin-bottom:20px;">🏭 جریان تولید قطعات</h2>
        
        <?php foreach ($parts as $part): 
            $total = $total_by_part[$part['id']];
        ?>
            <div class="part-flow">
                <div class="part-flow-header">
                    <h2><?= htmlspecialchars($part['name']); ?></h2>
                    <div class="total">
                        مجموع موجودی: <span class="num"><?= number_format($total) ?></span>
                    </div>
                </div>
                
                <div class="steps">
                    <?php 
                    foreach ($inventory_data[$part['id']] as $op):
                        $has_qty = ($op['quantity'] > 0);
                        $stock_class = $has_qty ? 'has-stock' : '';
                        
                        $factor_label = '';
                        if ($op['weight_factor'] == 3) {
                            $factor_label = '<span class="tag kashsh">🔥 کشش</span>';
                        } elseif ($op['weight_factor'] == 2) {
                            $factor_label = '<span class="tag barghoo">⚡ برقو</span>';
                        }
                    ?>
                        <div class="step <?= $stock_class ?>" 
                             onclick="location.href='pages/mold_detail.php?operation_id=<?= $op['operation_id'] ?>'">
                            <div class="name">
                                <?= htmlspecialchars($op['operation_name']); ?>
                                <span class="badge">(مرحله <?= $op['step_order'] ?>)</span>
                                <?= $factor_label ?>
                            </div>
                            <div class="qty <?= $has_qty ? 'has' : '' ?>">
                                <?= number_format($op['quantity']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        
        <!-- ===== قطعات نهایی ===== -->
        <div class="final-parts-section">
            <div class="section-header">
                <h2>📦 قطعات نهایی و موجودی</h2>
                <div class="actions">
                    <a href="pages/sales.php" class="btn btn-sm btn-primary" style="text-decoration:none;padding:6px 16px;">
                        💰 ثبت فروش
                    </a>
                    <button class="btn btn-sm btn-outline" onclick="location.reload()" style="padding:6px 16px;">
                        🔄
                    </button>
                </div>
            </div>
            
            <table class="final-parts-table">
                <thead>
                    <tr>
                        <th style="width:30px;">#</th>
                        <th style="text-align:right;">نام قطعه</th>
                        <th style="text-align:center;">موجودی</th>
                        <th style="text-align:center;">حداقل موجودی</th>
                        <th style="text-align:center;">واحد</th>
                        <th style="text-align:center;">عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($final_parts) > 0): ?>
                        <?php foreach ($final_parts as $index => $part): 
                            $qty_class = ($part['quantity'] <= $part['min_stock'] && $part['min_stock'] > 0) ? 'low' : (($part['quantity'] < 10) ? 'medium' : '');
                            $editing = isset($_GET['edit']) && $_GET['edit'] == $part['id'];
                        ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><strong><?= htmlspecialchars($part['name']) ?></strong></td>
                                <td style="text-align:center;">
                                    <?php if ($editing): ?>
                                        <input type="number" class="qty-input" id="qty_<?= $part['id'] ?>" value="<?= $part['quantity'] ?>" min="0">
                                    <?php else: ?>
                                        <span class="qty <?= $qty_class ?>"><?= number_format($part['quantity']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($editing): ?>
                                        <input type="number" class="qty-input" id="min_<?= $part['id'] ?>" value="<?= $part['min_stock'] ?>" min="0" style="width:60px;">
                                    <?php else: ?>
                                        <?= number_format($part['min_stock']) ?>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;"><?= $part['unit'] ?></td>
                                <td style="text-align:center;">
                                    <?php if ($editing): ?>
                                        <button class="save-btn" onclick="saveFinalPart(<?= $part['id'] ?>)">💾</button>
                                        <button class="cancel-btn" onclick="location.href='index.php?page=inventory'">✕</button>
                                    <?php else: ?>
                                        <button class="edit-btn" onclick="location.href='index.php?page=inventory&edit=<?= $part['id'] ?>'">✏️</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr class="empty-row">
                            <td colspan="6">هیچ قطعه نهایی ثبت نشده است</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
    </div>
</div>

<script>
// ===== ذخیره موجودی قطعه نهایی =====
function saveFinalPart(id) {
    const qty = document.getElementById('qty_' + id).value;
    const min = document.getElementById('min_' + id).value;
    
    if (qty === '' || min === '') {
        alert('لطفاً مقادیر را وارد کنید');
        return;
    }
    
    fetch('pages/update_final_part.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ 
            id: id, 
            quantity: parseInt(qty), 
            min_stock: parseInt(min) 
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.href = 'index.php?page=inventory&success=1&msg=' + encodeURIComponent('موجودی با موفقیت به‌روز شد');
        } else {
            alert('خطا در به‌روزرسانی: ' + data.message);
        }
    })
    .catch(error => {
        alert('خطا در ارتباط با سرور');
    });
}
</script>