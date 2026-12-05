<?php
require_once "../config/database.php";
session_start();

$operation_id = isset($_GET['operation_id']) ? (int)$_GET['operation_id'] : 0;

if ($operation_id <= 0) {
    die("شناسه مرحله معتبر نیست");
}

// دریافت اطلاعات مرحله
$stmt = $pdo->prepare("
    SELECT operations.*, parts.name AS part_name 
    FROM operations 
    JOIN parts ON operations.part_id = parts.id 
    WHERE operations.id = ?
");
$stmt->execute([$operation_id]);
$operation = $stmt->fetch();

if (!$operation) {
    die("مرحله یافت نشد");
}

// پردازش آپلود
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['mold_file'])) {
    $target_dir = "../assets/images/molds/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $file_name = time() . '_' . basename($_FILES['mold_file']['name']);
    $target_file = $target_dir . $file_name;
    
    $file_type = $_FILES['mold_file']['type'];
    $file_size = $_FILES['mold_file']['size'];
    $file_ext = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
    
    // انواع فایل‌های مجاز
    $image_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $video_types = ['mp4', 'webm', 'ogg', 'mov', 'avi'];
    $allowed_types = array_merge($image_types, $video_types);
    
    // نوع فایل را تشخیص بده
    $is_video = in_array($file_ext, $video_types);
    $file_type_db = $is_video ? 'video' : 'image';
    
    // محدودیت حجم (ویدیو تا 100MB، عکس تا 5MB)
    $max_size = $is_video ? 100 * 1024 * 1024 : 5 * 1024 * 1024;
    
    if (in_array($file_ext, $allowed_types) && $file_size <= $max_size) {
        if (move_uploaded_file($_FILES['mold_file']['tmp_name'], $target_file)) {
            $stmt = $pdo->prepare("
                INSERT INTO mold_images (operation_id, image_path, image_name, file_type, file_size) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $operation_id,
                'assets/images/molds/' . $file_name,
                $_FILES['mold_file']['name'],
                $file_type_db,
                $file_size
            ]);
            
            header("Location: mold_detail.php?operation_id=" . $operation_id . "&success=1");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>آپلود فایل قالب</title>
    <style>
        body { background: #102018; color: white; font-family: tahoma; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .container { background: #1b2420; padding: 30px; border-radius: 16px; max-width: 500px; width: 100%; }
        h2 { margin-top: 0; color: #d1fae5; }
        .info { background: #101513; padding: 15px; border-radius: 10px; margin: 15px 0; }
        .info p { margin: 5px 0; color: #9ca3af; }
        .info strong { color: #d1fae5; }
        .drop-zone { border: 2px dashed #26342d; border-radius: 12px; padding: 40px; text-align: center; cursor: pointer; transition: 0.3s; }
        .drop-zone:hover { border-color: #25c45a; background: #101513; }
        .drop-zone .icon { font-size: 48px; }
        .drop-zone p { color: #6b7280; }
        .drop-zone .file-info { color: #34d399; font-size: 13px; margin-top: 5px; }
        input[type="file"] { display: none; }
        button { background: #25c45a; border: none; padding: 12px 30px; border-radius: 8px; color: #102018; font-weight: bold; cursor: pointer; margin-top: 15px; width: 100%; }
        button:hover { background: #1fa653; }
        .btn-back { background: #374151; color: white; }
        .btn-back:hover { background: #4b5563; }
        .hint { color: #6b7280; font-size: 12px; margin-top: 10px; text-align: center; }
        .hint .video { color: #60a5fa; }
        .hint .image { color: #34d399; }
    </style>
</head>
<body>
    <div class="container">
        <h2>📷 آپلود فایل قالب</h2>
        
        <div class="info">
            <p>قطعه: <strong><?= htmlspecialchars($operation['part_name']) ?></strong></p>
            <p>مرحله: <strong><?= htmlspecialchars($operation['name']) ?></strong></p>
        </div>
        
        <form method="POST" enctype="multipart/form-data">
            <div class="drop-zone" onclick="document.getElementById('fileInput').click()">
                <div class="icon">📁</div>
                <p>برای انتخاب فایل کلیک کنید</p>
                <div class="file-info" id="fileInfo">هیچ فایلی انتخاب نشده</div>
            </div>
            <input type="file" id="fileInput" name="mold_file" accept="image/*,video/*" required>
            
            <div class="hint">
                <span class="image">🖼️ عکس: JPG, PNG, GIF, WEBP (حداکثر 5MB)</span><br>
                <span class="video">🎬 ویدیو: MP4, WEBM, OGG (حداکثر 100MB)</span>
            </div>
            
            <button type="submit">📤 آپلود</button>
        </form>
        
        <a href="mold_detail.php?operation_id=<?= $operation_id ?>">
            <button class="btn-back" style="margin-top:10px;">🔙 بازگشت</button>
        </a>
    </div>
    
    <script>
        document.getElementById('fileInput').addEventListener('change', function(e) {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                const dropZone = document.querySelector('.drop-zone');
                const info = document.getElementById('fileInfo');
                
                const isVideo = file.type.startsWith('video/');
                const icon = isVideo ? '🎬' : '🖼️';
                const size = (file.size / 1024 / 1024).toFixed(1) + ' MB';
                
                dropZone.innerHTML = `
                    <div class="icon">${icon}</div>
                    <p style="color:#34d399;">${file.name}</p>
                    <div class="file-info" style="color:#9ca3af;">${size} - ${isVideo ? 'ویدیو' : 'عکس'}</div>
                    <p style="font-size:12px;color:#6b7280;">برای تغییر کلیک کنید</p>
                `;
            }
        });
    </script>
</body>
</html>