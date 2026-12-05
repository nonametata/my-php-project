<?php
require_once "../config/database.php";
require_once "../includes/jdf.php";

$operation_id = isset($_GET['operation_id']) ? (int)$_GET['operation_id'] : 0;

if ($operation_id <= 0) {
    die("شناسه مرحله معتبر نیست");
}

// دریافت اطلاعات مرحله
$stmt = $pdo->prepare("
    SELECT 
        operations.*,
        parts.name AS part_name,
        machines.name AS machine_name,
        parts.id AS part_id
    FROM operations 
    JOIN parts ON operations.part_id = parts.id 
    JOIN machines ON operations.machine_id = machines.id
    WHERE operations.id = ?
");
$stmt->execute([$operation_id]);
$operation = $stmt->fetch();

if (!$operation) {
    die("مرحله یافت نشد");
}

// دریافت فایل‌های قالب (عکس و ویدیو)
$files = $pdo->prepare("
    SELECT * FROM mold_images 
    WHERE operation_id = ? 
    ORDER BY 
        CASE WHEN file_type = 'video' THEN 0 ELSE 1 END,
        uploaded_at DESC
");
$files->execute([$operation_id]);
$files = $files->fetchAll();

// جدا کردن عکس و ویدیو
$images = array_filter($files, function($f) { return $f['file_type'] == 'image'; });
$videos = array_filter($files, function($f) { return $f['file_type'] == 'video'; });

// دریافت تاریخچه بچ‌های این مرحله با تیکت‌ها
$batches_history = $pdo->prepare("
    SELECT 
        batches.*,
        parts.name AS part_name
    FROM batches
    JOIN parts ON batches.part_id = parts.id
    WHERE batches.current_operation_id = ?
    ORDER BY batches.created_at DESC
    LIMIT 20
");
$batches_history->execute([$operation_id]);
$batches_history = $batches_history->fetchAll();

// دریافت تیکت‌های هر بچ
$tickets_by_batch = [];
if (count($batches_history) > 0) {
    $batch_ids = array_column($batches_history, 'id');
    $placeholders = implode(',', array_fill(0, count($batch_ids), '?'));
    
    $tickets = $pdo->prepare("
        SELECT * FROM batch_tickets 
        WHERE batch_id IN ($placeholders)
        ORDER BY created_at DESC
    ");
    $tickets->execute($batch_ids);
    $tickets = $tickets->fetchAll();
    
    foreach ($tickets as $ticket) {
        $tickets_by_batch[$ticket['batch_id']][] = $ticket;
    }
}
?>

<!DOCTYPE html>
<html dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>جزئیات قالب - <?= htmlspecialchars($operation['name']) ?></title>
    <style>
        body { background: #102018; color: white; font-family: tahoma; margin: 0; padding: 20px; }
        .main { max-width: 1200px; margin: 0 auto; }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .header h1 { margin: 0; }
        .header .sub { color: #9ca3af; font-size: 14px; }
        
        .btn { 
            background: #25c45a; 
            border: none; 
            padding: 10px 25px; 
            border-radius: 8px; 
            color: #102018; 
            font-weight: bold; 
            cursor: pointer; 
            text-decoration: none;
            display: inline-block;
        }
        .btn:hover { background: #1fa653; }
        .btn-back { background: #374151; color: white; }
        .btn-back:hover { background: #4b5563; }
        
        .grid-2col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }
        
        .card {
            background: #1b2420;
            border-radius: 16px;
            padding: 24px;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .card h2 { margin-top: 0; font-size: 18px; }
        
        /* ===== گالری فایل‌ها ===== */
        .file-gallery {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        .file-gallery .file-wrapper {
            background: #101513;
            border-radius: 10px;
            overflow: hidden;
            aspect-ratio: 1/1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .file-gallery .file-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .file-gallery .file-wrapper video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .file-gallery .file-wrapper .play-icon {
            position: absolute;
            font-size: 48px;
            color: rgba(255,255,255,0.8);
            pointer-events: none;
            text-shadow: 0 0 20px rgba(0,0,0,0.5);
        }
        .file-gallery .file-wrapper .file-type-badge {
            position: absolute;
            top: 8px;
            right: 8px;
            background: rgba(0,0,0,0.7);
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 10px;
            color: #60a5fa;
        }
        
        /* ===== دکمه حذف روی فایل ===== */
        .file-gallery .file-wrapper .delete-btn {
            position: absolute;
            top: 6px;
            left: 6px;
            background: rgba(220, 38, 38, 0.85);
            border: none;
            color: white;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: 0.3s;
            z-index: 5;
            font-weight: bold;
            padding: 0;
            line-height: 1;
        }
        .file-gallery .file-wrapper:hover .delete-btn {
            opacity: 1;
        }
        .file-gallery .file-wrapper .delete-btn:hover {
            background: #dc2626;
            transform: scale(1.15);
        }
        
        .no-file {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }
        .no-file .icon { font-size: 48px; margin-bottom: 10px; }
        
        /* ===== ویدیو در حالت بزرگ ===== */
        .video-full {
            margin-top: 15px;
            border-radius: 10px;
            overflow: hidden;
            background: #000;
        }
        .video-full video {
            width: 100%;
            max-height: 400px;
            display: block;
        }
        
        /* ===== تاریخچه بچ‌ها ===== */
        .history-item {
            background: #101513;
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            border: 1px solid rgba(255,255,255,0.04);
        }
        .history-item:last-child { margin-bottom: 0; }
        
        .history-item .batch-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .history-item .batch-header .part-name { 
            font-weight: bold; 
            color: #d1fae5; 
        }
        
        /* ===== نمایش تعداد شروع و پایان ===== */
        .history-item .batch-header .qty-group {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }
        .history-item .batch-header .qty-group .qty-start {
            color: #34d399;
            font-weight: bold;
        }
        .history-item .batch-header .qty-group .qty-end {
            color: #fcd34d;
            font-weight: bold;
        }
        .history-item .batch-header .qty-group .qty-end.empty {
            color: #6b7280;
            font-weight: normal;
        }
        .history-item .batch-header .qty-group .qty-label {
            color: #9ca3af;
            font-size: 11px;
        }
        .history-item .batch-header .qty-group .qty-sep {
            color: #374151;
        }
        
        .history-item .batch-header .dates { 
            color: #6b7280; 
            font-size: 11px; 
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 2px;
        }
        .history-item .batch-header .dates .start {
            color: #9ca3af;
        }
        .history-item .batch-header .dates .end {
            color: #fcd34d;
        }
        .history-item .batch-header .status {
            padding: 2px 12px;
            border-radius: 12px;
            font-size: 11px;
        }
        .history-item .batch-header .status.active { 
            background: #064e3b; 
            color: #34d399; 
        }
        .history-item .batch-header .status.completed { 
            background: #1a1a2e; 
            color: #a5b4fc; 
        }
        .history-item .batch-header .status.stopped { 
            background: #7f1d1d; 
            color: #f87171; 
        }
        
        /* ===== تیکت‌ها ===== */
        .ticket-list {
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid rgba(255,255,255,0.05);
        }
        .ticket-list .ticket-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 4px 8px;
            background: #1b2420;
            border-radius: 6px;
            margin-bottom: 4px;
            gap: 10px;
            font-size: 12px;
        }
        .ticket-list .ticket-item:last-child { margin-bottom: 0; }
        .ticket-list .ticket-item .text { 
            color: #d1d5db; 
            flex: 1;
        }
        .ticket-list .ticket-item .ticket-date { 
            color: #6b7280; 
            font-size: 10px; 
            white-space: nowrap;
        }
        .ticket-list .ticket-item .ticket-icon { 
            color: #fcd34d; 
        }
        .no-tickets {
            color: #6b7280;
            font-size: 12px;
            padding: 5px 8px;
        }
        
        .empty-history {
            text-align: center;
            padding: 30px;
            color: #6b7280;
        }
        
        .upload-area {
            margin-top: 15px;
            padding: 15px;
            background: #101513;
            border-radius: 10px;
            text-align: center;
        }
        .upload-area a { color: #34d399; text-decoration: none; }
        .upload-area a:hover { text-decoration: underline; }
        
        @media(max-width: 800px) {
            .grid-2col { grid-template-columns: 1fr; }
            .file-gallery { grid-template-columns: 1fr 1fr; }
        }
        @media(max-width: 500px) {
            .file-gallery { grid-template-columns: 1fr; }
            .header { flex-direction: column; align-items: flex-start; }
            .history-item .batch-header { flex-direction: column; align-items: flex-start; }
            .history-item .batch-header .dates { align-items: flex-start; }
            .history-item .batch-header .qty-group { flex-wrap: wrap; }
        }
    </style>
</head>
<body>
    <div class="main">
        
        <!-- هدر -->
        <div class="header">
            <div>
                <h1>🔧 <?= htmlspecialchars($operation['name']) ?></h1>
                <div class="sub">
                    قطعه: <?= htmlspecialchars($operation['part_name']) ?> 
                    — دستگاه: <?= htmlspecialchars($operation['machine_name']) ?> 
                    — مرحله <?= $operation['step_order'] ?>
                </div>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="../index.php?page=inventory" class="btn btn-back">🔙 بازگشت</a>
                <a href="upload_mold.php?operation_id=<?= $operation_id ?>" class="btn">📤 آپلود فایل</a>
            </div>
        </div>
        
        <!-- دو ستون -->
        <div class="grid-2col">
            
            <!-- سمت راست: فایل‌های قالب (عکس و ویدیو) -->
            <div class="card">
                <h2>
                    🖼️ گالری قالب
                    <?php if (count($videos) > 0): ?>
                        <span style="font-size:12px;color:#60a5fa;">🎬 <?= count($videos) ?> ویدیو</span>
                    <?php endif; ?>
                </h2>
                
                <?php if (count($files) > 0): ?>
                    <div class="file-gallery">
                        <?php foreach ($files as $file): 
                            $is_video = ($file['file_type'] == 'video');
                            $file_path = "../" . $file['image_path'];
                        ?>
                            <div class="file-wrapper">
                                <?php if ($is_video): ?>
                                    <video src="<?= $file_path ?>" muted loop preload="metadata"></video>
                                    <div class="play-icon">▶️</div>
                                    <div class="file-type-badge">🎬 ویدیو</div>
                                <?php else: ?>
                                    <img src="<?= $file_path ?>" alt="قالب">
                                <?php endif; ?>
                                <!-- دکمه حذف -->
                                <button class="delete-btn" 
                                        onclick="event.stopPropagation();if(confirm('آیا از حذف این فایل اطمینان دارید؟')){location.href='delete_mold_file.php?id=<?= $file['id'] ?>'}"
                                        title="حذف فایل">
                                    ✕
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- نمایش اولین ویدیو به صورت بزرگ (اگر وجود داشته باشد) -->
                    <?php if (count($videos) > 0): 
                        $first_video = reset($videos);
                    ?>
                        <div class="video-full">
                            <video src="../<?= $first_video['image_path'] ?>" controls preload="metadata"></video>
                        </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <div class="no-file">
                        <div class="icon">📁</div>
                        <p>هنوز فایلی برای این قالب آپلود نشده</p>
                        <a href="upload_mold.php?operation_id=<?= $operation_id ?>" class="btn" style="margin-top:10px;">
                            📤 آپلود فایل
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- سمت چپ: تاریخچه بچ‌ها با تیکت -->
            <div class="card">
                <h2>📋 تاریخچه بچ‌های این مرحله</h2>
                
                <?php if (count($batches_history) > 0): ?>
                    <?php foreach ($batches_history as $batch): 
                        $batch_tickets = $tickets_by_batch[$batch['id']] ?? [];
                        $has_finished_qty = ($batch['finished_quantity'] > 0 && $batch['status'] == 'completed');
                    ?>
                        <div class="history-item">
                            <div class="batch-header">
                                <div>
                                    <span class="part-name"><?= htmlspecialchars($batch['part_name']) ?></span>
                                    <div class="qty-group">
                                        <span class="qty-label">شروع:</span>
                                        <span class="qty-start"><?= number_format($batch['input_quantity']) ?></span>
                                        
                                        <?php if ($has_finished_qty): ?>
                                            <span class="qty-sep">→</span>
                                            <span class="qty-label">پایان:</span>
                                            <span class="qty-end"><?= number_format($batch['finished_quantity']) ?></span>
                                        <?php else: ?>
                                            <span class="qty-sep">→</span>
                                            <span class="qty-label">پایان:</span>
                                            <span class="qty-end empty">در انتظار</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <span class="status <?= $batch['status'] ?>">
                                        <?php
                                        $status_map = [
                                            'active' => 'فعال',
                                            'stopped' => 'متوقف',
                                            'completed' => 'تمام شده'
                                        ];
                                        echo $status_map[$batch['status']] ?? $batch['status'];
                                        ?>
                                    </span>
                                    <div class="dates">
                                        <span class="start">شروع: <?= jdate("Y/m/d H:i", strtotime($batch['created_at'])) ?></span>
                                        <?php if ($batch['finished_at'] && $batch['finished_at'] != '0000-00-00 00:00:00'): ?>
                                            <span class="end">پایان: <?= jdate("Y/m/d H:i", strtotime($batch['finished_at'])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- نمایش تیکت‌های این بچ -->
                            <div class="ticket-list">
                                <?php if (count($batch_tickets) > 0): ?>
                                    <?php foreach ($batch_tickets as $ticket): ?>
                                        <div class="ticket-item">
                                            <span class="ticket-icon">📝</span>
                                            <span class="text"><?= htmlspecialchars($ticket['ticket_text']) ?></span>
                                            <span class="ticket-date"><?= jdate("H:i", strtotime($ticket['created_at'])) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="no-tickets">هیچ تیکتی ثبت نشده</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-history">
                        <p>هیچ بچی برای این مرحله ثبت نشده</p>
                    </div>
                <?php endif; ?>
            </div>
            
        </div>
        
    </div>
    
    <script>
        // پخش خودکار ویدیوها با هاور
        document.querySelectorAll('.file-wrapper video').forEach(video => {
            video.addEventListener('mouseenter', () => {
                video.play();
            });
            video.addEventListener('mouseleave', () => {
                video.pause();
                video.currentTime = 0;
            });
        });
    </script>
</body>
</html>