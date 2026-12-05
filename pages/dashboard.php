<?php
require_once "config/database.php";
require_once "includes/jdf.php";

$TARGET = 10000;

// ============================================
// ۰. مونتاژ امروز
// ============================================
$asm_today_row = $pdo->query("
    SELECT 
        COALESCE(SUM(da.assembly_count), 0) AS asm_count,
        COALESCE(SUM(da.assembly_hours), 0) AS asm_hours
    FROM daily_assembly da
    JOIN daily_reports dr ON da.report_id = dr.id
    WHERE DATE(dr.created_at) = CURDATE()
")->fetch();
$asm_today       = (int)$asm_today_row['asm_count'];
$asm_hours_today = (float)$asm_today_row['asm_hours'];

// ============================================
// ۱. تابع عمومی: مدت زمان بدون جمعه
// ============================================
function durationExcludingFridays($startTs, $endTs) {
    if ($startTs >= $endTs) return 0;
    $total = 0;
    $current = $startTs;
    $maxIterations = 1000;
    $i = 0;

    while ($current < $endTs && $i < $maxIterations) {
        $nextMidnight = strtotime(date('Y-m-d', $current) . ' 00:00:00') + 86400;
        $segmentEnd = min($endTs, $nextMidnight);

        // Friday = 5 in PHP (Sunday=0)
        if ((int)date('w', $current) !== 5) {
            $total += ($segmentEnd - $current);
        }

        $current = $segmentEnd;
        $i++;
    }

    return $total;
}

// ============================================
// ۲. محاسبه زمان توقف و زمان فعال فعلی هر بچ
// ============================================
$batches_raw = $pdo->query("
    SELECT b.id, b.status, b.created_at, p.name AS part_name, o.name AS operation_name 
    FROM batches b
    JOIN parts p ON b.part_id = p.id
    JOIN operations o ON b.current_operation_id = o.id
")->fetchAll();

$stops_raw = $pdo->query("SELECT batch_id, stop_time, resume_time FROM batch_stops")->fetchAll();
$batch_stops = [];
foreach ($stops_raw as $s) { $batch_stops[$s['batch_id']][] = $s; }

$batch_times = [];
foreach ($batches_raw as $b) {
    $stopped_seconds = 0;
    $has_stops       = false;
    $last_resume_ts  = null;

    if (isset($batch_stops[$b['id']])) {
        $has_stops = true;
        foreach ($batch_stops[$b['id']] as $stop) {
            $ss = strtotime($stop['stop_time']);
            $se = $stop['resume_time'] ? strtotime($stop['resume_time']) : time();
            $stopped_seconds += durationExcludingFridays($ss, $se);

            if ($stop['resume_time']) {
                $ts = strtotime($stop['resume_time']);
                if ($last_resume_ts === null || $ts > $last_resume_ts) {
                    $last_resume_ts = $ts;
                }
            }
        }
    }

    // ✅ مدت زمان فعال بودن از آخرین resume تا الان (فقط برای بچ‌های دارای توقف)
    $current_active_seconds = 0;
    if ($b['status'] === 'active' && $has_stops && $last_resume_ts !== null) {
        $current_active_seconds = durationExcludingFridays($last_resume_ts, time());
    }

    $batch_times[$b['id']] = [
        'name'                 => $b['part_name'] . ' - ' . $b['operation_name'],
        'status'               => $b['status'],
        'stopped_hours'        => round($stopped_seconds / 3600, 1),
        'current_active_hours' => round($current_active_seconds / 3600, 1),
        'logged_hours'         => 0,
    ];
}

// ============================================
// ۳. ساعت‌های تگ‌شده در گزارش
// ============================================
function hoursToNumber($range) {
    if ($range === '8+') return 8;
    if ($range === '<1' || $range === '0-1') return 1;
    if (strpos($range, '-') !== false) { $p = explode('-', $range); return (float)$p[1]; }
    return (float)$range;
}

$reports = $pdo->query("SELECT batch_activities FROM daily_reports WHERE batch_activities IS NOT NULL AND batch_activities != '[]'")->fetchAll();
foreach ($reports as $r) {
    $acts = json_decode($r['batch_activities'], true);
    if (is_array($acts)) {
        foreach ($acts as $act) {
            if (isset($act['batch_id']) && isset($batch_times[$act['batch_id']])) {
                $batch_times[$act['batch_id']]['logged_hours'] += hoursToNumber($act['hours'] ?? '0');
            }
        }
    }
}

// ============================================
// ۴. داده‌های نمودار فعال/متوقف
// ============================================
$as_labels   = [];
$as_statuses = [];
$as_tagged   = [];
$as_stopped  = [];
$as_current  = [];

foreach ($batch_times as $bt) {
    if ($bt['status'] === 'active' || $bt['status'] === 'stopped') {
        $as_labels[]   = $bt['name'];
        $as_statuses[] = $bt['status'];
        $as_tagged[]   = round($bt['logged_hours'], 1);
        $as_stopped[]  = round($bt['stopped_hours'], 1);
        $as_current[]  = round($bt['current_active_hours'], 1);
    }
}

$as_chart_height = max(320, count($as_labels) * 34 + 70);

// ============================================
// ۵. ساعت‌های ثبت‌شده (ته صفحه)
// ============================================
$logged_all = [];
foreach ($batch_times as $bt) {
    if ($bt['logged_hours'] > 0) $logged_all[] = $bt;
}
usort($logged_all, function($a, $b) {
    return $b['logged_hours'] <=> $a['logged_hours'];
});

$bar_labels = []; $bar_logged = [];
foreach ($logged_all as $bt) {
    $bar_labels[] = $bt['name'];
    $bar_logged[] = $bt['logged_hours'];
}

// ============================================
// ۶. روند روزانه (۲ سال — بدون null)
// ============================================
$assembly_data = $pdo->query("
    SELECT DATE(dr.created_at) as date, 
           SUM(da.assembly_count) as asm_count,
           SUM(da.assembly_hours) as asm_hrs,
           SUM(da.laser_weld_hours) as laser_hrs,
           SUM(da.engraving_hours) as eng_hrs
    FROM daily_assembly da
    JOIN daily_reports dr ON da.report_id = dr.id
    WHERE dr.created_at >= DATE_SUB(CURDATE(), INTERVAL 2 YEAR)
      AND dr.created_at <= DATE_ADD(CURDATE(), INTERVAL 2 YEAR)
      AND DAYOFWEEK(dr.created_at) != 6
    GROUP BY DATE(dr.created_at)
    ORDER BY DATE(dr.created_at) ASC
")->fetchAll();

$asm_labels = []; $asm_values = []; $asm_hours_values = []; $laser_values = []; $engraving_values = [];
foreach ($assembly_data as $ad) {
    $asm_labels[]       = jdate("m/d", strtotime($ad['date']));
    $asm_values[]       = (int)$ad['asm_count'];
    $asm_hours_values[] = (float)$ad['asm_hrs'];   // ✅ بدون null — دقیقاً مثل بقیه
    $laser_values[]     = (float)$ad['laser_hrs'];
    $engraving_values[] = (float)$ad['eng_hrs'];
}

// ============================================
// ۷. ساعت کارکنان
// ============================================
$employee_data = $pdo->query("
    SELECT e.full_name, 
           SUM(CASE WHEN da.attendance_type = 'full_time' THEN 8 ELSE (8 - da.hours_absent) END) as total_hours
    FROM daily_attendance da
    JOIN employees e ON da.employee_id = e.id
    JOIN daily_reports dr ON da.report_id = dr.id
    WHERE dr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY e.id
    ORDER BY total_hours DESC
")->fetchAll();

$emp_labels = []; $emp_values = [];
foreach ($employee_data as $ed) { $emp_labels[] = $ed['full_name']; $emp_values[] = (float)$ed['total_hours']; }

// ============================================
// ۸. موجودی
// ============================================
$final_parts = $pdo->query("SELECT name, quantity FROM final_parts ORDER BY quantity ASC")->fetchAll();
$inv_labels = []; $inv_values = [];
foreach ($final_parts as $fp) { $inv_labels[] = $fp['name']; $inv_values[] = (int)$fp['quantity']; }

// ============================================
// ۹. پرس‌ها
// ============================================
$machines = $pdo->query("SELECT * FROM machines WHERE name LIKE '%پرس%' ORDER BY id")->fetchAll();
$press_status = [];
foreach ($machines as $m) {
    $stmt = $pdo->prepare("
        SELECT b.id AS batch_id, b.status, p.name AS part_name, o.name AS operation_name
        FROM batches b
        JOIN operations o ON b.current_operation_id = o.id
        JOIN parts p ON b.part_id = p.id
        WHERE o.machine_id = ? AND b.status IN ('active', 'stopped')
        ORDER BY b.id DESC LIMIT 1
    ");
    $stmt->execute([$m['id']]);
    $cb = $stmt->fetch();
    $press_status[] = ['name' => $m['name'], 'status' => $cb ? $cb['status'] : 'idle', 'batch' => $cb];
}

// ============================================
// ۱۰. دستگاه‌ها
// ============================================
$batch_machine_map = [];
$bm_query = $pdo->query("
    SELECT b.id AS batch_id, m.name AS machine_name
    FROM batches b
    JOIN operations o ON b.current_operation_id = o.id
    JOIN machines m ON o.machine_id = m.id
")->fetchAll();
foreach ($bm_query as $bm) { $batch_machine_map[$bm['batch_id']] = $bm['machine_name']; }

$machine_usage = [];
foreach ($reports as $r) {
    $acts = json_decode($r['batch_activities'], true);
    if (is_array($acts)) {
        foreach ($acts as $act) {
            if (isset($act['batch_id']) && isset($batch_machine_map[$act['batch_id']])) {
                $m_name = $batch_machine_map[$act['batch_id']];
                $hrs = hoursToNumber($act['hours'] ?? '0');
                if (!isset($machine_usage[$m_name])) $machine_usage[$m_name] = 0;
                $machine_usage[$m_name] += $hrs;
            }
        }
    }
}
arsort($machine_usage);
$mu_labels = array_keys($machine_usage);
$mu_values = array_values($machine_usage);

// ============================================
// ۱۱. آمار کلی
// ============================================
$total_batches        = count($batches_raw);
$total_logged_hours   = array_sum(array_column($batch_times, 'logged_hours'));
$total_assembly       = array_sum(array_filter($asm_values, function($v) { return $v !== null; }));
$total_assembly_hours = array_sum(array_filter($asm_hours_values, function($v) { return $v !== null; }));
$total_inventory      = array_sum($inv_values);
?>

<style>
.dash-header { margin-bottom: 25px; }
.dash-header h1 { margin: 0; font-size: 24px; color: #e5e7eb; }
.dash-header p { margin: 4px 0 0; color: #6b7280; font-size: 13px; }

.kpi-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 15px; margin-bottom: 25px; }
.kpi-card { background: #1b2420; border-radius: 12px; padding: 20px; text-align: center; border: 1px solid rgba(255,255,255,0.05); }
.kpi-card .icon { font-size: 24px; margin-bottom: 5px; }
.kpi-card .num { font-size: 28px; font-weight: 700; color: #34d399; margin: 5px 0; }
.kpi-card .num.blue   { color: #60a5fa; }
.kpi-card .num.yellow { color: #f59e0b; }
.kpi-card .num.purple { color: #a78bfa; }
.kpi-card .num.pink   { color: #f472b6; }
.kpi-card .label { font-size: 12px; color: #9ca3af; }
.kpi-card .sub   { font-size: 11px; color: #6b7280; margin-top: 4px; }

.press-panel-container { margin-bottom: 30px; }
.press-panel-container h2 { font-size: 18px; color: #e5e7eb; margin-bottom: 15px; font-weight: 600; display: flex; align-items: center; gap: 8px;}

.press-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 15px; }
.press-card { background: #0f1412; border-radius: 10px; padding: 15px 20px; display: flex; align-items: center; gap: 15px; border: 1px solid #2a3b32; box-shadow: inset 0 0 20px rgba(0,0,0,0.5); transition: 0.3s; position: relative; }
.press-led { width: 18px; height: 18px; border-radius: 50%; flex-shrink: 0; }
.press-card.active { border-color: rgba(34, 197, 94, 0.3); }
.press-card.active .press-led { background: #22c55e; box-shadow: 0 0 12px #22c55e, inset 0 0 5px #166534; animation: blink-green 2s infinite; }
.press-card.stopped { border-color: rgba(220, 38, 38, 0.3); background: #1a0f0f; }
.press-card.stopped .press-led { background: #ef4444; box-shadow: 0 0 12px #ef4444, inset 0 0 5px #7f1d1d; }
.press-card.idle { border-color: #2a3b32; opacity: 0.7; }
.press-card.idle .press-led { background: #4b5563; box-shadow: inset 0 0 5px #000; }
@keyframes blink-green { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; box-shadow: 0 0 4px #22c55e; } }

.press-info { flex: 1; min-width: 0; }
.press-title { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; }
.press-title h3 { margin: 0; font-size: 15px; color: #e5e7eb; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.press-status-text { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; padding: 2px 8px; border-radius: 4px; }
.active .press-status-text  { color: #4ade80; background: rgba(74, 222, 128, 0.1); }
.stopped .press-status-text { color: #f87171; background: rgba(248, 113, 113, 0.1); }
.idle .press-status-text    { color: #9ca3af; background: rgba(156, 163, 175, 0.1); }
.press-detail { font-size: 12px; color: #9ca3af; line-height: 1.4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.press-detail span { color: #d1d5db; }

.charts-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
.chart-card { background: #1b2420; border-radius: 16px; padding: 20px; border: 1px solid rgba(255,255,255,0.05); display: flex; flex-direction: column; }
.chart-card h3 { margin: 0 0 15px; font-size: 16px; color: #e5e7eb; font-weight: 600; }
.chart-card .canvas-wrapper { position: relative; flex: 1; min-height: 350px; width: 100%; }
.chart-card.chart-tall .canvas-wrapper { min-height: 500px; }

.chart-card.chart-simple {
    background: #1b2420;
    border: 1px solid rgba(255,255,255,0.05);
    border-radius: 12px;
    padding: 18px;
}
.chart-card.chart-simple h3 {
    margin: 0 0 14px;
    font-size: 15px;
    color: #e5e7eb;
    font-weight: 600;
    padding-bottom: 10px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
}

.as-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    justify-content: flex-end;
    align-items: center;
    margin-bottom: 10px;
    font-size: 12px;
    color: #9ca3af;
}
.as-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
}
.as-dot {
    width: 10px; height: 10px;
    border-radius: 2px;
    flex-shrink: 0;
}
.as-dot.tagged  { background: #10b981; }
.as-dot.stopped { background: #f87171; }
.as-dot.current { background: #34d399; box-shadow: 0 0 6px #34d399; }

.chart-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 1;
    min-height: 320px;
    color: #6b7280;
    font-size: 14px;
    text-align: center;
    padding: 20px;
}

@media(max-width: 1200px) { .kpi-grid { grid-template-columns: repeat(3, 1fr); } }
@media(max-width: 1000px) { 
    .kpi-grid { grid-template-columns: repeat(2, 1fr); } 
    .charts-row-2 { grid-template-columns: 1fr; } 
    .chart-card .canvas-wrapper { min-height: 350px; } 
    .chart-card.chart-tall .canvas-wrapper { min-height: 420px; }
    .as-legend { justify-content: center; }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="main">

    <div class="dash-header">
        <h1>🎯 تابلو فرمان تولید</h1>
        <p>Rotor Control v0.1 — <?= jdate("l، j F Y H:i", time()) ?></p>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="icon">📦</div>
            <div class="num"><?= $total_batches ?></div>
            <div class="label">کل بچ‌های ثبت‌شده</div>
        </div>
        <div class="kpi-card">
            <div class="icon">⏱️</div>
            <div class="num blue"><?= number_format($total_logged_hours) ?>h</div>
            <div class="label">مجموع ساعت تگ‌های گزارش</div>
        </div>
        <div class="kpi-card">
            <div class="icon">🔧</div>
            <div class="num pink"><?= number_format($asm_today) ?></div>
            <div class="label">مونتاژ امروز (عدد)</div>
            <div class="sub">⏱ <?= number_format($asm_hours_today, 1) ?> ساعت</div>
        </div>
        <div class="kpi-card">
            <div class="icon">🏭</div>
            <div class="num yellow"><?= number_format($total_assembly) ?></div>
            <div class="label">مجموع مونتاژ (بدون جمعه)</div>
        </div>
        <div class="kpi-card">
            <div class="icon">📊</div>
            <div class="num purple"><?= number_format($total_inventory) ?></div>
            <div class="label">مجموع موجودی انبار</div>
        </div>
    </div>

    <div class="press-panel-container">
        <h2>⚙️ وضعیت پرس‌ها</h2>
        <div class="press-grid">
            <?php foreach($press_status as $press): ?>
                <div class="press-card <?= $press['status'] ?>">
                    <div class="press-led"></div>
                    <div class="press-info">
                        <div class="press-title">
                            <h3><?= htmlspecialchars($press['name']) ?></h3>
                            <span class="press-status-text">
                                <?php 
                                    if($press['status'] == 'active') echo 'ACTIVE';
                                    elseif($press['status'] == 'stopped') echo 'STOP';
                                    else echo 'IDLE';
                                ?>
                            </span>
                        </div>
                        <div class="press-detail">
                            <?php if($press['status'] != 'idle'): ?>
                                <span><?= htmlspecialchars($press['batch']['part_name']) ?></span> | <?= htmlspecialchars($press['batch']['operation_name']) ?>
                            <?php else: ?>
                                بدون بچ روی دستگاه
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ✅ ردیف ۱: نمودار ۳ بخشی + روند روزانه -->
    <div class="charts-row-2">
        <div class="chart-card chart-simple">
            <h3>🏭 زمان تگ‌شده، متوقف و فعال فعلی بچ‌های در جریان</h3>
            
            <?php if (empty($as_labels)): ?>
                <div class="chart-empty">هیچ بچ فعال یا متوقفی وجود ندارد</div>
            <?php else: ?>
                <div class="as-legend">
                    <span class="as-legend-item"><span class="as-dot tagged"></span> تگ‌شده (کار)</span>
                    <span class="as-legend-item"><span class="as-dot stopped"></span> متوقف (بدون جمعه)</span>
                    <span class="as-legend-item"><span class="as-dot current"></span> فعال فعلی (از آخرین شروع)</span>
                </div>
                <div class="canvas-wrapper" style="min-height: <?= $as_chart_height ?>px;">
                    <canvas id="activeStoppedChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="chart-card chart-tall">
            <h3>📈 روند کارهای روزانه (۲ سال اخیر)</h3>
            <div class="canvas-wrapper"><canvas id="multiTaskChart"></canvas></div>
        </div>
    </div>

    <div class="charts-row-2">
        <div class="chart-card">
            <h3>👥 مجموع ساعت کارکرد کارکنان (۳۰ روز اخیر)</h3>
            <div class="canvas-wrapper"><canvas id="employeeChart"></canvas></div>
        </div>
        <div class="chart-card">
            <h3>⚙️ میزان استفاده از دستگاه‌ها</h3>
            <div class="canvas-wrapper"><canvas id="machineUsageChart"></canvas></div>
        </div>
    </div>

    <div class="charts-row-2">
        <div class="chart-card">
            <h3>📊 موجودی قطعات (نسبت به هدف <?= number_format($TARGET) ?>)</h3>
            <div class="canvas-wrapper"><canvas id="inventoryChart"></canvas></div>
        </div>
        <div class="chart-card">
            <h3>⏱️ ساعت‌های ثبت‌شده در تگ‌های گزارش</h3>
            <?php if (empty($bar_labels)): ?>
                <div class="chart-empty">هنوز هیچ ساعتی در گزارش‌ها ثبت نشده</div>
            <?php else: ?>
                <div class="canvas-wrapper"><canvas id="batchChart"></canvas></div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
Chart.defaults.color = '#9ca3af';
Chart.defaults.font.family = 'tahoma';
Chart.defaults.font.size = 13;
Chart.defaults.scale.grid.color = 'rgba(255, 255, 255, 0.05)';

// ============================================
// ۱. نمودار سه‌بخشی: تگ + توقف + فعال فعلی
// ============================================
<?php if (!empty($as_labels)): ?>
(function() {
    const asStatuses = <?= json_encode($as_statuses) ?>;

    // پلاگین: نمایش مجموع ساعت در انتهای میله
    const totalLabelsPlugin = {
        id: 'totalLabels',
        afterDatasetsDraw: function(chart) {
            const ctx = chart.ctx;
            const meta = chart.getDatasetMeta(2); // آخرین dataset
            if (!meta || !meta.data) return;

            meta.data.forEach(function(bar, index) {
                const tagged  = chart.data.datasets[0].data[index] || 0;
                const stopped = chart.data.datasets[1].data[index] || 0;
                const current = chart.data.datasets[2].data[index] || 0;
                const total   = tagged + stopped + current;

                if (total > 0.05) {
                    ctx.save();
                    ctx.textBaseline = 'middle';
                    ctx.textAlign = 'left';
                    ctx.font = 'bold 12px tahoma';
                    ctx.fillStyle = '#e5e7eb';
                    ctx.fillText(total.toFixed(1) + 'h', bar.x + 8, bar.y);
                    ctx.restore();
                }
            });
        }
    };

    new Chart(document.getElementById('activeStoppedChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($as_labels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                {
                    label: 'تگ‌شده (کار)',
                    data: <?= json_encode($as_tagged) ?>,
                    backgroundColor: 'rgba(16, 185, 129, 0.9)',
                    borderColor: '#10b981',
                    borderWidth: 0,
                    borderRadius: 3,
                    borderSkipped: false
                },
                {
                    label: 'متوقف',
                    data: <?= json_encode($as_stopped) ?>,
                    backgroundColor: 'rgba(248, 113, 113, 0.9)',
                    borderColor: '#f87171',
                    borderWidth: 0,
                    borderRadius: 3,
                    borderSkipped: false
                },
                {
                    label: 'فعال فعلی',
                    data: <?= json_encode($as_current) ?>,
                    backgroundColor: 'rgba(52, 211, 153, 1)',
                    borderColor: '#34d399',
                    borderWidth: 0,
                    borderRadius: 3,
                    borderSkipped: false
                }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 400 },
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { right: 45 } },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(15, 20, 18, 0.97)',
                    titleColor: '#d1fae5',
                    titleFont: { size: 13, weight: 'bold', family: 'tahoma' },
                    bodyColor: '#d1d5db',
                    bodyFont: { size: 12, family: 'tahoma' },
                    footerColor: '#9ca3af',
                    footerFont: { size: 11, family: 'tahoma', weight: 'normal' },
                    padding: 12,
                    cornerRadius: 8,
                    borderColor: 'rgba(52, 211, 153, 0.3)',
                    borderWidth: 1,
                    boxPadding: 5,
                    filter: function(item) {
                        if (item.datasetIndex === 2 && (item.raw === 0 || item.raw == null)) return false;
                        return true;
                    },
                    callbacks: {
                        title: function(items) {
                            return '📦 ' + items[0].label;
                        },
                        label: function(context) {
                            const v = (context.raw || 0).toFixed(1);
                            if (context.datasetIndex === 0) return '  🟢 تگ‌شده: ' + v + ' ساعت';
                            if (context.datasetIndex === 1) return '  🔴 متوقف: ' + v + ' ساعت';
                            if (context.datasetIndex === 2) return '  ⚡ فعال فعلی: ' + v + ' ساعت';
                            return '';
                        },
                        footer: function(items) {
                            const ds = items[0].chart.data.datasets;
                            const idx = items[0].dataIndex;
                            const total = (ds[0].data[idx] || 0) + (ds[1].data[idx] || 0) + (ds[2].data[idx] || 0);
                            return 'مجموع: ' + total.toFixed(1) + ' ساعت';
                        }
                    }
                }
            },
            scales: {
                x: {
                    stacked: true,
                    beginAtZero: true,
                    grid: { color: 'rgba(255, 255, 255, 0.04)' },
                    ticks: { color: '#6b7280', font: { size: 11 }, callback: function(v) { return v + 'h'; } },
                    title: { display: true, text: 'ساعت', color: '#9ca3af', font: { size: 12 } }
                },
                y: {
                    stacked: true,
                    grid: { display: false },
                    ticks: {
                        color: '#d1d5db',
                        font: { size: 12, weight: '600' },
                        padding: 6,
                        callback: function(value, index) {
                            const emoji = asStatuses[index] === 'active' ? '🟢' : '🔴';
                            return emoji + ' ' + this.getLabelForValue(value);
                        }
                    }
                }
            }
        },
        plugins: [totalLabelsPlugin]
    });
})();
<?php endif; ?>

// ============================================
// ۲. روند روزانه (بدون null)
// ============================================
new Chart(document.getElementById('multiTaskChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($asm_labels) ?>,
        datasets: [
            {
                type: 'bar',
                label: 'مونتاژ (عدد)',
                data: <?= json_encode($asm_values) ?>,
                backgroundColor: 'rgba(252, 211, 77, 0.5)',
                borderColor: '#fcd34d', borderWidth: 1, borderRadius: 4,
                yAxisID: 'y', order: 3
            },
            {
                type: 'line',
                label: 'مونتاژ (ساعت)',
                data: <?= json_encode($asm_hours_values) ?>,
                borderColor: '#f472b6', backgroundColor: 'rgba(244, 114, 182, 0.15)',
                borderWidth: 2, tension: 0.3, pointRadius: 3,
                spanGaps: true,
                yAxisID: 'y1', order: 1
            },
            {
                type: 'line',
                label: 'جوش لیزر (ساعت)',
                data: <?= json_encode($laser_values) ?>,
                borderColor: '#60a5fa', backgroundColor: 'rgba(96, 165, 250, 0.1)',
                borderWidth: 2, tension: 0.3, pointRadius: 3,
                spanGaps: true,
                yAxisID: 'y1', order: 2
            },
            {
                type: 'line',
                label: 'پروانه-پولیش-حک-بسته‌بندی (ساعت)',
                data: <?= json_encode($engraving_values) ?>,
                borderColor: '#f87171', backgroundColor: 'rgba(248, 113, 113, 0.1)',
                borderWidth: 2, tension: 0.3, pointRadius: 3,
                spanGaps: true,
                yAxisID: 'y1', order: 2
            }
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'top' } },
        scales: {
            x: { 
                ticks: { 
                    autoSkip: true, 
                    maxRotation: 90, 
                    minRotation: 45,
                    autoSkipPadding: 15
                } 
            },
            y:  { type: 'linear', display: true, position: 'left',  title: { display: true, text: 'تعداد مونتاژ' }, beginAtZero: true },
            y1: { type: 'linear', display: true, position: 'right', title: { display: true, text: 'ساعت' },         beginAtZero: true, grid: { drawOnChartArea: false } }
        }
    }
});

// ============================================
// ۳. کارکنان
// ============================================
new Chart(document.getElementById('employeeChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($emp_labels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{ 
            label: 'مجموع ساعت کارکرد', 
            data: <?= json_encode($emp_values) ?>, 
            backgroundColor: 'rgba(167, 139, 250, 0.8)', 
            borderColor: '#a78bfa', 
            borderWidth: 1, 
            borderRadius: 4 
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, title: { display: true, text: 'ساعت' } } }
    }
});

// ============================================
// ۴. دستگاه‌ها
// ============================================
new Chart(document.getElementById('machineUsageChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($mu_labels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{ 
            label: 'ساعت کارکرد دستگاه', 
            data: <?= json_encode($mu_values) ?>, 
            backgroundColor: 'rgba(245, 158, 11, 0.8)', 
            borderColor: '#f59e0b', 
            borderWidth: 1, 
            borderRadius: 4 
        }]
    },
    options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { 
            legend: { display: false }, 
            tooltip: { callbacks: { label: function(c) { return ' ساعت: ' + c.raw; } } } 
        },
        scales: { x: { beginAtZero: true, title: { display: true, text: 'ساعت (h)' } } }
    }
});

// ============================================
// ۵. موجودی
// ============================================
new Chart(document.getElementById('inventoryChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($inv_labels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'موجودی',
            data: <?= json_encode($inv_values) ?>,
            backgroundColor: function(ctx) { 
                const v = ctx.raw; 
                if (v === 0) return 'rgba(220, 38, 38, 0.9)'; 
                if (v < 500) return 'rgba(245, 158, 11, 0.8)'; 
                return 'rgba(52, 211, 153, 0.4)'; 
            },
            borderColor: function(ctx) { 
                const v = ctx.raw; 
                if (v === 0) return '#dc2626'; 
                if (v < 500) return '#f59e0b'; 
                return '#34d399'; 
            },
            borderWidth: 2, borderRadius: 4
        }]
    },
    options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true, max: <?= $TARGET ?>, grid: { color: 'rgba(255, 255, 255, 0.05)' } } }
    }
});

// ============================================
// ۶. ساعت‌های تگ‌شده (ته صفحه)
// ============================================
<?php if (!empty($bar_labels)): ?>
new Chart(document.getElementById('batchChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($bar_labels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'ساعت ثبت‌شده در گزارش',
            data: <?= json_encode($bar_logged) ?>,
            backgroundColor: 'rgba(52, 211, 153, 0.8)',
            borderColor: '#34d399', 
            borderWidth: 1, 
            borderRadius: 4
        }]
    },
    options: {
        indexAxis: 'y', 
        responsive: true, 
        maintainAspectRatio: false,
        plugins: { 
            legend: { display: false }, 
            tooltip: { callbacks: { label: function(c) { return ' ساعت: ' + c.raw.toFixed(1); } } } 
        },
        scales: { x: { beginAtZero: true, title: { display: true, text: 'ساعت (h)' } } }
    }
});
<?php endif; ?>
</script>