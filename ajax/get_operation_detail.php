<?php

require_once "../config/database.php";

$id = $_GET['id'];

$stmt = $pdo->prepare("
SELECT 
operations.name AS operation_name,
machines.name AS machine_name

FROM operations

JOIN machines
ON operations.machine_id = machines.id

WHERE operations.id = ?
");

$stmt->execute([$id]);

$result = $stmt->fetch();

echo json_encode($result);

?>