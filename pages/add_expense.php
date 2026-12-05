<?php
require_once __DIR__ . "/../config/database.php";

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $title = trim($_POST['title']);
    $amount = floatval($_POST['amount']);
    $category = $_POST['category'] ?? 'other';
    $receipt_image = isset($_POST['receipt_path']) && !empty($_POST['receipt_path']) ? $_POST['receipt_path'] : null;

    if (!empty($title) && $amount > 0) {
        $stmt = $pdo->prepare("
            INSERT INTO daily_expenses (title, amount, category, receipt_image, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$title, $amount, $category, $receipt_image]);
        header("Location: ../index.php?page=expenses&success=1");
    } else {
        header("Location: ../index.php?page=expenses&error=1");
    }
} else {
    header("Location: ../index.php?page=expenses");
}
exit;
?>