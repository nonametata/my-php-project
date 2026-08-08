<?php

require_once "config/database.php";
require_once "includes/jdf.php";


$parts = $pdo->query("
SELECT *
FROM parts
ORDER BY name
")->fetchAll();



$batches = $pdo->query("

SELECT

batches.*,

parts.name AS part_name,

operations.name AS operation_name,

machines.name AS machine_name

FROM batches

JOIN parts
ON batches.part_id = parts.id

JOIN operations
ON batches.current_operation_id = operations.id

JOIN machines
ON operations.machine_id = machines.id

WHERE batches.status IN ('active','stopped')
ORDER BY batches.id DESC

")->fetchAll();

$tickets = $pdo->query("

SELECT *

FROM batch_tickets

ORDER BY created_at DESC

")->fetchAll();


$tickets_by_batch = [];

foreach($tickets as $ticket){

    $tickets_by_batch[$ticket['batch_id']][] = $ticket;

}

?>


<div class="main">


<div class="top-title">

<h1>
📦 مدیریت Batch
</h1>

<p>
ثبت و کنترل بچ‌های تولید
</p>

</div>



<!-- ثبت بچ -->

<div class="card batch-register">


<h2>
➕ ثبت Batch جدید
</h2>



<form method="POST" action="pages/save_batch.php">


<div class="batch-form-grid">



<div class="form-box">

<label>
قطعه
</label>

<select id="part_id" name="part_id">

<?php foreach($parts as $part){ ?>

<option value="<?= $part['id']; ?>">

<?= $part['name']; ?>

</option>

<?php } ?>

</select>

</div>





<div class="form-box">

<label>
مرحله
</label>

<select id="operation_id" name="operation_id">

<option>
انتخاب مرحله
</option>

</select>

</div>





<div class="form-box">

<label>
دستگاه
</label>

<input 
id="machine_name"
readonly
>

</div>





<div class="form-box">

<label>
تعداد
</label>

<input 
type="number"
name="input_quantity"
>

</div>





<div class="form-box">

<label>
ظرفیت تولید
</label>

<input 
type="number"
name="quantity_per_hour"
>

</div>





<div class="batch-submit-box">

<button type="submit">

ثبت Batch

</button>

</div>



</div>


</form>


</div>






<!-- لیست Batch ها -->


<div class="batch-grid">


<?php foreach($batches as $batch){ ?>


<div class="batch-card-min">



<div class="batch-header">


<div>


<h3>

<?= $batch['part_name']; ?>

</h3>



<span>

<?= 
$batch['status']=='active'
?
'فعال'
:
'متوقف'
?>

</span>


</div>





<div class="batch-date">


<?=

jdate(
"Y/m/d H:i",
strtotime($batch['created_at'])
)

?>


</div>



</div>







<div class="batch-info">



<p>

<span>
⚙ مرحله
</span>


<strong>
<?= $batch['operation_name']; ?>
</strong>


</p>





<p>

<span>
🏭 دستگاه
</span>


<strong>
<?= $batch['machine_name']; ?>
</strong>


</p>





<p>

<span>
📦 تعداد
</span>


<strong>
<?= $batch['input_quantity']; ?>
عدد
</strong>


</p>





<p>

<span>
⚡ ظرفیت
</span>


<strong>
<?= $batch['quantity_per_hour']; ?>
عدد/ساعت
</strong>


</p>



</div>







<button

type="button"

class="detail-btn"

onclick="toggleBatch(this)"

>

جزئیات بیشتر

</button>







<div class="batch-details">





<div class="detail-section">


<h4>
📝 تیکت‌ها
</h4>


<?php

if(isset($tickets_by_batch[$batch['id']])){


foreach($tickets_by_batch[$batch['id']] as $ticket){


?>

<div class="ticket-item">


<p>

📝

<?php echo $ticket['ticket_text']; ?>

</p>


<span>

🕒

<?php

echo jdate(
"Y/m/d H:i",
strtotime($ticket['created_at'])
);

?>

</span>


</div>


<?php


}


}else{


?>

<p>
هنوز تیکتی ثبت نشده
</p>


<?php

}

?>



<button
type="button"
onclick="showTicketForm(this)"
>
+ ثبت تیکت
</button>


<div class="ticket-form" style="display:none;margin-top:15px;">


<form method="POST" action="pages/save_ticket.php">


<input 
type="hidden"
name="batch_id"
value="<?php echo $batch['id']; ?>"
>


<textarea
name="description"
placeholder="متن تیکت..."
style="width:100%;height:80px;"
></textarea>


<br><br>


<button type="submit">

ثبت تیکت

</button>


</form>


</div>


</div>








<div class="detail-section">

<h4>
⏹ عملیات Batch
</h4>


<button
class="finish-btn"
onclick="location.href='pages/finish_batch.php?id=<?php echo $batch['id']; ?>'"
>

✅ پایان Batch

</button>


</div>





</div>





</div>



<?php } ?>


</div>



</div>



<script src="./assets/js/batch.js"></script>