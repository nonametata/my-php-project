<?php

require_once "config/database.php";
require_once "includes/jdf.php";

// نمایش پیام موفقیت
$success_msg = '';
if (isset($_GET['success']) && isset($_GET['msg'])) {
    $success_msg = htmlspecialchars(urldecode($_GET['msg']));
}

// دریافت قطعات
$parts = $pdo->query("
SELECT *
FROM parts
ORDER BY name
")->fetchAll();

// دریافت عملیات‌ها برای فرم ثبت
$operations = $pdo->query("
SELECT operations.*, machines.name AS machine_name
FROM operations
JOIN machines ON operations.machine_id = machines.id
ORDER BY operations.name
")->fetchAll();

// دریافت بچ‌های فعال و متوقف
$batches = $pdo->query("
SELECT
    batches.*,
    parts.name AS part_name,
    operations.name AS operation_name,
    machines.name AS machine_name
FROM batches
JOIN parts ON batches.part_id = parts.id
JOIN operations ON batches.current_operation_id = operations.id
JOIN machines ON operations.machine_id = machines.id
WHERE batches.status IN ('active', 'stopped')
ORDER BY batches.id DESC
")->fetchAll();

// دریافت بچ‌های تمام شده (تاریخچه)
$finished_batches = $pdo->query("
SELECT
    batches.*,
    parts.name AS part_name,
    operations.name AS operation_name,
    machines.name AS machine_name,
    COALESCE(batches.finished_at, batches.created_at) AS finish_date
FROM batches
JOIN parts ON batches.part_id = parts.id
JOIN operations ON batches.current_operation_id = operations.id
JOIN machines ON operations.machine_id = machines.id
WHERE batches.status IN ('completed', 'finished')
ORDER BY batches.finished_at DESC, batches.created_at DESC
")->fetchAll();

// دریافت تمام تیکت‌ها
$tickets = $pdo->query("
SELECT *
FROM batch_tickets
ORDER BY created_at DESC
")->fetchAll();

// گروه‌بندی تیکت‌ها بر اساس batch_id
$tickets_by_batch = [];
foreach($tickets as $ticket){
    $tickets_by_batch[$ticket['batch_id']][] = $ticket;
}

?>

<div class="main">

<div class="top-title">
    <h1>📦 مدیریت Batch</h1>
    <p>ثبت و کنترل بچ‌های تولید</p>
</div>

<!-- نمایش پیام موفقیت -->
<?php if ($success_msg): ?>
    <div style="background:#064e3b;padding:15px;border-radius:8px;margin-bottom:20px;color:#34d399;border-right:4px solid #34d399;">
        ✅ <?= $success_msg ?>
    </div>
<?php endif; ?>

<!-- ثبت بچ جدید -->
<div class="card batch-register">
    <h2>➕ ثبت Batch جدید</h2>
    
    <form method="POST" action="pages/save_batch.php" id="batchForm">
        <div class="batch-form-grid">
            <div class="form-box">
                <label>قطعه</label>
                <select id="part_id" name="part_id" required>
                    <?php foreach($parts as $part){ ?>
                        <option value="<?= $part['id']; ?>">
                            <?= htmlspecialchars($part['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            
            <div class="form-box">
                <label>مرحله</label>
                <select id="operation_id" name="operation_id" onchange="updateMachine(this.value)" required>
                    <option value="">انتخاب مرحله</option>
                    <?php foreach($operations as $operation){ ?>
                        <option 
                            value="<?= $operation['id']; ?>" 
                            data-machine="<?= htmlspecialchars($operation['machine_name']); ?>"
                        >
                            <?= htmlspecialchars($operation['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            
            <div class="form-box">
                <label>دستگاه</label>
                <input 
                    id="machine_name"
                    readonly
                    placeholder="انتخاب مرحله..."
                >
            </div>
            
            <div class="form-box">
                <label>تعداد</label>
                <input 
                    type="number"
                    name="input_quantity"
                    required
                    min="1"
                >
            </div>
            
            <div class="form-box">
                <label>ظرفیت تولید</label>
                <input 
                    type="number"
                    name="quantity_per_hour"
                    required
                    min="1"
                >
            </div>
            
            <div class="batch-submit-box">
                <button type="submit">ثبت Batch</button>
            </div>
        </div>
    </form>
</div>

<!-- بخش بچ‌های فعال و متوقف -->
<h2 style="margin-top:40px;">🟢 بچ‌های فعال</h2>
<div class="batch-grid">
    <?php if(count($batches) > 0){ ?>
        <?php foreach($batches as $batch){ ?>
            <div class="batch-card-min <?= $batch['status'] == 'stopped' ? 'stopped' : '' ?>">
                <div class="batch-header">
                    <div>
                        <h3><?= htmlspecialchars($batch['part_name']); ?></h3>
                        <span class="status-badge <?= $batch['status'] == 'active' ? 'status-active' : 'status-stopped' ?>">
                            <?= $batch['status'] == 'active' ? '🟢 فعال' : '🔴 متوقف' ?>
                        </span>
                    </div>
                    <div class="batch-date">
                        شروع: <?= jdate("Y/m/d H:i", strtotime($batch['created_at'])); ?>
                        <?php if($batch['status'] == 'stopped' && $batch['resumed_at']){ ?>
                            <br>توقف: <?= jdate("Y/m/d H:i", strtotime($batch['resumed_at'])); ?>
                        <?php } ?>
                    </div>
                </div>
                
                <div class="batch-info">
                    <p>
                        <span>⚙ مرحله</span>
                        <strong><?= htmlspecialchars($batch['operation_name']); ?></strong>
                    </p>
                    <p>
                        <span>🏭 دستگاه</span>
                        <strong><?= htmlspecialchars($batch['machine_name']); ?></strong>
                    </p>
                    <p>
                        <span>📦 تعداد</span>
                        <strong><?= number_format($batch['input_quantity']); ?> عدد</strong>
                    </p>
                    <p>
                        <span>⚡ ظرفیت</span>
                        <strong><?= number_format($batch['quantity_per_hour']); ?> عدد/ساعت</strong>
                    </p>
                </div>
                
                <button type="button" class="detail-btn" onclick="toggleBatch(this)">
                    جزئیات بیشتر
                </button>
                
                <div class="batch-details">
                    <div class="detail-section">
                        <h4>📝 تیکت‌ها</h4>
                        <?php if(isset($tickets_by_batch[$batch['id']])){ ?>
                            <?php foreach($tickets_by_batch[$batch['id']] as $ticket){ ?>
                                <div class="ticket-item">
                                    <p>📝 <?= htmlspecialchars($ticket['ticket_text']); ?></p>
                                    <span>🕒 <?= jdate("Y/m/d H:i", strtotime($ticket['created_at'])); ?></span>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <p>هنوز تیکتی ثبت نشده</p>
                        <?php } ?>
                        
                        <button type="button" onclick="showTicketForm(this)">+ ثبت تیکت</button>
                        <div class="ticket-form" style="display:none;margin-top:15px;">
                            <form method="POST" action="pages/save_ticket.php">
                                <input type="hidden" name="batch_id" value="<?= $batch['id']; ?>">
                                <textarea name="description" placeholder="متن تیکت..." style="width:100%;height:80px;background:#101513;color:white;border:1px solid #26342d;border-radius:8px;padding:10px;box-sizing:border-box;font-family:tahoma;"></textarea>
                                <br><br>
                                <button type="submit" style="background:#25c45a;color:white;padding:10px 20px;border:none;border-radius:8px;cursor:pointer;font-weight:bold;">ثبت تیکت</button>
                            </form>
                        </div>
                    </div>
                    
                    <div class="detail-section">
                        <h4>⏹ عملیات Batch</h4>
                        <button class="finish-btn" onclick="location.href='pages/finish_batch_form.php?id=<?= $batch['id']; ?>'">
                            ✅ پایان Batch
                        </button>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } else { ?>
        <div class="empty-state">
            <p>هیچ بچ فعالی وجود ندارد</p>
        </div>
    <?php } ?>
</div>

<!-- بخش بچ‌های تمام شده (تاریخچه) -->
<h2 style="margin-top:40px;">🔴 تاریخچه بچ‌های تمام شده</h2>
<div class="batch-grid finished-grid">
    <?php if(count($finished_batches) > 0){ ?>
        <?php foreach($finished_batches as $finished_batch){ ?>
            <div class="batch-card-min finished">
                <div class="batch-header">
                    <div>
                        <h3><?= htmlspecialchars($finished_batch['part_name']); ?></h3>
                        <span class="status-badge status-finished">✅ تمام شده</span>
                    </div>
                    <div class="batch-date">
                        شروع: <?= jdate("Y/m/d H:i", strtotime($finished_batch['created_at'])); ?>
                        <br>اتمام: <?= jdate("Y/m/d H:i", strtotime($finished_batch['finish_date'])); ?>
                    </div>
                </div>
                
                <div class="batch-info">
                    <p>
                        <span>⚙ مرحله</span>
                        <strong><?= htmlspecialchars($finished_batch['operation_name']); ?></strong>
                    </p>
                    <p>
                        <span>🏭 دستگاه</span>
                        <strong><?= htmlspecialchars($finished_batch['machine_name']); ?></strong>
                    </p>
                    <p>
                        <span>✅ تعداد تولید شده</span>
                        <strong><?= number_format($finished_batch['finished_quantity']); ?> عدد</strong>
                    </p>
                    <p>
                        <span>⚡ ظرفیت</span>
                        <strong><?= number_format($finished_batch['quantity_per_hour']); ?> عدد/ساعت</strong>
                    </p>
                </div>
                
                <button type="button" class="detail-btn" onclick="toggleBatch(this)">
                    جزئیات بیشتر
                </button>
                
                <div class="batch-details">
                    <div class="detail-section">
                        <h4>📝 تیکت‌ها</h4>
                        <?php if(isset($tickets_by_batch[$finished_batch['id']])){ ?>
                            <?php foreach($tickets_by_batch[$finished_batch['id']] as $ticket){ ?>
                                <div class="ticket-item">
                                    <p>📝 <?= htmlspecialchars($ticket['ticket_text']); ?></p>
                                    <span>🕒 <?= jdate("Y/m/d H:i", strtotime($ticket['created_at'])); ?></span>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <p>هیچ تیکتی ثبت نشده</p>
                        <?php } ?>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } else { ?>
        <div class="empty-state">
            <p>هیچ بچ تمام شده‌ای وجود ندارد</p>
        </div>
    <?php } ?>
</div>

</div>

<script src="./assets/js/batch.js"></script>
<script>
// تابع برای نمایش/پنهان کردن جزئیات
function toggleBatch(btn) {
    const details = btn.parentElement.querySelector('.batch-details');
    details.classList.toggle('show');
    btn.textContent = details.classList.contains('show') ? 'پنهان کردن جزئیات' : 'جزئیات بیشتر';
}

// تابع برای نمایش فرم تیکت
function showTicketForm(btn) {
    const form = btn.nextElementSibling;
    form.style.display = form.style.display === 'none' ? 'block' : 'none';
}

// تابع برای آپدیت دستگاه بر اساس عملیات انتخاب شده
function updateMachine(operationId) {
    const select = document.getElementById('operation_id');
    const selectedOption = select.options[select.selectedIndex];
    const machineName = selectedOption.getAttribute('data-machine');
    document.getElementById('machine_name').value = machineName || '';
}

// اعتبارسنجی فرم
document.getElementById('batchForm').addEventListener('submit', function(e) {
    const part_id = document.getElementById('part_id').value;
    const operation_id = document.getElementById('operation_id').value;
    const input_quantity = document.querySelector('input[name="input_quantity"]').value;
    const quantity_per_hour = document.querySelector('input[name="quantity_per_hour"]').value;
    
    if (!part_id || !operation_id || !input_quantity || !quantity_per_hour) {
        e.preventDefault();
        alert('لطفاً تمام فیلدها را پر کنید');
        return false;
    }
    
    if (parseInt(input_quantity) < 1 || parseInt(quantity_per_hour) < 1) {
        e.preventDefault();
        alert('تعداد و ظرفیت باید بیشتر از صفر باشند');
        return false;
    }
});
</script>