<?php

require_once "../config/database.php";


$batch_id = $_POST['batch_id'];

$description = $_POST['description'];



$stmt = $pdo->prepare("

INSERT INTO batch_tickets

(batch_id,ticket_text)

VALUES (?,?)

");


$stmt->execute([

$batch_id,

$description

]);



header("Location: ../index.php?page=batch");
