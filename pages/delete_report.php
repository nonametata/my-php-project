<?php
require_once "../config/database.php";

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $stmt = $pdo->prepare("DELETE FROM daily_reports WHERE id = ?");
    $stmt->execute([$id]);
}

header("Location: ../index.php?page=reports");
exit;
?>