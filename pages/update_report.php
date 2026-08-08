<?php

require_once "../config/database.php";


$id=$_POST['id'];

$text=$_POST['report_text'];



$stmt=$pdo->prepare("

UPDATE daily_reports

SET report_text=?

WHERE id=?

");


$stmt->execute([

$text,

$id

]);



header("Location: ../index.php?page=reports");

exit;

?>