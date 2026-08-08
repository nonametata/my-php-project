<?php

require_once "../config/database.php";

$stmt=$pdo->prepare("

INSERT INTO daily_reports(report_text)

VALUES(?)

");

$stmt->execute([

$_POST['report_text']

]);

header("Location: ../index.php?page=reports");