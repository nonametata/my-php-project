<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/jdf.php";

$today = date('Y-m-d');

// ===== دریافت فروش‌های امروز =====
$stmt = $pdo->prepare("SELECT * FROM sales WHERE sale_date = ? ORDER BY created_at DESC");
$stmt->execute([$today]);
$today_sales = $stmt->fetchAll();

// ===== دریافت کل فروش‌ها =====
$all_sales = $pdo->query("SELECT * FROM sales ORDER BY sale_date DESC, created_at DESC LIMIT 100")->fetchAll();

// محاسبه مبلغ کل
foreach ($today_sales as &$sale) {
    $sale['net_qty'] = $sale['quantity'] - $sale['returned'];
    $sale['total_amount'] = $sale['net_qty'] * $sale['price_per_unit'];
}
unset($sale);

foreach ($all_sales as &$sale) {
    $sale['net_qty'] = $sale['quantity'] - $sale['returned'];
    $sale['total_amount'] = $sale['net_qty'] * $sale['price_per_unit'];
}
unset($sale);

// مجموع‌ها
$today_total_qty = array_sum(array_column($today_sales, 'net_qty'));
$today_total_amount = array_sum(array_column($today_sales, 'total_amount'));
$total_sales_qty = array_sum(array_column($all_sales, 'net_qty'));
$total_sales_amount = array_sum(array_column($all_sales, 'total_amount'));

// دریافت قطعات نهایی
$final_parts = $pdo->query("SELECT * FROM final_parts ORDER BY id")->fetchAll();

$success_msg = isset($_GET['success']) ? '✅ فروش با موفقیت ثبت شد' : '';
$error_msg = isset($_GET['error']) && isset($_GET['msg']) ? '❌ ' . htmlspecialchars(urldecode($_GET['msg'])) : '';
?>

<style>
/* ===== استایل صنعتی ===== */
.sales-page { max-width: 1200px; margin: 0 auto; }
.sales-page h1 { font-size: 24px; font-weight: 700; margin-bottom: 2px; color: #e8edeb; }
.sales-page .sub { color: #6b7280; font-size: 14px; margin-bottom: 24px; }

.stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 24px;
}
.stat-card {
    background: #1b2420;
    padding: 16px 18px;
    border-radius: 10px;
    text-align: center;
    border: 1px solid #26342d;
    transition: 0.2s;
}
.stat-card:hover { border-color: #3a5a4a; }
.stat-card .num { font-size: 28px; font-weight: 700; }
.stat-card .num.green { color: #34d399; }
.stat-card .num.blue { color: #60a5fa; }
.stat-card .num.yellow { color: #f59e0b; }
.stat-card .num.red { color: #f87171; }
.stat-card .label { color: #6b7280; font-size: 12px; margin-top: 4px; }

.sale-form {
    background: #151a18;
    padding: 20px 24px;
    border-radius: 12px;
    margin-bottom: 24px;
    border: 1px solid #26342d;
}
.sale-form .form-title { font-size: 16px; font-weight: 600; color: #e5e7eb; margin-bottom: 16px; }
.sale-form .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr 0.8fr 0.5fr;
    gap: 12px;
    align-items: end;
}
.sale-form .form-group label { color: #6b7280; font-size: 11px; display: block; margin-bottom: 4px; font-weight: 500; }
.sale-form .form-group input,
.sale-form .form-group select {
    width: 100%;
    padding: 6px 10px;
    border-radius: 6px;
    border: 1px solid #26342d;
    background: #0f1814;
    color: white;
    font-size: 13px;
    box-sizing: border-box;
    transition: 0.2s;
}
.sale-form .form-group input:focus,
.sale-form .form-group select:focus {
    border-color: #25c45a;
    outline: none;
    box-shadow: 0 0 0 2px rgba(37, 196, 90, 0.15);
}
.sale-form .btn-submit {
    background: #25c45a;
    border: none;
    padding: 6px 20px;
    border-radius: 6px;
    color: #102018;
    font-weight: 600;
    cursor: pointer;
    font-size: 13px;
    height: 34px;
    transition: 0.2s;
}
.sale-form .btn-submit:hover { background: #1fa653; transform: scale(1.02); }

.parts-stock {
    background: #101513;
    border-radius: 10px;
    padding: 12px 16px;
    margin: 16px 0;
    border: 1px solid #1a2420;
}
.parts-stock .stock-title { color: #6b7280; font-size: 12px; margin-bottom: 8px; }
.parts-stock .stock-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
    gap: 6px;
}
.parts-stock .stock-item {
    display: flex;
    justify-content: space-between;
    padding: 4px 10px;
    background: #1b2420;
    border-radius: 4px;
    font-size: 12px;
    color: #d1d5db;
    border: 1px solid transparent;
}
.parts-stock .stock-item .qty { color: #34d399; font-weight: 600; }

.sale-list {
    background: #101513;
    border-radius: 10px;
    padding: 4px 0;
    border: 1px solid #1a2420;
}
.sale-item {
    display: grid;
    grid-template-columns: 0.6fr 0.8fr 1fr 0.7fr 0.7fr 1fr 0.7fr 0.4fr;
    padding: 8px 16px;
    border-bottom: 1px solid #1a2420;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    transition: 0.15s;
}
.sale-item:hover { background: #1b2420; }
.sale-item .date { color: #6b7280; font-size: 11px; }
.sale-item .qty { color: #34d399; font-weight: 600; }
.sale-item .price { color: #fcd34d; font-weight: 500; }
.sale-item .returned { color: #f87171; }
.sale-item .net { color: #60a5fa; font-weight: 600; }
.sale-item .total { color: #e5e7eb; font-weight: 500; }
.sale-item .warranty { color: #9ca3af; font-size: 11px; font-weight: 300; }
.sale-item .actions { display: flex; gap: 4px; justify-content: flex-end; }
.sale-item .actions button {
    background: transparent;
    border: none;
    color: #6b7280;
    cursor: pointer;
    font-size: 14px;
    padding: 2px 6px;
    border-radius: 4px;
    transition: 0.2s;
}
.sale-item .actions .edit-btn:hover { background: #203528; color: #34d399; }
.sale-item .actions .del-btn:hover { background: #7f1d1d; color: #fca5a5; }

.sale-item.editing .qty input,
.sale-item.editing .price input,
.sale-item.editing .returned input,
.sale-item.editing .warranty input {
    background: #0f1814;
    border: 1px solid #25c45a;
    border-radius: 4px;
    color: white;
    padding: 2px 4px;
    width: 55px;
}
.sale-item.editing .warranty input { width: 80px; }

.sale-total {
    display: flex;
    justify-content: space-between;
    padding: 10px 16px;
    border-top: 2px solid #25c45a;
    font-weight: 600;
    font-size: 14px;
}
.sale-total .label { color: #9ca3af; }
.sale-total .amount { color: #f87171; }

.empty-state { text-align: center; padding: 30px; color: #6b7280; font-size: 14px; }

@media(max-width: 900px) {
    .stat-grid { grid-template-columns: repeat(2, 1fr); }
    .sale-form .form-row { grid-template-columns: 1fr 1fr; gap: 8px; }
    .sale-item { grid-template-columns: 1fr 1fr; gap: 4px; }
}
@media(max-width: 600px) {
    .stat-grid { grid-template-columns: 1fr; }
    .sale-form .form-row { grid-template-columns: 1fr; }
}
</style>

<div class="main">
<div class="sales-page">

    <h1>⚙️ مدیریت فروش</h1>
    <div class="sub">ثبت و کنترل فروش قطعات نهایی</div>

    <?php if ($success_msg): ?>
        <div style="background:#064e3b;padding:12px 18px;border-radius:8px;margin-bottom:20px;color:#34d399;border-right:4px solid #34d399;"><?= $success_msg ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div style="background:#7f1d1d;padding:12px 18px;border-radius:8px;margin-bottom:20px;color:#fca5a5;border-right:4px solid #f87171;"><?= $error_msg ?></div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card"><div class="num blue"><?= count($all_sales) ?></div><div class="label">تعداد کل فروش</div></div>
        <div class="stat-card"><div class="num green"><?= number_format($total_sales_qty) ?></div><div class="label">کل قطعات فروخته شده (واقعی)</div></div>
        <div class="stat-card"><div class="num yellow"><?= number_format($today_total_qty) ?></div><div class="label">فروش امروز (واقعی)</div></div>
        <div class="stat-card"><div class="num blue"><?= number_format($total_sales_amount) ?></div><div class="label">کل مبلغ فروش (تومان)</div></div>
    </div>

    <div class="sale-form">
        <div class="form-title">➕ ثبت فروش جدید</div>
        <form method="POST" action="pages/add_sale.php">
            <div class="form-row">
                <div class="form-group">
                    <label>تعداد فروش</label>
                    <input type="number" name="quantity" placeholder="۰" required min="1">
                </div>
                <div class="form-group">
                    <label>قیمت هر عدد (تومان)</label>
                    <input type="number" name="price_per_unit" placeholder="۰" step="1000">
                </div>
                <div class="form-group">
                    <label>برگشتی</label>
                    <input type="number" name="returned" placeholder="۰" min="0" value="0">
                </div>
                <div class="form-group">
                    <label>سری گارانتی</label>
                    <input type="text" name="warranty_serial" placeholder="اختیاری">
                </div>
                <div class="form-group">
                    <label>تاریخ</label>
                    <input type="date" name="sale_date" value="<?= date('Y-m-d') ?>">
                </div>
                <button type="submit" class="btn-submit">ثبت فروش</button>
            </div>
            <div style="margin-top:8px;">
                <label style="color:#6b7280;font-size:11px;">توضیحات (اختیاری)</label>
                <input type="text" name="description" placeholder="توضیحات..." style="width:100%;padding:4px 8px;border-radius:4px;border:1px solid #26342d;background:#0f1814;color:white;font-size:12px;box-sizing:border-box;">
            </div>
        </form>
    </div>

    <div class="parts-stock">
        <div class="stock-title">📦 موجودی قطعات نهایی</div>
        <div class="stock-grid">
            <?php foreach ($final_parts as $part): ?>
                <div class="stock-item">
                    <span><?= htmlspecialchars($part['name']) ?></span>
                    <span class="qty"><?= number_format($part['quantity']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <h3 style="font-size:15px;margin:20px 0 8px;color:#9ca3af;">📋 فروش‌های امروز (<?= count($today_sales) ?> مورد)</h3>
    <div class="sale-list">
        <?php if (count($today_sales) > 0): ?>
            <?php foreach ($today_sales as $sale): ?>
                <div class="sale-item" data-id="<?= $sale['id'] ?>">
                    <span class="date"><?= jdate("H:i", strtotime($sale['created_at'])) ?></span>
                    <span class="qty"><?= number_format($sale['quantity']) ?></span>
                    <span class="price"><?= number_format($sale['price_per_unit']) ?></span>
                    <span class="returned"><?= $sale['returned'] ?></span>
                    <span class="net"><?= number_format($sale['net_qty']) ?></span>
                    <span class="total"><?= number_format($sale['total_amount']) ?></span>
                    <span class="warranty"><?= htmlspecialchars($sale['warranty_serial'] ?: '-') ?></span>
                    <div class="actions">
                        <button class="edit-btn" onclick="editSale(this)">✏️</button>
                        <button class="del-btn" onclick="deleteSale(<?= $sale['id'] ?>, this)">🗑️</button>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="sale-total">
                <span class="label">جمع فروش امروز</span>
                <span class="amount"><?= number_format($today_total_qty) ?> قطعه (مبلغ: <?= number_format($today_total_amount) ?> تومان)</span>
            </div>
        <?php else: ?>
            <div class="empty-state">هیچ فروشی برای امروز ثبت نشده</div>
        <?php endif; ?>
    </div>

    <h3 style="font-size:15px;margin:20px 0 8px;color:#9ca3af;">📊 کل فروش‌ها (<?= count($all_sales) ?> مورد)</h3>
    <div class="sale-list" style="max-height:400px;overflow-y:auto;">
        <?php if (count($all_sales) > 0): ?>
            <?php foreach ($all_sales as $sale): ?>
                <div class="sale-item" data-id="<?= $sale['id'] ?>">
                    <span class="date"><?= jdate("Y/m/d", strtotime($sale['sale_date'])) ?></span>
                    <span class="qty"><?= number_format($sale['quantity']) ?></span>
                    <span class="price"><?= number_format($sale['price_per_unit']) ?></span>
                    <span class="returned"><?= $sale['returned'] ?></span>
                    <span class="net"><?= number_format($sale['net_qty']) ?></span>
                    <span class="total"><?= number_format($sale['total_amount']) ?></span>
                    <span class="warranty"><?= htmlspecialchars($sale['warranty_serial'] ?: '-') ?></span>
                    <div class="actions">
                        <button class="edit-btn" onclick="editSale(this)">✏️</button>
                        <button class="del-btn" onclick="deleteSale(<?= $sale['id'] ?>, this)">🗑️</button>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="sale-total">
                <span class="label">جمع کل فروش</span>
                <span class="amount"><?= number_format($total_sales_qty) ?> قطعه (مبلغ: <?= number_format($total_sales_amount) ?> تومان)</span>
            </div>
        <?php else: ?>
            <div class="empty-state">هیچ فروشی ثبت نشده</div>
        <?php endif; ?>
    </div>

</div>
</div>

<script>
function editSale(btn) {
    const row = btn.closest('.sale-item');
    if (row.classList.contains('editing')) {
        const id = row.dataset.id;
        const qty = parseInt(row.querySelector('.qty input').value);
        const price = parseFloat(row.querySelector('.price input').value);
        const returned = parseInt(row.querySelector('.returned input').value);
        const warranty = row.querySelector('.warranty input').value;

        if (isNaN(qty) || qty <= 0) {
            alert('تعداد باید بیشتر از صفر باشد');
            return;
        }
        if (returned > qty) {
            alert('تعداد برگشتی نمی‌تواند از تعداد فروش بیشتر باشد');
            return;
        }

        fetch('pages/update_sale.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id: id,
                quantity: qty,
                price_per_unit: price,
                returned: returned,
                warranty_serial: warranty
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('خطا: ' + data.message);
            }
        })
        .catch(() => alert('خطا در ارتباط با سرور'));
        return;
    }

    row.classList.add('editing');
    const qtySpan = row.querySelector('.qty');
    const priceSpan = row.querySelector('.price');
    const returnedSpan = row.querySelector('.returned');
    const netSpan = row.querySelector('.net');
    const warrantySpan = row.querySelector('.warranty');

    const qtyVal = parseInt(qtySpan.textContent.replace(/,/g, ''));
    const priceVal = parseFloat(priceSpan.textContent.replace(/,/g, ''));
    const returnedVal = parseInt(returnedSpan.textContent.replace(/,/g, ''));
    const warrantyVal = warrantySpan.textContent.trim() === '-' ? '' : warrantySpan.textContent;

    qtySpan.innerHTML = `<input type="number" class="qty" value="${qtyVal}" min="1" style="width:60px;">`;
    priceSpan.innerHTML = `<input type="number" class="price" value="${priceVal}" step="1000" style="width:80px;">`;
    returnedSpan.innerHTML = `<input type="number" class="returned" value="${returnedVal}" min="0" style="width:50px;">`;
    warrantySpan.innerHTML = `<input type="text" class="warranty" value="${warrantyVal}" style="width:80px;">`;
    netSpan.innerHTML = `<span style="color:#6b7280;">${qtyVal - returnedVal}</span>`;

    btn.textContent = '💾';
    btn.style.color = '#34d399';
}

function deleteSale(id, btn) {
    if (!confirm('آیا از حذف این فروش اطمینان دارید؟\nموجودی قطعات نیز بازگردانده می‌شود.')) return;
    fetch('pages/delete_sale.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: id })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('خطا: ' + data.message);
        }
    })
    .catch(() => alert('خطا در ارتباط با سرور'));
}
</script>