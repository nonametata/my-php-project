<?php
require_once "config/database.php";

$parts = $pdo->query("SELECT * FROM parts")->fetchAll();
$batches = $pdo->query("
SELECT 
batches.id,
batches.input_quantity,
batches.quantity_per_hour,
batches.status,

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

WHERE batches.status = 'active'

")->fetchAll();


?>


<div class="main">


<div class="top-title">

<h1>
مرکز فرمان تولید
</h1>

<p>
Rotor Control v0.1 Alpha
</p>

</div>



<div class="card bottleneck">

<h2>
🚨 گلوگاه امروز
</h2>

<h1>
برقوی نعلبکی بزرگ
</h1>

<p>
اگر این مرحله تکمیل نشود، مونتاژ آینده با کمبود قطعه روبرو خواهد شد.
</p>


<button>
مشاهده جزئیات
</button>

</div>




<div class="card">

<h2>
📦 بچ های فعال
</h2>

<div class="dashboard-batches">
<?php

foreach($batches as $batch){

?>

<div class="batch-card">

<h3>
<?php echo $batch['part_name']; ?>
</h3>


<p>
مرحله:
<?php echo $batch['operation_name']; ?>
</p>


<p>
دستگاه:
<?php echo $batch['machine_name']; ?>
</p>


<p>
تعداد:
<?php echo $batch['input_quantity']; ?> عدد
</p>


<p>
ظرفیت:
<?php echo $batch['quantity_per_hour']; ?> عدد/ساعت
</p>



</div>


<?php

}

?>

</div>
</div>




<div class="card warning">

<h2>
⚠ هشدارها
</h2>


<ul>

<li>
بوش هنوز از گمرک نرسیده
</li>


<li>
لاتون موجود نیست
</li>


<li>
قالب نعلبکی کوچک نیاز به بررسی دارد
</li>


</ul>


</div>





<div class="card">


<h2>
📊 وضعیت آماده مونتاژ
</h2>


<p>
لیوانی
</p>

<div class="progress">

<div class="bar">
70%
</div>

</div>



<p>
نعلبکی بزرگ
</p>

<div class="progress">

<div class="bar">
100%
</div>

</div>


</div>




</div>


<?php


?>