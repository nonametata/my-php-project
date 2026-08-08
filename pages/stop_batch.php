<?php

require_once "../config/database.php";


$id=$_POST['batch_id'];


$stmt=$pdo->prepare("
UPDATE batches
SET status='stopped'
WHERE id=?
");


$stmt->execute([$id]);


header("Location: ../index.php?page=batch");

exit;