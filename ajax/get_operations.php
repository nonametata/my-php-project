<?php

require_once "../config/database.php";

$part_id = $_GET['part_id'];

$stmt = $pdo->prepare("
SELECT *
FROM operations
WHERE part_id = ?
ORDER BY step_order
");

$stmt->execute([$part_id]);

$operations = $stmt->fetchAll();

echo json_encode($operations);

?>