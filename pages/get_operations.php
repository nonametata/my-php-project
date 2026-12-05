<?php
require_once "../config/database.php";

$part_id = isset($_GET['part_id']) ? (int)$_GET['part_id'] : 0;

if ($part_id <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT 
        operations.id,
        operations.name,
        operations.weight_factor,
        machines.name AS machine_name
    FROM operations
    JOIN machines ON operations.machine_id = machines.id
    WHERE operations.part_id = ?
    ORDER BY operations.step_order ASC
");
$stmt->execute([$part_id]);
$operations = $stmt->fetchAll();

echo json_encode($operations);
exit;
?>