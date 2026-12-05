<?php
require_once "config/database.php";
require_once "includes/jdf.php";

// نمایش پیام موفقیت/خطا
$success_msg = '';
if (isset($_GET['success']) && isset($_GET['msg'])) {
    $success_msg = htmlspecialchars(urldecode($_GET['msg']));
}
$error_msg = '';
if (isset($_GET['error']) && isset($_GET['msg'])) {
    $error_msg = htmlspecialchars(urldecode($_GET['msg']));
}

// دریافت قطعات
$parts = $pdo->query("SELECT * FROM parts ORDER BY name")->fetchAll();

// دریافت بچ‌های فعال و متوقف
$batches = $pdo->query("
SELECT
    batches.*,
    parts.name AS part_name,
    operations.name AS operation_name,
    machines.name AS machine_name,
    (SELECT reason FROM batch_stops WHERE batch_id = batches.id AND resume_time IS NULL ORDER BY id DESC LIMIT 1) AS stop_reason,
    (SELECT stop_time FROM batch_stops WHERE batch_id = batches.id AND resume_time IS NULL ORDER BY id DESC LIMIT 1) AS stop_time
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
$tickets = $pdo->query("SELECT * FROM batch_tickets ORDER BY created_at DESC")->fetchAll();
$tickets_by_batch = [];
foreach($tickets as $ticket){
    $tickets_by_batch[$ticket['batch_id']][] = $ticket;
}

// دریافت تاریخچه توقف‌ها
$stops = $pdo->query("SELECT * FROM batch_stops ORDER BY id DESC")->fetchAll();
$stops_by_batch = [];
foreach($stops as $stop){
    $stops_by_batch[$stop['batch_id']][] = $stop;
}
?>

<style>
/* ===== فرم ثبت بچ ===== */
.batch-register-card { background: #1b2420; border-radius: 16px; padding: 28px 30px; margin-bottom: 30px; border: 1px solid rgba(255,255,255,0.05); }
.batch-register-card .card-title { display: flex; align-items: center; gap: 10px; margin-bottom: 20px; }
.batch-register-card .card-title h2 { margin: 0; font-size: 18px; color: #e5e7eb; }
.batch-register-card .card-title .badge { background: #203528; padding: 2px 14px; border-radius: 14px; font-size: 11px; color: #34d399; }
.batch-form-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 15px; align-items: end; }
.batch-form-grid .form-group { display: flex; flex-direction: column; gap: 6px; }
.batch-form-grid .form-group label { font-size: 13px; color: #9ca3af; font-weight: 600; }
.batch-form-grid .form-group select, .batch-form-grid .form-group input { width: 100%; height: 40px; padding: 0 12px; border-radius: 8px; border: 1px solid #26342d; background: #101513; color: white; font-size: 14px; box-sizing: border-box; transition: 0.3s; }
.batch-form-grid .form-group select:focus, .batch-form-grid .form-group input:focus { outline: none; border-color: #25c45a; }
.batch-form-grid .form-group select option { background: #1b2420; }
.batch-form-grid .form-group input[readonly] { color: #6b7280; cursor: not-allowed; }
.batch-form-grid .submit-btn { height: 40px; padding: 0 30px; border: none; border-radius: 8px; background: linear-gradient(135deg, #25c45a, #1fa653); color: white; font-weight: bold; font-size: 14px; cursor: pointer; transition: 0.3s; width: 100%; }
.batch-form-grid .submit-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(37, 196, 90, 0.3); }
.batch-form-grid .submit-btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }

/* ===== بخش بچ‌ها ===== */
.section-header { display: flex; justify-content: space-between; align-items: center; margin: 35px 0 20px; }
.section-header h2 { margin: 0; font-size: 18px; color: #e5e7eb; }
.section-header .count { background: #101513; padding: 4px 16px; border-radius: 20px; font-size: 13px; color: #9ca3af; }
.batch-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }

/* ===== کارت بچ ===== */
.batch-card { background: #151a18; border-radius: 14px; padding: 20px 22px; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; }
.batch-card:hover { border-color: rgba(52, 211, 153, 0.15); transform: translateY(-2px); }
.batch-card .card-top { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; }
.batch-card .card-top .title-group { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.batch-card .card-top .title-group h3 { margin: 0; font-size: 16px; color: #e5e7eb; }
.batch-card .card-top .title-group .status { font-size: 11px; padding: 2px 12px; border-radius: 12px; font-weight: 600; }
.batch-card .card-top .title-group .status.active { background: #064e3b; color: #34d399; }
.batch-card .card-top .title-group .status.stopped { background: #7f1d1d; color: #f87171; }
.batch-card .card-top .title-group .status.finished { background: #1a1a2e; color: #a5b4fc; }
.batch-card .card-top .dates { font-size: 11px; color: #6b7280; text-align: left; line-height: 1.6; }
.batch-card .card-top .dates .label { color: #9ca3af; }
.batch-card .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px 20px; background: #101513; padding: 12px 16px; border-radius: 10px; margin-bottom: 14px; }
.batch-card .info-grid .item { display: flex; justify-content: space-between; align-items: center; font-size: 13px; }
.batch-card .info-grid .item .label { color: #6b7280; }
.batch-card .info-grid .item .value { color: #d1d5db; font-weight: 500; }
.batch-card .info-grid .item .value.highlight { color: #34d399; }

/* ===== دکمه جزئیات ===== */
.batch-card .detail-toggle { width: 100%; padding: 8px; border: 1px solid #26342d; border-radius: 8px; background: transparent; color: #9ca3af; font-size: 13px; cursor: pointer; transition: 0.3s; }
.batch-card .detail-toggle:hover { background: #1b2420; border-color: #34d399; color: white; }
.batch-card .details { display: none; margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.05); }
.batch-card .details.show { display: block; }
.batch-card .details .section { background: #101513; border-radius: 10px; padding: 14px 16px; margin-bottom: 10px; }
.batch-card .details .section:last-child { margin-bottom: 0; }
.batch-card .details .section .section-title { font-size: 13px; color: #9ca3af; margin-bottom: 10px; }

/* ===== تیکت‌ها ===== */
.batch-card .ticket-item { display: flex; justify-content: space-between; align-items: center; padding: 6px 10px; background: #1b2420; border-radius: 6px; margin-bottom: 4px; font-size: 13px; }
.batch-card .ticket-item:last-child { margin-bottom: 0; }
.batch-card .ticket-item .text { color: #d1d5db; }
.batch-card .ticket-item .time { color: #6b7280; font-size: 11px; }
.batch-card .ticket-empty { color: #6b7280; font-size: 13px; padding: 4px 0; }
.batch-card .add-ticket-btn { background: transparent; border: 1px dashed #26342d; border-radius: 6px; padding: 6px 12px; color: #9ca3af; font-size: 12px; cursor: pointer; transition: 0.3s; margin-top: 8px; }
.batch-card .add-ticket-btn:hover { border-color: #34d399; color: #34d399; }
.batch-card .ticket-form { margin-top: 10px; display: none; }
.batch-card .ticket-form.show { display: block; }
.batch-card .ticket-form textarea { width: 100%; height: 70px; padding: 10px; border-radius: 8px; border: 1px solid #26342d; background: #101513; color: white; font-family: tahoma; font-size: 13px; box-sizing: border-box; resize: vertical; }
.batch-card .ticket-form textarea:focus { outline: none; border-color: #25c45a; }
.batch-card .ticket-form .form-actions { display: flex; gap: 8px; margin-top: 8px; }
.batch-card .ticket-form .form-actions button { padding: 6px 18px; border: none; border-radius: 6px; font-size: 13px; cursor: pointer; font-weight: 600; }
.batch-card .ticket-form .form-actions .submit-ticket { background: #25c45a; color: white; }
.batch-card .ticket-form .form-actions .cancel-ticket { background: #374151; color: white; }

/* ===== تاریخچه توقف (مینیمال) ===== */
.stop-history-item {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 8px 10px;
    background: #151a18;
    border-radius: 6px;
    margin-bottom: 6px;
    font-size: 12px;
    border-right: 2px solid #7f1d1d;
}
.stop-history-item:last-child { margin-bottom: 0; }
.stop-history-item .row { display: flex; justify-content: space-between; align-items: center; }
.stop-history-item .stop-date { color: #f87171; font-weight: 500; }
.stop-history-item .resume-date { color: #34d399; font-weight: 500; }
.stop-history-item .reason { color: #6b7280; font-size: 11px; }
.stop-history-item .waiting { color: #fcd34d; font-size: 11px; }

/* ===== دکمه‌های عملیات ===== */
.action-buttons { display: flex; gap: 8px; }
.action-buttons button { flex: 1; padding: 8px; border: none; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; transition: 0.3s; }
.finish-btn { background: linear-gradient(135deg, #dc2626, #b91c1c); color: white; }
.finish-btn:hover { transform: scale(1.02); }
.pause-btn { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
.pause-btn:hover { transform: scale(1.02); }
.resume-btn { background: linear-gradient(135deg, #10b981, #059669); color: white; }
.resume-btn:hover { transform: scale(1.02); }

.batch-card.finished { border-color: rgba(165, 180, 252, 0.1); }
.batch-card.finished .info-grid .item .value.highlight { color: #a5b4fc; }
.empty-state { grid-column: 1 / -1; text-align: center; padding: 50px 20px; color: #6b7280; background: #101513; border-radius: 12px; border: 1px dashed #26342d; }
.empty-state .icon { font-size: 40px; margin-bottom: 10px; }
.empty-state p { margin: 0; font-size: 15px; }

.stop-reason-box {
    background: #2a1414; border: 1px solid #7f1d1d; color: #fca5a5;
    padding: 8px 12px; border-radius: 8px; font-size: 12px; margin-bottom: 12px;
    display: flex; justify-content: space-between; align-items: center;
}

@media(max-width: 1200px) { .batch-form-grid { grid-template-columns: repeat(3, 1fr); } }
@media(max-width: 900px) { .batch-grid { grid-template-columns: 1fr; } .batch-form-grid { grid-template-columns: 1fr 1fr; } }
@media(max-width: 600px) { .batch-form-grid { grid-template-columns: 1fr; } .batch-card .card-top { flex-direction: column; gap: 8px; } .batch-card .info-grid { grid-template-columns: 1fr; } }
</style>

<div class="main">

<div class="top-title">
    <h1>📦 مدیریت Batch</h1>
    <p style="color:#9ca3af;font-size:14px;margin-top:4px;">ثبت و کنترل بچ‌های تولید</p>
</div>

<!-- پیام‌ها -->
<?php if ($success_msg): ?>
    <div style="background:#064e3b;padding:14px 20px;border-radius:10px;margin-bottom:20px;color:#34d399;border-right:4px solid #34d399;display:flex;align-items:center;gap:10px;">
        <span style="font-size:18px;">✅</span><span><?= $success_msg ?></span>
    </div>
<?php endif; ?>
<?php if ($error_msg): ?>
    <div style="background:#7f1d1d;padding:14px 20px;border-radius:10px;margin-bottom:20px;color:#fca5a5;border-right:4px solid #f87171;display:flex;align-items:center;gap:10px;">
        <span style="font-size:18px;">❌</span><span><?= $error_msg ?></span>
    </div>
<?php endif; ?>

<!-- ===== ثبت بچ جدید ===== -->
<div class="batch-register-card">
    <div class="card-title">
        <h2>➕ ثبت Batch جدید</h2>
        <span class="badge">جدید</span>
    </div>
    
    <form method="POST" action="pages/save_batch.php" id="batchForm">
        <div class="batch-form-grid">
            <div class="form-group">
                <label>قطعه</label>
                <select id="part_id" name="part_id" required onchange="loadOperations(this.value)">
                    <option value="">انتخاب قطعه</option>
                    <?php foreach($parts as $part){ ?>
                        <option value="<?= $part['id']; ?>"><?= htmlspecialchars($part['name']); ?></option>
                    <?php } ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>مرحله</label>
                <select id="operation_id" name="operation_id" required onchange="updateMachine(this.value)">
                    <option value="">ابتدا قطعه را انتخاب کنید</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>دستگاه</label>
                <input id="machine_name" readonly placeholder="انتخاب مرحله...">
            </div>
            
            <div class="form-group">
                <label>تعداد</label>
                <input type="number" name="input_quantity" required min="1" placeholder="مثلاً ۱۰۰۰">
            </div>
            
            <div class="form-group">
                <label>ظرفیت (عدد/ساعت)</label>
                <input type="number" name="quantity_per_hour" required min="1" placeholder="مثلاً ۲۵۰">
            </div>
            
            <div class="form-group">
                <button type="submit" class="submit-btn" id="submitBtn">📨 ثبت Batch</button>
            </div>
        </div>
    </form>
</div>

<!-- ===== بچ‌های فعال ===== -->
<div class="section-header">
    <h2>🟢 بچ‌های فعال</h2>
    <span class="count"><?= count($batches) ?> مورد</span>
</div>

<div class="batch-grid">
    <?php if(count($batches) > 0){ ?>
        <?php foreach($batches as $batch){ ?>
            <div class="batch-card">
                <div class="card-top">
                    <div class="title-group">
                        <h3><?= htmlspecialchars($batch['part_name']); ?></h3>
                        <span class="status <?= $batch['status'] == 'active' ? 'active' : 'stopped' ?>">
                            <?= $batch['status'] == 'active' ? '● فعال' : '● متوقف' ?>
                        </span>
                    </div>
                    <div class="dates">
                        <div><span class="label">شروع:</span> <?= jdate("Y/m/d H:i", strtotime($batch['created_at'])); ?></div>
                    </div>
                </div>

                <?php if($batch['status'] == 'stopped' && $batch['stop_time']): ?>
                    <div class="stop-reason-box">
                        <span>⏸ توقف از: <?= jdate("H:i", strtotime($batch['stop_time'])); ?></span>
                        <span>دلیل: <?= htmlspecialchars($batch['stop_reason']); ?></span>
                    </div>
                <?php endif; ?>
                
                <div class="info-grid">
                    <div class="item">
                        <span class="label">⚙ مرحله</span>
                        <span class="value"><?= htmlspecialchars($batch['operation_name']); ?></span>
                    </div>
                    <div class="item">
                        <span class="label">🏭 دستگاه</span>
                        <span class="value"><?= htmlspecialchars($batch['machine_name']); ?></span>
                    </div>
                    <div class="item">
                        <span class="label">📦 تعداد</span>
                        <span class="value highlight"><?= number_format($batch['input_quantity']); ?> عدد</span>
                    </div>
                    <div class="item">
                        <span class="label">⚡ ظرفیت</span>
                        <span class="value"><?= number_format($batch['quantity_per_hour']); ?> عدد/ساعت</span>
                    </div>
                </div>
                
                <button type="button" class="detail-toggle" onclick="toggleBatch(this)">
                    📋 جزئیات و عملیات
                </button>
                
                <div class="details">
                    <!-- تاریخچه توقف -->
                    <?php if(isset($stops_by_batch[$batch['id']])): ?>
                    <div class="section">
                        <div class="section-title">⏱ تاریخچه توقف‌ها</div>
                        <?php foreach($stops_by_batch[$batch['id']] as $stop): ?>
                            <div class="stop-history-item">
                                <div class="row">
                                    <span class="stop-date">⏸ توقف: <?= jdate("Y/m/d H:i", strtotime($stop['stop_time'])) ?></span>
                                    <span class="reason"><?= htmlspecialchars($stop['reason']) ?></span>
                                </div>
                                <div class="row">
                                    <?php if($stop['resume_time']): ?>
                                        <span class="resume-date">▶️ شروع: <?= jdate("Y/m/d H:i", strtotime($stop['resume_time'])) ?></span>
                                    <?php else: ?>
                                        <span class="waiting">⏳ هنوز شروع نشده</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- تیکت‌ها -->
                    <div class="section">
                        <div class="section-title">📝 تیکت‌ها</div>
                        <?php if(isset($tickets_by_batch[$batch['id']])){ ?>
                            <?php foreach($tickets_by_batch[$batch['id']] as $ticket){ ?>
                                <div class="ticket-item">
                                    <span class="text">📌 <?= htmlspecialchars($ticket['ticket_text']); ?></span>
                                    <span class="time"><?= jdate("H:i", strtotime($ticket['created_at'])); ?></span>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <div class="ticket-empty">هنوز تیکتی ثبت نشده</div>
                        <?php } ?>
                        
                        <button type="button" class="add-ticket-btn" onclick="showTicketForm(this)">+ افزودن تیکت</button>
                        
                        <div class="ticket-form">
                            <form method="POST" action="pages/save_ticket.php">
                                <input type="hidden" name="batch_id" value="<?= $batch['id']; ?>">
                                <textarea name="description" placeholder="متن تیکت..."></textarea>
                                <div class="form-actions">
                                    <button type="submit" class="submit-ticket">ثبت تیکت</button>
                                    <button type="button" class="cancel-ticket" onclick="hideTicketForm(this)">انصراف</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- عملیات -->
                    <div class="section">
                        <div class="section-title">⏹ عملیات</div>
                        <div class="action-buttons">
                            <?php if($batch['status'] == 'active'): ?>
                                <button type="button" class="pause-btn" onclick="stopBatch(<?= $batch['id'] ?>)">⏸ توقف موقت</button>
                            <?php else: ?>
                                <button type="button" class="resume-btn" onclick="resumeBatch(<?= $batch['id'] ?>)">▶️ شروع مجدد</button>
                            <?php endif; ?>
                            <button class="finish-btn" onclick="location.href='pages/finish_batch_form.php?id=<?= $batch['id']; ?>'">✅ پایان Batch</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } else { ?>
        <div class="empty-state">
            <div class="icon">📭</div>
            <p>هیچ بچ فعال یا متوقف شده‌ای وجود ندارد</p>
        </div>
    <?php } ?>
</div>

<!-- ===== بچ‌های تمام شده ===== -->
<div class="section-header">
    <h2>🔴 تاریخچه بچ‌های تمام شده</h2>
    <span class="count"><?= count($finished_batches) ?> مورد</span>
</div>

<div class="batch-grid">
    <?php if(count($finished_batches) > 0){ ?>
        <?php foreach($finished_batches as $finished_batch){ ?>
            <div class="batch-card finished">
                <div class="card-top">
                    <div class="title-group">
                        <h3><?= htmlspecialchars($finished_batch['part_name']); ?></h3>
                        <span class="status finished">✅ تمام شده</span>
                    </div>
                    <div class="dates">
                        <div><span class="label">شروع:</span> <?= jdate("Y/m/d H:i", strtotime($finished_batch['created_at'])); ?></div>
                        <div><span class="label">اتمام:</span> <?= jdate("Y/m/d H:i", strtotime($finished_batch['finish_date'])); ?></div>
                    </div>
                </div>
                
                <div class="info-grid">
                    <div class="item">
                        <span class="label">⚙ مرحله</span>
                        <span class="value"><?= htmlspecialchars($finished_batch['operation_name']); ?></span>
                    </div>
                    <div class="item">
                        <span class="label">🏭 دستگاه</span>
                        <span class="value"><?= htmlspecialchars($finished_batch['machine_name']); ?></span>
                    </div>
                    <div class="item">
                        <span class="label">✅ تولید شده</span>
                        <span class="value highlight"><?= number_format($finished_batch['finished_quantity']); ?> عدد</span>
                    </div>
                    <div class="item">
                        <span class="label">⚡ ظرفیت</span>
                        <span class="value"><?= number_format($finished_batch['quantity_per_hour']); ?> عدد/ساعت</span>
                    </div>
                </div>
                
                <button type="button" class="detail-toggle" onclick="toggleBatch(this)">
                    📋 نمایش جزئیات
                </button>
                
                <div class="details">
                    <?php if(isset($stops_by_batch[$finished_batch['id']])): ?>
                    <div class="section">
                        <div class="section-title">⏱ تاریخچه توقف‌ها</div>
                        <?php foreach($stops_by_batch[$finished_batch['id']] as $stop): ?>
                            <div class="stop-history-item">
                                <div class="row">
                                    <span class="stop-date">⏸ توقف: <?= jdate("Y/m/d H:i", strtotime($stop['stop_time'])) ?></span>
                                    <span class="reason"><?= htmlspecialchars($stop['reason']) ?></span>
                                </div>
                                <div class="row">
                                    <?php if($stop['resume_time']): ?>
                                        <span class="resume-date">▶️ شروع: <?= jdate("Y/m/d H:i", strtotime($stop['resume_time'])) ?></span>
                                    <?php else: ?>
                                        <span class="waiting">⏳ هنوز شروع نشده</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div class="section">
                        <div class="section-title">📝 تیکت‌ها</div>
                        <?php if(isset($tickets_by_batch[$finished_batch['id']])){ ?>
                            <?php foreach($tickets_by_batch[$finished_batch['id']] as $ticket){ ?>
                                <div class="ticket-item">
                                    <span class="text">📌 <?= htmlspecialchars($ticket['ticket_text']); ?></span>
                                    <span class="time"><?= jdate("H:i", strtotime($ticket['created_at'])); ?></span>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <div class="ticket-empty">هیچ تیکتی ثبت نشده</div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } else { ?>
        <div class="empty-state">
            <div class="icon">📭</div>
            <p>هیچ بچ تمام شده‌ای وجود ندارد</p>
        </div>
    <?php } ?>
</div>

</div>

<script>
// ============================================
// توابع توقف و شروع مجدد
// ============================================
function stopBatch(id) {
    let reason = prompt("دلیل توقف بچ را وارد کنید (مثلاً: خرابی قالب، تعمیرات):", "خرابی قالب");
    if (reason !== null && reason.trim() !== "") {
        location.href = `pages/toggle_batch_status.php?action=stop&id=${id}&reason=${encodeURIComponent(reason)}`;
    }
}

function resumeBatch(id) {
    if (confirm('آیا از شروع مجدد این بچ اطمینان دارید؟')) {
        location.href = `pages/toggle_batch_status.php?action=resume&id=${id}`;
    }
}

// ============================================
// بارگذاری مراحل بر اساس قطعه
// ============================================
function loadOperations(partId) {
    const opSelect = document.getElementById('operation_id');
    const machineInput = document.getElementById('machine_name');
    const submitBtn = document.getElementById('submitBtn');
    
    submitBtn.disabled = true;
    submitBtn.textContent = '⏳ در حال بارگذاری...';
    opSelect.innerHTML = '<option value="">در حال بارگذاری...</option>';
    machineInput.value = '';
    
    if (!partId) {
        opSelect.innerHTML = '<option value="">ابتدا قطعه را انتخاب کنید</option>';
        submitBtn.disabled = false;
        submitBtn.textContent = '📨 ثبت Batch';
        return;
    }
    
    fetch('pages/get_operations.php?part_id=' + partId)
        .then(response => response.json())
        .then(data => {
            opSelect.innerHTML = '<option value="">انتخاب مرحله</option>';
            
            if (data.length === 0) {
                opSelect.innerHTML = '<option value="">هیچ مرحله‌ای یافت نشد</option>';
                submitBtn.disabled = false;
                submitBtn.textContent = '📨 ثبت Batch';
                return;
            }
            
            data.forEach(op => {
                const option = document.createElement('option');
                option.value = op.id;
                option.textContent = op.name;
                option.dataset.machine = op.machine_name;
                opSelect.appendChild(option);
            });
            
            submitBtn.disabled = false;
            submitBtn.textContent = '📨 ثبت Batch';
        })
        .catch(error => {
            console.error('Error:', error);
            opSelect.innerHTML = '<option value="">خطا در بارگذاری</option>';
            submitBtn.disabled = false;
            submitBtn.textContent = '📨 ثبت Batch';
        });
}

// ============================================
// آپدیت دستگاه
// ============================================
function updateMachine(operationId) {
    const select = document.getElementById('operation_id');
    const selectedOption = select.options[select.selectedIndex];
    const machineName = selectedOption.getAttribute('data-machine');
    document.getElementById('machine_name').value = machineName || '';
}

// ============================================
// توابع کارت‌ها
// ============================================
function toggleBatch(btn) {
    const details = btn.parentElement.querySelector('.details');
    details.classList.toggle('show');
    btn.textContent = details.classList.contains('show') ? '🔒 پنهان کردن' : '📋 جزئیات و عملیات';
}

function showTicketForm(btn) {
    const form = btn.parentElement.querySelector('.ticket-form');
    form.classList.add('show');
    btn.style.display = 'none';
}

function hideTicketForm(btn) {
    const form = btn.closest('.ticket-form');
    form.classList.remove('show');
    const addBtn = form.parentElement.querySelector('.add-ticket-btn');
    if (addBtn) addBtn.style.display = 'inline-block';
    form.querySelector('textarea').value = '';
}

// ============================================
// اعتبارسنجی
// ============================================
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

document.addEventListener('DOMContentLoaded', function() {
    const partSelect = document.getElementById('part_id');
    if (partSelect.value) {
        loadOperations(partSelect.value);
    }
});
</script>