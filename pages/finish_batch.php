<?php

require_once "../config/database.php";


$id = $_GET['id'];



$stmt = $pdo->prepare("

SELECT

batches.*,

parts.name AS part_name,

operations.name AS operation_name

FROM batches


JOIN parts
ON batches.part_id = parts.id


JOIN operations
ON batches.current_operation_id = operations.id


WHERE batches.id = ?

");


$stmt->execute([$id]);


$batch = $stmt->fetch();
if(!$batch){

    echo "Batch پیدا نشد";
    exit;

}

?>



<div class="main">


<div class="card">


<h2>
پایان Batch
</h2>



<h3>
<?php echo $batch['part_name']; ?>
</h3>



<p>
مرحله:
<?php echo $batch['operation_name']; ?>
</p>



<p>
تعداد ورودی:
<?php echo $batch['input_quantity']; ?>
</p>




<form method="POST" action="finish_batch.php?id=<?php echo $id; ?>">


<label>
تعداد سالم خروجی
</label>

<br>


<input 
type="number"
name="finished_quantity"
required
>


<br><br>


<button type="submit">
ثبت پایان Batch
</button>


</form>


</div>


</div>



<?php


if($_SERVER['REQUEST_METHOD']=="POST"){


$finished = $_POST['finished_quantity'];



$stmt = $pdo->prepare("

UPDATE batches

SET
finished_quantity = ?,
finished_at = NOW(),
status = 'completed'

WHERE id = ?
");


$stmt->execute([

$finished,

$id

]);



header("Location: ../index.php?page=batch");
exit;


}


?>