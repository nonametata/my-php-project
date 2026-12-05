<?php
$response = ['success' => false, 'filename' => ''];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['receipt'])) {
    $target_dir = __DIR__ . "/../assets/uploads/receipts/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);

    $ext = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif','webp','pdf'];

    if (in_array($ext, $allowed)) {
        $filename = date('Y-m-d_H-i-s') . '_' . uniqid() . '.' . $ext;
        $target = $target_dir . $filename;
        if (move_uploaded_file($_FILES['receipt']['tmp_name'], $target)) {
            $response['success'] = true;
            $response['filename'] = 'assets/uploads/receipts/' . $filename;
        }
    }
}
header('Content-Type: application/json');
echo json_encode($response);
exit;
?>