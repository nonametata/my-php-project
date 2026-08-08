<?php

require_once "../config/database.php";


$part_id = $_POST['part_id'];

$operation_id = $_POST['operation_id'];

$input_quantity = $_POST['input_quantity'];

$quantity_per_hour = $_POST['quantity_per_hour'];


$stmt = $pdo->prepare("
INSERT INTO batches
(
part_id,
input_quantity,
finished_quantity,
current_operation_id,
quantity_per_hour,
status
)

VALUES
(
?,
?,
0,
?,
?,
'active'
)

");


$stmt->execute([
    $part_id,
    $input_quantity,
    $operation_id,
    $quantity_per_hour
]);


header("Location: ../index.php");

?>