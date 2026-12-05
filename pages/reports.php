<?php
require_once "config/database.php";
require_once "includes/jdf.php";

$today = date('Y-m-d');

$today_report = $pdo->prepare("
    SELECT * FROM daily_reports 
    WHERE DATE(created_at) = ? 
    ORDER BY created_at DESC 
    LIMIT 1
");
$today_report->execute([$today]);
$today_report = $today_report->fetch();

$active_batches = $pdo->query("
    SELECT 
        batches.id,
        batches.input_quantity,
        parts.name AS part_name,
        operations.name AS operation_name,
        machines.name AS machine_name
    FROM batches
    JOIN parts ON batches.part_id = parts.id
    JOIN operations ON batches.current_operation_id = operations.id
    JOIN machines ON operations.machine_id = machines.id
    WHERE batches.status = 'active'
    ORDER BY parts.name
")->fetchAll();

$employees = $pdo->query("SELECT * FROM employees WHERE is_active = 1")->fetchAll();

$today_attendance = [];
if ($today_report) {
    $stmt = $pdo->prepare("SELECT * FROM daily_attendance WHERE report_id = ?");
    $stmt->execute([$today_report['id']]);
    $today_attendance = $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
}

$today_assembly = null;
if ($today_report) {
    $stmt = $pdo->prepare("SELECT * FROM daily_assembly WHERE report_id = ?");
    $stmt->execute([$today_report['id']]);
    $today_assembly = $stmt->fetch();
}

// ✅ همه مقادیر به float تبدیل می‌شوند تا مشکل "0.0" رفع شود
$asm_count_val = (float)($today_assembly['assembly_count']   ?? 0);
$asm_hours_val = (float)($today_assembly['assembly_hours']   ?? 0);
$laser_val     = (float)($today_assembly['laser_weld_hours'] ?? 0);
$engraving_val = (float)($today_assembly['engraving_hours']  ?? 0);

$reports = $pdo->query("
    SELECT *, DATE(created_at) as report_date, TIME(created_at) as report_time
    FROM daily_reports 
    ORDER BY created_at DESC
")->fetchAll();

$reports_by_date = [];
foreach ($reports as $report) {
    $date_key = $report['report_date'];
    if (!isset($reports_by_date[$date_key])) $reports_by_date[$date_key] = [];
    $reports_by_date[$date_key][] = $report;
}
$report_dates = array_keys($reports_by_date);
?>

<style>
.reports-container { display: grid; grid-template-columns: 320px 1fr; gap: 25px; }
.calendar-sidebar { background: #1b2420; border-radius: 16px; padding: 20px; border: 1px solid rgba(255,255,255,0.05); position: sticky; top: 20px; align-self: start; }
.calendar-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
.calendar-header h3 { margin: 0; font-size: 16px; color: #e5e7eb; }
.calendar-nav button { background: #101513; border: none; color: #9ca3af; padding: 5px 12px; border-radius: 6px; cursor: pointer; font-size: 14px; }
.calendar-nav button:hover { background: #203528; color: white; }
.calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
.calendar-grid .day-name { text-align: center; font-size: 11px; color: #6b7280; padding: 6px 0; font-weight: bold; }
.calendar-grid .day { text-align: center; padding: 8px 0; border-radius: 8px; font-size: 13px; color: #9ca3af; cursor: pointer; transition: 0.3s; position: relative; }
.calendar-grid .day:hover { background: #203528; color: white; }
.calendar-grid .day.has-report { color: #34d399; font-weight: bold; }
.calendar-grid .day.has-report::after { content: ''; position: absolute; bottom: 2px; left: 50%; transform: translateX(-50%); width: 4px; height: 4px; border-radius: 50%; background: #34d399; }
.calendar-grid .day.today { background: #25c45a; color: #102018; font-weight: bold; }
.calendar-grid .day.other-month { color: #374151; }

.report-form-modern { background: #1b2420; border-radius: 16px; padding: 24px; margin-bottom: 30px; border: 1px solid rgba(255,255,255,0.05); }
.report-form-modern .form-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
.report-form-modern .form-header h2 { margin: 0; font-size: 18px; }
.report-form-modern .form-header .today-badge { background: #203528; padding: 4px 16px; border-radius: 20px; font-size: 13px; color: #34d399; }

.employee-row { background: #101513; border-radius: 8px; padding: 6px 12px; margin: 8px 0; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.employee-row .label { color: #9ca3af; font-size: 11px; }
.employee-item { display: flex; align-items: center; gap: 2px; background: #1b2420; padding: 1px 6px; border-radius: 3px; }
.employee-item .name { font-size: 11px; color: #d1d5db; }
.employee-item input[type="checkbox"] { width: 12px; height: 12px; accent-color: #25c45a; cursor: pointer; }
.employee-item select { background: #101513; color: white; border: 1px solid #26342d; border-radius: 2px; padding: 0 2px; font-size: 9px; height: 16px; }
.employee-item .hours-absent { width: 30px; background: #101513; color: white; border: 1px solid #26342d; border-radius: 2px; padding: 0 2px; font-size: 9px; height: 16px; }

.batch-activity-section { background: #101513; border-radius: 12px; padding: 15px; margin: 15px 0; }
.batch-activity-section .section-title { color: #9ca3af; font-size: 13px; margin-bottom: 12px; }
.batch-activity-item { display: flex; align-items: center; gap: 12px; padding: 8px 12px; background: #1b2420; border-radius: 8px; margin-bottom: 8px; flex-wrap: wrap; }
.batch-activity-item:last-child { margin-bottom: 0; }
.batch-activity-item .batch-check { width: 18px; height: 18px; accent-color: #25c45a; cursor: pointer; }
.batch-activity-item .batch-label { flex: 1; font-size: 14px; color: #d1d5db; }
.batch-activity-item .batch-label .part { font-weight: bold; color: #e5e7eb; }
.batch-activity-item .batch-label .op { color: #9ca3af; font-size: 12px; }
.batch-activity-item .batch-label .qty { color: #34d399; font-size: 12px; }
.batch-activity-item .time-select { background: #101513; color: white; border: 1px solid #26342d; border-radius: 6px; padding: 4px 8px; font-size: 13px; cursor: pointer; }
.batch-activity-item .time-select:disabled { opacity: 0.3; cursor: not-allowed; }

.assembly-section { background: #101513; border-radius: 12px; padding: 12px 15px; margin: 12px 0; display: flex; align-items: center; gap: 15px; flex-wrap: wrap; border-right: 3px solid transparent; transition: 0.2s; }
.assembly-section.active { border-right-color: #25c45a; background: #0d1a14; }
.assembly-section .label { color: #9ca3af; font-size: 13px; min-width: 220px; }
.assembly-section .icon { font-size: 16px; }
.assembly-section input[type="checkbox"] { width: 18px; height: 18px; accent-color: #25c45a; cursor: pointer; }
.assembly-section input[type="number"] { width: 90px; background: #101513; color: white; border: 1px solid #26342d; border-radius: 6px; padding: 4px 8px; font-size: 13px; box-sizing: border-box; }
.assembly-section input[type="number"]:disabled { opacity: 0.3; }
.assembly-section input[type="number"]:focus { outline: none; border-color: #25c45a; }

.assembly-section .check-group {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    background: rgba(37, 196, 90, 0.05);
    border-radius: 6px;
    border: 1px solid rgba(37, 196, 90, 0.15);
}
.assembly-section .check-group span { font-size: 12px; color: #9ca3af; }

.report-form-modern textarea { width: 100%; border-radius: 12px; padding: 15px; box-sizing: border-box; resize: vertical; background: #101513; border: 1px solid #26342d; color: white; font-family: tahoma; font-size: 14px; min-height: 80px; }
.report-form-modern textarea:focus { outline: none; border-color: #25c45a; }
.report-form-modern .form-actions { display: flex; justify-content: space-between; align-items: center; margin-top: 15px; }
.report-form-modern .form-actions .char-count { font-size: 12px; color: #6b7280; }
.report-form-modern .form-actions button { background: #25c45a; border: none; padding: 12px 30px; border-radius: 8px; color: #102018; font-weight: bold; cursor: pointer; font-size: 14px; }
.report-form-modern .form-actions button:hover { background: #1fa653; }
.report-form-modern .form-actions button:disabled { opacity: 0.5; cursor: not-allowed; }

.today-report-box { background: #064e3b; border-radius: 12px; padding: 15px 20px; border-right: 4px solid #34d399; margin-bottom: 15px; }
.today-report-box .today-label { color: #34d399; font-size: 12px; font-weight: bold; }
.today-report-box .today-text { color: #d1fae5; margin: 5px 0 0; font-size: 14px; line-height: 1.7; }
.today-report-box .today-edit { color: #34d399; font-size: 13px; text-decoration: none; display: inline-block; margin-top: 8px; }

.report-group { background: #151a18; border-radius: 14px; padding: 18px 20px; border: 1px solid rgba(255,255,255,0.04); margin-bottom: 20px; }
.report-group:hover { border-color: rgba(52, 211, 153, 0.15); }
.group-header { display: flex; align-items: center; gap: 12px; margin-bottom: 15px; padding-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.05); }
.group-header .group-date { font-size: 15px; font-weight: bold; color: #e5e7eb; }
.group-header .group-count { background: #203528; padding: 2px 14px; border-radius: 20px; font-size: 12px; color: #9ca3af; }

.report-card-modern { background: #1b2420; border-radius: 12px; padding: 16px 20px; margin-bottom: 10px; border: 1px solid rgba(255,255,255,0.04); cursor: pointer; }
.report-card-modern:hover { background: #222d28; }
.report-card-modern .report-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.report-card-modern .report-time { font-size: 12px; color: #6b7280; }
.report-card-modern .report-time strong { color: #9ca3af; }
.report-card-modern .report-actions { display: flex; gap: 6px; }
.report-card-modern .report-actions a { text-decoration: none; }
.report-card-modern .report-actions button { background: #101513; border: none; padding: 4px 10px; border-radius: 6px; color: #9ca3af; cursor: pointer; font-size: 13px; }
.report-card-modern .report-actions button:hover { background: #203528; color: white; }
.report-card-modern .report-actions .btn-delete:hover { background: #7f1d1d; color: #fca5a5; }
.report-card-modern .report-content { color: #d1d5db; font-size: 14px; line-height: 1.8; max-height: 65px; overflow: hidden; }
.report-card-modern .report-content.expanded { max-height: none; }
.report-card-modern .report-content .expand-hint { color: #34d399; font-size: 12px; cursor: pointer; }

/* ✅ استایل متن خالی */
.empty-text { color: #6b7280; font-style: italic; font-size: 13px; }

.assembly-display { font-size: 14px; color: #34d399; padding: 6px 0 4px; border-bottom: 1px solid rgba(255,255,255,0.04); margin-bottom: 6px; }
.assembly-display strong { font-weight: bold; }
.assembly-display.laser { color: #60a5fa; }
.assembly-display.engraving { color: #fcd34d; }
.assembly-display.assembly-hours { color: #f472b6; }

.batch-activity-display { display: flex; flex-wrap: wrap; gap: 6px; padding: 6px 0 4px; border-bottom: 1px solid rgba(255,255,255,0.04); margin-bottom: 6px; }
.batch-activity-display .tag { background: #203528; padding: 2px 12px; border-radius: 12px; font-size: 12px; color: #34d399; display: inline-flex; align-items: center; gap: 4px; }
.batch-activity-display .tag .part { font-weight: bold; color: #e5e7eb; }
.batch-activity-display .tag .op { color: #9ca3af; font-size: 10px; }
.batch-activity-display .tag .hours { color: #fcd34d; font-weight: bold; }

.attendance-display { display: flex; flex-wrap: wrap; gap: 4px; padding-top: 4px; }
.attendance-display .att-tag { background: #1a1a2e; border: 1px solid #2d2d5e; padding: 2px 10px; border-radius: 10px; font-size: 11px; color: #a5b4fc; }
.attendance-display .att-tag .type { color: #818cf8; }
.attendance-display .att-tag .absent { color: #fcd34d; }

.empty-reports { text-align: center; padding: 60px 20px; color: #6b7280; }
.empty-reports .icon { font-size: 48px; margin-bottom: 15px; }

@media(max-width: 900px) { .reports-container { grid-template-columns: 1fr; } .calendar-sidebar { position: static; order: -1; } }
@media(max-width: 500px) {
    .report-card-modern { padding: 12px 15px; }
    .report-card-modern .report-header { flex-direction: column; align-items: flex-start; gap: 8px; }
    .report-form-modern .form-actions { flex-direction: column; gap: 10px; }
    .report-form-modern .form-actions button { width: 100%; }
    .batch-activity-item { flex-direction: column; align-items: flex-start; gap: 6px; }
    .assembly-section { flex-direction: column; align-items: flex-start; gap: 8px; }
    .assembly-section .label { min-width: auto; }
}
</style>

<div class="main">
    <div class="report-form-modern">
        <div class="form-header">
            <h2>📝 ثبت گزارش روزانه</h2>
            <span class="today-badge">📅 <?= jdate("Y/m/d", time()) ?></span>
        </div>
        
        <?php if ($today_report): ?>
            <div class="today-report-box">
                <div class="today-label">✅ گزارش امروز ثبت شده</div>
                <p class="today-text">
                    <?php 
                    // ✅ اگر متن خالی بود، جایگزین نمایش بده
                    $today_text = trim($today_report['report_text'] ?? '');
                    if ($today_text !== '') {
                        echo nl2br(htmlspecialchars($today_text));
                    } else {
                        echo '<span style="color:#9ca3af;font-style:italic;">(بدون متن گزارش — فقط فعالیت‌ها ثبت شده)</span>';
                    }
                    ?>
                </p>
                <a href="pages/edit_report.php?id=<?= $today_report['id'] ?>" class="today-edit">✏ ویرایش گزارش</a>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="pages/save_report.php" id="reportForm">
            
            <!-- ===== حضور کارکنان ===== -->
            <?php if (count($employees) > 0): ?>
            <div class="employee-row">
                <span class="label">👥</span>
                <?php foreach ($employees as $emp): 
                    $emp_attendance = null;
                    if ($today_report && isset($today_attendance[$emp['id']])) {
                        $emp_attendance = $today_attendance[$emp['id']][0] ?? null;
                    }
                ?>
                    <div class="employee-item">
                        <span class="name"><?= htmlspecialchars($emp['full_name']) ?></span>
                        <input type="checkbox" 
                               name="attendance[<?= $emp['id'] ?>][present]" 
                               value="1"
                               <?= ($emp_attendance) ? 'checked' : '' ?>
                               onchange="toggleAttendance(this)">
                        <select class="att-type" name="attendance[<?= $emp['id'] ?>][type]" 
                                style="<?= (!$emp_attendance) ? 'display:none;' : '' ?>"
                                onchange="toggleHoursInput(this)">
                            <option value="full_time" <?= ($emp_attendance && $emp_attendance['attendance_type'] == 'full_time') ? 'selected' : '' ?>>تمام</option>
                            <option value="part_time" <?= ($emp_attendance && $emp_attendance['attendance_type'] == 'part_time') ? 'selected' : '' ?>>پاره</option>
                        </select>
                        <input type="number" class="hours-absent" 
                               name="attendance[<?= $emp['id'] ?>][hours]" 
                               placeholder="س"
                               step="0.5"
                               min="0"
                               style="<?= (!$emp_attendance || ($emp_attendance && $emp_attendance['attendance_type'] != 'part_time')) ? 'display:none;' : '' ?>"
                               value="<?= ($emp_attendance && $emp_attendance['hours_absent'] > 0) ? $emp_attendance['hours_absent'] : '' ?>">
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <!-- ===== بچ‌ها ===== -->
            <?php if (count($active_batches) > 0): ?>
            <div class="batch-activity-section">
                <div class="section-title">📋 فعالیت بچ‌های فعال امروز</div>
                <?php foreach ($active_batches as $batch): ?>
                <div class="batch-activity-item">
                    <input type="checkbox" class="batch-check" 
                           name="batch_checked[]" value="<?= $batch['id'] ?>"
                           onchange="toggleTimeSelect(this)">
                    <div class="batch-label">
                        <span class="part"><?= htmlspecialchars($batch['part_name']) ?></span>
                        <span class="op">— <?= htmlspecialchars($batch['operation_name']) ?></span>
                        <span class="qty">(<?= number_format($batch['input_quantity']) ?> عدد)</span>
                    </div>
                    <select class="time-select" name="batch_hours[<?= $batch['id'] ?>]" disabled>
                        <option value="">ساعت</option>
                        <option value="0-1">&lt;۱</option>
                        <option value="1-2">۱-۲</option>
                        <option value="2-3">۲-۳</option>
                        <option value="3-4">۳-۴</option>
                        <option value="4-5">۴-۵</option>
                        <option value="5-6">۵-۶</option>
                        <option value="6-7">۶-۷</option>
                        <option value="7-8">۷-۸</option>
                        <option value="8+">۸+</option>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <!-- ===== مونتاژ امروز: تعداد + ساعت در یک ردیف ===== -->
            <div class="assembly-section <?= ($asm_count_val > 0 || $asm_hours_val > 0) ? 'active' : '' ?>">
                <span class="label"><span class="icon">🏭</span> مونتاژ امروز</span>
                
                <span class="check-group">
                    <input type="checkbox" name="assembly_done" value="1" 
                           <?= ($asm_count_val > 0) ? 'checked' : '' ?>
                           onchange="toggleAssemblyField(this)">
                    <span>تعداد:</span>
                    <input type="number" name="assembly_count" 
                           value="<?= ($asm_count_val > 0) ? $asm_count_val : '' ?>"
                           <?= ($asm_count_val <= 0) ? 'disabled' : '' ?>
                           min="0" step="1" placeholder="۰">
                </span>
                
                <span class="check-group">
                    <input type="checkbox" name="assembly_hours_done" value="1" 
                           <?= ($asm_hours_val > 0) ? 'checked' : '' ?>
                           onchange="toggleAssemblyField(this)">
                    <span>ساعت:</span>
                    <input type="number" name="assembly_hours" 
                           value="<?= ($asm_hours_val > 0) ? $asm_hours_val : '' ?>"
                           <?= ($asm_hours_val <= 0) ? 'disabled' : '' ?>
                           min="0" max="24" step="0.5" placeholder="۰">
                </span>
            </div>
            
            <!-- ===== جوش لیزر ===== -->
            <div class="assembly-section <?= ($laser_val > 0) ? 'active' : '' ?>">
                <span class="label"><span class="icon">🔦</span> جوش لیزر</span>
                <input type="checkbox" name="laser_weld_done" value="1" 
                       <?= ($laser_val > 0) ? 'checked' : '' ?>
                       onchange="toggleAssembly(this)">
                <span style="color:#9ca3af;font-size:12px;">ساعت:</span>
                <input type="number" name="laser_weld_hours" 
                       value="<?= ($laser_val > 0) ? $laser_val : '' ?>"
                       <?= ($laser_val <= 0) ? 'disabled' : '' ?>
                       min="0" max="24" step="0.5" placeholder="۰">
            </div>
            
            <!-- ===== پروانه-پولیش-حک-بسته‌بندی ===== -->
            <div class="assembly-section <?= ($engraving_val > 0) ? 'active' : '' ?>">
                <span class="label"><span class="icon">📦</span> پروانه-پولیش-حک-بسته‌بندی</span>
                <input type="checkbox" name="engraving_done" value="1" 
                       <?= ($engraving_val > 0) ? 'checked' : '' ?>
                       onchange="toggleAssembly(this)">
                <span style="color:#9ca3af;font-size:12px;">ساعت:</span>
                <input type="number" name="engraving_hours" 
                       value="<?= ($engraving_val > 0) ? $engraving_val : '' ?>"
                       <?= ($engraving_val <= 0) ? 'disabled' : '' ?>
                       min="0" max="24" step="0.5" placeholder="۰">
            </div>
            
            <!-- ===== متن گزارش (اختیاری) ===== -->
            <textarea 
                name="report_text" 
                rows="3" 
                maxlength="1500"
                placeholder="گزارش امروز خود را بنویسید... (اختیاری — می‌توانید خالی بگذارید)"
                oninput="updateCharCount(this)"
                <?= $today_report ? 'disabled' : '' ?>
            ></textarea>
            
            <div class="form-actions">
                <span class="char-count" id="charCount">0 / 1500</span>
                <button type="submit" <?= $today_report ? 'disabled' : '' ?>>
                    📨 ثبت گزارش
                </button>
            </div>
        </form>
    </div>
    
    <!-- بخش گزارش‌ها -->
    <div class="reports-container">
        <div class="calendar-sidebar">
            <div class="calendar-header">
                <h3 id="calendarTitle"><?= jdate("F Y", time()) ?></h3>
                <div class="calendar-nav">
                    <button onclick="changeMonth(-1)">‹</button>
                    <button onclick="changeMonth(1)">›</button>
                </div>
            </div>
            <div class="calendar-grid" id="calendarGrid"></div>
            <div style="margin-top:15px;padding-top:15px;border-top:1px solid rgba(255,255,255,0.05);">
                <div style="display:flex;gap:15px;font-size:12px;color:#6b7280;">
                    <span>🟢 <span style="color:#34d399;">دارای گزارش</span></span>
                    <span>🟡 <span style="color:#25c45a;">امروز</span></span>
                </div>
            </div>
        </div>
        
        <div class="reports-list-container">
            <?php if (count($reports) > 0): ?>
                <?php foreach ($reports_by_date as $date => $day_reports): ?>
                    <div class="report-group" data-date="<?= $date ?>">
                        <div class="group-header">
                            <span class="group-date">📅 <?= jdate("l، j F Y", strtotime($date)) ?></span>
                            <span class="group-count"><?= count($day_reports) ?> گزارش</span>
                        </div>
                        
                        <?php foreach ($day_reports as $report): 
                            $stmt = $pdo->prepare("
                                SELECT da.*, e.full_name 
                                FROM daily_attendance da
                                JOIN employees e ON da.employee_id = e.id
                                WHERE da.report_id = ?
                            ");
                            $stmt->execute([$report['id']]);
                            $attendance_list = $stmt->fetchAll();
                            
                            $stmt = $pdo->prepare("SELECT * FROM daily_assembly WHERE report_id = ?");
                            $stmt->execute([$report['id']]);
                            $assembly = $stmt->fetch();
                            
                            $activities = json_decode($report['batch_activities'] ?? '[]', true);

                            $a_count = (float)($assembly['assembly_count']   ?? 0);
                            $a_hours = (float)($assembly['assembly_hours']   ?? 0);
                            $a_laser = (float)($assembly['laser_weld_hours'] ?? 0);
                            $a_eng   = (float)($assembly['engraving_hours']  ?? 0);

                            // ✅ متن خالی چک شود
                            $r_text = trim($report['report_text'] ?? '');
                        ?>
                            <div class="report-card-modern" onclick="toggleExpand(this)">
                                <div class="report-header">
                                    <div class="report-time">
                                        🕐 <strong><?= jdate("H:i", strtotime($report['created_at'])) ?></strong>
                                    </div>
                                    <div class="report-actions">
                                        <a href="pages/edit_report.php?id=<?= $report['id'] ?>">
                                            <button onclick="event.stopPropagation();">✏️</button>
                                        </a>
                                        <button onclick="event.stopPropagation();toggleExpand(this.closest('.report-card-modern'))">📖</button>
                                        <button class="btn-delete" onclick="event.stopPropagation();if(confirm('آیا از حذف این گزارش اطمینان دارید؟')){location.href='pages/delete_report.php?id=<?= $report['id'] ?>'}">🗑️</button>
                                    </div>
                                </div>
                                <div class="report-content">
                                    <?php if ($r_text !== ''): ?>
                                        <?= nl2br(htmlspecialchars($r_text)) ?>
                                    <?php else: ?>
                                        <span class="empty-text">(بدون متن گزارش — فقط فعالیت‌ها ثبت شده)</span>
                                    <?php endif; ?>
                                    
                                    <!-- ۱. مونتاژ (تعداد) -->
                                    <?php if ($a_count > 0): ?>
                                    <div class="assembly-display">
                                        🏭 مونتاژ: <strong><?= number_format($a_count) ?></strong> عدد
                                    </div>
                                    <?php endif; ?>

                                    <!-- ۲. مونتاژ (ساعت) -->
                                    <?php if ($a_hours > 0): ?>
                                    <div class="assembly-display assembly-hours">
                                        🔧 عملیات مونتاژ: <strong><?= tr_num($a_hours) ?></strong> ساعت
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- ۳. جوش لیزر -->
                                    <?php if ($a_laser > 0): ?>
                                    <div class="assembly-display laser">
                                        🔦 جوش لیزر: <strong><?= tr_num($a_laser) ?></strong> ساعت
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- ۴. پروانه-پولیش-حک-بسته‌بندی -->
                                    <?php if ($a_eng > 0): ?>
                                    <div class="assembly-display engraving">
                                        📦 پروانه-پولیش-حک-بسته‌بندی: <strong><?= tr_num($a_eng) ?></strong> ساعت
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- بچ‌ها -->
                                    <?php if (!empty($activities)): ?>
                                    <div class="batch-activity-display">
                                        <?php foreach ($activities as $act): ?>
                                            <span class="tag">
                                                <span class="part"><?= htmlspecialchars($act['part']) ?></span>
                                                <span class="op">(<?= htmlspecialchars($act['operation'] ?? '') ?>)</span>
                                                <span class="hours">— <?= tr_num($act['hours']) ?> ساعت</span>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- حضور کارکنان -->
                                    <?php if (!empty($attendance_list)): ?>
                                    <div class="attendance-display">
                                        <?php foreach ($attendance_list as $att): 
                                            $type_label = ($att['attendance_type'] == 'full_time') ? 'تمام' : 'پاره';
                                        ?>
                                            <span class="att-tag">
                                                <?= htmlspecialchars($att['full_name']) ?> 
                                                <span class="type">(<?= $type_label ?>)</span>
                                                <?php if ($att['hours_absent'] > 0): ?>
                                                    <span class="absent">— <?= $att['hours_absent'] ?>h</span>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (strlen($r_text) > 120): ?>
                                        <span class="expand-hint" onclick="event.stopPropagation();toggleExpand(this.closest('.report-card-modern'))">
                                            ... بیشتر بخوانید
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-reports">
                    <div class="icon">📭</div>
                    <p>هنوز گزارشی ثبت نشده</p>
                    <p class="sub">اولین گزارش امروز را ثبت کنید</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
const reportDates = <?= json_encode(array_values($report_dates), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

const persianFormatter = new Intl.DateTimeFormat('en-US-u-ca-persian', {
    year: 'numeric', month: 'numeric', day: 'numeric'
});

const monthNames = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
const dayNames = ['ش','ی','د','س','چ','پ','ج'];

function getPersianParts(date) {
    const parts = persianFormatter.formatToParts(date);
    return {
        year: Number(parts.find(p => p.type==='year').value),
        month: Number(parts.find(p => p.type==='month').value),
        day: Number(parts.find(p => p.type==='day').value)
    };
}

function addDays(date, amount) {
    const r = new Date(date); r.setDate(r.getDate() + amount); return r;
}

function dateToGregorianString(date) {
    return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2,'0') + '-' + String(date.getDate()).padStart(2,'0');
}

function getPersianMonthStart(date) {
    let r = new Date(date);
    while (getPersianParts(r).day !== 1) r = addDays(r, -1);
    return r;
}

let currentMonthStart = getPersianMonthStart(new Date());

function renderCalendar(monthStart) {
    const grid = document.getElementById('calendarGrid');
    const title = document.getElementById('calendarTitle');
    const p = getPersianParts(monthStart);
    title.textContent = monthNames[p.month - 1] + ' ' + p.year;
    
    let html = '';
    dayNames.forEach(n => { html += `<div class="day-name">${n}</div>`; });
    
    const firstWeekday = (monthStart.getDay() + 1) % 7;
    const nextMonthStart = getPersianMonthStart(addDays(monthStart, 35));
    const daysInMonth = Math.round((nextMonthStart - monthStart) / 86400000);
    const todayStr = dateToGregorianString(new Date());
    
    if (firstWeekday > 0) {
        const prevStart = getPersianMonthStart(addDays(monthStart, -1));
        const prevLength = Math.round((monthStart - prevStart) / 86400000);
        for (let i = firstWeekday - 1; i >= 0; i--) {
            html += `<div class="day other-month">${prevLength - i}</div>`;
        }
    }
    
    for (let i = 0; i < daysInMonth; i++) {
        const d = addDays(monthStart, i);
        const ds = dateToGregorianString(d);
        const classes = ['day'];
        if (ds === todayStr) classes.push('today');
        if (reportDates.includes(ds)) classes.push('has-report');
        html += `<div class="${classes.join(' ')}" data-date="${ds}" onclick="selectDate('${ds}')">${i+1}</div>`;
    }
    
    const remaining = 42 - (firstWeekday + daysInMonth);
    for (let i = 1; i <= remaining; i++) html += `<div class="day other-month">${i}</div>`;
    
    grid.innerHTML = html;
}

function changeMonth(delta) {
    currentMonthStart = getPersianMonthStart(delta > 0 ? addDays(currentMonthStart, 35) : addDays(currentMonthStart, -1));
    renderCalendar(currentMonthStart);
}

function selectDate(dateStr) {
    const group = document.querySelector(`.report-group[data-date="${dateStr}"]`);
    if (!group) return;
    group.scrollIntoView({ behavior: 'smooth', block: 'start' });
    group.style.background = '#1a2a1a';
    group.style.borderColor = '#34d399';
    setTimeout(() => { group.style.background = ''; group.style.borderColor = ''; }, 2500);
}

function toggleTimeSelect(checkbox) {
    const item = checkbox.closest('.batch-activity-item');
    const select = item.querySelector('.time-select');
    select.disabled = !checkbox.checked;
    if (!checkbox.checked) select.value = '';
}

function toggleAttendance(checkbox) {
    const item = checkbox.closest('.employee-item');
    if (!item) return;
    const typeSelect = item.querySelector('.att-type');
    const hoursInput = item.querySelector('.hours-absent');
    
    if (checkbox.checked) {
        typeSelect.style.display = 'inline-block';
        typeSelect.disabled = false;
        if (typeSelect.value === 'part_time') {
            hoursInput.style.display = 'inline-block';
            hoursInput.disabled = false;
        }
    } else {
        typeSelect.style.display = 'none';
        typeSelect.disabled = true;
        hoursInput.style.display = 'none';
        hoursInput.disabled = true;
        hoursInput.value = '';
    }
}

function toggleHoursInput(select) {
    const item = select.closest('.employee-item');
    if (!item) return;
    const hoursInput = item.querySelector('.hours-absent');
    if (select.value === 'part_time') {
        hoursInput.style.display = 'inline-block';
        hoursInput.disabled = false;
    } else {
        hoursInput.style.display = 'none';
        hoursInput.disabled = true;
        hoursInput.value = '';
    }
}

// برای بخش‌های تک‌فیلدی (جوش لیزر، حک)
function toggleAssembly(checkbox) {
    const item = checkbox.closest('.assembly-section');
    const input = item.querySelector('input[type="number"]');
    if (checkbox.checked) {
        input.disabled = false;
        input.focus();
        item.classList.add('active');
    } else {
        input.disabled = true;
        input.value = '';
        item.classList.remove('active');
    }
}

// برای بخش ترکیبی مونتاژ (تعداد + ساعت در یک ردیف)
function toggleAssemblyField(checkbox) {
    const group = checkbox.closest('.check-group');
    const section = checkbox.closest('.assembly-section');
    const input = group.querySelector('input[type="number"]');
    
    input.disabled = !checkbox.checked;
    if (checkbox.checked) {
        input.focus();
    } else {
        input.value = '';
    }
    
    const anyChecked = section.querySelectorAll('input[type="checkbox"]:checked').length > 0;
    if (anyChecked) {
        section.classList.add('active');
    } else {
        section.classList.remove('active');
    }
}

function toggleExpand(element) {
    const content = element.querySelector('.report-content');
    if (!content) return;
    content.classList.toggle('expanded');
    const hint = content.querySelector('.expand-hint');
    if (hint) hint.textContent = content.classList.contains('expanded') ? '... کمتر' : '... بیشتر';
}

function updateCharCount(textarea) {
    const count = textarea.value.length;
    const display = document.getElementById('charCount');
    display.textContent = count + ' / 1500';
    display.className = 'char-count';
    if (count > 1200) display.classList.add('warning');
    if (count > 1425) display.classList.add('danger');
}

renderCalendar(currentMonthStart);
</script>