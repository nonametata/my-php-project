<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/jdf.php";

$today = date('Y-m-d');
$current_j_month = jdate("Y-m", time());
$current_j_month_name = jdate("F Y");

// دریافت کل هزینه‌ها
$all_expenses_raw = $pdo->query("SELECT * FROM daily_expenses ORDER BY created_at DESC")->fetchAll();

// محاسبه مجموع هزینه‌های هر ماه شمسی و ذخیره تایم‌استمپ معتبر برای جلوگیری از خطا
$monthly_totals = [];
foreach ($all_expenses_raw as $exp) {
    $ts = strtotime($exp['created_at']); // گرفتن تایم‌استمپ معتبر میلادی
    $m_key = jdate("Y-m", $ts); // کلید ماه شمسی مثلا 1403-07
    
    if (!isset($monthly_totals[$m_key])) {
        $monthly_totals[$m_key] = [
            'name' => jdate("F Y", $ts), 
            'total' => 0, 
            'count' => 0,
            'timestamp' => $ts // تایم‌استمپ رو برای استفاده بعدی ذخیره می‌کنیم
        ];
    }
    $monthly_totals[$m_key]['total'] += $exp['amount'];
    $monthly_totals[$m_key]['count']++;
}
krsort($monthly_totals); // مرتب‌سازی از جدیدترین ماه

// فیلتر ماه (پیش‌فرض ماه جاری)
$filter_month = $_GET['month'] ?? $current_j_month; 
$filtered_expenses = [];
$filtered_total = 0;

foreach ($all_expenses_raw as $e) {
    if (jdate("Y-m", strtotime($e['created_at'])) === $filter_month) {
        $filtered_expenses[] = $e;
        $filtered_total += $e['amount'];
    }
}

// لیبل ماه انتخابی
$selected_month_ts = isset($monthly_totals[$filter_month]) ? $monthly_totals[$filter_month]['timestamp'] : time();
$filter_label = "هزینه‌های " . jdate("F Y", $selected_month_ts);

// هزینه‌های امروز
$today_expenses = [];
foreach ($all_expenses_raw as $e) {
    if (date('Y-m-d', strtotime($e['created_at'])) === $today) {
        $today_expenses[] = $e;
    }
}
$today_total = array_sum(array_column($today_expenses, 'amount'));

// مجموع کل
$total_all = array_sum(array_column($all_expenses_raw, 'amount'));
$this_month_total = $monthly_totals[$current_j_month]['total'] ?? 0;
?>

<style>
.expense-page { max-width: 1200px; margin: 0 auto; }
.expense-page h1 { font-size: 24px; margin-bottom: 4px; color: #e5e7eb; }
.expense-page .sub { color: #6b7280; font-size: 13px; margin-bottom: 25px; }

/* کارت‌های آماری */
.stat-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 15px; margin-bottom: 25px; }
.stat-card { background: #1b2420; padding: 18px; border-radius: 12px; text-align: center; border: 1px solid #26342d; }
.stat-card .num { font-size: 24px; font-weight: 700; margin-bottom: 5px; }
.stat-card .num.green { color: #34d399; }
.stat-card .num.red { color: #f87171; }
.stat-card .num.yellow { color: #f59e0b; }
.stat-card .num.blue { color: #60a5fa; }
.stat-card .label { color: #6b7280; font-size: 12px; }

/* تب‌های ماهانه */
.month-tabs { display: flex; gap: 10px; overflow-x: auto; padding-bottom: 10px; margin-bottom: 20px; scrollbar-width: thin; }
.month-tab {
    background: #101513; border: 1px solid #26342d; border-radius: 10px; padding: 10px 18px;
    color: #9ca3af; cursor: pointer; white-space: nowrap; transition: 0.2s; text-decoration: none;
    display: flex; flex-direction: column; align-items: center; gap: 6px; min-width: 130px;
}
.month-tab:hover { border-color: #34d399; color: white; }
.month-tab.active { background: #064e3b; border-color: #25c45a; color: #34d399; font-weight: bold; }
.month-tab .m-name { font-size: 13px; }
.month-tab .m-total { font-size: 15px; font-weight: 700; color: #fcd34d; }
.month-tab.active .m-total { color: #34d399; }

/* فرم */
.expense-form { background: #101513; padding: 20px; border-radius: 12px; margin-bottom: 25px; border: 1px solid #26342d; }
.expense-form .form-row { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 0.5fr; gap: 12px; align-items: end; }
.expense-form .form-group label { color: #6b7280; font-size: 11px; display: block; margin-bottom: 5px; }
.expense-form .form-group input, .expense-form .form-group select { width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #26342d; background: #1b2420; color: white; font-size: 13px; box-sizing: border-box; }
.expense-form .form-group input:focus, .expense-form .form-group select:focus { border-color: #25c45a; outline: none; }
.expense-form .btn-submit { background: #25c45a; border: none; padding: 8px 20px; border-radius: 8px; color: #102018; font-weight: 700; cursor: pointer; font-size: 14px; height: 36px; transition: 0.2s; }
.expense-form .btn-submit:hover { background: #1fa653; }
.expense-form .btn-receipt { background: #2d3748; border: none; padding: 8px 14px; border-radius: 8px; color: #9ca3af; cursor: pointer; font-size: 13px; height: 36px; transition: 0.2s; }
.expense-form .btn-receipt:hover { background: #374151; color: white; }
.expense-form .receipt-status { font-size: 11px; color: #6b7280; margin-left: 6px; }

/* لیست هزینه‌ها */
.expense-list { background: #101513; border-radius: 12px; padding: 4px 0; border: 1px solid #1a2420; }
.expense-item { display: grid; grid-template-columns: 2fr 1fr 0.8fr 0.8fr 0.3fr; padding: 12px 20px; border-bottom: 1px solid #1a2420; align-items: center; gap: 10px; font-size: 14px; transition: 0.2s; }
.expense-item:hover { background: #1b2420; }
.expense-item .title { color: #d1d5db; cursor: pointer; }
.expense-item .title:hover { color: #34d399; }
.expense-item .title.has-receipt::after { content: " 📎"; color: #60a5fa; font-size: 11px; }
.expense-item .amount { color: #fcd34d; font-weight: 600; }
.expense-item .category { color: #6b7280; font-size: 12px; background: #1b2420; padding: 2px 12px; border-radius: 12px; text-align: center; justify-self: start; }
.expense-item .date { color: #6b7280; font-size: 12px; }
.expense-item .del-btn { background: transparent; border: none; color: #6b7280; cursor: pointer; font-size: 15px; padding: 4px 8px; border-radius: 6px; justify-self: end; transition: 0.2s; }
.expense-item .del-btn:hover { background: #7f1d1d; color: #fca5a5; }

.expense-total { display: flex; justify-content: space-between; padding: 15px 20px; border-top: 2px solid #25c45a; font-weight: 700; font-size: 15px; background: #0d1a14; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; }
.expense-total .label { color: #9ca3af; }
.expense-total .amount { color: #f87171; }

.empty-state { text-align: center; padding: 40px; color: #6b7280; font-size: 15px; }

/* مودال رسید */
.receipt-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 9999; justify-content: center; align-items: center; }
.receipt-modal.show { display: flex; }
.receipt-modal .modal-content { background: #1b2420; border-radius: 12px; padding: 20px; max-width: 700px; width: 90%; max-height: 85vh; overflow: auto; position: relative; }
.receipt-modal .modal-content img { width: 100%; height: auto; border-radius: 8px; display: block; }
.receipt-modal .modal-content iframe { width: 100%; height: 70vh; border: none; border-radius: 8px; }
.receipt-modal .modal-close { background: #374151; border: none; color: white; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 14px; margin-top: 15px; display: block; width: 100%; transition: 0.2s; }
.receipt-modal .modal-close:hover { background: #4b5563; }

@media(max-width: 900px) {
    .stat-grid { grid-template-columns: repeat(2,1fr); }
    .expense-form .form-row { grid-template-columns: 1fr; }
    .expense-item { grid-template-columns: 1fr 1fr; gap: 5px; padding: 15px; }
    .expense-item .category { justify-self: start; }
    .expense-item .date { justify-self: start; }
}
</style>

<div class="main">
<div class="expense-page">

    <h1>💰 هزینه‌ها</h1>
    <div class="sub">ثبت و مدیریت هزینه‌های روزانه</div>

    <!-- کارت‌های آماری -->
    <div class="stat-grid">
        <div class="stat-card">
            <div class="num blue"><?= number_format($this_month_total) ?></div>
            <div class="label">هزینه‌های این ماه (تومان)</div>
        </div>
        <div class="stat-card">
            <div class="num yellow"><?= number_format($today_total) ?></div>
            <div class="label">هزینه‌های امروز (تومان)</div>
        </div>
        <div class="stat-card">
            <div class="num red"><?= number_format($total_all) ?></div>
            <div class="label">مجموع کل هزینه‌ها</div>
        </div>
        <div class="stat-card">
            <div class="num green"><?= count($all_expenses_raw) ?></div>
            <div class="label">تعداد کل هزینه‌ها</div>
        </div>
    </div>

    <!-- تب‌های ماهانه -->
    <h3 style="font-size:15px; margin:16px 0 10px; color:#9ca3af;">📅 تفکیک ماهانه</h3>
    <div class="month-tabs">
        <?php foreach ($monthly_totals as $m_key => $m_data): ?>
            <a href="index.php?page=expenses&month=<?= $m_key ?>" class="month-tab <?= ($filter_month == $m_key) ? 'active' : '' ?>">
                <span class="m-name"><?= $m_data['name'] ?></span>
                <span class="m-total"><?= number_format($m_data['total']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- فرم ثبت -->
    <div class="expense-form">
        <form method="POST" action="pages/add_expense.php" enctype="multipart/form-data">
            <div class="form-row">
                <div class="form-group">
                    <label>عنوان هزینه</label>
                    <input type="text" name="title" placeholder="مثلاً خرید مواد" required>
                </div>
                <div class="form-group">
                    <label>مبلغ (تومان)</label>
                    <input type="number" name="amount" placeholder="۰" step="1000" required>
                </div>
                <div class="form-group">
                    <label>دسته‌بندی</label>
                    <select name="category">
                        <option value="material">مواد اولیه</option>
                        <option value="transport">حمل و نقل</option>
                        <option value="food">غذا</option>
                        <option value="salary">حقوق</option>
                        <option value="other">سایر</option>
                    </select>
                </div>
                <div class="form-group" style="display:flex; gap:6px; align-items:end;">
                    <button type="button" class="btn-receipt" onclick="document.getElementById('receiptInput').click()">📎 رسید</button>
                    <input type="file" id="receiptInput" name="receipt" accept="image/*,.pdf" style="display:none;" onchange="uploadReceipt(this)">
                    <span class="receipt-status" id="receiptStatus"></span>
                </div>
                <button type="submit" class="btn-submit">ثبت</button>
            </div>
            <input type="hidden" name="receipt_path" id="receiptPath">
        </form>
    </div>

    <!-- لیست هزینه‌ها -->
    <h3 style="font-size:15px; margin:20px 0 10px; color:#9ca3af;">📋 <?= $filter_label ?></h3>
    
    <div class="expense-list" style="max-height:500px; overflow-y:auto;">
        <?php if (count($filtered_expenses) > 0): ?>
            <?php foreach ($filtered_expenses as $exp): ?>
            <div class="expense-item">
                <span class="title <?= $exp['receipt_image'] ? 'has-receipt' : '' ?>" onclick="showReceipt('<?= $exp['receipt_image'] ?>')">
                    <?= htmlspecialchars($exp['title']) ?>
                </span>
                <span class="amount"><?= number_format($exp['amount']) ?></span>
                <span class="category"><?= $exp['category'] ?></span>
                <span class="date"><?= jdate("Y/m/d H:i", strtotime($exp['created_at'])) ?></span>
                <button class="del-btn" onclick="deleteExpense(<?= $exp['id'] ?>, this)">✕</button>
            </div>
            <?php endforeach; ?>
            <div class="expense-total">
                <span class="label">جمع هزینه‌های این ماه</span>
                <span class="amount"><?= number_format($filtered_total) ?> تومان</span>
            </div>
        <?php else: ?>
            <div class="empty-state">هیچ هزینه‌ای در این ماه ثبت نشده</div>
        <?php endif; ?>
    </div>

</div>
</div>

<!-- ===== مودال رسید ===== -->
<div class="receipt-modal" id="receiptModal" onclick="if(event.target===this) closeReceipt()">
    <div class="modal-content" id="modalContent">
        <img id="receiptImage" src="" alt="رسید">
        <button class="modal-close" onclick="closeReceipt()">بستن</button>
    </div>
</div>

<script>
// ===== آپلود رسید =====
function uploadReceipt(input) {
    const status = document.getElementById('receiptStatus');
    if (!input.files || !input.files[0]) return;
    status.textContent = '⏳';
    status.style.color = '#fcd34d';

    const formData = new FormData();
    formData.append('receipt', input.files[0]);

    fetch('pages/upload_receipt.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            document.getElementById('receiptPath').value = data.filename;
            status.textContent = '✅';
            status.style.color = '#34d399';
        } else {
            status.textContent = '❌';
            status.style.color = '#f87171';
        }
    })
    .catch(() => {
        status.textContent = '❌';
        status.style.color = '#f87171';
    });
}

// ===== نمایش رسید =====
function showReceipt(path) {
    if (!path || path === '' || path === 'null') {
        alert('این هزینه رسید ندارد');
        return;
    }
    const modal = document.getElementById('receiptModal');
    const content = document.getElementById('modalContent');
    const isPdf = path.toLowerCase().endsWith('.pdf');

    content.innerHTML = '<button class="modal-close" onclick="closeReceipt()">بستن</button>';

    if (isPdf) {
        const iframe = document.createElement('iframe');
        iframe.src = path;
        content.insertBefore(iframe, content.firstChild);
    } else {
        const img = document.createElement('img');
        img.src = path;
        img.alt = 'رسید';
        content.insertBefore(img, content.firstChild);
    }
    modal.classList.add('show');
}

function closeReceipt() {
    document.getElementById('receiptModal').classList.remove('show');
}

// ===== حذف هزینه =====
function deleteExpense(id, btn) {
    if (!confirm('آیا از حذف این هزینه اطمینان دارید؟')) return;
    fetch('pages/delete_expense.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({id:id})
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            btn.closest('.expense-item').remove();
            location.reload();
        }
    });
}
</script>